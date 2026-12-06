package main

import (
	"context"
	"encoding/json"
	"errors"
	"flag"
	"fmt"
	"net/http"
	"os"
	"os/signal"
	"path/filepath"
	"runtime/debug"
	"strings"
	"sync"
	"syscall"
	"time"
)

// App gom toàn bộ phụ thuộc của HTTP layer.
type App struct {
	cfg     *Config
	store   *Store
	tg      *TelegramClient
	chat    *ChatService
	remind  *ReminderService
	restart *RestartService
	auth    *AuthService
	admin   *AdminServer

	sessionLimiter *rateLimiter
	messageLimiter *rateLimiter

	startedAt time.Time

	// subscribers cho SSE: sessionID -> channel
	subMu sync.RWMutex
	subs  map[string]map[chan ChatMessage]struct{}
}

func main() {
	var (
		onceFlag    = flag.Bool("once", false, "chạy một lượt nhắc việc rồi thoát (test gửi nhắc)")
		envFile     = flag.String("env", "", "đường dẫn tệp .env (mặc định: ./.env nếu có)")
		versionFlag = flag.Bool("version", false, "in phiên bản rồi thoát")
		checkFlag   = flag.Bool("check", false, "kiểm tra cấu hình và thoát")
		hashFlag    = flag.Bool("hash-password", false, "đọc mật khẩu từ stdin, in hash argon2id rồi thoát")
	)
	flag.Parse()

	if *hashFlag {
		runHashPassword()
		return
	}

	if *versionFlag {
		fmt.Println("phone-site", buildVersion())
		return
	}

	envPath := *envFile
	if envPath == "" {
		if _, err := os.Stat(".env"); err == nil {
			envPath = ".env"
		}
	}

	cfg, err := LoadConfig(envPath)
	if err != nil {
		fmt.Fprintln(os.Stderr, "cấu hình lỗi:", err)
		os.Exit(1)
	}
	cfg.Version = buildVersion()

	logw, err := setupLogging(cfg)
	if err != nil {
		fmt.Fprintln(os.Stderr, "log lỗi:", err)
	}
	if logw != nil {
		defer logw.Close()
	}

	if !*checkFlag {
		if cfg.TZFallback {
			logf("CẢNH BÁO: không nạp được tzdata cho %q, dùng UTC+7 cố định", cfg.TimeZone)
		}
		for _, w := range cfg.Warnings() {
			logf("CẢNH BÁO: %s", w)
		}
	}

	store, err := OpenStore(cfg.DataDir, WithCameraSeed(cfg.CamCmdFile,
		fmt.Sprintf("http://127.0.0.1:%d", cfg.CamPort)))
	if err != nil {
		logf("mở SQLite thất bại: %v", err)
		os.Exit(1)
	}
	defer store.Close()

	tg := NewTelegramClient(cfg)
	app := &App{
		cfg:            cfg,
		store:          store,
		tg:             tg,
		chat:           NewChatService(cfg, store, tg),
		remind:         NewReminderService(cfg, store, tg, NewMailer(cfg.SMTP)),
		restart:        NewRestartService(cfg, store),
		sessionLimiter: newRateLimiter(cfg.RateSessionsPerHour, time.Hour),
		messageLimiter: newRateLimiter(cfg.RateMessagesPerMin, time.Minute),
		startedAt:      time.Now(),
		subs:           map[string]map[chan ChatMessage]struct{}{},
	}
	app.auth = NewAuthService(cfg, store)
	app.admin = NewAdminServer(cfg, store, app.auth)
	startedAtGlobal = app.startedAt

	if *checkFlag {
		runChecks(app)
		return
	}

	ctx, stop := signal.NotifyContext(context.Background(), syscall.SIGINT, syscall.SIGTERM)
	defer stop()

	if *onceFlag {
		res, err := app.remind.RunOnce(ctx, 50)
		if err != nil {
			logf("--once lỗi: %v", err)
			os.Exit(1)
		}
		fmt.Printf("sent=%d failed=%d\n", res.Sent, res.Failed)
		for _, d := range res.Detail {
			fmt.Println(" -", d)
		}
		return
	}

	app.run(ctx)
}

func (a *App) run(ctx context.Context) {
	logf("phone-site %s khởi động: listen=%s data=%s tz=%s dry_run=%v tg=%s",
		a.cfg.Version, a.cfg.ListenAddr, a.cfg.DataDir, a.cfg.TimeZone, a.cfg.DryRun, a.cfg.TelegramMode)

	var wg sync.WaitGroup

	// Scheduler nhắc việc
	wg.Add(1)
	go func() {
		defer wg.Done()
		a.schedulerLoop(ctx)
	}()

	// Sweeper timeout chat
	wg.Add(1)
	go func() {
		defer wg.Done()
		ticker := time.NewTicker(10 * time.Second)
		defer ticker.Stop()
		for {
			select {
			case <-ctx.Done():
				return
			case now := <-ticker.C:
				if _, err := a.chat.SweepTimeouts(now); err != nil {
					logf("sweep timeout lỗi: %v", err)
				}
			}
		}
	}()

	// Sync 2 chiều với hub (không ảnh hưởng scheduler nhắc việc).
	if a.admin.sync.Enabled() {
		wg.Add(1)
		go func() {
			defer wg.Done()
			a.admin.sync.Loop(ctx)
		}()
	}

	// Telegram polling
	if a.cfg.TelegramMode == "polling" {
		wg.Add(1)
		go func() {
			defer wg.Done()
			a.pollLoop(ctx)
		}()
	}

	srv := &http.Server{
		Addr:              a.cfg.ListenAddr,
		Handler:           a.routes(),
		ReadHeaderTimeout: 10 * time.Second,
		ReadTimeout:       30 * time.Second,
		WriteTimeout:      0, // SSE cần không timeout
		IdleTimeout:       120 * time.Second,
		MaxHeaderBytes:    64 << 10,
	}

	errCh := make(chan error, 2)
	go func() {
		if err := srv.ListenAndServe(); err != nil && !errors.Is(err, http.ErrServerClosed) {
			errCh <- err
		}
	}()

	// Admin listener riêng (chỉ khi bật và đã có hash mật khẩu).
	var adminSrv *http.Server
	if a.cfg.AdminEnabled {
		// Tài khoản admin từ env; nếu lỗi thì KHÔNG mở cổng (an toàn).
		if err := a.auth.EnsureAdminUser(); err != nil {
			logf("CẢNH BÁO: không tạo được tài khoản admin: %v — KHÔNG mở cổng %s",
				err, a.cfg.AdminListenAddr)
		} else {
			adminSrv = &http.Server{
				Addr:              a.cfg.AdminListenAddr,
				Handler:           a.admin.routes(),
				ReadHeaderTimeout: 10 * time.Second,
				ReadTimeout:       30 * time.Second,
				WriteTimeout:      0, // stream camera
				IdleTimeout:       120 * time.Second,
				MaxHeaderBytes:    32 << 10,
			}
			go func() {
				logf("admin console: http://%s (base=%s)", a.cfg.AdminListenAddr, a.cfg.AdminBaseURL)
				if err := adminSrv.ListenAndServe(); err != nil && !errors.Is(err, http.ErrServerClosed) {
					logf("admin server lỗi: %v", err)
					errCh <- err
				}
			}()
		}
	} else {
		logf("admin console TẮT (ADMIN_ENABLED=0 hoặc thiếu ADMIN_PASSWORD_HASH)")
	}

	exitCode := 0
	select {
	case err := <-errCh:
		logf("HTTP server lỗi: %v", err)
		exitCode = 1
	case <-ctx.Done():
		logf("nhận tín hiệu tắt, đóng server…")
	}

	shutdownCtx, cancel := context.WithTimeout(context.Background(), 10*time.Second)
	defer cancel()
	if err := srv.Shutdown(shutdownCtx); err != nil {
		logf("shutdown lỗi: %v", err)
	}
	if adminSrv != nil {
		if err := adminSrv.Shutdown(shutdownCtx); err != nil {
			logf("admin shutdown lỗi: %v", err)
		}
	}
	a.admin.cam.Close()
	wg.Wait()
	logf("đã dừng")
	if exitCode != 0 {
		os.Exit(exitCode)
	}
}

/* ---------------- Scheduler ---------------- */

func (a *App) schedulerLoop(ctx context.Context) {
	// Chờ nửa tick đầu để HTTP server kịp lên.
	select {
	case <-ctx.Done():
		return
	case <-time.After(3 * time.Second):
	}

	ticker := time.NewTicker(a.cfg.TickInterval)
	defer ticker.Stop()

	for {
		res, err := a.remind.RunOnce(ctx, 50)
		if err != nil {
			logf("scheduler lỗi: %v", err)
		} else if res.Sent > 0 || res.Failed > 0 {
			logf("scheduler: sent=%d failed=%d", res.Sent, res.Failed)
			for _, d := range res.Detail {
				logf("  %s", d)
			}
		}
		// Dọn phiên chat cũ mỗi lượt (rẻ).
		if n, err := a.store.PruneSessions(time.Now().Add(-a.cfg.SessionTTL)); err == nil && n > 0 {
			logf("dọn %d phiên chat hết hạn", n)
		}

		select {
		case <-ctx.Done():
			return
		case <-ticker.C:
		}
	}
}

/* ---------------- Telegram loop ---------------- */

func (a *App) pollLoop(ctx context.Context) {
	if !a.tg.Enabled() {
		return
	}
	if off, err := a.store.GetKV("tg_offset"); err == nil && off != "" {
		var v int64
		if _, err := fmt.Sscan(off, &v); err == nil {
			a.tg.SetOffset(v)
		}
	}
	onOffsetHook = func(v int64) { _ = a.store.SetKV("tg_offset", fmt.Sprint(v)) }

	// Cảnh báo nếu bot đã bị webhook chiếm.
	if url, err := a.tg.CheckWebhook(ctx); err != nil {
		logf("getWebhookInfo lỗi: %v", err)
	} else if url != "" {
		logf("CẢNH BÁO: bot đang có webhook %q — getUpdates sẽ trả 409. "+
			"Chạy deleteWebhook hoặc đặt TELEGRAM_MODE=webhook.", url)
	}

	for {
		err := a.tg.Poll(ctx, func(ctx context.Context, u tgUpdate) {
			a.handleUpdate(ctx, u)
		})
		if ctx.Err() != nil {
			return
		}
		if err != nil {
			logf("telegram poll dừng: %v", err)
		}
		select {
		case <-ctx.Done():
			return
		case <-time.After(5 * time.Second):
		}
	}
}

/* ---------------- HTTP ---------------- */

func (a *App) routes() http.Handler {
	mux := http.NewServeMux()

	// Trang quản trị KHÔNG tồn tại trên cổng công khai.
	mux.HandleFunc("/admin", func(w http.ResponseWriter, r *http.Request) {
		http.NotFound(w, r)
	})
	mux.HandleFunc("/admin/", func(w http.ResponseWriter, r *http.Request) {
		http.NotFound(w, r)
	})
	mux.HandleFunc("/cam/", func(w http.ResponseWriter, r *http.Request) {
		http.NotFound(w, r)
	})

	mux.HandleFunc("/healthz", a.handleHealth)
	mux.HandleFunc("/api/tasks/sync", a.HandleSync)
	mux.HandleFunc("/api/notifications", a.HandleNotifications)
	mux.HandleFunc("/api/chat/session", a.handleSession)
	mux.HandleFunc("/api/chat/messages", a.handleMessages)
	mux.HandleFunc("/api/chat/status", a.handleStatus)
	mux.HandleFunc("/api/chat/stream", a.handleStream)
	mux.HandleFunc("/telegram/webhook", a.handleTelegramWebhook)
	mux.HandleFunc("/webhook/telegram", a.handleTelegramWebhook)

	// File tĩnh: public/
	static := http.FileServer(http.Dir(a.cfg.StaticDir))
	mux.Handle("/", a.staticHandler(static))

	return a.withMiddleware(mux)
}

func (a *App) staticHandler(next http.Handler) http.Handler {
	return http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if r.Method != http.MethodGet && r.Method != http.MethodHead {
			http.Error(w, "method not allowed", http.StatusMethodNotAllowed)
			return
		}
		clean := filepath.Clean("/" + r.URL.Path)
		if strings.Contains(clean, "..") {
			http.NotFound(w, r)
			return
		}
		// Chặn truy cập tệp ẩn (.env, .git...) kể cả trong public/.
		for _, seg := range strings.Split(strings.Trim(clean, "/"), "/") {
			if strings.HasPrefix(seg, ".") && seg != ".well-known" {
				http.NotFound(w, r)
				return
			}
		}
		w.Header().Set("X-Content-Type-Options", "nosniff")
		next.ServeHTTP(w, r)
	})
}

func (a *App) handleHealth(w http.ResponseWriter, r *http.Request) {
	n, _ := a.store.TaskCount()
	writeJSON(w, http.StatusOK, map[string]any{
		"ok":         true,
		"version":    a.cfg.Version,
		"uptime_s":   int(time.Since(a.startedAt).Seconds()),
		"tasks":      n,
		"telegram":   a.cfg.TelegramMode,
		"dry_run":    a.cfg.DryRun,
		"server_now": time.Now().In(a.cfg.Location).Format(time.RFC3339),
	})
}

/* ---------------- Chat API ---------------- */

func (a *App) handleSession(w http.ResponseWriter, r *http.Request) {
	if r.Method != http.MethodPost {
		writeJSON(w, http.StatusMethodNotAllowed, map[string]any{"ok": false, "error": "POST only"})
		return
	}
	ip := a.clientIP(r)
	if !a.sessionLimiter.Allow(ip, time.Now()) {
		writeJSON(w, http.StatusTooManyRequests, map[string]any{
			"ok": false, "error": "Bạn đã tạo quá nhiều phiên. Vui lòng thử lại sau.",
		})
		return
	}

	now := time.Now()
	id, err := a.chat.CreateSession(r.Context(), now)
	if err != nil {
		logf("tạo session lỗi: %v", err)
		writeJSON(w, http.StatusInternalServerError, map[string]any{"ok": false, "error": "không tạo được phiên"})
		return
	}
	writeJSON(w, http.StatusOK, map[string]any{
		"ok": true, "session_id": id, "expires_at": now.Add(a.cfg.SessionTTL).Format(time.RFC3339),
	})
}

type postMessageReq struct {
	SessionID string `json:"session_id"`
	Text      string `json:"text"`
}

func (a *App) handleMessages(w http.ResponseWriter, r *http.Request) {
	switch r.Method {
	case http.MethodPost:
		a.postMessage(w, r)
	case http.MethodGet:
		a.getMessages(w, r)
	default:
		writeJSON(w, http.StatusMethodNotAllowed, map[string]any{"ok": false, "error": "GET or POST only"})
	}
}

func (a *App) postMessage(w http.ResponseWriter, r *http.Request) {
	var req postMessageReq
	if !a.decodeJSON(w, r, &req) {
		return
	}
	session, ok := a.requireSession(w, req.SessionID)
	if !ok {
		return
	}

	if !a.messageLimiter.Allow(session.ID+":"+a.clientIP(r), time.Now()) {
		writeJSON(w, http.StatusTooManyRequests, map[string]any{
			"ok": false, "error": "Bạn gửi hơi nhanh. Vui lòng chờ vài giây.",
		})
		return
	}

	now := time.Now()
	if err := a.chat.PostUserMessage(r.Context(), session, req.Text, now); err != nil {
		switch {
		case errors.Is(err, ErrEmptyMessage), errors.Is(err, ErrMessageTooLong):
			writeJSON(w, http.StatusUnprocessableEntity, map[string]any{"ok": false, "error": err.Error()})
		default:
			logf("postMessage lỗi: %v", err)
			writeJSON(w, http.StatusInternalServerError, map[string]any{"ok": false, "error": "không lưu được tin nhắn"})
		}
		return
	}

	writeJSON(w, http.StatusOK, map[string]any{
		"ok":         true,
		"status":     a.chat.StatusOf(session, now),
		"busy_until": now.Add(a.cfg.BusyTimeout).In(a.cfg.Location).Format(time.RFC3339),
	})
}

func (a *App) getMessages(w http.ResponseWriter, r *http.Request) {
	session, ok := a.requireSession(w, r.URL.Query().Get("session_id"))
	if !ok {
		return
	}
	var since int64
	fmt.Sscan(r.URL.Query().Get("since"), &since)

	msgs, err := a.store.MessagesSince(session.ID, since, 200)
	if err != nil {
		writeJSON(w, http.StatusInternalServerError, map[string]any{"ok": false, "error": "không đọc được tin nhắn"})
		return
	}
	_ = a.store.TouchSession(session.ID, time.Now())

	now := time.Now()
	out := make([]map[string]any, 0, len(msgs))
	for _, m := range msgs {
		out = append(out, map[string]any{
			"id": m.ID, "role": m.Role, "text": m.Text,
			"ts": time.UnixMilli(m.TS).In(a.cfg.Location).Format(time.RFC3339),
		})
	}
	writeJSON(w, http.StatusOK, map[string]any{
		"ok":         true,
		"status":     a.chat.StatusOf(session, now),
		"busy_until": busyUntil(session, a.cfg),
		"messages":   out,
	})
}

func (a *App) handleStatus(w http.ResponseWriter, r *http.Request) {
	session, ok := a.requireSession(w, r.URL.Query().Get("session_id"))
	if !ok {
		return
	}
	writeJSON(w, http.StatusOK, map[string]any{
		"ok":         true,
		"status":     a.chat.StatusOf(session, time.Now()),
		"busy_until": busyUntil(session, a.cfg),
	})
}

func busyUntil(s *Session, cfg *Config) string {
	if s.BusyUntil <= 0 {
		return ""
	}
	return time.Unix(s.BusyUntil, 0).In(cfg.Location).Format(time.RFC3339)
}

func (a *App) requireSession(w http.ResponseWriter, id string) (*Session, bool) {
	if !looksLikeSessionID(strings.ToLower(strings.TrimSpace(id))) {
		writeJSON(w, http.StatusBadRequest, map[string]any{"ok": false, "error": "session_id không hợp lệ"})
		return nil, false
	}
	s, err := a.store.GetSession(strings.ToLower(id))
	if err != nil {
		writeJSON(w, http.StatusInternalServerError, map[string]any{"ok": false, "error": "lỗi đọc phiên"})
		return nil, false
	}
	if s == nil {
		writeJSON(w, http.StatusNotFound, map[string]any{"ok": false, "error": "phiên không tồn tại hoặc đã hết hạn"})
		return nil, false
	}
	if time.Since(time.Unix(s.LastSeen, 0)) > a.cfg.SessionTTL {
		writeJSON(w, http.StatusGone, map[string]any{"ok": false, "error": "phiên đã hết hạn"})
		return nil, false
	}
	return s, true
}

/* ---------------- SSE ---------------- */

func (a *App) handleStream(w http.ResponseWriter, r *http.Request) {
	session, ok := a.requireSession(w, r.URL.Query().Get("session_id"))
	if !ok {
		return
	}
	flusher, ok := w.(http.Flusher)
	if !ok {
		http.Error(w, "streaming không hỗ trợ", http.StatusInternalServerError)
		return
	}

	w.Header().Set("Content-Type", "text/event-stream")
	w.Header().Set("Cache-Control", "no-store")
	w.Header().Set("X-Accel-Buffering", "no")
	w.WriteHeader(http.StatusOK)

	ch := make(chan ChatMessage, 16)
	a.addSubscriber(session.ID, ch)
	defer a.removeSubscriber(session.ID, ch)

	// Gửi backlog để client không mất tin khi mở stream muộn.
	var since int64
	fmt.Sscan(r.URL.Query().Get("since"), &since)
	if backlog, err := a.store.MessagesSince(session.ID, since, 100); err == nil {
		for _, m := range backlog {
			writeSSE(w, "message", map[string]any{
				"id": m.ID, "role": m.Role, "text": m.Text,
				"ts": time.UnixMilli(m.TS).In(a.cfg.Location).Format(time.RFC3339),
			})
		}
	}
	writeSSE(w, "status", map[string]any{"status": a.chat.StatusOf(session, time.Now())})
	flusher.Flush()

	keepalive := time.NewTicker(25 * time.Second)
	defer keepalive.Stop()

	for {
		select {
		case <-r.Context().Done():
			return
		case <-keepalive.C:
			_, _ = w.Write([]byte(": ping\n\n"))
			flusher.Flush()
		case m := <-ch:
			writeSSE(w, "message", map[string]any{
				"id": m.ID, "role": m.Role, "text": m.Text,
				"ts": time.UnixMilli(m.TS).In(a.cfg.Location).Format(time.RFC3339),
			})
			flusher.Flush()
		}
	}
}

func (a *App) addSubscriber(sessionID string, ch chan ChatMessage) {
	a.subMu.Lock()
	defer a.subMu.Unlock()
	if a.subs[sessionID] == nil {
		a.subs[sessionID] = map[chan ChatMessage]struct{}{}
	}
	a.subs[sessionID][ch] = struct{}{}
}

func (a *App) removeSubscriber(sessionID string, ch chan ChatMessage) {
	a.subMu.Lock()
	defer a.subMu.Unlock()
	delete(a.subs[sessionID], ch)
	if len(a.subs[sessionID]) == 0 {
		delete(a.subs, sessionID)
	}
}

func (a *App) publish(sessionID string, m ChatMessage) {
	a.subMu.RLock()
	defer a.subMu.RUnlock()
	for ch := range a.subs[sessionID] {
		select {
		case ch <- m:
		default: // client chậm: bỏ, nó sẽ tự poll
		}
	}
}

func writeSSE(w http.ResponseWriter, event string, payload any) {
	raw, _ := json.Marshal(payload)
	_, _ = fmt.Fprintf(w, "event: %s\ndata: %s\n\n", event, raw)
}

/* ---------------- Middleware ---------------- */

// statusRecorder lưu mã HTTP để access log có thông tin thật.
type statusRecorder struct {
	http.ResponseWriter
	status int
}

func (s *statusRecorder) WriteHeader(code int) {
	if s.status == 0 {
		s.status = code
	}
	s.ResponseWriter.WriteHeader(code)
}

func (s *statusRecorder) Write(b []byte) (int, error) {
	if s.status == 0 {
		s.status = http.StatusOK
	}
	return s.ResponseWriter.Write(b)
}

// Flush chuyển tiếp để SSE vẫn hoạt động qua recorder.
func (s *statusRecorder) Flush() {
	if f, ok := s.ResponseWriter.(http.Flusher); ok {
		f.Flush()
	}
}

func (a *App) withMiddleware(next http.Handler) http.Handler {
	return http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		start := time.Now()
		rec := &statusRecorder{ResponseWriter: w}
		w = rec
		defer func() {
			if rec := recover(); rec != nil {
				logf("PANIC %s %s: %v\n%s", r.Method, r.URL.Path, rec, debug.Stack())
				writeJSON(w, http.StatusInternalServerError, map[string]any{"ok": false, "error": "internal error"})
			}
		}()

		h := w.Header()
		// CSP chặt: không inline script/style, không CDN.
		h.Set("Content-Security-Policy",
			"default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; "+
				"connect-src 'self'; font-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'")
		h.Set("X-Content-Type-Options", "nosniff")
		h.Set("X-Frame-Options", "DENY")
		h.Set("Referrer-Policy", "no-referrer")
		h.Set("Permissions-Policy", "geolocation=(), microphone=(), camera=()")
		h.Set("Cross-Origin-Opener-Policy", "same-origin")
		if r.URL.Path == "/" || strings.HasPrefix(r.URL.Path, "/api/") {
			h.Set("Cache-Control", "no-store")
		}

		next.ServeHTTP(w, r)

		if r.URL.Path != "/api/chat/stream" {
			logf("%s %s %s %s (%s)", a.clientIP(r), r.Method, r.URL.Path,
				statusLabel(rec), time.Since(start).Round(time.Millisecond))
		}
	})
}

func statusLabel(rec *statusRecorder) string {
	if rec.status == 0 {
		return "200"
	}
	return fmt.Sprint(rec.status)
}

/* ---------------- Helpers ---------------- */

func writeJSON(w http.ResponseWriter, code int, v any) {
	w.Header().Set("Content-Type", "application/json; charset=utf-8")
	w.WriteHeader(code)
	_ = json.NewEncoder(w).Encode(v)
}

func (a *App) decodeJSON(w http.ResponseWriter, r *http.Request, dst any) bool {
	if r.Method != http.MethodPost {
		writeJSON(w, http.StatusMethodNotAllowed, map[string]any{"ok": false, "error": "POST only"})
		return false
	}
	r.Body = http.MaxBytesReader(w, r.Body, a.cfg.MaxBodyBytes)
	dec := json.NewDecoder(r.Body)
	dec.DisallowUnknownFields()
	if err := dec.Decode(dst); err != nil {
		writeJSON(w, http.StatusBadRequest, map[string]any{"ok": false, "error": "JSON không hợp lệ"})
		return false
	}
	return true
}

func buildVersion() string {
	info, ok := debug.ReadBuildInfo()
	if !ok {
		return "dev"
	}
	v := info.Main.Version
	if v == "" || v == "(devel)" {
		v = "dev"
	}
	for _, s := range info.Settings {
		if s.Key == "vcs.revision" && len(s.Value) >= 7 {
			return v + "+" + s.Value[:7]
		}
	}
	return v
}

func runChecks(a *App) {
	fmt.Printf("version      : %s\n", a.cfg.Version)
	fmt.Printf("listen       : %s\n", a.cfg.ListenAddr)
	fmt.Printf("static_dir   : %s\n", a.cfg.StaticDir)
	fmt.Printf("data_dir     : %s\n", a.cfg.DataDir)
	fmt.Printf("timezone     : %s (fixed+7=%v)\n", a.cfg.TimeZone, a.cfg.TZFallback)
	fmt.Printf("telegram     : %s (token=%v, owner=%v)\n", a.cfg.TelegramMode, a.cfg.BotToken != "", a.cfg.OwnerChatID != "")
	fmt.Printf("sync_secret  : %v\n", a.cfg.SyncSecret != "")
	fmt.Printf("smtp         : %v\n", a.cfg.SMTP.Enabled())
	fmt.Printf("dry_run      : %v\n", a.cfg.DryRun)
	fmt.Printf("allow_restart: %v\n", a.cfg.AllowRestart)
	fmt.Printf("restart_cmd  : %v (allow=%v)\n", a.cfg.RestartCmd, keys(a.cfg.RestartAllow))
	fmt.Printf("restart_hook : %v\n", a.cfg.RestartHook != "")
	n, err := a.store.TaskCount()
	fmt.Printf("tasks_cached : %d (err=%v)\n", n, err)
	for _, w := range a.cfg.Warnings() {
		fmt.Println("warn         :", w)
	}
}

func keys(m map[string]struct{}) []string {
	out := make([]string, 0, len(m))
	for k := range m {
		out = append(out, k)
	}
	return out
}
