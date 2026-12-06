package main

import (
	"database/sql"
	"os"
	"path/filepath"
	"strconv"
	"testing"

	_ "modernc.org/sqlite"
)

// legacyDB dựng DB theo schema v0 (trước migration) có dữ liệu, để kiểm chứng
// migration thật sự chạy trên dữ liệu cũ chứ không phải DB mới tinh.
func legacyDB(t *testing.T, dir string) string {
	t.Helper()
	path := filepath.Join(dir, "phone-site.db")
	db, err := sql.Open("sqlite", "file:"+path)
	if err != nil {
		t.Fatal(err)
	}
	defer db.Close()

	stmts := []string{
		`CREATE TABLE tasks (
			id INTEGER PRIMARY KEY, user_id INTEGER NOT NULL DEFAULT 0, title TEXT NOT NULL,
			detail TEXT NOT NULL DEFAULT '', category TEXT NOT NULL DEFAULT 'khac',
			priority TEXT NOT NULL DEFAULT 'normal', status TEXT NOT NULL DEFAULT 'pending',
			due_at INTEGER, remind_at INTEGER, remind_lead INTEGER NOT NULL DEFAULT 30,
			channels TEXT NOT NULL DEFAULT '[]', updated_at INTEGER NOT NULL)`,
		`CREATE TABLE notifications (
			id INTEGER PRIMARY KEY AUTOINCREMENT, task_id INTEGER NOT NULL,
			channel TEXT NOT NULL, target TEXT NOT NULL DEFAULT '',
			status TEXT NOT NULL DEFAULT 'failed', detail TEXT NOT NULL DEFAULT '',
			created_at INTEGER NOT NULL, sent_at INTEGER)`,
		`INSERT INTO tasks(id,title,updated_at) VALUES(7,'Task cũ',1000),(8,'Task cũ 2',2000)`,
		`INSERT INTO notifications(task_id,channel,status,created_at) VALUES(7,'telegram','sent',1500)`,
	}
	for _, q := range stmts {
		if _, err := db.Exec(q); err != nil {
			t.Fatalf("%s: %v", q, err)
		}
	}
	return path
}

func TestMigrationOnLegacyDB(t *testing.T) {
	dir := t.TempDir()
	legacyDB(t, dir)

	st, err := OpenStore(dir)
	if err != nil {
		t.Fatalf("OpenStore: %v", err)
	}
	defer st.Close()

	ver, err := st.userVersion()
	if err != nil || ver != currentUserVersion {
		t.Fatalf("user_version = %d (err %v), mong %d", ver, err, currentUserVersion)
	}

	rows, err := st.db.Query(`SELECT id, uid, hub_id, origin, rev FROM tasks ORDER BY id`)
	if err != nil {
		t.Fatal(err)
	}
	defer rows.Close()
	count := 0
	for rows.Next() {
		var id, rev int
		var uid, origin string
		var hub sql.NullInt64
		if err := rows.Scan(&id, &uid, &hub, &origin, &rev); err != nil {
			t.Fatal(err)
		}
		if uid != "hub:"+strconv.Itoa(id) {
			t.Errorf("task %d: uid=%q, mong hub:%d", id, uid, id)
		}
		if !hub.Valid || hub.Int64 != int64(id) {
			t.Errorf("task %d: hub_id=%v, mong %d", id, hub, id)
		}
		if origin != "hub" {
			t.Errorf("task %d: origin=%q, mong hub", id, origin)
		}
		if rev != 1 {
			t.Errorf("task %d: rev=%d, mong 1", id, rev)
		}
		count++
	}
	if count != 2 {
		t.Fatalf("đọc được %d task, mong 2", count)
	}

	var n int
	if err := st.db.QueryRow(
		`SELECT COUNT(*) FROM notifications WHERE task_uid IS NOT NULL AND occurrence_at IS NOT NULL`).Scan(&n); err != nil {
		t.Fatal(err)
	}
	if n != 1 {
		t.Errorf("backfill notification: %d, mong 1", n)
	}

	// Camera mặc định phải được seed.
	var cams int
	if err := st.db.QueryRow(`SELECT COUNT(*) FROM cameras WHERE base_url='http://127.0.0.1:8082'`).Scan(&cams); err != nil {
		t.Fatal(err)
	}
	if cams != 1 {
		t.Errorf("camera seed = %d, mong 1", cams)
	}

	// Phải có bản sao lưu trước migration.
	if files, _ := filepath.Glob(filepath.Join(dir, "*.bak")); len(files) == 0 {
		t.Error("không thấy bản sao lưu DB trước migration")
	}

	// Chạy lại phải idempotent.
	st.Close()
	st2, err := OpenStore(dir)
	if err != nil {
		t.Fatalf("mở lại: %v", err)
	}
	defer st2.Close()
	if v, _ := st2.userVersion(); v != currentUserVersion {
		t.Errorf("sau khi mở lại: user_version=%d", v)
	}
	// Không được seed camera lần 2.
	if err := st2.db.QueryRow(`SELECT COUNT(*) FROM cameras`).Scan(&cams); err != nil {
		t.Fatal(err)
	}
	if cams != 1 {
		t.Errorf("camera bị seed trùng: %d", cams)
	}
}

func TestMigrationFreshDB(t *testing.T) {
	dir := t.TempDir()
	st, err := OpenStore(dir)
	if err != nil {
		t.Fatalf("OpenStore trên DB mới: %v", err)
	}
	defer st.Close()

	for _, tbl := range []string{"admin_users", "admin_sessions", "admin_audit",
		"cameras", "sync_outbox", "sync_state"} {
		var n int
		if err := st.db.QueryRow(
			`SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name=?`, tbl).Scan(&n); err != nil {
			t.Fatal(err)
		}
		if n == 0 {
			t.Errorf("thiếu bảng %s", tbl)
		}
	}
	var cams int
	if err := st.db.QueryRow(`SELECT COUNT(*) FROM cameras`).Scan(&cams); err != nil {
		t.Fatal(err)
	}
	if cams != 1 {
		t.Errorf("DB mới phải seed 1 camera, nhận %d", cams)
	}
}

func TestNewUIDUnique(t *testing.T) {
	seen := map[string]bool{}
	for i := 0; i < 200; i++ {
		id := newUID()
		if len(id) != 36 {
			t.Fatalf("uid sai định dạng: %q", id)
		}
		if seen[id] {
			t.Fatalf("uid trùng: %q", id)
		}
		seen[id] = true
	}
}

func TestMain(m *testing.M) {
	code := m.Run()
	os.Exit(code)
}
