package main

import (
	"crypto/rand"
	"database/sql"
	"encoding/hex"
	"fmt"
	"os"
	"path/filepath"
	"time"
)

// currentUserVersion là phiên bản schema mới nhất. Mỗi lần thêm migration,
// tăng số này và thêm hàm tương ứng vào migrateSteps.
//
//	0 → 1: thêm uid/hub_id/origin/deleted_at/rev/rrule/snoozed_until cho tasks,
//	       occurrence cho notifications, các bảng admin/cameras/sync.
const currentUserVersion = 1

// migrationStep là một bước nâng cấp, chạy đúng một lần.
type migrationStep struct {
	to  int
	sql []string
}

// migrateSteps phải sắp xếp tăng dần theo `to` và bắt đầu từ 1 liên tục.
var migrateSteps = []migrationStep{
	{
		to: 1,
		sql: []string{
			// ---- tasks: định danh xuyên hệ thống + tombstone ----
			`ALTER TABLE tasks ADD COLUMN uid TEXT`,
			`ALTER TABLE tasks ADD COLUMN hub_id INTEGER`,
			`ALTER TABLE tasks ADD COLUMN origin TEXT NOT NULL DEFAULT 'hub'`,
			`ALTER TABLE tasks ADD COLUMN deleted_at INTEGER`,
			`ALTER TABLE tasks ADD COLUMN rev INTEGER NOT NULL DEFAULT 1`,
			`ALTER TABLE tasks ADD COLUMN rrule TEXT`,
			`ALTER TABLE tasks ADD COLUMN snoozed_until INTEGER`,
			`CREATE UNIQUE INDEX IF NOT EXISTS ux_tasks_uid ON tasks(uid)`,
			`CREATE UNIQUE INDEX IF NOT EXISTS ux_tasks_hub_id ON tasks(hub_id) WHERE hub_id IS NOT NULL`,
			`CREATE INDEX IF NOT EXISTS idx_tasks_updated ON tasks(updated_at)`,

			// ---- notifications: chống trùng theo occurrence ----
			`ALTER TABLE notifications ADD COLUMN task_uid TEXT`,
			`ALTER TABLE notifications ADD COLUMN occurrence_at INTEGER`,
			`ALTER TABLE notifications ADD COLUMN kind TEXT DEFAULT 'reminder'`,
			`ALTER TABLE notifications ADD COLUMN synced_to_hub INTEGER NOT NULL DEFAULT 0`,
			`CREATE UNIQUE INDEX IF NOT EXISTS ux_notif_once
			   ON notifications(task_uid, occurrence_at, kind, channel)
			   WHERE status IN ('sending','sent')`,

			// ---- admin ----
			`CREATE TABLE IF NOT EXISTS admin_users (
				id INTEGER PRIMARY KEY,
				username TEXT UNIQUE NOT NULL,
				password_hash TEXT NOT NULL,
				totp_secret TEXT,
				created_at INTEGER NOT NULL,
				disabled INTEGER NOT NULL DEFAULT 0
			)`,
			`CREATE TABLE IF NOT EXISTS admin_sessions (
				token_hash TEXT PRIMARY KEY,
				user_id INTEGER NOT NULL,
				csrf_token TEXT NOT NULL,
				created_at INTEGER NOT NULL,
				last_seen INTEGER NOT NULL,
				expires_at INTEGER NOT NULL,
				ip TEXT,
				user_agent TEXT,
				revoked INTEGER NOT NULL DEFAULT 0
			)`,
			`CREATE INDEX IF NOT EXISTS idx_admin_sessions_user ON admin_sessions(user_id, revoked)`,
			`CREATE TABLE IF NOT EXISTS admin_audit (
				id INTEGER PRIMARY KEY AUTOINCREMENT,
				at INTEGER NOT NULL,
				user TEXT,
				ip TEXT,
				action TEXT NOT NULL,
				target TEXT,
				detail TEXT
			)`,
			`CREATE INDEX IF NOT EXISTS idx_admin_audit_at ON admin_audit(at DESC)`,

			// ---- camera ----
			`CREATE TABLE IF NOT EXISTS cameras (
				id INTEGER PRIMARY KEY AUTOINCREMENT,
				uid TEXT UNIQUE NOT NULL,
				name TEXT NOT NULL,
				kind TEXT NOT NULL DEFAULT 'ipwebcam',
				base_url TEXT NOT NULL,
				control TEXT NOT NULL DEFAULT 'cmd_file',
				control_target TEXT,
				enabled INTEGER NOT NULL DEFAULT 1,
				last_status TEXT,
				last_error TEXT,
				last_checked_at INTEGER,
				created_at INTEGER NOT NULL,
				updated_at INTEGER NOT NULL
			)`,

			// ---- sync ----
			`CREATE TABLE IF NOT EXISTS sync_outbox (
				id INTEGER PRIMARY KEY AUTOINCREMENT,
				created_at INTEGER NOT NULL,
				kind TEXT NOT NULL,
				payload TEXT NOT NULL,
				attempts INTEGER NOT NULL DEFAULT 0,
				next_attempt_at INTEGER NOT NULL,
				last_error TEXT
			)`,
			`CREATE INDEX IF NOT EXISTS idx_outbox_pending ON sync_outbox(next_attempt_at, id)`,
			`CREATE TABLE IF NOT EXISTS sync_state (
				key TEXT PRIMARY KEY,
				value TEXT NOT NULL
			)`,
		},
	},
}

// migrate nâng schema lên currentUserVersion. Idempotent: chạy lại không đổi gì.
// Tự sao lưu DB trước khi nâng cấp lần đầu của mỗi version.
func (s *Store) migrate(dbPath string) error {
	ver, err := s.userVersion()
	if err != nil {
		return err
	}
	if ver >= currentUserVersion {
		return nil
	}

	// Sao lưu trước khi đổi cấu trúc — chỉ khi DB đã có dữ liệu.
	if ver > 0 || s.hasUserTables() {
		if err := backupDB(s.db, dbPath, fmt.Sprintf("pre-migrate-v%d", currentUserVersion)); err != nil {
			return fmt.Errorf("sao lưu DB trước migration: %w", err)
		}
	}

	for _, step := range migrateSteps {
		if step.to <= ver {
			continue
		}
		if err := s.applyStep(step); err != nil {
			return fmt.Errorf("migration v%d: %w", step.to, err)
		}
	}
	return nil
}

func (s *Store) applyStep(step migrationStep) error {
	tx, err := s.db.Begin()
	if err != nil {
		return err
	}
	defer func() { _ = tx.Rollback() }()

	for _, q := range step.sql {
		if _, err := tx.Exec(q); err != nil {
			// ADD COLUMN đã tồn tại (DB được tạo bởi bản schema cũ chạy lại):
			// bỏ qua lỗi "duplicate column name" để migration vẫn idempotent.
			if isDuplicateColumn(err) {
				continue
			}
			return fmt.Errorf("%s: %w", firstLine(q), err)
		}
	}

	// Backfill dữ liệu cũ sau khi thêm cột.
	if step.to == 1 {
		if _, err := tx.Exec(`UPDATE tasks SET uid = 'hub:' || id WHERE uid IS NULL`); err != nil {
			return fmt.Errorf("backfill uid: %w", err)
		}
		if _, err := tx.Exec(`UPDATE tasks SET hub_id = id WHERE hub_id IS NULL AND origin = 'hub'`); err != nil {
			return fmt.Errorf("backfill hub_id: %w", err)
		}
		// notifications cũ: gắn task_uid theo task_id
		if _, err := tx.Exec(`UPDATE notifications SET task_uid = (
			SELECT t.uid FROM tasks t WHERE t.id = notifications.task_id
		) WHERE task_uid IS NULL`); err != nil {
			return fmt.Errorf("backfill task_uid: %w", err)
		}
		// occurrence_at phải khớp occurrence mới: reminder dùng remind_at,
		// overdue dùng due_at; chỉ fallback created_at khi task đã mất.
		if _, err := tx.Exec(`UPDATE notifications SET occurrence_at = COALESCE(
			(SELECT CASE WHEN notifications.channel LIKE 'overdue%' THEN t.due_at ELSE t.remind_at END
			   FROM tasks t WHERE t.id = notifications.task_id),
			created_at) WHERE occurrence_at IS NULL`); err != nil {
			return fmt.Errorf("backfill occurrence_at: %w", err)
		}
		if _, err := tx.Exec(`UPDATE notifications
			SET kind = CASE WHEN channel LIKE 'overdue%' THEN 'overdue'
			                ELSE COALESCE(kind, 'reminder') END
			WHERE kind IS NULL OR (channel LIKE 'overdue%' AND kind = 'reminder')`); err != nil {
			return fmt.Errorf("backfill kind: %w", err)
		}
	}

	if _, err := tx.Exec(fmt.Sprintf(`PRAGMA user_version = %d`, step.to)); err != nil {
		return err
	}
	return tx.Commit()
}

func (s *Store) userVersion() (int, error) {
	var v int
	err := s.db.QueryRow(`PRAGMA user_version`).Scan(&v)
	return v, err
}

// hasUserTables kiểm tra DB đã có dữ liệu (dùng để quyết định sao lưu).
func (s *Store) hasUserTables() bool {
	var n int
	err := s.db.QueryRow(
		`SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name IN ('tasks','sessions','messages')`).Scan(&n)
	return err == nil && n > 0
}

// backupDB dùng VACUUM INTO để tạo bản sao nhất quán mà không cần dừng ghi.
func backupDB(db *sql.DB, dbPath, tag string) error {
	if dbPath == "" {
		return nil
	}
	dir := filepath.Dir(dbPath)
	name := fmt.Sprintf("%s.%s.%s.bak",
		filepath.Base(dbPath), time.Now().Format("20060102-150405"), tag)
	dst := filepath.Join(dir, name)

	// Giữ tối đa 3 bản sao gần nhất.
	defer pruneBackups(dir, filepath.Base(dbPath))

	// VACUUM INTO tạo bản sao NHẤT QUÁN (đã gộp WAL) mà không cần dừng ghi.
	// Đây là cách ưu tiên; chỉ fallback khi SQLite không hỗ trợ.
	if _, err := db.Exec(`VACUUM INTO '` + dst + `'`); err == nil {
		return nil
	} else {
		logf("VACUUM INTO lỗi (%v) → fallback copy tệp + WAL", err)
	}

	// Fallback: copy DB + -wal + -shm để bản sao không mất giao dịch chưa
	// checkpoint (nếu bỏ WAL, backup có thể thiếu dữ liệu mới nhất).
	if err := copyFile(dbPath, dst); err != nil {
		return err
	}
	for _, suffix := range []string{"-wal", "-shm"} {
		src := dbPath + suffix
		if _, statErr := os.Stat(src); statErr == nil {
			if err := copyFile(src, dst+suffix); err != nil {
				logf("copy %s lỗi: %v", suffix, err)
			}
		}
	}
	return nil
}

func pruneBackups(dir, base string) {
	entries, err := os.ReadDir(dir)
	if err != nil {
		return
	}
	var backups []string
	for _, e := range entries {
		if !e.IsDir() && len(e.Name()) > len(base) && e.Name()[:len(base)] == base &&
			filepath.Ext(e.Name()) == ".bak" {
			backups = append(backups, filepath.Join(dir, e.Name()))
		}
	}
	const keep = 3
	if len(backups) <= keep {
		return
	}
	// Tên có timestamp → sắp xếp từ cũ đến mới.
	for i := 0; i < len(backups)-keep; i++ {
		_ = os.Remove(backups[i])
	}
}

func copyFile(src, dst string) error {
	in, err := os.Open(src)
	if err != nil {
		return err
	}
	defer in.Close()

	out, err := os.OpenFile(dst, os.O_CREATE|os.O_WRONLY|os.O_TRUNC, 0o600)
	if err != nil {
		return err
	}
	defer out.Close()

	buf := make([]byte, 256*1024)
	for {
		n, err := in.Read(buf)
		if n > 0 {
			if _, werr := out.Write(buf[:n]); werr != nil {
				return werr
			}
		}
		if err != nil {
			break
		}
	}
	return out.Sync()
}

func isDuplicateColumn(err error) bool {
	return err != nil && containsFold(err.Error(), "duplicate column name")
}

func containsFold(s, sub string) bool {
	return len(s) >= len(sub) && indexFold(s, sub) >= 0
}

func indexFold(s, sub string) int {
	for i := 0; i+len(sub) <= len(s); i++ {
		match := true
		for j := 0; j < len(sub); j++ {
			a, b := s[i+j], sub[j]
			if a >= 'A' && a <= 'Z' {
				a += 'a' - 'A'
			}
			if b >= 'A' && b <= 'Z' {
				b += 'a' - 'A'
			}
			if a != b {
				match = false
				break
			}
		}
		if match {
			return i
		}
	}
	return -1
}

func firstLine(s string) string {
	for i := 0; i < len(s); i++ {
		if s[i] == '\n' {
			return s[:i]
		}
	}
	return s
}

// newUID sinh UUID v4 (dùng chung cho task, camera, outbox).
func newUID() string {
	var b [16]byte
	if _, err := rand.Read(b[:]); err != nil {
		return fmt.Sprintf("x-%d", time.Now().UnixNano())
	}
	b[6] = (b[6] & 0x0f) | 0x40
	b[8] = (b[8] & 0x3f) | 0x80
	h := hex.EncodeToString(b[:])
	return h[0:8] + "-" + h[8:12] + "-" + h[12:16] + "-" + h[16:20] + "-" + h[20:32]
}

// seedCamera tạo bản ghi camera mặc định nếu bảng cameras còn trống.
// Dùng CAM_CMD_FILE thật để helper và Go cùng trỏ một đường dẫn.
func (s *Store) seedCamera(cmdFile, baseURL string) error {
	var n int
	if err := s.db.QueryRow(`SELECT COUNT(*) FROM cameras`).Scan(&n); err != nil {
		return err
	}
	if n > 0 {
		return nil
	}
	if cmdFile == "" {
		cmdFile = "/tmp/cam.cmd"
	}
	if baseURL == "" {
		baseURL = "http://127.0.0.1:8082"
	}
	now := time.Now().Unix()
	_, err := s.db.Exec(`
		INSERT INTO cameras(uid, name, kind, base_url, control, control_target,
			enabled, created_at, updated_at)
		VALUES(?, 'Camera điện thoại', 'ipwebcam', ?, 'cmd_file', ?, 1, ?, ?)`,
		newUID(), baseURL, cmdFile, now, now)
	return err
}
