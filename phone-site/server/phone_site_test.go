package main

import (
	"context"
	"encoding/json"
	"net/http"
	"net/http/httptest"
	"os"
	"path/filepath"
	"strings"
	"testing"
	"time"
)

// newTestApp dựng App với SQLite trong thư mục tạm và Telegram DRY_RUN.
func newTestApp(t *testing.T) *App {
	t.Helper()
	dir := t.TempDir()
	cfg := &Config{
		ListenAddr:   "127.0.0.1:0",
		StaticDir:    filepath.Join(dir, "public"),
		DataDir:      filepath.Join(dir, "data"),
		LogDir:       filepath.Join(dir, "logs"),
		OwnerChatID:  "1111",
		AdminIDs:     map[string]struct{}{"1111": {}},
		SyncSecret:   "s3cret",
		BusyTimeout:  180 * time.Second,
		TimeZone:     "Asia/Ho_Chi_Minh",
		Location:     time.FixedZone("ICT", 7*3600),
		SiteURL:      "https://example.test",
		DryRun:       true,
		TrustProxy:   true,
		TelegramMode: "off",
		TelegramAPI:  "https://api.telegram.org",
		TickInterval: 30 * time.Second,
		SessionTTL:   24 * time.Hour,
		MaxBodyBytes: 1 << 20,
		MaxMsgLen:    2000,
		LogMaxBytes:  1 << 20,
		Version:      "test",
	}
	cfg.AdminIDs["1111"] = struct{}{}
	if err := os.MkdirAll(cfg.DataDir, 0o700); err != nil {
		t.Fatal(err)
	}
	if err := os.MkdirAll(cfg.LogDir, 0o700); err != nil {
		t.Fatal(err)
	}

	store, err := OpenStore(cfg.DataDir)
	if err != nil {
		t.Fatal(err)
	}
	t.Cleanup(func() { store.Close() })

	tg := NewTelegramClient(cfg) // không có token → Enabled()=false
	app := &App{
		cfg:            cfg,
		store:          store,
		tg:             tg,
		chat:           NewChatService(cfg, store, tg),
		remind:         NewReminderService(cfg, store, tg, NewMailer(cfg.SMTP)),
		restart:        NewRestartService(cfg, store),
		sessionLimiter: newRateLimiter(1000, time.Hour),
		messageLimiter: newRateLimiter(1000, time.Minute),
		startedAt:      time.Now(),
		subs:           map[string]map[chan ChatMessage]struct{}{},
	}
	app.remind.sender = &fakeSender{telegram: true}
	return app
}

// fakeSender giả lập kênh gửi để test logic nhắc việc offline.
type fakeSender struct {
	telegram  bool
	email     bool
	tgCalls   int
	mailCalls int
	failTG    bool
}

func (f *fakeSender) TelegramReady() bool { return f.telegram }
func (f *fakeSender) EmailReady() bool    { return f.email }

func (f *fakeSender) SendTelegram(ctx context.Context, chatID string, t Task, kind string) error {
	f.tgCalls++
	if f.failTG {
		return errFakeSend
	}
	return nil
}

func (f *fakeSender) SendEmail(to, subject, htmlBody, plainBody string) error {
	f.mailCalls++
	if f.failTG {
		return errFakeSend
	}
	return nil
}

var errFakeSend = &fakeError{}

type fakeError struct{}

func (e *fakeError) Error() string { return "lỗi gửi giả lập" }

func TestSyncIdempotentAndSnapshot(t *testing.T) {
	app := newTestApp(t)

	body := `{"snapshot":false,"tasks":[
		{"id":1,"user_id":7,"title":"Soạn đề","status":"pending",
		 "due_at":"2026-12-07T09:00:00+07:00","remind_at":"2026-12-07T08:30:00+07:00",
		 "channels":[{"kind":"telegram","address":"1111"}]},
		{"id":2,"user_id":7,"title":"Chấm bài","status":"pending"}
	],"deleted_ids":[]}`

	call := func() *httptest.ResponseRecorder {
		req := httptest.NewRequest(http.MethodPost, "/api/tasks/sync", strings.NewReader(body))
		req.Header.Set("X-Sync-Secret", "s3cret")
		rec := httptest.NewRecorder()
		app.HandleSync(rec, req)
		return rec
	}

	first := call()
	if first.Code != http.StatusOK {
		t.Fatalf("lần 1: %d %s", first.Code, first.Body.String())
	}
	second := call()
	if second.Code != http.StatusOK {
		t.Fatalf("lần 2 (idempotent): %d %s", second.Code, second.Body.String())
	}

	var res SyncResponse
	if err := json.Unmarshal(second.Body.Bytes(), &res); err != nil {
		t.Fatal(err)
	}
	if res.Total != 2 || res.Upserted != 2 {
		t.Fatalf("mong đợi 2 task, nhận %+v", res)
	}

	// snapshot=true xoá task không còn trong danh sách
	snap := `{"snapshot":true,"tasks":[{"id":1,"title":"Soạn đề","status":"pending"}],"deleted_ids":[]}`
	req := httptest.NewRequest(http.MethodPost, "/api/tasks/sync", strings.NewReader(snap))
	req.Header.Set("X-Sync-Secret", "s3cret")
	rec := httptest.NewRecorder()
	app.HandleSync(rec, req)
	if rec.Code != http.StatusOK {
		t.Fatalf("snapshot: %d %s", rec.Code, rec.Body.String())
	}
	var snapRes SyncResponse
	_ = json.Unmarshal(rec.Body.Bytes(), &snapRes)
	if snapRes.Total != 1 {
		t.Fatalf("snapshot phải còn 1 task, nhận %d", snapRes.Total)
	}
}

func TestSyncRejectsBadSecret(t *testing.T) {
	app := newTestApp(t)
	req := httptest.NewRequest(http.MethodPost, "/api/tasks/sync", strings.NewReader(`{"tasks":[]}`))
	req.Header.Set("X-Sync-Secret", "sai")
	rec := httptest.NewRecorder()
	app.HandleSync(rec, req)
	if rec.Code != http.StatusUnauthorized {
		t.Fatalf("mong đợi 401, nhận %d", rec.Code)
	}
}

func TestReminderSentOnlyOnce(t *testing.T) {
	app := newTestApp(t)
	now := time.Now()
	due := now.Add(-2 * time.Hour).Unix()
	remind := now.Add(-1 * time.Hour).Unix()

	_, _, err := app.store.UpsertTasks([]Task{{
		ID: 10, Title: "Nộp báo cáo", Status: "pending",
		DueAt: &due, RemindAt: &remind, RemindLead: 30,
		Channels: []Channel{{Kind: "telegram", Address: "1111"}},
	}}, nil, true)
	if err != nil {
		t.Fatal(err)
	}

	app.cfg.DryRun = false // phải ghi log thật thì mới kiểm chứng được chống trùng

	res, err := app.remind.RunOnce(context.Background(), 50)
	if err != nil {
		t.Fatal(err)
	}
	if res.Sent != 2 { // 1 nhắc + 1 quá hạn
		t.Fatalf("lượt 1 mong đợi sent=2, nhận %+v", res)
	}

	res2, err := app.remind.RunOnce(context.Background(), 50)
	if err != nil {
		t.Fatal(err)
	}
	if res2.Sent != 0 || res2.Failed != 0 {
		t.Fatalf("không được gửi trùng, nhận %+v", res2)
	}
}

func TestDryRunDoesNotPoisonNotificationLog(t *testing.T) {
	app := newTestApp(t)
	app.cfg.DryRun = true
	now := time.Now()
	due := now.Add(-2 * time.Hour).Unix()

	_, _, err := app.store.UpsertTasks([]Task{{
		ID: 12, Title: "Việc dry-run", Status: "pending", DueAt: &due,
		Channels: []Channel{{Kind: "telegram", Address: "1111"}},
	}}, nil, true)
	if err != nil {
		t.Fatal(err)
	}

	if _, err := app.remind.RunOnce(context.Background(), 50); err != nil {
		t.Fatal(err)
	}
	items, _ := app.store.NotificationsSince(time.Unix(0, 0), 100)
	if len(items) != 0 {
		t.Fatalf("DRY_RUN không được ghi notification, nhận %d", len(items))
	}

	// Tắt dry-run: task vẫn phải được gửi thật.
	app.cfg.DryRun = false
	res, err := app.remind.RunOnce(context.Background(), 50)
	if err != nil {
		t.Fatal(err)
	}
	// Task này chỉ có due_at nên chỉ có nhắc quá hạn.
	if res.Sent != 1 {
		t.Fatalf("sau khi tắt DRY_RUN phải gửi được, nhận %+v", res)
	}
}

func TestReminderFailureRetryCap(t *testing.T) {
	app := newTestApp(t)
	app.cfg.DryRun = false
	app.remind.sender = &fakeSender{telegram: true, failTG: true} // mọi lần gửi đều lỗi
	now := time.Now()
	due := now.Add(-2 * time.Hour).Unix()

	_, _, err := app.store.UpsertTasks([]Task{{
		ID: 11, Title: "Việc lỗi", Status: "pending",
		DueAt: &due, Channels: []Channel{{Kind: "telegram", Address: "1111"}},
	}}, nil, true)
	if err != nil {
		t.Fatal(err)
	}

	for i := 0; i < 7; i++ {
		if _, err := app.remind.RunOnce(context.Background(), 50); err != nil {
			t.Fatal(err)
		}
	}
	items, err := app.store.NotificationsSince(time.Unix(0, 0), 1000)
	if err != nil {
		t.Fatal(err)
	}
	failed := 0
	for _, n := range items {
		if n.Status == "failed" {
			failed++
		}
	}
	if failed != 5 {
		t.Fatalf("phải dừng sau 5 lần failed, nhận %d", failed)
	}
}

func TestChatTimeoutAndLateReply(t *testing.T) {
	app := newTestApp(t)
	ctx := context.Background()

	sid, err := app.chat.CreateSession(ctx, time.Now())
	if err != nil {
		t.Fatal(err)
	}
	sess, _ := app.chat.GetSession(sid)

	if err := app.chat.PostUserMessage(ctx, sess, "Xin chào", time.Now()); err != nil {
		t.Fatal(err)
	}

	// Giả lập quá hạn: busy_until trong quá khứ.
	if err := app.store.SetSessionWaiting(sid, time.Now(), time.Now().Add(-time.Second)); err != nil {
		t.Fatal(err)
	}
	n, err := app.chat.SweepTimeouts(time.Now())
	if err != nil {
		t.Fatal(err)
	}
	if n != 1 {
		t.Fatalf("mong đợi 1 phiên chuyển admin_busy, nhận %d", n)
	}
	sess, _ = app.chat.GetSession(sid)
	if got := app.chat.StatusOf(sess, time.Now()); got != "admin_busy" {
		t.Fatalf("status mong đợi admin_busy, nhận %q", got)
	}

	// Admin trả lời muộn: web vẫn phải nhận.
	if err := app.chat.HandleAdminReply(ctx, sid, "Admin đây, xin lỗi đã chậm", time.Now()); err != nil {
		t.Fatal(err)
	}
	msgs, err := app.store.MessagesSince(sid, 0, 100)
	if err != nil {
		t.Fatal(err)
	}
	found := false
	for _, m := range msgs {
		if m.Role == "admin" && strings.Contains(m.Text, "xin lỗi") {
			found = true
		}
	}
	if !found {
		t.Fatal("không nhận được tin admin trả lời muộn")
	}
	sess, _ = app.chat.GetSession(sid)
	if got := app.chat.StatusOf(sess, time.Now()); got != "answered" {
		t.Fatalf("status mong đợi answered, nhận %q", got)
	}
}

func TestTelegramReplyRouting(t *testing.T) {
	app := newTestApp(t)
	sid, _ := app.chat.CreateSession(context.Background(), time.Now())

	if err := app.store.LinkTelegram(777, sid, "user"); err != nil {
		t.Fatal(err)
	}
	got, err := app.chat.FindSessionByTelegramReply(777)
	if err != nil {
		t.Fatal(err)
	}
	if got != sid {
		t.Fatalf("map reply sai: %q != %q", got, sid)
	}
	if other, _ := app.chat.FindSessionByTelegramReply(999); other != "" {
		t.Fatalf("message_id không tồn tại phải trả rỗng, nhận %q", other)
	}
}

func TestParseReplyCommand(t *testing.T) {
	sid := "0b7c5f2a-1c2d-4e5f-8a9b-0c1d2e3f4a5b"

	cases := []struct {
		in      string
		wantSID string
		wantTxt string
		wantOK  bool
	}{
		{"/reply " + sid + " nội dung", sid, "nội dung", true},
		{"/reply nội dung không có id", "", "nội dung không có id", true},
		{"/reply@" + "MyBot " + sid + " xin chào", sid, "xin chào", true},
		{"/status", "", "", false},
		{"chữ thường", "", "", false},
	}
	for _, c := range cases {
		sidOut, txt, ok := ParseReplyCommand(c.in)
		if ok != c.wantOK || txt != c.wantTxt || (c.wantSID != "" && sidOut != c.wantSID) {
			t.Errorf("ParseReplyCommand(%q) = (%q,%q,%v), mong (%q,%q,%v)",
				c.in, sidOut, txt, ok, c.wantSID, c.wantTxt, c.wantOK)
		}
	}
}

func TestSessionIDValidation(t *testing.T) {
	id, err := NewSessionID()
	if err != nil {
		t.Fatal(err)
	}
	if !looksLikeSessionID(id) {
		t.Fatalf("UUID sinh ra không hợp lệ: %q", id)
	}
	for _, bad := range []string{"", "abc", strings.Repeat("a", 36), "../../etc/passwd",
		"0b7c5f2a-1c2d-4e5f-8a9b-0c1d2e3f4a5Z"} {
		if looksLikeSessionID(bad) {
			t.Errorf("chuỗi xấu bị chấp nhận: %q", bad)
		}
	}
}

func TestRateLimitPerIP(t *testing.T) {
	app := newTestApp(t)
	app.sessionLimiter = newRateLimiter(2, time.Hour)

	req := httptest.NewRequest(http.MethodPost, "/api/chat/session", strings.NewReader("{}"))
	req.RemoteAddr = "203.0.113.9:5555"

	for i := 0; i < 2; i++ {
		rec := httptest.NewRecorder()
		app.handleSession(rec, req)
		if rec.Code != http.StatusOK {
			t.Fatalf("lần %d phải 200, nhận %d", i+1, rec.Code)
		}
	}
	rec := httptest.NewRecorder()
	app.handleSession(rec, req)
	if rec.Code != http.StatusTooManyRequests {
		t.Fatalf("lần 3 phải 429, nhận %d", rec.Code)
	}
}

func TestClientIPHonoursTrustProxy(t *testing.T) {
	app := newTestApp(t)
	req := httptest.NewRequest(http.MethodGet, "/", nil)
	req.RemoteAddr = "127.0.0.1:1234"
	req.Header.Set("CF-Connecting-IP", "198.51.100.7")

	if got := app.clientIP(req); got != "198.51.100.7" {
		t.Fatalf("TRUST_PROXY=true phải đọc CF-Connecting-IP, nhận %q", got)
	}
	app.cfg.TrustProxy = false
	if got := app.clientIP(req); got != "127.0.0.1" {
		t.Fatalf("TRUST_PROXY=false phải dùng RemoteAddr, nhận %q", got)
	}
}

func TestRestartTwoStep(t *testing.T) {
	app := newTestApp(t)
	app.cfg.AllowRestart = true
	app.cfg.RestartCmd = []string{"/bin/sh", "-c", "rm -rf /"}

	now := time.Now()
	token, err := app.restart.Request("sess", now)
	if err != nil {
		t.Fatal(err)
	}
	if _, ok := app.restart.Consume("token-sai", now); ok {
		t.Fatal("token sai không được chấp nhận")
	}
	// Chưa tiêu thụ thì chưa được chạy.
	if sid, ok := app.restart.Consume(token, now); !ok || sid != "sess" {
		t.Fatalf("token đúng phải được chấp nhận kèm session, nhận (%q,%v)", sid, ok)
	}
	// Dùng lại lần 2 phải fail (một lần dùng).
	if _, ok := app.restart.Consume(token, now); ok {
		t.Fatal("token không được dùng lại")
	}

	// Hết hạn sau 2 phút.
	token2, _ := app.restart.Request("sess", now)
	if _, ok := app.restart.Consume(token2, now.Add(3*time.Minute)); ok {
		t.Fatal("token hết hạn không được chấp nhận")
	}

	// DRY_RUN=1 → Execute không làm gì.
	app.cfg.DryRun = true
	if err := app.restart.Execute(context.Background()); err != nil {
		t.Fatalf("dry-run không được lỗi: %v", err)
	}
}

func TestRestartRejectsNonAllowlistedBinary(t *testing.T) {
	app := newTestApp(t)
	app.cfg.AllowRestart = true
	app.cfg.DryRun = false
	app.cfg.RestartCmd = []string{"/bin/sh", "-c", "echo pwned"}
	app.cfg.RestartAllow = map[string]struct{}{"phone-site": {}}

	if err := app.restart.Execute(context.Background()); err == nil {
		t.Fatal("phải từ chối binary ngoài allowlist")
	}
}

func TestSecurityHeadersAndCSP(t *testing.T) {
	app := newTestApp(t)
	// Không cần static dir thật cho test header.
	dir := t.TempDir()
	app.cfg.StaticDir = dir
	if err := os.WriteFile(filepath.Join(dir, "index.html"), []byte("<h1>ok</h1>"), 0o644); err != nil {
		t.Fatal(err)
	}

	rec := httptest.NewRecorder()
	app.routes().ServeHTTP(rec, httptest.NewRequest(http.MethodGet, "/", nil))

	csp := rec.Header().Get("Content-Security-Policy")
	if !strings.Contains(csp, "script-src 'self'") || strings.Contains(csp, "unsafe-inline") {
		t.Fatalf("CSP không đủ chặt: %q", csp)
	}
	if rec.Header().Get("X-Content-Type-Options") != "nosniff" {
		t.Fatal("thiếu X-Content-Type-Options")
	}
	if rec.Header().Get("X-Frame-Options") != "DENY" {
		t.Fatal("thiếu X-Frame-Options")
	}
}

func TestStaticPathTraversalBlocked(t *testing.T) {
	app := newTestApp(t)
	dir := t.TempDir()
	app.cfg.StaticDir = dir

	rec := httptest.NewRecorder()
	app.routes().ServeHTTP(rec, httptest.NewRequest(http.MethodGet, "/../server/config.go", nil))
	if rec.Code == http.StatusOK {
		t.Fatalf("path traversal phải bị chặn, nhận %d", rec.Code)
	}
}

func TestStaticDotfileBlocked(t *testing.T) {
	app := newTestApp(t)
	dir := t.TempDir()
	app.cfg.StaticDir = dir
	if err := os.WriteFile(filepath.Join(dir, ".env"), []byte("BOT_TOKEN=secret"), 0o600); err != nil {
		t.Fatal(err)
	}
	if err := os.MkdirAll(filepath.Join(dir, ".git"), 0o755); err != nil {
		t.Fatal(err)
	}
	if err := os.WriteFile(filepath.Join(dir, ".git", "config"), []byte("x"), 0o644); err != nil {
		t.Fatal(err)
	}

	for _, path := range []string{"/.env", "/.git/config"} {
		rec := httptest.NewRecorder()
		app.routes().ServeHTTP(rec, httptest.NewRequest(http.MethodGet, path, nil))
		if rec.Code != http.StatusNotFound {
			t.Errorf("%s phải 404, nhận %d", path, rec.Code)
		}
	}
}

func TestSyncSecretTimingSafePath(t *testing.T) {
	app := newTestApp(t)
	app.cfg.SyncSecret = ""

	req := httptest.NewRequest(http.MethodPost, "/api/tasks/sync", strings.NewReader(`{}`))
	rec := httptest.NewRecorder()
	app.HandleSync(rec, req)
	if rec.Code != http.StatusServiceUnavailable {
		t.Fatalf("thiếu SYNC_SECRET phải trả 503, nhận %d", rec.Code)
	}
}

func TestMarkNotificationSentIsIdempotent(t *testing.T) {
	app := newTestApp(t)
	at := time.Now()
	for i := 0; i < 3; i++ {
		if _, err := app.store.MarkNotificationSent(42, "telegram", at); err != nil {
			t.Fatal(err)
		}
	}
	items, _ := app.store.NotificationsSince(time.Unix(0, 0), 100)
	if len(items) != 1 {
		t.Fatalf("import mốc đã-gửi phải idempotent, nhận %d bản ghi", len(items))
	}
}

// newTestAppWithCamSeed như newTestApp nhưng seed camera trỏ tới CAM_CMD_FILE
// trong thư mục tạm (để test start/stop thấy đúng tệp).
func newTestAppWithCamSeed(t *testing.T) *App {
	t.Helper()
	dir := t.TempDir()
	cmdFile := filepath.Join(dir, "cam.cmd")
	cfg := &Config{
		ListenAddr:   "127.0.0.1:0",
		StaticDir:    filepath.Join(dir, "public"),
		DataDir:      filepath.Join(dir, "data"),
		LogDir:       filepath.Join(dir, "logs"),
		OwnerChatID:  "1111",
		AdminIDs:     map[string]struct{}{"1111": {}},
		SyncSecret:   "s3cret",
		BusyTimeout:  180 * time.Second,
		TimeZone:     "Asia/Ho_Chi_Minh",
		Location:     time.FixedZone("ICT", 7*3600),
		SiteURL:      "https://example.test",
		DryRun:       true,
		TrustProxy:   true,
		TelegramMode: "off",
		TelegramAPI:  "https://api.telegram.org",
		TickInterval: 30 * time.Second,
		SessionTTL:   24 * time.Hour,
		MaxBodyBytes: 1 << 20,
		MaxMsgLen:    2000,
		LogMaxBytes:  1 << 20,
		Version:      "test",
		CamCmdFile:   cmdFile,
		CamPort:      8082,
	}
	if err := os.MkdirAll(cfg.DataDir, 0o700); err != nil {
		t.Fatal(err)
	}
	if err := os.MkdirAll(cfg.LogDir, 0o700); err != nil {
		t.Fatal(err)
	}

	store, err := OpenStore(cfg.DataDir, WithCameraSeed(cfg.CamCmdFile, "http://127.0.0.1:8082"))
	if err != nil {
		t.Fatal(err)
	}
	t.Cleanup(func() { store.Close() })

	tg := NewTelegramClient(cfg)
	app := &App{
		cfg:            cfg,
		store:          store,
		tg:             tg,
		chat:           NewChatService(cfg, store, tg),
		remind:         NewReminderService(cfg, store, tg, NewMailer(cfg.SMTP)),
		restart:        NewRestartService(cfg, store),
		sessionLimiter: newRateLimiter(1000, time.Hour),
		messageLimiter: newRateLimiter(1000, time.Minute),
		startedAt:      time.Now(),
		subs:           map[string]map[chan ChatMessage]struct{}{},
	}
	app.remind.sender = &fakeSender{telegram: true}
	return app
}
