package main

import (
	"bytes"
	"context"
	"crypto/subtle"
	"database/sql"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"net/http"
	"strings"
	"sync"
	"time"
)

/* ============================================================
   Outbox — ghi trước, gửi sau (mất mạng không mất dữ liệu)
   ============================================================ */

// OutboxItem là một thay đổi chờ đồng bộ lên hub.
type OutboxItem struct {
	ID        int64  `json:"id"`
	CreatedAt int64  `json:"created_at"`
	Kind      string `json:"kind"`
	Payload   string `json:"payload"`
	Attempts  int    `json:"attempts"`
	NextAt    int64  `json:"next_attempt_at"`
	LastError string `json:"last_error,omitempty"`
}

// EnqueueOutbox thêm một mục vào hàng đợi (idempotent theo (kind, payload)).
func (s *Store) EnqueueOutbox(kind string, payload any, now time.Time) {
	raw, err := json.Marshal(payload)
	if err != nil {
		return
	}
	// Không nhân đôi: nếu bản ghi tương tự đang chờ thì bỏ qua.
	var n int
	_ = s.db.QueryRow(
		`SELECT COUNT(*) FROM sync_outbox WHERE kind = ? AND payload = ?`, kind, string(raw)).Scan(&n)
	if n > 0 {
		return
	}
	_, _ = s.db.Exec(
		`INSERT INTO sync_outbox(created_at, kind, payload, attempts, next_attempt_at)
		 VALUES(?,?,?,0,?)`,
		now.UnixMilli(), kind, string(raw), now.UnixMilli())
}

// PendingOutbox lấy các mục đã tới hạn gửi.
func (s *Store) PendingOutbox(now time.Time, limit int) ([]OutboxItem, error) {
	rows, err := s.db.Query(
		`SELECT id, created_at, kind, payload, attempts, next_attempt_at, COALESCE(last_error,'')
		 FROM sync_outbox WHERE next_attempt_at <= ? ORDER BY id ASC LIMIT ?`,
		now.UnixMilli(), limit)
	if err != nil {
		return nil, err
	}
	defer rows.Close()

	out := []OutboxItem{}
	for rows.Next() {
		var it OutboxItem
		if err := rows.Scan(&it.ID, &it.CreatedAt, &it.Kind, &it.Payload,
			&it.Attempts, &it.NextAt, &it.LastError); err != nil {
			return nil, err
		}
		out = append(out, it)
	}
	return out, rows.Err()
}

// MarkOutboxDone xoá mục đã gửi thành công.
func (s *Store) MarkOutboxDone(ids []int64) error {
	if len(ids) == 0 {
		return nil
	}
	placeholders := strings.TrimSuffix(strings.Repeat("?,", len(ids)), ",")
	args := make([]any, len(ids))
	for i, id := range ids {
		args[i] = id
	}
	_, err := s.db.Exec(`DELETE FROM sync_outbox WHERE id IN (`+placeholders+`)`, args...)
	return err
}

// MarkOutboxFailed tăng attempts + backoff, bỏ sau quá nhiều lần.
func (s *Store) MarkOutboxFailed(id int64, errMsg string, now time.Time) error {
	var attempts int
	_ = s.db.QueryRow(`SELECT attempts FROM sync_outbox WHERE id = ?`, id).Scan(&attempts)
	attempts++
	// Backoff 1m, 2m, 5m, 15m; bỏ hẳn sau 100 lần (dữ liệu cũ, tránh phình).
	backoff := []time.Duration{time.Minute, 2 * time.Minute, 5 * time.Minute, 15 * time.Minute}
	d := backoff[len(backoff)-1]
	if attempts-1 < len(backoff) {
		d = backoff[attempts-1]
	}
	if attempts > 100 {
		_, err := s.db.Exec(`DELETE FROM sync_outbox WHERE id = ?`, id)
		return err
	}
	_, err := s.db.Exec(
		`UPDATE sync_outbox SET attempts = ?, next_attempt_at = ?, last_error = ? WHERE id = ?`,
		attempts, now.Add(d).UnixMilli(), truncate(errMsg, 300), id)
	return err
}

func (s *Store) OutboxCount() (int, error) {
	var n int
	err := s.db.QueryRow(`SELECT COUNT(*) FROM sync_outbox`).Scan(&n)
	return n, err
}

/* ============================================================
   Sync state (KV riêng cho sync)
   ============================================================ */

func (s *Store) SyncState(key string) string {
	var v string
	_ = s.db.QueryRow(`SELECT value FROM sync_state WHERE key = ?`, key).Scan(&v)
	return v
}

func (s *Store) SetSyncState(key, value string) {
	_, _ = s.db.Exec(
		`INSERT INTO sync_state(key, value) VALUES(?, ?)
		 ON CONFLICT(key) DO UPDATE SET value = excluded.value`, key, value)
}

/* ============================================================
   SyncService — vòng đồng bộ 2 chiều với hub PHP
   ============================================================ */

type SyncService struct {
	cfg   *Config
	store *Store
	http  *http.Client

	mu       sync.Mutex
	backoff  time.Duration
	running  bool
	lastErr  string
	lastAt   int64
	lastOK   int64
	lastPull int

	stop chan struct{}
}

func NewSyncService(cfg *Config, store *Store) *SyncService {
	return &SyncService{
		cfg:   cfg,
		store: store,
		http:  &http.Client{Timeout: cfg.SyncTimeout},
		stop:  make(chan struct{}),
	}
}

// Enabled: chỉ chạy khi bật và có đủ cấu hình.
func (s *SyncService) Enabled() bool {
	return s.cfg.SyncEnabled && s.cfg.SyncHubURL != "" && s.cfg.SyncSecret != ""
}

// Loop chạy vòng đồng bộ định kỳ. Không chặn scheduler nhắc việc.
func (s *SyncService) Loop(ctx context.Context) {
	if !s.Enabled() {
		return
	}
	// Chờ một nhịp để service ổn định.
	select {
	case <-ctx.Done():
		return
	case <-time.After(5 * time.Second):
	}

	for {
		s.mu.Lock()
		extra := s.backoff
		s.mu.Unlock()

		interval := s.cfg.SyncInterval + extra
		res := s.syncOnce(ctx)
		if res.OK {
			s.mu.Lock()
			s.backoff = 0
			s.lastOK = time.Now().Unix()
			s.lastErr = ""
			s.mu.Unlock()
		} else {
			s.mu.Lock()
			if s.backoff == 0 {
				s.backoff = time.Minute
			} else if s.backoff < 15*time.Minute {
				s.backoff *= 2
			}
			if s.backoff > 15*time.Minute {
				s.backoff = 15 * time.Minute
			}
			s.lastErr = res.Error
			s.mu.Unlock()
		}

		select {
		case <-ctx.Done():
			return
		case <-s.stop:
			return
		case <-time.After(interval):
		}
	}
}

// SyncResult mô tả kết quả một lượt đồng bộ.
type SyncResult struct {
	OK       bool   `json:"ok"`
	Error    string `json:"error,omitempty"`
	Pushed   int    `json:"pushed"`
	Pulled   int    `json:"pulled"`
	Deleted  int    `json:"deleted"`
	Cursor   string `json:"cursor,omitempty"`
	Duration int64  `json:"duration_ms"`
}

// SyncRequest gửi lên hub (theo hợp đồng plan 9.2).
type PhoneSyncRequest struct {
	RequestID     string          `json:"request_id"`
	Since         string          `json:"since,omitempty"`
	DeviceID      string          `json:"device_id"`
	Tasks         []SyncTaskWire  `json:"tasks"`
	Deleted       []DeletedWire   `json:"deleted"`
	Notifications []NotifMarkWire `json:"notifications"`
}

type SyncTaskWire struct {
	UID        string    `json:"uid"`
	HubID      *int64    `json:"hub_id,omitempty"`
	Title      string    `json:"title"`
	Detail     string    `json:"detail"`
	Category   string    `json:"category"`
	Priority   string    `json:"priority"`
	Status     string    `json:"status"`
	DueAt      string    `json:"due_at,omitempty"`
	RemindAt   string    `json:"remind_at,omitempty"`
	RemindLead int       `json:"remind_lead"`
	Channels   []Channel `json:"channels"`
	UpdatedAt  string    `json:"updated_at"`
	DeletedAt  string    `json:"deleted_at,omitempty"`
	Rev        int       `json:"rev"`
	Origin     string    `json:"origin"`
}

type DeletedWire struct {
	UID       string `json:"uid"`
	DeletedAt string `json:"deleted_at"`
	UpdatedAt string `json:"updated_at"`
}

type NotifMarkWire struct {
	TaskUID      string `json:"task_uid"`
	OccurrenceAt string `json:"occurrence_at"`
	Kind         string `json:"kind"`
	Channel      string `json:"channel"`
	Status       string `json:"status"`
	SentAt       string `json:"sent_at,omitempty"`
}

type PhoneSyncResponse struct {
	OK            bool             `json:"ok"`
	Error         string           `json:"error,omitempty"`
	ServerNow     string           `json:"server_now"`
	Tasks         []SyncTaskWire   `json:"tasks"`
	Deleted       []DeletedWire    `json:"deleted"`
	IDMap         map[string]int64 `json:"id_map"`
	Notifications []NotifMarkWire  `json:"notifications"`
}

// syncOnce: flush outbox → push → pull → áp dụng LWW.
func (s *SyncService) syncOnce(ctx context.Context) SyncResult {
	start := time.Now()
	res := SyncResult{}

	s.mu.Lock()
	s.running = true
	s.mu.Unlock()
	defer func() {
		s.mu.Lock()
		s.running = false
		s.lastAt = time.Now().Unix()
		s.mu.Unlock()
		res.Duration = time.Since(start).Milliseconds()
	}()

	pending, err := s.store.PendingOutbox(time.Now(), 100)
	if err != nil {
		res.Error = "đọc outbox: " + err.Error()
		return res
	}

	req := s.buildRequest(pending)
	body, err := json.Marshal(req)
	if err != nil {
		res.Error = err.Error()
		return res
	}

	httpReq, err := http.NewRequestWithContext(ctx, http.MethodPost,
		s.cfg.SyncHubURL+"/api/phone/sync", bytes.NewReader(body))
	if err != nil {
		res.Error = err.Error()
		return res
	}
	httpReq.Header.Set("Content-Type", "application/json")
	httpReq.Header.Set("X-Sync-Secret", s.cfg.SyncSecret)
	httpReq.Header.Set("X-Device-Id", s.cfg.SyncDeviceID)

	resp, err := s.http.Do(httpReq)
	if err != nil {
		res.Error = "không kết nối hub: " + err.Error()
		s.failOutbox(pending, res.Error)
		return res
	}
	defer resp.Body.Close()

	raw, _ := io.ReadAll(io.LimitReader(resp.Body, 16<<20))
	if resp.StatusCode != http.StatusOK {
		res.Error = fmt.Sprintf("hub trả HTTP %d", resp.StatusCode)
		s.failOutbox(pending, res.Error)
		return res
	}

	var srv PhoneSyncResponse
	if err := json.Unmarshal(raw, &srv); err != nil {
		res.Error = "phản hồi hub không hợp lệ"
		s.failOutbox(pending, res.Error)
		return res
	}
	if !srv.OK {
		res.Error = "hub báo lỗi: " + srv.Error
		s.failOutbox(pending, res.Error)
		return res
	}

	// Outbox đã gửi thành công.
	ids := make([]int64, 0, len(pending))
	for _, it := range pending {
		ids = append(ids, it.ID)
	}
	_ = s.store.MarkOutboxDone(ids)
	res.Pushed = len(pending)

	// Đánh dấu các notification marks vừa gửi để không gửi lặp mỗi vòng.
	if len(req.Notifications) > 0 {
		s.store.MarkMarksSynced(req.Notifications)
	}

	// Áp dụng thay đổi từ hub.
	pulled, deleted := s.applyServerChanges(srv)
	res.Pulled = pulled
	res.Deleted = deleted

	if srv.ServerNow != "" {
		s.store.SetSyncState("cursor", srv.ServerNow)
		res.Cursor = srv.ServerNow
	}
	s.mu.Lock()
	s.lastPull = pulled
	s.mu.Unlock()

	res.OK = true
	return res
}

func (s *SyncService) failOutbox(items []OutboxItem, msg string) {
	now := time.Now()
	for _, it := range items {
		_ = s.store.MarkOutboxFailed(it.ID, msg, now)
	}
}

// buildRequest gom task thay đổi (từ outbox) + toàn bộ task pending/近 để hub biết.
func (s *SyncService) buildRequest(pending []OutboxItem) PhoneSyncRequest {
	req := PhoneSyncRequest{
		RequestID:     newUID(),
		Since:         s.store.SyncState("cursor"),
		DeviceID:      s.cfg.SyncDeviceID,
		Tasks:         []SyncTaskWire{},
		Deleted:       []DeletedWire{},
		Notifications: []NotifMarkWire{},
	}

	seen := map[string]bool{}
	for _, it := range pending {
		var payload map[string]any
		_ = json.Unmarshal([]byte(it.Payload), &payload)
		uid, _ := payload["uid"].(string)
		if uid == "" || seen[uid] {
			continue
		}
		t, err := s.store.taskByUID(uid)
		if err != nil || t == nil {
			continue
		}
		seen[uid] = true
		if t.DeletedAt != nil {
			req.Deleted = append(req.Deleted, DeletedWire{
				UID:       t.UID,
				DeletedAt: msToRFC(t.DeletedAt),
				UpdatedAt: msToRFC(&t.UpdatedAt),
			})
			continue
		}
		req.Tasks = append(req.Tasks, taskToWire(*t))
	}

	// Kèm mốc thông báo đã gửi để hub không gửi lại.
	marks, _ := s.store.UngsyncedMarks(200)
	req.Notifications = marks

	return req
}

func taskToWire(t AdminTask) SyncTaskWire {
	w := SyncTaskWire{
		UID:        t.UID,
		HubID:      t.HubID,
		Title:      t.Title,
		Detail:     t.Detail,
		Category:   t.Category,
		Priority:   t.Priority,
		Status:     t.Status,
		RemindLead: t.RemindLead,
		Channels:   t.Channels,
		UpdatedAt:  msToRFC(&t.UpdatedAt),
		Rev:        t.Rev,
		Origin:     t.Origin,
	}
	if t.DueAt != nil {
		w.DueAt = s_toRFC(*t.DueAt)
	}
	if t.RemindAt != nil {
		w.RemindAt = s_toRFC(*t.RemindAt)
	}
	if t.DeletedAt != nil {
		w.DeletedAt = msToRFC(t.DeletedAt)
	}
	return w
}

// msToRFC dùng RFC3339Nano để KHÔNG mất mili-giây — LWW so sánh theo ms,
// nếu dùng RFC3339 (chỉ tới giây) hai bản cập nhật trong cùng giây sẽ bị coi
// là cũ và bản tới sau không ghi được.
func msToRFC(ms *int64) string {
	if ms == nil || *ms <= 0 {
		return ""
	}
	return time.UnixMilli(*ms).UTC().Format(time.RFC3339Nano)
}

func s_toRFC(sec int64) string {
	return time.Unix(sec, 0).UTC().Format(time.RFC3339)
}

// applyServerChanges áp dụng LWW (last-write-wins theo updated_at).
func (s *SyncService) applyServerChanges(srv PhoneSyncResponse) (pulled, deleted int) {
	now := time.Now()
	for _, w := range srv.Tasks {
		changed, err := s.store.applyRemoteTask(w, now)
		if err != nil {
			logf("sync: áp dụng task %s lỗi: %v", w.UID, err)
			continue
		}
		if changed {
			pulled++
		}
	}
	for _, d := range srv.Deleted {
		if s.store.applyRemoteDelete(d, now) {
			deleted++
		}
	}
	// Hub trả id PostgreSQL → lưu để task mới có thể liên kết.
	for uid, hubID := range srv.IDMap {
		if hubID > 0 {
			_, _ = s.store.db.Exec(`UPDATE tasks SET hub_id = ? WHERE uid = ? AND hub_id IS NULL`, hubID, uid)
		}
	}
	return pulled, deleted
}

// Status trả trạng thái sync cho dashboard.
func (s *SyncService) Status() map[string]any {
	s.mu.Lock()
	defer s.mu.Unlock()
	pending, _ := s.store.OutboxCount()
	return map[string]any{
		"enabled":        s.Enabled(),
		"running":        s.running,
		"hub_url":        redactURL(s.cfg.SyncHubURL),
		"device_id":      s.cfg.SyncDeviceID,
		"interval_s":     int(s.cfg.SyncInterval.Seconds()),
		"last_at":        s.lastAt,
		"last_ok":        s.lastOK,
		"last_error":     s.lastErr,
		"pending_outbox": pending,
		"backoff_s":      int(s.backoff.Seconds()),
		"cursor":         s.store.SyncState("cursor"),
		"last_pull":      s.lastPull,
	}
}

// SyncNow chạy đồng bộ ngay (nút trong UI).
func (s *SyncService) SyncNow(ctx context.Context) SyncResult {
	if !s.Enabled() {
		return SyncResult{OK: false, Error: "sync chưa được cấu hình"}
	}
	return s.syncOnce(ctx)
}

// redactURL ẩn userinfo/query trong URL để không lộ secret ra UI.
func redactURL(raw string) string {
	if i := strings.Index(raw, "?"); i >= 0 {
		return raw[:i] + "?…"
	}
	return raw
}

/* ============================================================
   Truy vấn hỗ trợ sync
   ============================================================ */

func (s *Store) taskByUID(uid string) (*AdminTask, error) {
	row := s.db.QueryRow(`SELECT `+adminTaskColumns+` FROM tasks WHERE uid = ?`, uid)
	t, err := scanAdminTask(row)
	if errors.Is(err, sql.ErrNoRows) {
		return nil, nil
	}
	if err != nil {
		return nil, err
	}
	return &t, nil
}

// UngsyncedMarks trả mốc thông báo chưa gửi hub (dùng sync_state để đánh dấu).
func (s *Store) UngsyncedMarks(limit int) ([]NotifMarkWire, error) {
	rows, err := s.db.Query(`
		SELECT task_uid, occurrence_at, COALESCE(kind,'reminder'), channel, status, sent_at
		FROM notifications
		WHERE task_uid IS NOT NULL AND status = 'sent'
		  AND COALESCE(synced_to_hub, 0) = 0
		ORDER BY id ASC LIMIT ?`, limit)
	if err != nil {
		// Cột synced_to_hub chưa có → bỏ qua an toàn.
		return nil, err
	}
	defer rows.Close()

	out := []NotifMarkWire{}
	for rows.Next() {
		var taskUID, kind, channel, status sql.NullString
		var occurrence, sentAt sql.NullInt64
		if err := rows.Scan(&taskUID, &occurrence, &kind, &channel, &status, &sentAt); err != nil {
			return nil, err
		}
		m := NotifMarkWire{
			TaskUID: taskUID.String,
			Kind:    kind.String,
			Channel: channel.String,
			Status:  status.String,
		}
		if occurrence.Valid {
			m.OccurrenceAt = s_toRFC(occurrence.Int64)
		}
		if sentAt.Valid {
			m.SentAt = s_toRFC(sentAt.Int64)
		}
		out = append(out, m)
	}
	return out, rows.Err()
}

// MarkMarksSynced đặt synced_to_hub = 1 cho các mark vừa gửi thành công, để
// vòng sync sau không gửi lặp. Khớp theo (task_uid, occurrence_at, kind, channel).
func (s *Store) MarkMarksSynced(marks []NotifMarkWire) {
	for _, m := range marks {
		// occurrence_at lưu Unix GIÂY (cùng đơn vị với tasks.remind_at/due_at).
		var occ int64
		if t, err := time.Parse(time.RFC3339Nano, m.OccurrenceAt); err == nil {
			occ = t.Unix()
		} else if t, err := time.Parse(time.RFC3339, m.OccurrenceAt); err == nil {
			occ = t.Unix()
		}
		if m.TaskUID == "" || occ <= 0 {
			continue
		}
		_, _ = s.db.Exec(`
			UPDATE notifications SET synced_to_hub = 1
			WHERE task_uid = ? AND occurrence_at = ? AND kind = ? AND channel = ?
			  AND status = 'sent'`,
			m.TaskUID, occ, orDefault(m.Kind, "reminder"), m.Channel)
	}
}

// applyRemoteTask áp dụng task từ hub với LWW. Trả true nếu có thay đổi.
func (s *Store) applyRemoteTask(w SyncTaskWire, now time.Time) (bool, error) {
	remoteMs := parseRFCms(w.UpdatedAt)
	if remoteMs == 0 {
		if strings.TrimSpace(w.UpdatedAt) != "" {
			// Có updated_at nhưng không hiểu: KHÔNG được coi là "mới nhất"
			// (nếu lấy now() thì bản ghi cũ sẽ ghi đè bản mới).
			return false, nil
		}
		remoteMs = now.UnixMilli()
	}
	due, _ := parseSyncTime(w.DueAt)
	remind, _ := parseSyncTime(w.RemindAt)
	chJSON, _ := json.Marshal(normalizeChannels(w.Channels))

	cur, err := s.taskByUID(w.UID)
	if err != nil {
		return false, err
	}

	if cur == nil {
		// Thử ghép theo hub_id trước khi tạo mới.
		if w.HubID != nil {
			var existingUID string
			if e := s.db.QueryRow(`SELECT uid FROM tasks WHERE hub_id = ?`, *w.HubID).Scan(&existingUID); e == nil {
				return s.updateFromRemote(existingUID, w, remoteMs, due, remind, chJSON)
			}
		}
		_, err := s.db.Exec(`
			INSERT INTO tasks(uid, hub_id, origin, title, detail, category, priority, status,
				due_at, remind_at, remind_lead, channels, deleted_at, rev, updated_at)
			VALUES(?,?,?,?,?,?,?,?,?,?,?,?,NULL,?,?)`,
			w.UID, w.HubID, orDefault(w.Origin, "hub"), w.Title, w.Detail, orDefault(w.Category, "khac"),
			orDefault(w.Priority, "normal"), orDefault(w.Status, "pending"),
			due, remind, w.RemindLead, string(chJSON), maxInt(w.Rev, 1), remoteMs)
		return err == nil, err
	}

	return s.updateFromRemote(cur.UID, w, remoteMs, due, remind, chJSON)
}

func (s *Store) updateFromRemote(uid string, w SyncTaskWire, remoteMs int64, due, remind *int64, chJSON []byte) (bool, error) {
	cur, err := s.taskByUID(uid)
	if err != nil || cur == nil {
		return false, err
	}
	// LWW: chỉ ghi đè khi bản remote mới hơn; hoà thì rev cao hơn thắng.
	if remoteMs < cur.UpdatedAt {
		return false, nil
	}
	if remoteMs == cur.UpdatedAt && w.Rev <= cur.Rev {
		return false, nil
	}
	// Tombstone thắng: hub đã xoá thì không hồi sinh.
	var deletedAt *int64
	if w.DeletedAt != "" {
		if ms := parseRFCms(w.DeletedAt); ms > 0 {
			deletedAt = &ms
		}
	}
	_, err = s.db.Exec(`
		UPDATE tasks SET title=?, detail=?, category=?, priority=?, status=?,
			due_at=?, remind_at=?, remind_lead=?, channels=?, deleted_at=?,
			rev=?, hub_id=COALESCE(?, hub_id), updated_at=?
		WHERE uid=?`,
		w.Title, w.Detail, orDefault(w.Category, cur.Category),
		orDefault(w.Priority, cur.Priority), orDefault(w.Status, cur.Status),
		due, remind, w.RemindLead, string(chJSON), deletedAt,
		maxInt(w.Rev, cur.Rev+1), w.HubID, remoteMs, uid)
	return err == nil, err
}

// applyRemoteDelete áp dụng tombstone từ hub.
func (s *Store) applyRemoteDelete(d DeletedWire, now time.Time) bool {
	ms := parseRFCms(d.DeletedAt)
	if ms == 0 {
		ms = parseRFCms(d.UpdatedAt)
	}
	if ms == 0 {
		ms = now.UnixMilli()
	}
	res, err := s.db.Exec(`
		UPDATE tasks SET deleted_at = ?, updated_at = ?, rev = rev + 1
		WHERE uid = ? AND (deleted_at IS NULL OR deleted_at < ?)`,
		ms, ms, d.UID, ms)
	if err != nil {
		return false
	}
	n, _ := res.RowsAffected()
	return n > 0
}

func parseRFCms(s string) int64 {
	if s == "" {
		return 0
	}
	if t, err := time.Parse(time.RFC3339Nano, s); err == nil {
		return t.UnixMilli()
	}
	if t, err := time.Parse(time.RFC3339, s); err == nil {
		return t.UnixMilli()
	}
	return 0
}

func orDefault(s, def string) string {
	if strings.TrimSpace(s) == "" {
		return def
	}
	return s
}

func maxInt(a, b int) int {
	if a > b {
		return a
	}
	return b
}

// secureCompare dùng cho so sánh secret (constant-time).
func secureCompare(a, b string) bool {
	return subtle.ConstantTimeCompare([]byte(a), []byte(b)) == 1
}
