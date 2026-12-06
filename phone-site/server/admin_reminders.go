package main

import (
	"database/sql"
	"encoding/json"
	"errors"
	"fmt"
	"net/http"
	"strconv"
	"strings"
	"time"
)

// AdminTask là task hiển thị trong khu quản trị (đầy đủ trường sync).
type AdminTask struct {
	ID           int64     `json:"id"`
	UID          string    `json:"uid"`
	HubID        *int64    `json:"hub_id,omitempty"`
	Origin       string    `json:"origin"`
	Title        string    `json:"title"`
	Detail       string    `json:"detail"`
	Category     string    `json:"category"`
	Priority     string    `json:"priority"`
	Status       string    `json:"status"`
	DueAt        *int64    `json:"due_at"`
	RemindAt     *int64    `json:"remind_at"`
	RemindLead   int       `json:"remind_lead"`
	Channels     []Channel `json:"channels"`
	DeletedAt    *int64    `json:"deleted_at"`
	Rev          int       `json:"rev"`
	RRule        string    `json:"rrule,omitempty"`
	SnoozedUntil *int64    `json:"snoozed_until,omitempty"`
	UpdatedAt    int64     `json:"updated_at"`
	CreatedAt    int64     `json:"created_at,omitempty"`
}

var (
	ErrTaskNotFound = errors.New("không tìm thấy công việc")
	ErrTaskInvalid  = errors.New("dữ liệu công việc không hợp lệ")
)

// ReminderAdmin xử lý CRUD task trên điện thoại (nguồn: admin UI/API).
type ReminderAdmin struct {
	cfg   *Config
	store *Store
}

func NewReminderAdmin(cfg *Config, store *Store) *ReminderAdmin {
	return &ReminderAdmin{cfg: cfg, store: store}
}

/* ---------------- Đọc ---------------- */

const adminTaskColumns = `id, uid, hub_id, origin, title, detail, category, priority,
	status, due_at, remind_at, remind_lead, channels, deleted_at, rev,
	COALESCE(rrule,''), snoozed_until, updated_at`

func scanAdminTask(sc interface{ Scan(...any) error }) (AdminTask, error) {
	var t AdminTask
	var uid, chJSON sql.NullString
	var hubID, dueAt, remindAt, deletedAt, snoozed sql.NullInt64
	if err := sc.Scan(&t.ID, &uid, &hubID, &t.Origin, &t.Title, &t.Detail,
		&t.Category, &t.Priority, &t.Status, &dueAt, &remindAt, &t.RemindLead,
		&chJSON, &deletedAt, &t.Rev, &t.RRule, &snoozed, &t.UpdatedAt); err != nil {
		return t, err
	}
	t.UID = uid.String
	if hubID.Valid {
		v := hubID.Int64
		t.HubID = &v
	}
	t.DueAt = int64Ptr(dueAt)
	t.RemindAt = int64Ptr(remindAt)
	t.DeletedAt = int64Ptr(deletedAt)
	t.SnoozedUntil = int64Ptr(snoozed)
	if chJSON.Valid && chJSON.String != "" {
		_ = json.Unmarshal([]byte(chJSON.String), &t.Channels)
	}
	if t.Channels == nil {
		t.Channels = []Channel{}
	}
	return t, nil
}

func int64Ptr(n sql.NullInt64) *int64 {
	if !n.Valid {
		return nil
	}
	v := n.Int64
	return &v
}

// ListTaskFilter lọc danh sách.
type ListTaskFilter struct {
	Status string
	From   *int64
	To     *int64
	Query  string
	Limit  int
}

func (r *ReminderAdmin) List(f ListTaskFilter) ([]AdminTask, error) {
	where := []string{"deleted_at IS NULL"}
	var args []any

	switch f.Status {
	case "", "all":
	case "pending", "done":
		where = append(where, "status = ?")
		args = append(args, f.Status)
	case "overdue":
		where = append(where, "status = 'pending' AND due_at IS NOT NULL AND due_at < ?")
		args = append(args, time.Now().Unix())
	case "today":
		now := time.Now().In(r.cfg.Location)
		start := time.Date(now.Year(), now.Month(), now.Day(), 0, 0, 0, 0, r.cfg.Location).Unix()
		where = append(where, "status = 'pending' AND remind_at >= ? AND remind_at < ?")
		args = append(args, start, start+86400)
	case "upcoming":
		where = append(where, "status = 'pending' AND remind_at > ?")
		args = append(args, time.Now().Unix())
	default:
		return nil, fmt.Errorf("%w: status=%q", ErrTaskInvalid, f.Status)
	}

	if f.From != nil {
		where = append(where, "remind_at >= ?")
		args = append(args, *f.From)
	}
	if f.To != nil {
		where = append(where, "remind_at <= ?")
		args = append(args, *f.To)
	}
	if q := strings.TrimSpace(f.Query); q != "" {
		where = append(where, "(title LIKE ? OR detail LIKE ?)")
		like := "%" + q + "%"
		args = append(args, like, like)
	}

	limit := f.Limit
	if limit <= 0 || limit > 500 {
		limit = 200
	}
	args = append(args, limit)

	sqlStr := `SELECT ` + adminTaskColumns + ` FROM tasks WHERE ` + strings.Join(where, " AND ") +
		` ORDER BY (status = 'pending') DESC, remind_at IS NULL, remind_at ASC, id DESC LIMIT ?`

	rows, err := r.store.db.Query(sqlStr, args...)
	if err != nil {
		return nil, err
	}
	defer rows.Close()

	out := []AdminTask{}
	for rows.Next() {
		t, err := scanAdminTask(rows)
		if err != nil {
			return nil, err
		}
		out = append(out, t)
	}
	return out, rows.Err()
}

// Get theo uid.
func (r *ReminderAdmin) Get(uid string) (*AdminTask, error) {
	row := r.store.db.QueryRow(
		`SELECT `+adminTaskColumns+` FROM tasks WHERE uid = ?`, uid)
	t, err := scanAdminTask(row)
	if errors.Is(err, sql.ErrNoRows) {
		return nil, ErrTaskNotFound
	}
	if err != nil {
		return nil, err
	}
	return &t, nil
}

/* ---------------- Ghi ---------------- */

// TaskInput là body tạo/sửa (đã tách khỏi model để validate rõ ràng).
type TaskInput struct {
	Title      string    `json:"title"`
	Detail     string    `json:"detail"`
	Category   string    `json:"category"`
	Priority   string    `json:"priority"`
	Status     string    `json:"status"`
	DueAt      string    `json:"due_at"`
	RemindAt   string    `json:"remind_at"`
	RemindLead int       `json:"remind_lead"`
	Channels   []Channel `json:"channels"`
	RRule      *string   `json:"rrule"`
}

// TaskPatchInput dùng cho PATCH: mỗi trường là con trỏ, nil = giữ nguyên.
// Cần thiết vì PATCH chỉ gửi {status:"done"} không được báo "thiếu tiêu đề".
type TaskPatchInput struct {
	Title       *string    `json:"title"`
	Detail      *string    `json:"detail"`
	Category    *string    `json:"category"`
	Priority    *string    `json:"priority"`
	Status      *string    `json:"status"`
	DueAt       *string    `json:"due_at"`
	RemindAt    *string    `json:"remind_at"`
	RemindLead  *int       `json:"remind_lead"`
	Channels    *[]Channel `json:"channels"`
	ClearDue    *bool      `json:"clear_due"`
	ClearRemind *bool      `json:"clear_remind"`
	RRule       *string    `json:"rrule"`
}

// merge áp các trường được gửi lên bản hiện có (không có → giữ nguyên).
func (p *TaskPatchInput) merge(cur AdminTask) TaskInput {
	out := TaskInput{
		Title:      cur.Title,
		Detail:     cur.Detail,
		Category:   cur.Category,
		Priority:   cur.Priority,
		Status:     cur.Status,
		RemindLead: cur.RemindLead,
		Channels:   cur.Channels,
	}
	if cur.DueAt != nil {
		out.DueAt = s_toRFC(*cur.DueAt)
	}
	if cur.RemindAt != nil {
		out.RemindAt = s_toRFC(*cur.RemindAt)
	}
	if cur.RRule != "" {
		r := cur.RRule
		out.RRule = &r
	}

	if p.Title != nil {
		out.Title = *p.Title
	}
	if p.Detail != nil {
		out.Detail = *p.Detail
	}
	if p.Category != nil {
		out.Category = *p.Category
	}
	if p.Priority != nil {
		out.Priority = *p.Priority
	}
	if p.Status != nil {
		out.Status = *p.Status
	}
	if p.RemindLead != nil {
		out.RemindLead = *p.RemindLead
	}
	if p.Channels != nil {
		out.Channels = *p.Channels
	}
	if p.ClearDue != nil && *p.ClearDue {
		out.DueAt = ""
	} else if p.DueAt != nil {
		out.DueAt = *p.DueAt
	}
	if p.ClearRemind != nil && *p.ClearRemind {
		out.RemindAt = ""
		out.RemindLead = 0 // để validated() không tự suy lại từ due
	} else if p.RemindAt != nil {
		out.RemindAt = *p.RemindAt
	}
	if p.RRule != nil {
		out.RRule = p.RRule
	}
	return out
}

// validated chuẩn hoá + kiểm tra dữ liệu đầu vào.
func (in *TaskInput) validated(cfg *Config) error {
	in.Title = strings.TrimSpace(in.Title)
	if in.Title == "" {
		return fmt.Errorf("%w: thiếu tiêu đề", ErrTaskInvalid)
	}
	if len([]rune(in.Title)) > 300 {
		return fmt.Errorf("%w: tiêu đề quá 300 ký tự", ErrTaskInvalid)
	}
	if len([]rune(in.Detail)) > 4000 {
		return fmt.Errorf("%w: mô tả quá 4000 ký tự", ErrTaskInvalid)
	}
	if in.Category == "" {
		in.Category = "khac"
	}
	if in.Priority == "" {
		in.Priority = "normal"
	}
	if in.Status == "" {
		in.Status = "pending"
	}
	if in.Status != "pending" && in.Status != "done" {
		return fmt.Errorf("%w: status không hợp lệ", ErrTaskInvalid)
	}
	if in.RemindLead <= 0 {
		in.RemindLead = 30
	}
	in.Channels = normalizeChannels(in.Channels)
	if len(in.Channels) > 20 {
		return fmt.Errorf("%w: quá nhiều kênh", ErrTaskInvalid)
	}
	return nil
}

// Create tạo task origin=phone, sinh uid, ghi outbox.
func (r *ReminderAdmin) Create(in TaskInput, now time.Time) (*AdminTask, error) {
	if err := in.validated(r.cfg); err != nil {
		return nil, err
	}
	due, err := parseSyncTime(in.DueAt)
	if err != nil {
		return nil, fmt.Errorf("%w: due_at %v", ErrTaskInvalid, err)
	}
	remind, err := parseSyncTime(in.RemindAt)
	if err != nil {
		return nil, fmt.Errorf("%w: remind_at %v", ErrTaskInvalid, err)
	}
	// remind_at mặc định = due_at - remind_lead phút
	if remind == nil && due != nil {
		v := *due - int64(in.RemindLead)*60
		remind = &v
	}

	chJSON, _ := json.Marshal(in.Channels)
	uid := newUID()
	nowMs := now.UnixMilli()

	res, err := r.store.db.Exec(`
		INSERT INTO tasks(uid, hub_id, origin, title, detail, category, priority, status,
			due_at, remind_at, remind_lead, channels, deleted_at, rev, rrule, updated_at)
		VALUES(?, NULL, 'phone', ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, 1, ?, ?)`,
		uid, in.Title, in.Detail, in.Category, in.Priority, in.Status,
		due, remind, in.RemindLead, string(chJSON),
		nullableStr(in.RRule), nowMs)
	if err != nil {
		return nil, err
	}
	id, _ := res.LastInsertId()

	r.store.EnqueueOutbox("task_upsert", map[string]any{"uid": uid, "id": id}, now)
	return r.Get(uid)
}

// Update sửa task (tăng rev, ghi outbox).
func (r *ReminderAdmin) Update(uid string, in TaskInput, now time.Time) (*AdminTask, error) {
	cur, err := r.Get(uid)
	if err != nil {
		return nil, err
	}
	// Task đã xoá mềm không được sửa: sync đã gửi tombstone, sửa sẽ bị mất.
	if cur.DeletedAt != nil {
		return nil, ErrTaskNotFound
	}
	if err := in.validated(r.cfg); err != nil {
		return nil, err
	}
	due, err := parseSyncTime(in.DueAt)
	if err != nil {
		return nil, fmt.Errorf("%w: due_at %v", ErrTaskInvalid, err)
	}
	remind, err := parseSyncTime(in.RemindAt)
	if err != nil {
		return nil, fmt.Errorf("%w: remind_at %v", ErrTaskInvalid, err)
	}
	if remind == nil && due != nil {
		v := *due - int64(in.RemindLead)*60
		remind = &v
	}

	chJSON, _ := json.Marshal(in.Channels)
	nowMs := now.UnixMilli()

	_, err = r.store.db.Exec(`
		UPDATE tasks SET title=?, detail=?, category=?, priority=?, status=?,
			due_at=?, remind_at=?, remind_lead=?, channels=?, rev = rev + 1,
			rrule=?, updated_at = ?
		WHERE uid = ?`,
		in.Title, in.Detail, in.Category, in.Priority, in.Status,
		due, remind, in.RemindLead, string(chJSON),
		nullableStr(in.RRule), nowMs, cur.UID)
	if err != nil {
		return nil, err
	}

	r.store.EnqueueOutbox("task_upsert", map[string]any{"uid": uid}, now)
	return r.Get(uid)
}

// UpdatePatch áp PATCH từng phần lên task.
func (r *ReminderAdmin) UpdatePatch(uid string, p TaskPatchInput, now time.Time) (*AdminTask, error) {
	cur, err := r.Get(uid)
	if err != nil {
		return nil, err
	}
	if cur.DeletedAt != nil {
		return nil, ErrTaskNotFound
	}
	return r.Update(uid, p.merge(*cur), now)
}

// Delete xoá mềm (tombstone) — không hard-delete để sync không hồi sinh.
func (r *ReminderAdmin) Delete(uid string, now time.Time) error {
	res, err := r.store.db.Exec(`
		UPDATE tasks SET deleted_at = ?, updated_at = ?, rev = rev + 1
		WHERE uid = ? AND deleted_at IS NULL`, now.UnixMilli(), now.UnixMilli(), uid)
	if err != nil {
		return err
	}
	if n, _ := res.RowsAffected(); n == 0 {
		return ErrTaskNotFound
	}
	r.store.EnqueueOutbox("task_delete", map[string]any{"uid": uid}, now)
	return nil
}

// SetDone đánh dấu hoàn thành.
func (r *ReminderAdmin) SetDone(uid string, done bool, now time.Time) (*AdminTask, error) {
	status := "done"
	if !done {
		status = "pending"
	}
	res, err := r.store.db.Exec(`
		UPDATE tasks SET status = ?, updated_at = ?, rev = rev + 1
		WHERE uid = ? AND deleted_at IS NULL`, status, now.UnixMilli(), uid)
	if err != nil {
		return nil, err
	}
	if n, _ := res.RowsAffected(); n == 0 {
		return nil, ErrTaskNotFound
	}
	r.store.EnqueueOutbox("task_upsert", map[string]any{"uid": uid}, now)
	return r.Get(uid)
}

// Snooze dời nhắc đi N phút (tạo occurrence mới, không đổi task khác).
func (r *ReminderAdmin) Snooze(uid string, minutes int, now time.Time) (*AdminTask, error) {
	if minutes <= 0 || minutes > 7*24*60 {
		return nil, fmt.Errorf("%w: số phút không hợp lệ", ErrTaskInvalid)
	}
	newRemind := now.Add(time.Duration(minutes) * time.Minute).Unix()
	res, err := r.store.db.Exec(`
		UPDATE tasks SET remind_at = ?, snoozed_until = ?, status = 'pending',
			updated_at = ?, rev = rev + 1
		WHERE uid = ? AND deleted_at IS NULL`,
		newRemind, newRemind, now.UnixMilli(), uid)
	if err != nil {
		return nil, err
	}
	if n, _ := res.RowsAffected(); n == 0 {
		return nil, ErrTaskNotFound
	}
	r.store.EnqueueOutbox("task_upsert", map[string]any{"uid": uid}, now)
	return r.Get(uid)
}

func nullableStr(p *string) any {
	if p == nil || *p == "" {
		return nil
	}
	return *p
}

/* ============================================================
   HTTP handlers
   ============================================================ */

func (a *AdminServer) handleReminders(w http.ResponseWriter, r *http.Request) {
	switch r.Method {
	case http.MethodGet:
		q := r.URL.Query()
		f := ListTaskFilter{Status: q.Get("status"), Query: q.Get("q")}
		if v := q.Get("from"); v != "" {
			if ts, err := parseSyncTime(v); err == nil {
				f.From = ts
			}
		}
		if v := q.Get("to"); v != "" {
			if ts, err := parseSyncTime(v); err == nil {
				f.To = ts
			}
		}
		items, err := a.rem.List(f)
		if err != nil {
			adminErr(w, err)
			return
		}
		writeJSON(w, http.StatusOK, map[string]any{"ok": true, "items": items})
		return

	case http.MethodPost:
		var in TaskInput
		if !decodeJSONLimited(w, r, &in, 256<<10) {
			return
		}
		now := time.Now()
		t, err := a.rem.Create(in, now)
		if err != nil {
			adminErr(w, err)
			return
		}
		a.auth.Audit(now, a.cfg.AdminUser, a.clientIP(r), "task_create", t.UID, t.Title)
		writeJSON(w, http.StatusOK, map[string]any{"ok": true, "task": t})
		return

	default:
		writeJSON(w, http.StatusMethodNotAllowed, map[string]any{"ok": false, "error": "GET or POST"})
	}
}

// handleReminderByUID xử lý /api/admin/reminders/{uid}[/action].
func (a *AdminServer) handleReminderByUID(w http.ResponseWriter, r *http.Request) {
	rest := strings.TrimPrefix(r.URL.Path, "/api/admin/reminders/")
	if rest == "" {
		writeJSON(w, http.StatusBadRequest, map[string]any{"ok": false, "error": "thiếu uid"})
		return
	}
	uid, action, _ := strings.Cut(rest, "/")
	if !looksLikeUID(uid) {
		writeJSON(w, http.StatusBadRequest, map[string]any{"ok": false, "error": "uid không hợp lệ"})
		return
	}

	now := time.Now()

	switch {
	case action == "" && r.Method == http.MethodGet:
		t, err := a.rem.Get(uid)
		if err != nil {
			adminErr(w, err)
			return
		}
		writeJSON(w, http.StatusOK, map[string]any{"ok": true, "task": t})

	case action == "" && r.Method == http.MethodPatch:
		var in TaskPatchInput
		if !decodeJSONLimited(w, r, &in, 256<<10) {
			return
		}
		t, err := a.rem.UpdatePatch(uid, in, now)
		if err != nil {
			adminErr(w, err)
			return
		}
		a.auth.Audit(now, a.cfg.AdminUser, a.clientIP(r), "task_update", uid, t.Title)
		writeJSON(w, http.StatusOK, map[string]any{"ok": true, "task": t})

	case action == "" && r.Method == http.MethodDelete:
		if err := a.rem.Delete(uid, now); err != nil {
			adminErr(w, err)
			return
		}
		a.auth.Audit(now, a.cfg.AdminUser, a.clientIP(r), "task_delete", uid, "")
		writeJSON(w, http.StatusOK, map[string]any{"ok": true})

	case action == "done" && r.Method == http.MethodPost:
		t, err := a.rem.SetDone(uid, true, now)
		if err != nil {
			adminErr(w, err)
			return
		}
		a.auth.Audit(now, a.cfg.AdminUser, a.clientIP(r), "task_done", uid, "")
		writeJSON(w, http.StatusOK, map[string]any{"ok": true, "task": t})

	case action == "reopen" && r.Method == http.MethodPost:
		t, err := a.rem.SetDone(uid, false, now)
		if err != nil {
			adminErr(w, err)
			return
		}
		writeJSON(w, http.StatusOK, map[string]any{"ok": true, "task": t})

	case action == "snooze" && r.Method == http.MethodPost:
		var req struct {
			Minutes int `json:"minutes"`
		}
		if !decodeJSONLimited(w, r, &req, 4<<10) {
			return
		}
		t, err := a.rem.Snooze(uid, req.Minutes, now)
		if err != nil {
			adminErr(w, err)
			return
		}
		a.auth.Audit(now, a.cfg.AdminUser, a.clientIP(r), "task_snooze", uid, strconv.Itoa(req.Minutes))
		writeJSON(w, http.StatusOK, map[string]any{"ok": true, "task": t})

	case action == "test" && r.Method == http.MethodPost:
		t, err := a.rem.Get(uid)
		if err != nil {
			adminErr(w, err)
			return
		}
		_, detail := a.testSendTask(*t, now)
		a.auth.Audit(now, a.cfg.AdminUser, a.clientIP(r), "task_test", uid, detail)
		writeJSON(w, http.StatusOK, map[string]any{"ok": true, "detail": detail})

	default:
		writeJSON(w, http.StatusNotFound, map[string]any{"ok": false, "error": "route không tồn tại"})
	}
}

// looksLikeUID kiểm tra UUID v4; chấp nhận cả uid cũ dạng "hub:<số>".
func looksLikeUID(s string) bool {
	if rest, ok := strings.CutPrefix(s, "hub:"); ok {
		_, valid := parsePositiveInt(rest)
		return valid
	}
	return looksLikeSessionID(s)
}

func adminErr(w http.ResponseWriter, err error) {
	code := http.StatusBadRequest
	switch {
	case errors.Is(err, ErrTaskNotFound):
		code = http.StatusNotFound
	case errors.Is(err, ErrTaskInvalid):
		code = http.StatusUnprocessableEntity
	}
	writeJSON(w, code, map[string]any{"ok": false, "error": err.Error()})
}
