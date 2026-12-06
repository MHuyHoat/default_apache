package main

import (
	"database/sql"
	"encoding/json"
	"errors"
	"fmt"
	"path/filepath"
	"strings"
	"sync"
	"time"

	_ "modernc.org/sqlite"
)

// Kênh nhận nhắc của một công việc, khớp với bảng task_channels của app PHP.
type Channel struct {
	Kind    string `json:"kind"`
	Address string `json:"address"`
}

// Task là bản sao công việc từ PostgreSQL, lưu cục bộ để chạy 24/7.
type Task struct {
	ID         int64     `json:"id"`
	UID        string    `json:"uid"`
	UserID     int64     `json:"user_id"`
	Title      string    `json:"title"`
	Detail     string    `json:"detail"`
	Category   string    `json:"category"`
	Priority   string    `json:"priority"`
	Status     string    `json:"status"`
	DueAt      *int64    `json:"due_at"`
	RemindAt   *int64    `json:"remind_at"`
	RemindLead int       `json:"remind_lead"`
	Channels   []Channel `json:"channels"`
}

// Notification là một lần gửi, tương đương dòng task_notifications.
type Notification struct {
	ID        int64  `json:"id"`
	TaskID    int64  `json:"task_id"`
	Channel   string `json:"channel"`
	Target    string `json:"target"`
	Status    string `json:"status"`
	Detail    string `json:"detail"`
	CreatedAt int64  `json:"created_at"`
	SentAt    *int64 `json:"sent_at,omitempty"`
}

// ChatMessage là tin nhắn trong một phiên chat web.
type ChatMessage struct {
	ID        int64  `json:"id"`
	SessionID string `json:"session_id"`
	Role      string `json:"role"`
	Text      string `json:"text"`
	TS        int64  `json:"ts"`
}

// Session là phiên chat giữa khách và admin.
type Session struct {
	ID        string
	CreatedAt int64
	LastSeen  int64
	Status    string
	BusyUntil int64
	ClosedAt  int64
}

const schemaSQL = `
CREATE TABLE IF NOT EXISTS kv (
	key   TEXT PRIMARY KEY,
	value TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS sessions (
	id         TEXT PRIMARY KEY,
	created_at INTEGER NOT NULL,
	last_seen  INTEGER NOT NULL,
	status     TEXT NOT NULL DEFAULT 'waiting',
	busy_until INTEGER NOT NULL DEFAULT 0,
	closed_at  INTEGER NOT NULL DEFAULT 0
);
CREATE INDEX IF NOT EXISTS idx_sessions_seen ON sessions(last_seen);

CREATE TABLE IF NOT EXISTS messages (
	id         INTEGER PRIMARY KEY AUTOINCREMENT,
	session_id TEXT NOT NULL,
	role       TEXT NOT NULL,
	text       TEXT NOT NULL,
	ts         INTEGER NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_messages_session ON messages(session_id, id);

CREATE TABLE IF NOT EXISTS tg_links (
	telegram_message_id INTEGER PRIMARY KEY,
	session_id          TEXT NOT NULL,
	kind                TEXT NOT NULL DEFAULT 'user'
);
CREATE INDEX IF NOT EXISTS idx_tg_links_session ON tg_links(session_id);

CREATE TABLE IF NOT EXISTS tasks (
	id          INTEGER PRIMARY KEY,
	user_id     INTEGER NOT NULL DEFAULT 0,
	title       TEXT NOT NULL,
	detail      TEXT NOT NULL DEFAULT '',
	category    TEXT NOT NULL DEFAULT 'khac',
	priority    TEXT NOT NULL DEFAULT 'normal',
	status      TEXT NOT NULL DEFAULT 'pending',
	due_at      INTEGER,
	remind_at   INTEGER,
	remind_lead INTEGER NOT NULL DEFAULT 30,
	channels    TEXT NOT NULL DEFAULT '[]',
	updated_at  INTEGER NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_tasks_remind ON tasks(status, remind_at);
CREATE INDEX IF NOT EXISTS idx_tasks_due ON tasks(status, due_at);

CREATE TABLE IF NOT EXISTS notifications (
	id         INTEGER PRIMARY KEY AUTOINCREMENT,
	task_id    INTEGER NOT NULL,
	channel    TEXT NOT NULL,
	target     TEXT NOT NULL DEFAULT '',
	status     TEXT NOT NULL DEFAULT 'failed',
	detail     TEXT NOT NULL DEFAULT '',
	created_at INTEGER NOT NULL,
	sent_at    INTEGER
);
CREATE INDEX IF NOT EXISTS idx_notifications_task ON notifications(task_id, channel, status);
CREATE INDEX IF NOT EXISTS idx_notifications_created ON notifications(created_at);
`

// StoreOption tuỳ chỉnh hành vi khi mở DB (chủ yếu để test/seed).
type StoreOption func(*storeOptions)

type storeOptions struct {
	camCmdFile string
	camBaseURL string
}

// WithCameraSeed đặt đường dẫn cmd file cho camera seed mặc định.
func WithCameraSeed(cmdFile, baseURL string) StoreOption {
	return func(o *storeOptions) {
		o.camCmdFile = cmdFile
		o.camBaseURL = baseURL
	}
}

// Store bọc SQLite. Một kết nối ghi duy nhất + WAL để tránh "database is locked".
type Store struct {
	db *sql.DB
	mu sync.Mutex
}

func OpenStore(dataDir string, opts ...StoreOption) (*Store, error) {
	path := filepath.Join(dataDir, "phone-site.db")
	dsn := "file:" + path + "?_pragma=busy_timeout(5000)&_pragma=journal_mode(WAL)&_pragma=foreign_keys(1)&_pragma=synchronous(NORMAL)"
	db, err := sql.Open("sqlite", dsn)
	if err != nil {
		return nil, err
	}
	// modernc/sqlite: 1 writer an toàn nhất là giới hạn pool.
	db.SetMaxOpenConns(1)
	if _, err := db.Exec(schemaSQL); err != nil {
		db.Close()
		return nil, fmt.Errorf("khởi tạo schema: %w", err)
	}

	st := &Store{db: db}
	if err := st.migrate(path); err != nil {
		db.Close()
		return nil, err
	}
	o := storeOptions{}
	for _, fn := range opts {
		fn(&o)
	}
	if err := st.seedCamera(o.camCmdFile, o.camBaseURL); err != nil {
		db.Close()
		return nil, fmt.Errorf("seed camera: %w", err)
	}
	return st, nil
}

func (s *Store) Close() error { return s.db.Close() }

/* ---------------- KV ---------------- */

func (s *Store) GetKV(key string) (string, error) {
	var v string
	err := s.db.QueryRow(`SELECT value FROM kv WHERE key = ?`, key).Scan(&v)
	if errors.Is(err, sql.ErrNoRows) {
		return "", nil
	}
	return v, err
}

func (s *Store) SetKV(key, value string) error {
	_, err := s.db.Exec(`INSERT INTO kv(key, value) VALUES(?, ?)
		ON CONFLICT(key) DO UPDATE SET value = excluded.value`, key, value)
	return err
}

/* ---------------- Chat ---------------- */

func (s *Store) CreateSession(id string, now time.Time) error {
	ts := now.Unix()
	_, err := s.db.Exec(
		`INSERT INTO sessions(id, created_at, last_seen, status, busy_until) VALUES(?, ?, ?, 'waiting', 0)`,
		id, ts, ts)
	return err
}

func (s *Store) GetSession(id string) (*Session, error) {
	var x Session
	err := s.db.QueryRow(
		`SELECT id, created_at, last_seen, status, busy_until, closed_at FROM sessions WHERE id = ?`, id).
		Scan(&x.ID, &x.CreatedAt, &x.LastSeen, &x.Status, &x.BusyUntil, &x.ClosedAt)
	if errors.Is(err, sql.ErrNoRows) {
		return nil, nil
	}
	if err != nil {
		return nil, err
	}
	return &x, nil
}

func (s *Store) TouchSession(id string, now time.Time) error {
	_, err := s.db.Exec(`UPDATE sessions SET last_seen = ? WHERE id = ?`, now.Unix(), id)
	return err
}

func (s *Store) SetSessionWaiting(id string, now time.Time, busyUntil time.Time) error {
	_, err := s.db.Exec(
		`UPDATE sessions SET status = 'waiting', busy_until = ?, last_seen = ?, closed_at = 0 WHERE id = ?`,
		busyUntil.Unix(), now.Unix(), id)
	return err
}

func (s *Store) SetSessionStatus(id, status string, busyUntil time.Time) error {
	_, err := s.db.Exec(`UPDATE sessions SET status = ?, busy_until = ? WHERE id = ?`,
		status, busyUntil.Unix(), id)
	return err
}

func (s *Store) AddMessage(sessionID, role, text string, ts time.Time) (int64, error) {
	res, err := s.db.Exec(
		`INSERT INTO messages(session_id, role, text, ts) VALUES(?, ?, ?, ?)`,
		sessionID, role, text, ts.UnixMilli())
	if err != nil {
		return 0, err
	}
	return res.LastInsertId()
}

func (s *Store) MessagesSince(sessionID string, sinceID int64, limit int) ([]ChatMessage, error) {
	rows, err := s.db.Query(
		`SELECT id, session_id, role, text, ts FROM messages
		 WHERE session_id = ? AND id > ? ORDER BY id ASC LIMIT ?`,
		sessionID, sinceID, limit)
	if err != nil {
		return nil, err
	}
	defer rows.Close()

	out := []ChatMessage{}
	for rows.Next() {
		var m ChatMessage
		if err := rows.Scan(&m.ID, &m.SessionID, &m.Role, &m.Text, &m.TS); err != nil {
			return nil, err
		}
		out = append(out, m)
	}
	return out, rows.Err()
}

func (s *Store) LastUserMessageAt(sessionID string) (time.Time, bool, error) {
	var ts int64
	err := s.db.QueryRow(
		`SELECT ts FROM messages WHERE session_id = ? AND role = 'user' ORDER BY id DESC LIMIT 1`,
		sessionID).Scan(&ts)
	if errors.Is(err, sql.ErrNoRows) {
		return time.Time{}, false, nil
	}
	if err != nil {
		return time.Time{}, false, err
	}
	return time.UnixMilli(ts), true, nil
}

// LinkTelegram maps một message_id của bot tới session để định tuyến reply.
func (s *Store) LinkTelegram(tgMessageID int64, sessionID, kind string) error {
	_, err := s.db.Exec(
		`INSERT INTO tg_links(telegram_message_id, session_id, kind) VALUES(?, ?, ?)
		 ON CONFLICT(telegram_message_id) DO UPDATE SET session_id = excluded.session_id, kind = excluded.kind`,
		tgMessageID, sessionID, kind)
	return err
}

func (s *Store) SessionByTelegram(tgMessageID int64) (string, error) {
	var sid string
	err := s.db.QueryRow(`SELECT session_id FROM tg_links WHERE telegram_message_id = ?`, tgMessageID).Scan(&sid)
	if errors.Is(err, sql.ErrNoRows) {
		return "", nil
	}
	return sid, err
}

// PruneSessions xoá phiên cũ để DB không phình trên điện thoại.
func (s *Store) PruneSessions(before time.Time) (int64, error) {
	res, err := s.db.Exec(`DELETE FROM sessions WHERE last_seen < ?`, before.Unix())
	if err != nil {
		return 0, err
	}
	n, _ := res.RowsAffected()
	_, _ = s.db.Exec(`DELETE FROM messages WHERE session_id NOT IN (SELECT id FROM sessions)`)
	_, _ = s.db.Exec(`DELETE FROM tg_links WHERE session_id NOT IN (SELECT id FROM sessions)`)
	return n, nil
}

/* ---------------- Tasks ---------------- */

func (s *Store) UpsertTasks(tasks []Task, deleted []int64, snapshot bool) (upserted, removed int, err error) {
	s.mu.Lock()
	defer s.mu.Unlock()

	tx, err := s.db.Begin()
	if err != nil {
		return 0, 0, err
	}
	defer func() { _ = tx.Rollback() }()

	now := time.Now().Unix()

	if snapshot {
		// Snapshot từ hub chỉ được xoá task gốc hub; task tạo trên điện thoại
		// (origin='phone') phải được giữ lại để không mất dữ liệu chưa sync.
		if _, err = tx.Exec(`DELETE FROM tasks WHERE origin <> 'phone'`); err != nil {
			return 0, 0, err
		}
	}

	for _, t := range tasks {
		if t.ID <= 0 {
			continue
		}
		chJSON, err := json.Marshal(t.Channels)
		if err != nil {
			return 0, 0, err
		}
		if t.RemindLead <= 0 {
			t.RemindLead = 30
		}
		if t.UID == "" {
			// Task cũ từ hub chưa có uid: dùng khoá ổn định theo id PostgreSQL.
			t.UID = fmt.Sprintf("hub:%d", t.ID)
		}
		_, err = tx.Exec(`
			INSERT INTO tasks(id, uid, user_id, title, detail, category, priority, status,
				due_at, remind_at, remind_lead, channels, updated_at)
			VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)
			ON CONFLICT(id) DO UPDATE SET
				uid = excluded.uid,
				user_id = excluded.user_id, title = excluded.title, detail = excluded.detail,
				category = excluded.category, priority = excluded.priority, status = excluded.status,
				due_at = excluded.due_at, remind_at = excluded.remind_at,
				remind_lead = excluded.remind_lead, channels = excluded.channels,
				updated_at = excluded.updated_at`,
			t.ID, t.UID, t.UserID, t.Title, t.Detail, t.Category, t.Priority, t.Status,
			t.DueAt, t.RemindAt, t.RemindLead, string(chJSON), now)
		if err != nil {
			return 0, 0, fmt.Errorf("upsert task %d: %w", t.ID, err)
		}
		upserted++
	}

	for _, id := range deleted {
		res, err := tx.Exec(`DELETE FROM tasks WHERE id = ?`, id)
		if err != nil {
			return 0, 0, err
		}
		n, _ := res.RowsAffected()
		removed += int(n)
	}

	// Notification của task đã xoá cũng dọn theo để không phình DB.
	if _, err = tx.Exec(`DELETE FROM notifications WHERE task_id NOT IN (SELECT id FROM tasks)`); err != nil {
		return 0, 0, err
	}

	return upserted, removed, tx.Commit()
}

func scanTasks(rows *sql.Rows) ([]Task, error) {
	defer rows.Close()
	out := []Task{}
	for rows.Next() {
		var t Task
		var uid, chJSON sql.NullString
		if err := rows.Scan(&t.ID, &uid, &t.UserID, &t.Title, &t.Detail, &t.Category, &t.Priority,
			&t.Status, &t.DueAt, &t.RemindAt, &t.RemindLead, &chJSON); err != nil {
			return nil, err
		}
		t.UID = uid.String
		if chJSON.Valid && chJSON.String != "" {
			_ = json.Unmarshal([]byte(chJSON.String), &t.Channels)
		}
		if t.Channels == nil {
			t.Channels = []Channel{}
		}
		out = append(out, t)
	}
	return out, rows.Err()
}

// DueReminders port đúng logic TaskRepository::dueReminders của app PHP.
func (s *Store) DueReminders(now time.Time, limit int) ([]Task, error) {
	rows, err := s.db.Query(`
		SELECT id, COALESCE(uid,''), user_id, title, detail, category, priority, status,
		       due_at, remind_at, remind_lead, channels
		FROM tasks t
		WHERE status = 'pending'
		  AND deleted_at IS NULL
		  AND remind_at IS NOT NULL
		  AND remind_at <= ?
		  AND NOT EXISTS (
		      SELECT 1 FROM notifications n
		      WHERE n.task_id = t.id AND n.status = 'sent'
		        AND n.channel NOT LIKE 'overdue%'
		        AND n.created_at > t.remind_at - 60
		  )
		  AND (SELECT COUNT(*) FROM notifications n2
		       WHERE n2.task_id = t.id AND n2.status = 'failed'
		         AND n2.channel NOT LIKE 'overdue%') < 5
		ORDER BY remind_at ASC LIMIT ?`, now.Unix(), limit)
	if err != nil {
		return nil, err
	}
	return scanTasks(rows)
}

// OverdueTasks port đúng logic TaskRepository::overdueTasks.
func (s *Store) OverdueTasks(now time.Time, limit int) ([]Task, error) {
	rows, err := s.db.Query(`
		SELECT id, COALESCE(uid,''), user_id, title, detail, category, priority, status,
		       due_at, remind_at, remind_lead, channels
		FROM tasks t
		WHERE status = 'pending' AND deleted_at IS NULL
		  AND due_at IS NOT NULL AND due_at < ?
		  AND NOT EXISTS (
		      SELECT 1 FROM notifications n
		      WHERE n.task_id = t.id AND n.channel LIKE 'overdue%' AND n.status = 'sent'
		  )
		  AND (SELECT COUNT(*) FROM notifications n2
		       WHERE n2.task_id = t.id AND n2.channel LIKE 'overdue%'
		         AND n2.status = 'failed') < 5
		ORDER BY due_at ASC LIMIT ?`, now.Unix(), limit)
	if err != nil {
		return nil, err
	}
	return scanTasks(rows)
}

func (s *Store) LogNotification(taskID int64, channel, target string, ok bool, detail string) error {
	var sentAt *int64
	now := time.Now().Unix()
	if ok {
		sentAt = &now
	}
	_, err := s.db.Exec(
		`INSERT INTO notifications(task_id, channel, target, status, detail, created_at, sent_at)
		 VALUES(?,?,?,?,?,?,?)`,
		taskID, truncate(channel, 40), truncate(target, 200), map[bool]string{true: "sent", false: "failed"}[ok],
		truncate(detail, 1000), now, sentAt)
	return err
}

/* ---------------- Claim theo occurrence (chống gửi trùng) ---------------- */

// staleSendingSeconds: claim "sending" quá thời gian này coi như treo (process
// chết giữa chừng) và được nhả về "failed" để lần sau gửi lại.
const staleSendingSeconds = 15 * 60

// ClaimNotification giành quyền gửi cho (task_uid, occurrence_at, kind, channel).
//
// Dùng INSERT ... status='sending' dựa trên unique partial index
// ux_notif_once. Trả (id, true) nếu giành được; (0,false) nếu người khác đã
// claim hoặc đã gửi xong. Nhờ vậy 2 tick/2 process không gửi trùng.
func (s *Store) ClaimNotification(taskUID string, taskID, occurrenceAt int64, kind, channel, target string, now time.Time) (int64, bool, error) {
	if taskUID == "" || occurrenceAt <= 0 {
		return 0, false, fmt.Errorf("claim: thiếu uid/occurrence")
	}

	// Nhả các claim treo (process chết giữa chừng) để không chặn vĩnh viễn.
	_, _ = s.db.Exec(
		`UPDATE notifications SET status = 'failed', detail = COALESCE(detail,'') || ' [stale claim]'
		 WHERE status = 'sending' AND created_at < ?`, now.Unix()-staleSendingSeconds)

	res, err := s.db.Exec(`
		INSERT INTO notifications(task_id, task_uid, occurrence_at, kind, channel, target,
			status, detail, created_at)
		VALUES(?,?,?,?,?,?, 'sending', '', ?)`,
		taskID, truncate(taskUID, 64), occurrenceAt, truncate(kind, 20),
		truncate(channel, 40), truncate(target, 200), now.Unix())
	if err != nil {
		// Unique index chặn = đã có người claim/gửi → không gửi trùng.
		if isUniqueViolation(err) {
			return 0, false, nil
		}
		return 0, false, err
	}
	id, _ := res.LastInsertId()
	return id, true, nil
}

// FinishNotification đóng claim: sent hoặc failed.
func (s *Store) FinishNotification(id int64, ok bool, detail string, now time.Time) error {
	if id <= 0 {
		return nil
	}
	status := "failed"
	var sentAt *int64
	if ok {
		status = "sent"
		v := now.Unix()
		sentAt = &v
	}
	_, err := s.db.Exec(
		`UPDATE notifications SET status = ?, detail = ?, sent_at = ? WHERE id = ?`,
		status, truncate(detail, 1000), sentAt, id)
	return err
}

// isUniqueViolation nhận diện lỗi trùng unique của SQLite (modernc).
func isUniqueViolation(err error) bool {
	if err == nil {
		return false
	}
	msg := strings.ToLower(err.Error())
	return strings.Contains(msg, "unique constraint") || strings.Contains(msg, "constraint failed")
}

// MarkNotificationsSynced ghi nhận các lần gửi đã phát sinh từ PC trước khi
// chuyển sang điện thoại, để không gửi lại.
// MarkNotificationSent ghi 1 lần cho mỗi (task, channel). Trả về true nếu vừa
// ghi mới (sync lặp lại không được phình DB, và không báo "imported" sai).
func (s *Store) MarkNotificationSent(taskID int64, channel string, at time.Time) (bool, error) {
	res, err := s.db.Exec(`
		INSERT INTO notifications(task_id, channel, target, status, detail, created_at, sent_at)
		SELECT ?, ?, '', 'sent', 'imported from hub', ?, ?
		WHERE NOT EXISTS (
			SELECT 1 FROM notifications
			WHERE task_id = ? AND channel = ? AND status = 'sent' AND detail = 'imported from hub'
		)`,
		taskID, truncate(channel, 40), at.Unix(), at.Unix(), taskID, truncate(channel, 40))
	if err != nil {
		return false, err
	}
	n, err := res.RowsAffected()
	return n > 0, err
}

func (s *Store) NotificationsSince(since time.Time, limit int) ([]Notification, error) {
	rows, err := s.db.Query(
		`SELECT id, task_id, channel, target, status, detail, created_at, sent_at
		 FROM notifications WHERE created_at > ? ORDER BY id ASC LIMIT ?`, since.Unix(), limit)
	if err != nil {
		return nil, err
	}
	defer rows.Close()

	out := []Notification{}
	for rows.Next() {
		var n Notification
		if err := rows.Scan(&n.ID, &n.TaskID, &n.Channel, &n.Target, &n.Status,
			&n.Detail, &n.CreatedAt, &n.SentAt); err != nil {
			return nil, err
		}
		out = append(out, n)
	}
	return out, rows.Err()
}

func (s *Store) TaskCount() (int, error) {
	var n int
	err := s.db.QueryRow(`SELECT COUNT(*) FROM tasks`).Scan(&n)
	return n, err
}

// channelLabel theo đúng quy ước cột channel của app PHP:
// nhắc thường -> "email"/"telegram"; quá hạn -> "overdue-email"/"overdue-telegram".
func channelLabel(kind, ch string) string {
	if kind == "overdue" {
		return "overdue-" + ch
	}
	return ch
}
