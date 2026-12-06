package main

import (
	"context"
	"encoding/base32"
	"encoding/json"
	"net/http"
	"net/http/httptest"
	"os"
	"path/filepath"
	"strings"
	"testing"
	"time"
)

// newAdminTestApp dựng App có admin listener bật, DB tạm, không mạng.
func newAdminTestApp(t *testing.T) (*App, *AdminServer, string) {
	t.Helper()
	app := newTestAppWithCamSeed(t)
	app.cfg.AdminEnabled = true
	app.cfg.AdminUser = "admin"
	app.cfg.AdminSessionTTL = 7 * 24 * time.Hour
	app.cfg.AdminLoginMaxAttempts = 5
	app.cfg.AdminLoginWindow = 15 * time.Minute
	app.cfg.CamEnabled = true
	app.cfg.CamStatusFile = filepath.Join(t.TempDir(), "cam.status")
	app.cfg.CamIdleSeconds = 60
	app.cfg.CamReadyTimeout = 2 * time.Second
	app.cfg.CamMaxViewers = 2
	app.cfg.CamAllowedHosts = []string{"127.0.0.1", "localhost"}

	hash, err := HashPassword("matkhau123")
	if err != nil {
		t.Fatal(err)
	}
	app.cfg.AdminPasswordHash = hash
	// Test cần hash trong DB khớp chính xác hash vừa tạo (mỗi lần chạy hash
	// khác nhau do salt ngẫu nhiên) → dùng cờ force reset.
	app.cfg.AdminForceReset = true

	app.auth = NewAuthService(app.cfg, app.store)
	if err := app.auth.EnsureAdminUser(); err != nil {
		t.Fatal(err)
	}
	app.admin = NewAdminServer(app.cfg, app.store, app.auth)
	return app, app.admin, hash
}

// loginAdmin đăng nhập và trả cookie + csrf.
func loginAdmin(t *testing.T, srv *AdminServer, user, pass string) (*http.Cookie, string) {
	t.Helper()
	body, _ := json.Marshal(map[string]string{"username": user, "password": pass})
	req := httptest.NewRequest(http.MethodPost, "/api/admin/login", strings.NewReader(string(body)))
	req.RemoteAddr = "203.0.113.5:1234"
	rec := httptest.NewRecorder()
	srv.routes().ServeHTTP(rec, req)

	if rec.Code != http.StatusOK {
		t.Fatalf("login: %d %s", rec.Code, rec.Body.String())
	}
	var res struct {
		CSRF string `json:"csrf_token"`
	}
	_ = json.Unmarshal(rec.Body.Bytes(), &res)
	for _, c := range rec.Result().Cookies() {
		if c.Name == AdminCookieName {
			return c, res.CSRF
		}
	}
	t.Fatal("không có cookie phiên")
	return nil, ""
}

func doAdmin(t *testing.T, srv *AdminServer, method, path string, payload any,
	cookie *http.Cookie, csrf string) *httptest.ResponseRecorder {
	t.Helper()
	var rdr *strings.Reader
	if payload != nil {
		b, _ := json.Marshal(payload)
		rdr = strings.NewReader(string(b))
	} else {
		rdr = strings.NewReader("{}")
	}
	req := httptest.NewRequest(method, path, rdr)
	req.RemoteAddr = "203.0.113.5:1234"
	if cookie != nil {
		req.AddCookie(cookie)
	}
	if csrf != "" {
		req.Header.Set("X-CSRF-Token", csrf)
	}
	rec := httptest.NewRecorder()
	srv.routes().ServeHTTP(rec, req)
	return rec
}

/* ---------------- Auth ---------------- */

func TestPasswordHashRoundTrip(t *testing.T) {
	h, err := HashPassword("mật-khẩu-2026")
	if err != nil {
		t.Fatal(err)
	}
	if !strings.HasPrefix(h, "$argon2id$") {
		t.Fatalf("hash không phải argon2id: %q", h)
	}
	if !VerifyPassword("mật-khẩu-2026", h) {
		t.Error("mật khẩu đúng phải verify được")
	}
	if VerifyPassword("sai", h) {
		t.Error("mật khẩu sai không được verify")
	}
	if _, err := HashPassword("ngan"); err == nil {
		t.Error("mật khẩu < 8 ký tự phải bị từ chối")
	}
	// Hai hash của cùng mật khẩu phải khác nhau (salt ngẫu nhiên).
	h2, _ := HashPassword("mật-khẩu-2026")
	if h == h2 {
		t.Error("salt phải ngẫu nhiên")
	}
}

func TestAdminLoginLogoutAndMe(t *testing.T) {
	_, srv, _ := newAdminTestApp(t)

	// Sai mật khẩu → 401, không lộ chi tiết.
	rec := doAdmin(t, srv, http.MethodPost, "/api/admin/login",
		map[string]string{"username": "admin", "password": "sai"}, nil, "")
	if rec.Code != http.StatusUnauthorized {
		t.Fatalf("mong 401, nhận %d", rec.Code)
	}
	if strings.Contains(rec.Body.String(), "argon") {
		t.Error("không được lộ chi tiết hash")
	}

	cookie, csrf := loginAdmin(t, srv, "admin", "matkhau123")
	if csrf == "" {
		t.Fatal("thiếu csrf_token")
	}

	// /me cần cookie
	rec = doAdmin(t, srv, http.MethodGet, "/api/admin/me", nil, cookie, "")
	if rec.Code != http.StatusOK {
		t.Fatalf("/me: %d %s", rec.Code, rec.Body.String())
	}
	// /me không có cookie → 401
	if r2 := doAdmin(t, srv, http.MethodGet, "/api/admin/me", nil, nil, ""); r2.Code != http.StatusUnauthorized {
		t.Errorf("/me không auth: %d", r2.Code)
	}

	// logout revoke
	rec = doAdmin(t, srv, http.MethodPost, "/api/admin/logout", nil, cookie, csrf)
	if rec.Code != http.StatusOK {
		t.Fatalf("logout: %d", rec.Code)
	}
	if r2 := doAdmin(t, srv, http.MethodGet, "/api/admin/me", nil, cookie, ""); r2.Code != http.StatusUnauthorized {
		t.Errorf("sau logout phiên phải chết: %d", r2.Code)
	}
}

func TestAdminLoginLockout(t *testing.T) {
	_, srv, _ := newAdminTestApp(t)

	for i := 0; i < 5; i++ {
		doAdmin(t, srv, http.MethodPost, "/api/admin/login",
			map[string]string{"username": "admin", "password": "sai"}, nil, "")
	}
	rec := doAdmin(t, srv, http.MethodPost, "/api/admin/login",
		map[string]string{"username": "admin", "password": "matkhau123"}, nil, "")
	if rec.Code != http.StatusTooManyRequests {
		t.Fatalf("sau 5 lần sai phải 429, nhận %d", rec.Code)
	}
}

func TestAdminCSRFRequired(t *testing.T) {
	_, srv, _ := newAdminTestApp(t)
	cookie, csrf := loginAdmin(t, srv, "admin", "matkhau123")

	// POST thiếu CSRF → 403
	rec := doAdmin(t, srv, http.MethodPost, "/api/admin/reminders",
		map[string]any{"title": "x"}, cookie, "")
	if rec.Code != http.StatusForbidden {
		t.Fatalf("thiếu CSRF phải 403, nhận %d", rec.Code)
	}
	// CSRF sai → 403
	rec = doAdmin(t, srv, http.MethodPost, "/api/admin/reminders",
		map[string]any{"title": "x"}, cookie, "sai-token")
	if rec.Code != http.StatusForbidden {
		t.Fatalf("CSRF sai phải 403, nhận %d", rec.Code)
	}
	// CSRF đúng → OK
	rec = doAdmin(t, srv, http.MethodPost, "/api/admin/reminders",
		map[string]any{"title": "Việc thật"}, cookie, csrf)
	if rec.Code != http.StatusOK {
		t.Fatalf("CSRF đúng phải OK, nhận %d %s", rec.Code, rec.Body.String())
	}
}

func TestAdminRoute404OnPublicPort(t *testing.T) {
	app := newTestApp(t)
	// /admin trên listener công khai phải 404
	for _, p := range []string{"/admin", "/admin/tasks", "/admin/login"} {
		rec := httptest.NewRecorder()
		app.routes().ServeHTTP(rec, httptest.NewRequest(http.MethodGet, p, nil))
		if rec.Code != http.StatusNotFound {
			t.Errorf("%s trên cổng 8080 phải 404, nhận %d", p, rec.Code)
		}
	}
	// /cam trên listener công khai cũng 404
	rec := httptest.NewRecorder()
	app.routes().ServeHTTP(rec, httptest.NewRequest(http.MethodGet, "/cam/abc/video", nil))
	if rec.Code != http.StatusNotFound {
		t.Errorf("/cam trên 8080 phải 404, nhận %d", rec.Code)
	}
}

func TestAdminSessionTTL(t *testing.T) {
	_, srv, _ := newAdminTestApp(t)
	cookie, _ := loginAdmin(t, srv, "admin", "matkhau123")

	sess, err := srv.auth.Lookup(cookie.Value, time.Now())
	if err != nil {
		t.Fatal(err)
	}
	if sess.ExpiresAt <= time.Now().Unix() {
		t.Error("phiên phải còn hạn")
	}
	// Giả lập hết hạn
	_, _ = srv.auth.store.db.Exec(`UPDATE admin_sessions SET expires_at = ?`, time.Now().Add(-time.Hour).Unix())
	if _, err := srv.auth.Lookup(cookie.Value, time.Now()); err == nil {
		t.Error("phiên hết hạn phải bị từ chối")
	}
}

func TestTOTP(t *testing.T) {
	// RFC 6238 test vector, secret "12345678901234567890" (base32)
	secret := "GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ"
	now := time.Unix(59, 0) // counter 1 → 94287082 (8 số); lấy 6 số cuối
	code := totpAt(mustB32(secret), now.Unix()/30)
	if !VerifyTOTP(secret, code, now) {
		t.Errorf("mã hiện tại phải đúng: %s", code)
	}
	if VerifyTOTP(secret, "000000", now) {
		t.Error("mã sai không được chấp nhận")
	}
	// Không cấu hình → luôn đúng
	if !VerifyTOTP("", "000000", now) {
		t.Error("không bật TOTP phải cho qua")
	}
	// cửa sổ ±1
	prev := totpAt(mustB32(secret), now.Unix()/30-1)
	if !VerifyTOTP(secret, prev, now) {
		t.Error("mã bước trước phải được chấp nhận (±1 window)")
	}
}

func mustB32(s string) []byte {
	key, _ := base32.StdEncoding.WithPadding(base32.NoPadding).DecodeString(strings.ToUpper(s))
	return key
}

/* ---------------- Reminder CRUD ---------------- */

func TestReminderCreateUpdateDelete(t *testing.T) {
	_, srv, _ := newAdminTestApp(t)
	cookie, csrf := loginAdmin(t, srv, "admin", "matkhau123")

	// Tạo
	rec := doAdmin(t, srv, http.MethodPost, "/api/admin/reminders", map[string]any{
		"title":     "Họp tổ chuyên môn",
		"detail":    "Phòng 12",
		"category":  "meeting",
		"priority":  "high",
		"due_at":    "2026-12-07T08:00:00+07:00",
		"remind_at": "2026-12-07T07:30:00+07:00",
		"channels":  []map[string]string{{"kind": "telegram", "address": "1111"}},
	}, cookie, csrf)
	if rec.Code != http.StatusOK {
		t.Fatalf("tạo: %d %s", rec.Code, rec.Body.String())
	}
	var created struct {
		Task AdminTask `json:"task"`
	}
	_ = json.Unmarshal(rec.Body.Bytes(), &created)
	if created.Task.UID == "" || len(created.Task.UID) != 36 {
		t.Fatalf("uid không hợp lệ: %q", created.Task.UID)
	}
	if created.Task.Origin != "phone" {
		t.Errorf("origin = %q, mong phone", created.Task.Origin)
	}
	if created.Task.HubID != nil {
		t.Error("task tạo trên phone không được có hub_id")
	}
	uid := created.Task.UID

	// Danh sách
	rec = doAdmin(t, srv, http.MethodGet, "/api/admin/reminders?status=pending", nil, cookie, "")
	if rec.Code != http.StatusOK || !strings.Contains(rec.Body.String(), "Họp tổ chuyên môn") {
		t.Fatalf("list: %d %s", rec.Code, rec.Body.String())
	}

	// Sửa
	rec = doAdmin(t, srv, http.MethodPatch, "/api/admin/reminders/"+uid, map[string]any{
		"title": "Họp tổ chuyên môn (đổi giờ)",
	}, cookie, csrf)
	if rec.Code != http.StatusOK {
		t.Fatalf("sửa: %d %s", rec.Code, rec.Body.String())
	}
	var updated struct {
		Task AdminTask `json:"task"`
	}
	_ = json.Unmarshal(rec.Body.Bytes(), &updated)
	if updated.Task.Rev != 2 {
		t.Errorf("rev phải tăng lên 2, nhận %d", updated.Task.Rev)
	}

	// Done
	rec = doAdmin(t, srv, http.MethodPost, "/api/admin/reminders/"+uid+"/done", nil, cookie, csrf)
	if rec.Code != http.StatusOK || !strings.Contains(rec.Body.String(), `"status":"done"`) {
		t.Fatalf("done: %d %s", rec.Code, rec.Body.String())
	}

	// Snooze
	rec = doAdmin(t, srv, http.MethodPost, "/api/admin/reminders/"+uid+"/snooze",
		map[string]any{"minutes": 10}, cookie, csrf)
	if rec.Code != http.StatusOK {
		t.Fatalf("snooze: %d %s", rec.Code, rec.Body.String())
	}

	// Xoá mềm: phải còn trong DB với deleted_at
	rec = doAdmin(t, srv, http.MethodDelete, "/api/admin/reminders/"+uid, nil, cookie, csrf)
	if rec.Code != http.StatusOK {
		t.Fatalf("xoá: %d", rec.Code)
	}
	var deletedAt *int64
	_ = srv.store.db.QueryRow(`SELECT deleted_at FROM tasks WHERE uid = ?`, uid).Scan(&deletedAt)
	if deletedAt == nil {
		t.Fatal("phải xoá mềm (deleted_at), không hard-delete")
	}
	// Không còn trong danh sách
	rec = doAdmin(t, srv, http.MethodGet, "/api/admin/reminders?status=all", nil, cookie, "")
	if strings.Contains(rec.Body.String(), uid) {
		t.Error("task đã xoá không được xuất hiện trong danh sách")
	}
}

func TestReminderValidation(t *testing.T) {
	_, srv, _ := newAdminTestApp(t)
	cookie, csrf := loginAdmin(t, srv, "admin", "matkhau123")

	cases := []struct {
		name string
		body map[string]any
		code int
	}{
		{"thiếu title", map[string]any{"title": ""}, http.StatusUnprocessableEntity},
		{"title quá dài", map[string]any{"title": strings.Repeat("a", 301)}, http.StatusUnprocessableEntity},
		{"due_at sai", map[string]any{"title": "x", "due_at": "hôm qua"}, http.StatusUnprocessableEntity},
		{"status sai", map[string]any{"title": "x", "status": "lala"}, http.StatusUnprocessableEntity},
	}
	for _, c := range cases {
		rec := doAdmin(t, srv, http.MethodPost, "/api/admin/reminders", c.body, cookie, csrf)
		if rec.Code != c.code {
			t.Errorf("%s: mong %d, nhận %d (%s)", c.name, c.code, rec.Code, rec.Body.String())
		}
	}
}

func TestReminderRemindAtDefaultsFromDue(t *testing.T) {
	_, srv, _ := newAdminTestApp(t)
	cookie, csrf := loginAdmin(t, srv, "admin", "matkhau123")

	rec := doAdmin(t, srv, http.MethodPost, "/api/admin/reminders", map[string]any{
		"title":       "Chỉ có due_at",
		"due_at":      "2026-12-07T08:00:00+07:00",
		"remind_lead": 45,
	}, cookie, csrf)
	if rec.Code != http.StatusOK {
		t.Fatalf("%d %s", rec.Code, rec.Body.String())
	}
	var res struct {
		Task AdminTask `json:"task"`
	}
	_ = json.Unmarshal(rec.Body.Bytes(), &res)
	if res.Task.RemindAt == nil || res.Task.DueAt == nil {
		t.Fatal("remind_at phải được suy ra từ due_at - remind_lead")
	}
	if diff := *res.Task.DueAt - *res.Task.RemindAt; diff != 45*60 {
		t.Errorf("remind_lead 45 phút, lệch thực tế %d giây", diff)
	}
}

func TestReminderOutboxEnqueued(t *testing.T) {
	_, srv, _ := newAdminTestApp(t)
	cookie, csrf := loginAdmin(t, srv, "admin", "matkhau123")

	doAdmin(t, srv, http.MethodPost, "/api/admin/reminders",
		map[string]any{"title": "Tạo để test outbox"}, cookie, csrf)

	n, err := srv.store.OutboxCount()
	if err != nil {
		t.Fatal(err)
	}
	if n == 0 {
		t.Fatal("tạo task phải ghi outbox để đồng bộ hub")
	}
}

func TestReminderUIDValidationBlocksTraversal(t *testing.T) {
	_, srv, _ := newAdminTestApp(t)
	cookie, csrf := loginAdmin(t, srv, "admin", "matkhau123")

	for _, bad := range []string{"../../etc/passwd", "abc", strings.Repeat("a", 36)} {
		rec := doAdmin(t, srv, http.MethodGet, "/api/admin/reminders/"+bad, nil, cookie, csrf)
		if rec.Code == http.StatusOK {
			t.Errorf("uid xấu %q phải bị từ chối", bad)
		}
	}
}

/* ---------------- Camera ---------------- */

func TestCameraSSRFAllowlist(t *testing.T) {
	_, srv, _ := newAdminTestApp(t)
	cookie, csrf := loginAdmin(t, srv, "admin", "matkhau123")

	bad := []string{
		"http://169.254.169.254/latest/meta-data",
		"http://evil.example.com:8082",
		"file:///etc/passwd",
		"ftp://127.0.0.1/",
		"http://metadata.google.internal/",
	}
	for _, u := range bad {
		rec := doAdmin(t, srv, http.MethodPost, "/api/admin/cameras",
			map[string]any{"name": "x", "base_url": u}, cookie, csrf)
		if rec.Code == http.StatusOK {
			t.Errorf("base_url %q phải bị chặn (SSRF)", u)
		}
	}
	// loopback hợp lệ
	rec := doAdmin(t, srv, http.MethodPost, "/api/admin/cameras",
		map[string]any{"name": "Cam hợp lệ", "base_url": "http://127.0.0.1:8082"}, cookie, csrf)
	if rec.Code != http.StatusOK {
		t.Fatalf("loopback phải được chấp nhận: %d %s", rec.Code, rec.Body.String())
	}
}

func TestCameraStartWritesCmdFile(t *testing.T) {
	app, srv, _ := newAdminTestApp(t)
	cookie, csrf := loginAdmin(t, srv, "admin", "matkhau123")

	// camera mặc định (seed) — lấy uid
	cams, err := app.admin.cam.List()
	if err != nil || len(cams) == 0 {
		t.Fatalf("không có camera seed: %v", err)
	}
	uid := cams[0].UID

	// Không có camera thật → Start sẽ fail sau timeout, nhưng phải ghi cmd file.
	ctx, cancel := context.WithTimeout(context.Background(), 3*time.Second)
	defer cancel()
	_, _ = app.admin.cam.Start(ctx, uid)

	b, err := os.ReadFile(app.cfg.CamCmdFile)
	if err != nil {
		t.Fatalf("chưa ghi cmd file: %v", err)
	}
	if !strings.HasPrefix(string(b), "start "+uid) {
		t.Errorf("cmd file sai: %q", string(b))
	}

	// Vượt quyền: uid sai → 400
	if rec := doAdmin(t, srv, http.MethodPost, "/api/admin/cameras/abc/start", nil, cookie, csrf); rec.Code != http.StatusBadRequest {
		t.Errorf("uid xấu phải 400, nhận %d", rec.Code)
	}
}

func TestCameraDisabledReturns404(t *testing.T) {
	_, srv, _ := newAdminTestApp(t)
	srv.cfg.CamEnabled = false
	cookie, csrf := loginAdmin(t, srv, "admin", "matkhau123")

	rec := doAdmin(t, srv, http.MethodGet, "/api/admin/cameras", nil, cookie, csrf)
	if rec.Code != http.StatusNotFound {
		t.Fatalf("CAM_ENABLED=0 phải 404, nhận %d", rec.Code)
	}
}

func TestCameraIdleStop(t *testing.T) {
	app, _, _ := newAdminTestApp(t)
	cams, _ := app.admin.cam.List()
	uid := cams[0].UID

	// Giả lập camera đang on, không có viewer, lastSeen cũ.
	r := app.admin.cam.runtime(uid)
	app.admin.cam.mu.Lock()
	r.state = CamOn
	r.lastSeen = time.Now().Add(-2 * time.Minute).UnixNano()
	app.admin.cam.mu.Unlock()

	app.admin.cam.checkIdle()

	app.admin.cam.mu.Lock()
	st := r.state
	app.admin.cam.mu.Unlock()
	if st != CamOff && st != CamStopping {
		t.Errorf("camera phải bị stop sau idle, trạng thái=%q", st)
	}
}

func TestCameraMaxViewers(t *testing.T) {
	app, _, _ := newAdminTestApp(t)
	cams, _ := app.admin.cam.List()
	uid := cams[0].UID

	for i := 0; i < app.cfg.CamMaxViewers; i++ {
		if err := app.admin.cam.addViewer(uid); err != nil {
			t.Fatalf("viewer %d phải được nhận: %v", i+1, err)
		}
	}
	if err := app.admin.cam.addViewer(uid); err != ErrTooManyViewers {
		t.Errorf("vượt giới hạn phải bị chặn, nhận %v", err)
	}
	app.admin.cam.removeViewer(uid)
	if err := app.admin.cam.addViewer(uid); err != nil {
		t.Errorf("sau khi có người rời phải nhận thêm: %v", err)
	}
}

/* ---------------- Sync ---------------- */

func TestSyncLWWAndTombstone(t *testing.T) {
	app, _, _ := newAdminTestApp(t)

	// Task local cũ
	_, _, err := app.store.UpsertTasks([]Task{{
		ID: 1, Title: "Local cũ", Status: "pending",
	}}, nil, true)
	if err != nil {
		t.Fatal(err)
	}
	// Gán uid + updated_at cũ
	_, _ = app.store.db.Exec(`UPDATE tasks SET uid='aaaaaaaa-1111-4111-8111-111111111111', updated_at=1000 WHERE id=1`)

	// Hub gửi bản mới hơn → thắng
	newerMs := time.UnixMilli(5000).UnixMilli()
	newer := SyncTaskWire{
		UID: "aaaaaaaa-1111-4111-8111-111111111111", Title: "Hub mới",
		Status: "pending", UpdatedAt: msToRFC(&newerMs),
		Rev: 2, Origin: "hub",
	}
	changed, err := app.store.applyRemoteTask(newer, time.Now())
	if err != nil || !changed {
		t.Fatalf("bản mới hơn phải được áp dụng: changed=%v err=%v", changed, err)
	}
	var title string
	app.store.db.QueryRow(`SELECT title FROM tasks WHERE uid=?`, newer.UID).Scan(&title)
	if title != "Hub mới" {
		t.Errorf("LWW: title=%q, mong 'Hub mới'", title)
	}

	// Hub gửi bản cũ hơn → bỏ qua
	olderMs := time.UnixMilli(500).UnixMilli()
	older := newer
	older.Title = "Cũ hơn"
	older.UpdatedAt = msToRFC(&olderMs)
	changed, _ = app.store.applyRemoteTask(older, time.Now())
	if changed {
		t.Error("bản cũ hơn không được ghi đè")
	}

	// Hub xoá (tombstone) → áp dụng
	delMs := time.UnixMilli(9000).UnixMilli()
	ok := app.store.applyRemoteDelete(DeletedWire{
		UID:       newer.UID,
		DeletedAt: msToRFC(&delMs),
	}, time.Now())
	if !ok {
		t.Fatal("tombstone phải được áp dụng")
	}
	var del *int64
	app.store.db.QueryRow(`SELECT deleted_at FROM tasks WHERE uid=?`, newer.UID).Scan(&del)
	if del == nil {
		t.Error("deleted_at phải được ghi")
	}
}

func TestOutboxBackoffAndDone(t *testing.T) {
	app, _, _ := newAdminTestApp(t)
	now := time.Now()

	app.store.EnqueueOutbox("task_upsert", map[string]any{"uid": "u1"}, now)
	// trùng không nhân đôi
	app.store.EnqueueOutbox("task_upsert", map[string]any{"uid": "u1"}, now)

	items, err := app.store.PendingOutbox(now.Add(time.Second), 10)
	if err != nil {
		t.Fatal(err)
	}
	if len(items) != 1 {
		t.Fatalf("outbox trùng lặp: %d mục", len(items))
	}

	// fail → attempts tăng, bị đẩy lùi
	_ = app.store.MarkOutboxFailed(items[0].ID, "hub 500", now)
	items2, _ := app.store.PendingOutbox(now.Add(time.Second), 10)
	if len(items2) != 0 {
		t.Error("mục failed phải chờ backoff")
	}
	items3, _ := app.store.PendingOutbox(now.Add(2*time.Minute), 10)
	if len(items3) != 1 || items3[0].Attempts != 1 {
		t.Errorf("sau backoff phải thử lại: %+v", items3)
	}

	// done → xoá
	_ = app.store.MarkOutboxDone([]int64{items[0].ID})
	n, _ := app.store.OutboxCount()
	if n != 0 {
		t.Errorf("sau khi gửi xong outbox phải rỗng, còn %d", n)
	}
}

func TestSyncServiceDisabledWhenNotConfigured(t *testing.T) {
	app, _, _ := newAdminTestApp(t)
	app.cfg.SyncEnabled = false
	svc := NewSyncService(app.cfg, app.store)
	if svc.Enabled() {
		t.Error("sync chưa cấu hình không được coi là enabled")
	}
	res := svc.SyncNow(context.Background())
	if res.OK {
		t.Error("SyncNow khi chưa cấu hình phải trả lỗi")
	}
}

/* ---------------- Dashboard / audit ---------------- */

func TestDashboardAndAudit(t *testing.T) {
	_, srv, _ := newAdminTestApp(t)
	cookie, csrf := loginAdmin(t, srv, "admin", "matkhau123")

	rec := doAdmin(t, srv, http.MethodGet, "/api/admin/dashboard", nil, cookie, "")
	if rec.Code != http.StatusOK {
		t.Fatalf("dashboard: %d %s", rec.Code, rec.Body.String())
	}
	body := rec.Body.String()
	for _, key := range []string{"counts", "sync", "battery", "cloudflared", "camera_state"} {
		if !strings.Contains(body, `"`+key+`"`) {
			t.Errorf("dashboard thiếu khoá %q", key)
		}
	}

	// Audit phải ghi login_ok
	rec = doAdmin(t, srv, http.MethodGet, "/api/admin/audit", nil, cookie, "")
	if rec.Code != http.StatusOK || !strings.Contains(rec.Body.String(), "login_ok") {
		t.Fatalf("audit: %d %s", rec.Code, rec.Body.String())
	}
	_ = csrf
}

func TestAdminNoindexHeader(t *testing.T) {
	_, srv, _ := newAdminTestApp(t)
	rec := doAdmin(t, srv, http.MethodGet, "/api/admin/me", nil, nil, "")
	if got := rec.Header().Get("X-Robots-Tag"); !strings.Contains(got, "noindex") {
		t.Errorf("thiếu X-Robots-Tag noindex: %q", got)
	}
	if got := rec.Header().Get("X-Frame-Options"); got != "DENY" {
		t.Errorf("X-Frame-Options = %q", got)
	}
}

func TestAdminSecretsNotInResponses(t *testing.T) {
	app, srv, hash := newAdminTestApp(t)
	cookie, csrf := loginAdmin(t, srv, "admin", "matkhau123")

	endpoints := []string{
		"/api/admin/me", "/api/admin/dashboard", "/api/admin/sync/status",
		"/api/admin/cameras", "/api/admin/sessions",
	}
	for _, ep := range endpoints {
		rec := doAdmin(t, srv, http.MethodGet, ep, nil, cookie, csrf)
		body := rec.Body.String()
		if strings.Contains(body, hash) {
			t.Errorf("%s lộ password hash", ep)
		}
		if strings.Contains(body, app.cfg.SyncSecret) && app.cfg.SyncSecret != "" {
			t.Errorf("%s lộ SYNC_SECRET", ep)
		}
		if strings.Contains(body, app.cfg.BotToken) && app.cfg.BotToken != "" {
			t.Errorf("%s lộ BOT_TOKEN", ep)
		}
	}
}

// updated_at không parse được KHÔNG được coi là mới nhất (chống ghi đè ngược).
func TestSyncRejectsUnparsableUpdatedAt(t *testing.T) {
	app, _, _ := newAdminTestApp(t)
	_, _, _ = app.store.UpsertTasks([]Task{{ID: 1, Title: "Bản mới", Status: "pending"}}, nil, true)
	_, _ = app.store.db.Exec(
		`UPDATE tasks SET uid='bbbbbbbb-2222-4222-8222-222222222222', updated_at=9999999999 WHERE id=1`)

	changed, err := app.store.applyRemoteTask(SyncTaskWire{
		UID: "bbbbbbbb-2222-4222-8222-222222222222", Title: "Rác",
		Status: "pending", UpdatedAt: "hôm-qua-lúc-3h", Rev: 9,
	}, time.Now())
	if err != nil {
		t.Fatal(err)
	}
	if changed {
		t.Error("updated_at không hiểu phải bị bỏ qua, không ghi đè")
	}
	var title string
	app.store.db.QueryRow(`SELECT title FROM tasks WHERE id=1`).Scan(&title)
	if title != "Bản mới" {
		t.Errorf("task bị ghi đè sai: %q", title)
	}
}

/* ---- Vòng 1: #5 #6 #8 #9 #12 ---- */

func TestLogoutRequiresCSRF(t *testing.T) {
	_, srv, _ := newAdminTestApp(t)
	cookie, csrf := loginAdmin(t, srv, "admin", "matkhau123")

	// Thiếu CSRF → 403 và phiên vẫn sống.
	rec := doAdmin(t, srv, http.MethodPost, "/api/admin/logout", nil, cookie, "")
	if rec.Code != http.StatusForbidden {
		t.Fatalf("logout không CSRF phải 403, nhận %d", rec.Code)
	}
	if r2 := doAdmin(t, srv, http.MethodGet, "/api/admin/me", nil, cookie, ""); r2.Code != http.StatusOK {
		t.Error("logout bị chặn thì phiên phải còn sống")
	}

	// Có CSRF → OK và phiên chết.
	rec = doAdmin(t, srv, http.MethodPost, "/api/admin/logout", nil, cookie, csrf)
	if rec.Code != http.StatusOK {
		t.Fatalf("logout có CSRF phải 200, nhận %d", rec.Code)
	}
	if r2 := doAdmin(t, srv, http.MethodGet, "/api/admin/me", nil, cookie, ""); r2.Code != http.StatusUnauthorized {
		t.Error("sau logout phiên phải chết")
	}
}

func TestCSRFAppliesToPUT(t *testing.T) {
	if !isMutatingMethod(http.MethodPut) {
		t.Error("PUT phải được coi là method thay đổi dữ liệu (cần CSRF)")
	}
	if !isMutatingMethod(http.MethodPatch) || !isMutatingMethod(http.MethodDelete) {
		t.Error("PATCH/DELETE phải cần CSRF")
	}
	if isMutatingMethod(http.MethodGet) || isMutatingMethod(http.MethodHead) {
		t.Error("GET/HEAD không được coi là thay đổi dữ liệu")
	}
}

func TestPatchPartialOnlyStatus(t *testing.T) {
	_, srv, _ := newAdminTestApp(t)
	cookie, csrf := loginAdmin(t, srv, "admin", "matkhau123")

	rec := doAdmin(t, srv, http.MethodPost, "/api/admin/reminders", map[string]any{
		"title": "Việc gốc", "detail": "chi tiết gốc", "category": "meeting",
		"due_at": "2026-12-07T08:00:00+07:00",
	}, cookie, csrf)
	if rec.Code != http.StatusOK {
		t.Fatalf("tạo: %d %s", rec.Code, rec.Body.String())
	}
	var created struct {
		Task AdminTask `json:"task"`
	}
	_ = json.Unmarshal(rec.Body.Bytes(), &created)
	uid := created.Task.UID

	// PATCH chỉ gửi status — trước đây bị báo "thiếu tiêu đề".
	rec = doAdmin(t, srv, http.MethodPatch, "/api/admin/reminders/"+uid,
		map[string]any{"status": "done"}, cookie, csrf)
	if rec.Code != http.StatusOK {
		t.Fatalf("PATCH {status} phải thành công, nhận %d %s", rec.Code, rec.Body.String())
	}
	var patched struct {
		Task AdminTask `json:"task"`
	}
	_ = json.Unmarshal(rec.Body.Bytes(), &patched)
	if patched.Task.Status != "done" {
		t.Errorf("status = %q, mong done", patched.Task.Status)
	}
	// Các trường khác phải GIỮ NGUYÊN.
	if patched.Task.Title != "Việc gốc" {
		t.Errorf("title bị đổi: %q", patched.Task.Title)
	}
	if patched.Task.Detail != "chi tiết gốc" {
		t.Errorf("detail bị đổi: %q", patched.Task.Detail)
	}
	if patched.Task.Category != "meeting" {
		t.Errorf("category bị đổi: %q", patched.Task.Category)
	}
	if patched.Task.DueAt == nil {
		t.Error("due_at bị xoá dù PATCH không gửi")
	}
	if patched.Task.RemindAt == nil {
		t.Error("remind_at bị xoá dù PATCH không gửi")
	}

	// PATCH sửa title nhưng vẫn giữ status đã done.
	rec = doAdmin(t, srv, http.MethodPatch, "/api/admin/reminders/"+uid,
		map[string]any{"title": "Việc gốc (đổi)"}, cookie, csrf)
	_ = json.Unmarshal(rec.Body.Bytes(), &patched)
	if patched.Task.Title != "Việc gốc (đổi)" || patched.Task.Status != "done" {
		t.Errorf("PATCH title: %+v", patched.Task)
	}
}

func TestUpdateDeletedTaskRejected(t *testing.T) {
	_, srv, _ := newAdminTestApp(t)
	cookie, csrf := loginAdmin(t, srv, "admin", "matkhau123")

	rec := doAdmin(t, srv, http.MethodPost, "/api/admin/reminders",
		map[string]any{"title": "Sẽ xoá"}, cookie, csrf)
	var created struct {
		Task AdminTask `json:"task"`
	}
	_ = json.Unmarshal(rec.Body.Bytes(), &created)
	uid := created.Task.UID

	if rec = doAdmin(t, srv, http.MethodDelete, "/api/admin/reminders/"+uid, nil, cookie, csrf); rec.Code != http.StatusOK {
		t.Fatalf("xoá: %d", rec.Code)
	}

	// Sửa task đã xoá → 404.
	rec = doAdmin(t, srv, http.MethodPatch, "/api/admin/reminders/"+uid,
		map[string]any{"title": "hồi sinh"}, cookie, csrf)
	if rec.Code != http.StatusNotFound {
		t.Fatalf("sửa task đã xoá phải 404, nhận %d %s", rec.Code, rec.Body.String())
	}
	// Vẫn phải là tombstone.
	var del *int64
	srv.store.db.QueryRow(`SELECT deleted_at FROM tasks WHERE uid = ?`, uid).Scan(&del)
	if del == nil {
		t.Error("task phải vẫn ở trạng thái đã xoá")
	}
	var title string
	srv.store.db.QueryRow(`SELECT title FROM tasks WHERE uid = ?`, uid).Scan(&title)
	if title == "hồi sinh" {
		t.Error("title không được đổi")
	}
}

func TestParseSyncTimeTimezone(t *testing.T) {
	// Có offset: dùng đúng offset.
	ts, err := parseSyncTime("2026-12-07T08:00:00+07:00")
	if err != nil || ts == nil {
		t.Fatalf("RFC3339 lỗi: %v", err)
	}
	want := time.Date(2026, 12, 7, 8, 0, 0, 0, time.FixedZone("ICT", 7*3600)).Unix()
	if *ts != want {
		t.Errorf("offset: %d != %d", *ts, want)
	}

	// KHÔNG offset: hiểu theo ICT (UTC+7), KHÔNG phải UTC.
	ts2, err := parseSyncTime("2026-12-07T08:00")
	if err != nil || ts2 == nil {
		t.Fatalf("datetime-local lỗi: %v", err)
	}
	if *ts2 != want {
		t.Errorf("không offset phải hiểu là 08:00 ICT (%d), nhận %d (lệch %d giờ)",
			want, *ts2, (*ts2-want)/3600)
	}
	if *ts2-want != 0 {
		t.Errorf("LỖI MÚI GIỜ: lệch %d giây", *ts2-want)
	}

	// Chuỗi rác → lỗi, không panic.
	if _, err := parseSyncTime("hôm qua"); err == nil {
		t.Error("chuỗi rác phải trả lỗi")
	}
	// Rỗng → nil, không lỗi.
	if ts, err := parseSyncTime(""); ts != nil || err != nil {
		t.Error("chuỗi rỗng phải trả (nil,nil)")
	}
}

/* ---- Vòng 2: #11 claim theo occurrence ---- */

func TestClaimNotificationPreventsDuplicate(t *testing.T) {
	app, _, _ := newAdminTestApp(t)
	now := time.Now()
	occ := now.Unix()

	// Claim lần 1 → thắng.
	id, won, err := app.store.ClaimNotification("uid-1", 1, occ, "reminder", "telegram", "1111", now)
	if err != nil || !won {
		t.Fatalf("claim đầu phải thắng: won=%v err=%v", won, err)
	}

	// Lần 2 (process khác) → thua, không trùng.
	_, won2, err := app.store.ClaimNotification("uid-1", 1, occ, "reminder", "telegram", "1111", now)
	if err != nil {
		t.Fatal(err)
	}
	if won2 {
		t.Error("claim lần 2 phải thua (đã có người claim)")
	}

	// Đóng claim thành công → vẫn không claim lại được.
	if err := app.store.FinishNotification(id, true, "", now); err != nil {
		t.Fatal(err)
	}
	_, won3, _ := app.store.ClaimNotification("uid-1", 1, occ, "reminder", "telegram", "1111", now)
	if won3 {
		t.Error("sau khi gửi thành công không được claim lại")
	}

	// Occurrence KHÁC (snooze/dời giờ) → được claim.
	_, won4, _ := app.store.ClaimNotification("uid-1", 1, occ+600, "reminder", "telegram", "1111", now)
	if !won4 {
		t.Error("occurrence mới phải claim được")
	}

	// Kind khác (overdue) trên cùng occurrence → được claim riêng.
	_, won5, _ := app.store.ClaimNotification("uid-1", 1, occ, "overdue", "telegram", "1111", now)
	if !won5 {
		t.Error("kind khác phải claim được riêng")
	}

	// Kênh khác → claim riêng.
	_, won6, _ := app.store.ClaimNotification("uid-1", 1, occ, "reminder", "email", "a@b.c", now)
	if !won6 {
		t.Error("channel khác phải claim được riêng")
	}
}

func TestClaimFailedCanRetry(t *testing.T) {
	app, _, _ := newAdminTestApp(t)
	now := time.Now()
	occ := now.Unix()

	id, won, _ := app.store.ClaimNotification("uid-2", 2, occ, "reminder", "telegram", "1111", now)
	if !won {
		t.Fatal("claim đầu phải thắng")
	}
	// Gửi lỗi → failed, phải claim lại được (retry).
	if err := app.store.FinishNotification(id, false, "mạng lỗi", now); err != nil {
		t.Fatal(err)
	}
	_, won2, err := app.store.ClaimNotification("uid-2", 2, occ, "reminder", "telegram", "1111", now)
	if err != nil {
		t.Fatal(err)
	}
	if !won2 {
		t.Error("sau khi failed phải retry được")
	}
}

func TestStaleSendingClaimReleased(t *testing.T) {
	app, _, _ := newAdminTestApp(t)
	old := time.Now().Add(-20 * time.Minute)
	occ := old.Unix()

	// Claim treo từ 20 phút trước (process chết).
	_, won, _ := app.store.ClaimNotification("uid-3", 3, occ, "reminder", "telegram", "1111", old)
	if !won {
		t.Fatal("claim đầu phải thắng")
	}

	// Bây giờ claim lại → claim cũ bị nhả (stale) nên phải thắng.
	_, won2, _ := app.store.ClaimNotification("uid-3", 3, occ, "reminder", "telegram", "1111", time.Now())
	if !won2 {
		t.Error("claim treo quá hạn phải được nhả để retry")
	}
}

func TestSchedulerNoDoubleSendAcrossTicks(t *testing.T) {
	app, _, _ := newAdminTestApp(t)
	app.cfg.DryRun = false
	now := time.Now()
	due := now.Add(-2 * time.Hour).Unix()
	remind := now.Add(-1 * time.Hour).Unix()

	_, _, err := app.store.UpsertTasks([]Task{{
		ID: 77, Title: "Chống trùng", Status: "pending",
		DueAt: &due, RemindAt: &remind, RemindLead: 30,
		Channels: []Channel{{Kind: "telegram", Address: "1111"}},
	}}, nil, true)
	if err != nil {
		t.Fatal(err)
	}

	if _, err := app.remind.RunOnce(context.Background(), 50); err != nil {
		t.Fatal(err)
	}
	// Đếm số bản ghi 'sent' cho occurrence nhắc này.
	sentCount := func() int {
		var n int
		app.store.db.QueryRow(
			`SELECT COUNT(*) FROM notifications WHERE task_id = 77 AND status = 'sent'
			   AND channel NOT LIKE 'overdue%'`).Scan(&n)
		return n
	}
	if got := sentCount(); got != 1 {
		t.Fatalf("sau tick 1 phải có đúng 1 sent, nhận %d", got)
	}
	for i := 0; i < 3; i++ {
		if _, err := app.remind.RunOnce(context.Background(), 50); err != nil {
			t.Fatal(err)
		}
	}
	if got := sentCount(); got != 1 {
		t.Errorf("sau nhiều tick vẫn phải 1 sent, nhận %d (bị gửi trùng)", got)
	}
}

/* ---- Vòng 2: #13 marks có cursor ---- */

func TestMarksSyncedOnlyOnce(t *testing.T) {
	app, _, _ := newAdminTestApp(t)
	now := time.Now()
	occ := now.Unix()
	uid := "cccccccc-3333-4333-8333-333333333333"

	_, _, err := app.store.UpsertTasks([]Task{{
		ID: 55, Title: "Task mark", Status: "pending",
		RemindAt: &occ, Channels: []Channel{{Kind: "telegram", Address: "1111"}},
	}}, nil, true)
	if err != nil {
		t.Fatal(err)
	}
	_, _ = app.store.db.Exec(`UPDATE tasks SET uid = ? WHERE id = 55`, uid)

	// Tạo một mark đã gửi.
	claimID, won, _ := app.store.ClaimNotification(uid, 55, occ, "reminder", "telegram", "1111", now)
	if !won {
		t.Fatal("claim phải thắng")
	}
	_ = app.store.FinishNotification(claimID, true, "", now)

	marks, err := app.store.UngsyncedMarks(200)
	if err != nil {
		t.Fatal(err)
	}
	if len(marks) != 1 {
		t.Fatalf("phải có 1 mark chưa sync, nhận %d", len(marks))
	}

	// Đánh dấu đã sync → lần sau không còn.
	app.store.MarkMarksSynced(marks)
	marks2, err := app.store.UngsyncedMarks(200)
	if err != nil {
		t.Fatal(err)
	}
	if len(marks2) != 0 {
		t.Fatalf("mark đã sync không được lặp lại, nhận %d", len(marks2))
	}

	// Mark mới (occurrence khác) vẫn phải xuất hiện.
	claim2, _, _ := app.store.ClaimNotification(uid, 55, occ+900, "reminder", "telegram", "1111", now)
	_ = app.store.FinishNotification(claim2, true, "", now)
	marks3, _ := app.store.UngsyncedMarks(200)
	if len(marks3) != 1 {
		t.Fatalf("mark mới phải xuất hiện, nhận %d", len(marks3))
	}
}

/* ---- Vòng 3: P2 ---- */

// P2 #8: TOTP sai trả lỗi CHUNG (không lộ mật khẩu đã đúng).
func TestTOTPErrorDoesNotLeak(t *testing.T) {
	app, srv, _ := newAdminTestApp(t)
	app.cfg.AdminTOTPSecret = "GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ"
	srv.cfg.AdminTOTPSecret = app.cfg.AdminTOTPSecret
	if err := srv.auth.EnsureAdminUser(); err != nil {
		t.Fatal(err)
	}

	rec := doAdmin(t, srv, http.MethodPost, "/api/admin/login",
		map[string]string{"username": "admin", "password": "matkhau123", "totp": "000000"}, nil, "")
	if rec.Code != http.StatusUnauthorized {
		t.Fatalf("mong 401, nhận %d", rec.Code)
	}
	body := strings.ToLower(rec.Body.String())
	// Không được nói riêng về "2 lớp"/TOTP → tránh lộ mật khẩu đúng.
	if strings.Contains(body, "2 lớp") || strings.Contains(body, "totp") ||
		strings.Contains(body, "xác thực 2") {
		t.Errorf("lỗi TOTP làm lộ mật khẩu đúng: %s", rec.Body.String())
	}
	if !strings.Contains(body, "mật khẩu") {
		t.Errorf("phải có thông báo chung: %s", rec.Body.String())
	}
}

// P2 #9: Permissions-Policy không bật camera cho trang admin.
func TestPermissionsPolicyNoCamera(t *testing.T) {
	_, srv, _ := newAdminTestApp(t)
	rec := doAdmin(t, srv, http.MethodGet, "/login", nil, nil, "")
	pp := rec.Header().Get("Permissions-Policy")
	if strings.Contains(pp, "camera=(self)") {
		t.Errorf("camera=(self) không cần cho admin: %q", pp)
	}
	if !strings.Contains(pp, "camera=()") {
		t.Errorf("phải là camera=(): %q", pp)
	}
}

// P2 #13: handleMe lấy trạng thái TOTP từ DB.
func TestHandleMeTOTPFromDB(t *testing.T) {
	app, srv, _ := newAdminTestApp(t)
	cookie, csrf := loginAdmin(t, srv, "admin", "matkhau123")

	// Env trống nhưng DB có TOTP → phải báo true.
	app.cfg.AdminTOTPSecret = ""
	_, _ = srv.store.db.Exec(`UPDATE admin_users SET totp_secret = 'ABCDEF' WHERE username = 'admin'`)

	rec := doAdmin(t, srv, http.MethodGet, "/api/admin/me", nil, cookie, csrf)
	if !strings.Contains(rec.Body.String(), `"totp":true`) {
		t.Errorf("totp phải lấy từ DB: %s", rec.Body.String())
	}
}

// P2 #12: MaxAge cookie theo thời hạn thật.
func TestSessionCookieMaxAgeMatchesExpiry(t *testing.T) {
	_, srv, _ := newAdminTestApp(t)
	body, _ := json.Marshal(map[string]string{"username": "admin", "password": "matkhau123"})
	req := httptest.NewRequest(http.MethodPost, "/api/admin/login", strings.NewReader(string(body)))
	req.RemoteAddr = "203.0.113.5:1"
	rec := httptest.NewRecorder()
	srv.routes().ServeHTTP(rec, req)

	for _, c := range rec.Result().Cookies() {
		if c.Name != AdminCookieName {
			continue
		}
		if c.MaxAge <= 0 {
			t.Fatalf("MaxAge phải > 0, nhận %d", c.MaxAge)
		}
		ttl := int(srv.cfg.AdminSessionTTL.Seconds())
		if c.MaxAge > ttl {
			t.Errorf("MaxAge %d dài hơn TTL %d", c.MaxAge, ttl)
		}
		// Sai số 10 giây cho phép khi test chạy chậm.
		if ttl-c.MaxAge > 10 {
			t.Errorf("MaxAge %d lệch quá TTL %d", c.MaxAge, ttl)
		}
		if !c.HttpOnly || !c.Secure || c.SameSite != http.SameSiteStrictMode {
			t.Errorf("cookie thiếu cờ bảo mật: %+v", c)
		}
		return
	}
	t.Fatal("không thấy cookie phiên")
}

// EnsureAdminUser: không ghi đè mật khẩu đã đổi qua UI (env vẫn hash cũ).
func TestEnsureAdminUserDoesNotOverwriteUIPassword(t *testing.T) {
	app, srv, envHash := newAdminTestApp(t)
	srv.cfg.AdminForceReset = false
	app.cfg.AdminForceReset = false

	// Admin đổi mật khẩu qua UI → DB có hash mới, env vẫn hash cũ.
	if err := srv.auth.ChangePassword(1, "matkhau123", "matkhaumoi123", time.Now()); err != nil {
		t.Fatal(err)
	}
	// Khởi động lại (gọi EnsureAdminUser) — KHÔNG được reset về envHash.
	if err := srv.auth.EnsureAdminUser(); err != nil {
		t.Fatal(err)
	}

	u, _ := srv.auth.adminByUsername("admin")
	if u.PasswordHash == envHash {
		t.Fatal("EnsureAdminUser đã ghi đè mật khẩu UI bằng hash env")
	}
	if !VerifyPassword("matkhaumoi123", u.PasswordHash) {
		t.Error("mật khẩu mới (UI) phải còn hiệu lực sau restart")
	}
}

// ADMIN_FORCE_PASSWORD_RESET=1 → đồng bộ hash env (khôi phục khi quên mật khẩu).
func TestEnsureAdminUserForceReset(t *testing.T) {
	app, srv, envHash := newAdminTestApp(t)
	_, _ = srv.store.db.Exec(`UPDATE admin_users SET password_hash = 'x' WHERE username='admin'`)

	app.cfg.AdminForceReset = true
	srv.cfg.AdminForceReset = true
	if err := srv.auth.EnsureAdminUser(); err != nil {
		t.Fatal(err)
	}
	u, _ := srv.auth.adminByUsername("admin")
	if u.PasswordHash != envHash {
		t.Error("force reset phải đưa hash về env")
	}
}

func TestSyncStatusRedactsQuery(t *testing.T) {
	if got := redactURL("https://hub.example.com/api?secret=abc"); got != "https://hub.example.com/api?…" {
		t.Errorf("redactURL = %q", got)
	}
	if got := redactURL("https://hub.example.com"); got != "https://hub.example.com" {
		t.Errorf("redactURL không có query = %q", got)
	}
}
