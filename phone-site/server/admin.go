package main

import (
	"context"
	"encoding/json"
	"errors"
	"net/http"
	"os"
	"path"
	"path/filepath"
	"strings"
	"time"
)

// AdminServer phục vụ khu quản trị trên listener riêng (mặc định 127.0.0.1:8090).
// Không có route nào ở đây được đăng ký trên listener công khai 8080.
type AdminServer struct {
	cfg   *Config
	store *Store
	auth  *AuthService
	chat  *ChatService
	rem   *ReminderAdmin
	cam   *CameraService
	sync  *SyncService
	dev   *DeviceService
}

func NewAdminServer(cfg *Config, store *Store, auth *AuthService) *AdminServer {
	a := &AdminServer{cfg: cfg, store: store, auth: auth}
	a.rem = NewReminderAdmin(cfg, store)
	a.cam = NewCameraService(cfg, store)
	a.sync = NewSyncService(cfg, store)
	a.dev = NewDeviceService(cfg)
	return a
}

// routes dựng toàn bộ endpoint admin: trang tĩnh + API.
func (a *AdminServer) routes() http.Handler {
	mux := http.NewServeMux()

	// ---- Auth ----
	mux.HandleFunc("/api/admin/login", a.handleLogin)
	mux.HandleFunc("/api/admin/logout", a.requireAuthCSRF(a.handleLogout))
	mux.HandleFunc("/api/admin/me", a.requireAuth(a.handleMe))
	mux.HandleFunc("/api/admin/password", a.requireAuthCSRF(a.handleChangePassword))
	mux.HandleFunc("/api/admin/sessions", a.requireAuth(a.handleSessions))
	mux.HandleFunc("/api/admin/sessions/revoke", a.requireAuthCSRF(a.handleRevokeSession))

	// ---- Dashboard / status ----
	mux.HandleFunc("/api/admin/dashboard", a.requireAuth(a.handleDashboard))
	mux.HandleFunc("/api/admin/status", a.requireAuth(a.handleStatusJSON))
	mux.HandleFunc("/api/admin/audit", a.requireAuth(a.handleAudit))

	// ---- Reminders ----
	mux.HandleFunc("/api/admin/reminders", a.requireAuthCSRF(a.handleReminders))
	mux.HandleFunc("/api/admin/reminders/", a.requireAuthCSRF(a.handleReminderByUID))

	// ---- Cameras ----
	mux.HandleFunc("/api/admin/cameras", a.requireAuthCSRF(a.handleCameras))
	mux.HandleFunc("/api/admin/cameras/", a.requireAuthCSRF(a.handleCameraByUID))

	// ---- Camera media (GET, chỉ cần cookie) ----
	mux.HandleFunc("/cam/", a.requireAuth(a.handleCamMedia))

	// ---- Device control (screenshot + input) ----
	mux.HandleFunc("/api/admin/device/status", a.requireAuth(a.handleDeviceStatus))
	mux.HandleFunc("/api/admin/device/screenshot", a.requireAuth(a.handleDeviceScreenshot))
	mux.HandleFunc("/api/admin/device/input", a.requireAuthCSRF(a.handleDeviceInput))

	// ---- Sync ----
	mux.HandleFunc("/api/admin/sync/now", a.requireAuthCSRF(a.handleSyncNow))
	mux.HandleFunc("/api/admin/sync/status", a.requireAuth(a.handleSyncStatus))

	// ---- Static (SPA-lite: mỗi route một tệp) ----
	if a.cfg.AdminStaticDir != "" {
		mux.Handle("/", a.adminStatic(a.cfg.AdminStaticDir))
	}

	return a.adminMiddleware(mux)
}

/* ============================================================
   Middleware
   ============================================================ */

type ctxKey string

const ctxSession ctxKey = "admin_session"

func (a *AdminServer) adminMiddleware(next http.Handler) http.Handler {
	return http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		defer func() {
			if rec := recover(); rec != nil {
				logf("ADMIN PANIC %s %s: %v", r.Method, r.URL.Path, rec)
				writeJSON(w, http.StatusInternalServerError, map[string]any{"ok": false, "error": "internal error"})
			}
		}()

		h := w.Header()
		h.Set("X-Robots-Tag", "noindex, nofollow")
		h.Set("X-Content-Type-Options", "nosniff")
		h.Set("X-Frame-Options", "DENY")
		h.Set("Referrer-Policy", "no-referrer")
		h.Set("Cross-Origin-Opener-Policy", "same-origin")
		// Trang admin không dùng camera/mic của trình duyệt (camera IP là qua proxy).
		h.Set("Permissions-Policy", "geolocation=(), microphone=(), camera=()")
		h.Set("Content-Security-Policy",
			"default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data: blob:; "+
				"connect-src 'self'; font-src 'self'; media-src 'self' blob:; "+
				"frame-ancestors 'none'; base-uri 'none'; form-action 'self'")
		h.Set("Cache-Control", "no-store")

		// robots.txt chặn mọi crawler.
		if r.URL.Path == "/robots.txt" {
			w.Header().Set("Content-Type", "text/plain; charset=utf-8")
			_, _ = w.Write([]byte("User-agent: *\nDisallow: /\n"))
			return
		}

		next.ServeHTTP(w, r)
	})
}

// requireAuth chặn nếu chưa đăng nhập. Với trang HTML → redirect /login;
// với API → 401 JSON.
func (a *AdminServer) requireAuth(next http.HandlerFunc) http.HandlerFunc {
	return func(w http.ResponseWriter, r *http.Request) {
		sess, err := a.sessionFrom(r)
		if err != nil {
			a.denyUnauth(w, r)
			return
		}
		ctx := context.WithValue(r.Context(), ctxSession, sess)
		next(w, r.WithContext(ctx))
	}
}

// requireAuthCSRF: bắt buộc CSRF cho mọi method thay đổi dữ liệu
// (POST/PATCH/PUT/DELETE).
func (a *AdminServer) requireAuthCSRF(next http.HandlerFunc) http.HandlerFunc {
	return a.requireAuth(func(w http.ResponseWriter, r *http.Request) {
		if isMutatingMethod(r.Method) {
			sess := sessionOf(r)
			// sendBeacon không đặt được header → cho phép ?csrf= cho endpoint
			// keepalive (idempotent, không thay đổi dữ liệu quan trọng).
			token := r.Header.Get("X-CSRF-Token")
			if token == "" && strings.HasSuffix(r.URL.Path, "/keepalive") {
				token = r.URL.Query().Get("csrf")
			}
			if err := a.auth.CheckCSRF(sess, token); err != nil {
				writeJSON(w, http.StatusForbidden, map[string]any{"ok": false, "error": "CSRF token không hợp lệ"})
				return
			}
		}
		next(w, r)
	})
}

// isMutatingMethod cho biết method có thay đổi dữ liệu hay không.
func isMutatingMethod(m string) bool {
	switch m {
	case http.MethodPost, http.MethodPatch, http.MethodPut, http.MethodDelete:
		return true
	}
	return false
}

func (a *AdminServer) sessionFrom(r *http.Request) (*AdminSession, error) {
	c, err := r.Cookie(AdminCookieName)
	if err != nil || c.Value == "" {
		return nil, ErrSessionInvalid
	}
	return a.auth.Lookup(c.Value, time.Now())
}

func sessionOf(r *http.Request) *AdminSession {
	if s, ok := r.Context().Value(ctxSession).(*AdminSession); ok {
		return s
	}
	return nil
}

func (a *AdminServer) denyUnauth(w http.ResponseWriter, r *http.Request) {
	if strings.HasPrefix(r.URL.Path, "/api/") {
		writeJSON(w, http.StatusUnauthorized, map[string]any{"ok": false, "error": "chưa đăng nhập"})
		return
	}
	http.Redirect(w, r, "/login", http.StatusSeeOther)
}

// clientIP lấy IP thật (sau Cloudflare) cho rate limit / audit.
func (a *AdminServer) clientIP(r *http.Request) string {
	if a.cfg.TrustProxy {
		if v := strings.TrimSpace(r.Header.Get("CF-Connecting-IP")); v != "" {
			return v
		}
		if v := r.Header.Get("X-Forwarded-For"); v != "" {
			first, _, _ := strings.Cut(v, ",")
			if ip := strings.TrimSpace(first); ip != "" {
				return ip
			}
		}
	}
	if host, _, err := splitHostPort(r.RemoteAddr); err == nil {
		return host
	}
	return r.RemoteAddr
}

/* ============================================================
   Auth handlers
   ============================================================ */

type loginRequest struct {
	Username string `json:"username"`
	Password string `json:"password"`
	TOTP     string `json:"totp"`
}

func (a *AdminServer) handleLogin(w http.ResponseWriter, r *http.Request) {
	if r.Method != http.MethodPost {
		writeJSON(w, http.StatusMethodNotAllowed, map[string]any{"ok": false, "error": "POST only"})
		return
	}
	var req loginRequest
	if !decodeJSONLimited(w, r, &req, 8<<10) {
		return
	}

	now := time.Now()
	ip := a.clientIP(r)
	token, sess, err := a.auth.Login(ip, strings.TrimSpace(req.Username), req.Password,
		req.TOTP, r.UserAgent(), now)
	if err != nil {
		code := http.StatusUnauthorized
		// Thông báo CHUNG: không tiết lộ mật khẩu đúng hay TOTP đúng.
		msg := "Sai tên đăng nhập, mật khẩu hoặc mã xác thực."
		if errors.Is(err, ErrAuthLocked) {
			code = http.StatusTooManyRequests
			msg = "Sai quá nhiều lần. Vui lòng thử lại sau 15 phút."
		}
		writeJSON(w, code, map[string]any{"ok": false, "error": msg})
		return
	}

	// MaxAge theo thời hạn THẬT của phiên (Login đã tính expires_at).
	setSessionCookieExpiry(w, a.cfg, token,
		time.Until(time.Unix(sess.ExpiresAt, 0)))
	writeJSON(w, http.StatusOK, map[string]any{
		"ok":         true,
		"csrf_token": sess.CSRFToken,
		"expires_at": time.Unix(sess.ExpiresAt, 0).In(a.cfg.Location).Format(time.RFC3339),
		"user":       a.cfg.AdminUser,
	})
}

func (a *AdminServer) handleLogout(w http.ResponseWriter, r *http.Request) {
	if r.Method != http.MethodPost {
		writeJSON(w, http.StatusMethodNotAllowed, map[string]any{"ok": false, "error": "POST only"})
		return
	}
	if c, err := r.Cookie(AdminCookieName); err == nil {
		_ = a.auth.Logout(c.Value, time.Now())
	}
	clearSessionCookie(w)
	writeJSON(w, http.StatusOK, map[string]any{"ok": true})
}

func (a *AdminServer) handleMe(w http.ResponseWriter, r *http.Request) {
	sess := sessionOf(r)
	// Lấy trạng thái TOTP từ DB (nguồn chuẩn), không chỉ env — nếu admin bật
	// TOTP bằng tay vào DB thì UI vẫn phải biết.
	totpOn := a.cfg.AdminTOTPSecret != ""
	if u, err := a.auth.adminByID(sess.UserID); err == nil && u != nil {
		totpOn = u.TOTPSecret != ""
	}
	writeJSON(w, http.StatusOK, map[string]any{
		"ok":         true,
		"user":       a.cfg.AdminUser,
		"csrf_token": sess.CSRFToken,
		"created_at": time.Unix(sess.CreatedAt, 0).In(a.cfg.Location).Format(time.RFC3339),
		"expires_at": time.Unix(sess.ExpiresAt, 0).In(a.cfg.Location).Format(time.RFC3339),
		"totp":       totpOn,
	})
}

type passwordRequest struct {
	OldPassword string `json:"old_password"`
	NewPassword string `json:"new_password"`
}

func (a *AdminServer) handleChangePassword(w http.ResponseWriter, r *http.Request) {
	if r.Method != http.MethodPost {
		writeJSON(w, http.StatusMethodNotAllowed, map[string]any{"ok": false, "error": "POST only"})
		return
	}
	var req passwordRequest
	if !decodeJSONLimited(w, r, &req, 8<<10) {
		return
	}
	sess := sessionOf(r)
	if err := a.auth.ChangePassword(sess.UserID, req.OldPassword, req.NewPassword, time.Now()); err != nil {
		if errors.Is(err, ErrAuthInvalid) {
			writeJSON(w, http.StatusUnauthorized, map[string]any{"ok": false, "error": "Mật khẩu cũ không đúng."})
			return
		}
		writeJSON(w, http.StatusBadRequest, map[string]any{"ok": false, "error": err.Error()})
		return
	}
	a.auth.Audit(time.Now(), a.cfg.AdminUser, a.clientIP(r), "password_change", "", "")
	writeJSON(w, http.StatusOK, map[string]any{"ok": true})
}

func (a *AdminServer) handleSessions(w http.ResponseWriter, r *http.Request) {
	sess := sessionOf(r)
	items, err := a.auth.SessionList(sess.UserID, time.Now())
	if err != nil {
		writeJSON(w, http.StatusInternalServerError, map[string]any{"ok": false, "error": "không đọc được phiên"})
		return
	}
	writeJSON(w, http.StatusOK, map[string]any{"ok": true, "sessions": items})
}

func (a *AdminServer) handleRevokeSession(w http.ResponseWriter, r *http.Request) {
	if r.Method != http.MethodPost {
		writeJSON(w, http.StatusMethodNotAllowed, map[string]any{"ok": false, "error": "POST only"})
		return
	}
	var req struct {
		ID  string `json:"id"`
		All bool   `json:"all"`
	}
	if !decodeJSONLimited(w, r, &req, 4<<10) {
		return
	}
	sess := sessionOf(r)
	var err error
	if req.All {
		err = a.auth.RevokeAll(sess.UserID, "", time.Now())
	} else {
		err = a.auth.RevokeSessionByID(sess.UserID, req.ID)
	}
	if err != nil {
		writeJSON(w, http.StatusInternalServerError, map[string]any{"ok": false, "error": err.Error()})
		return
	}
	a.auth.Audit(time.Now(), a.cfg.AdminUser, a.clientIP(r), "session_revoke", req.ID, "")
	writeJSON(w, http.StatusOK, map[string]any{"ok": true})
}

/* ============================================================
   Dashboard / status
   ============================================================ */

func (a *AdminServer) handleDashboard(w http.ResponseWriter, r *http.Request) {
	data, err := a.dashboardData()
	if err != nil {
		writeJSON(w, http.StatusInternalServerError, map[string]any{"ok": false, "error": err.Error()})
		return
	}
	writeJSON(w, http.StatusOK, map[string]any{"ok": true, "dashboard": data})
}

func (a *AdminServer) handleStatusJSON(w http.ResponseWriter, r *http.Request) {
	n, _ := a.store.TaskCount()
	writeJSON(w, http.StatusOK, map[string]any{
		"ok": true, "version": a.cfg.Version,
		"tasks": n, "telegram": a.cfg.TelegramMode, "dry_run": a.cfg.DryRun,
		"server_now": time.Now().In(a.cfg.Location).Format(time.RFC3339),
	})
}

func (a *AdminServer) handleAudit(w http.ResponseWriter, r *http.Request) {
	limit := 100
	if v := r.URL.Query().Get("limit"); v != "" {
		if n, ok := parsePositiveInt(v); ok {
			limit = n
		}
	}
	items, err := a.auth.AuditList(limit)
	if err != nil {
		writeJSON(w, http.StatusInternalServerError, map[string]any{"ok": false, "error": err.Error()})
		return
	}
	writeJSON(w, http.StatusOK, map[string]any{"ok": true, "items": items})
}

/* ============================================================
   Static
   ============================================================ */

// adminStatic phục vụ tệp trong public/admin. Đường dẫn không tồn tại và
// không có phần mở rộng → trả index.html (router phía client).
func (a *AdminServer) adminStatic(dir string) http.Handler {
	fs := http.Dir(dir)
	return http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if r.Method != http.MethodGet && r.Method != http.MethodHead {
			http.Error(w, "method not allowed", http.StatusMethodNotAllowed)
			return
		}
		clean := path.Clean("/" + strings.TrimPrefix(r.URL.Path, "/"))
		if strings.Contains(clean, "..") {
			http.NotFound(w, r)
			return
		}
		// Mỗi route → đúng tệp HTML của nó (trước đây trả nhầm login.html
		// cho mọi route, gây vòng lặp chuyển trang).
		if page, ok := adminPages[clean]; ok {
			if clean != "/login" {
				if _, err := a.sessionFrom(r); err != nil {
					http.Redirect(w, r, "/login", http.StatusSeeOther)
					return
				}
			}
			a.serveFile(w, r, fs, page)
			return
		}
		if filepath.Ext(clean) == "" {
			// Route lạ → về dashboard (đã qua auth ở trên nếu khớp danh sách).
			http.Redirect(w, r, "/", http.StatusSeeOther)
			return
		}
		a.serveRawFile(w, r, fs, clean)
	})
}

// adminPages ánh xạ route → tệp HTML trong ADMIN_STATIC_DIR.
var adminPages = map[string]string{
	"/":          "/index.html",
	"/login":     "/login.html",
	"/reminders": "/reminders.html",
	"/cameras":   "/cameras.html",
	"/device":    "/device.html",
	"/settings":  "/settings.html",
	"/audit":     "/audit.html",
}

// serveFile phục vụ một tệp HTML cụ thể (không phụ thuộc URL).
func (a *AdminServer) serveFile(w http.ResponseWriter, r *http.Request, fs http.FileSystem, name string) {
	f, err := fs.Open(name)
	if err != nil {
		http.NotFound(w, r)
		return
	}
	defer f.Close()
	st, err := f.Stat()
	if err != nil || st.IsDir() {
		http.NotFound(w, r)
		return
	}
	w.Header().Set("Content-Type", "text/html; charset=utf-8")
	http.ServeContent(w, r, name, st.ModTime(), f)
}

func (a *AdminServer) serveRawFile(w http.ResponseWriter, r *http.Request, fs http.FileSystem, name string) {
	for _, seg := range strings.Split(strings.Trim(name, "/"), "/") {
		if strings.HasPrefix(seg, ".") && seg != ".well-known" {
			http.NotFound(w, r)
			return
		}
	}
	f, err := fs.Open(name)
	if err != nil {
		http.NotFound(w, r)
		return
	}
	defer f.Close()
	st, err := f.Stat()
	if err != nil || st.IsDir() {
		http.NotFound(w, r)
		return
	}
	http.ServeContent(w, r, name, st.ModTime(), f)
}

/* ============================================================
   Helpers
   ============================================================ */

func decodeJSONLimited(w http.ResponseWriter, r *http.Request, dst any, max int64) bool {
	r.Body = http.MaxBytesReader(w, r.Body, max)
	dec := json.NewDecoder(r.Body)
	dec.DisallowUnknownFields()
	if err := dec.Decode(dst); err != nil {
		writeJSON(w, http.StatusBadRequest, map[string]any{"ok": false, "error": "JSON không hợp lệ"})
		return false
	}
	return true
}

func splitHostPort(addr string) (string, string, error) {
	if i := strings.LastIndex(addr, ":"); i > 0 {
		return addr[:i], addr[i+1:], nil
	}
	return addr, "", nil
}

// readSysfs đọc một giá trị sysfs; trả chuỗi rỗng nếu không đọc được.
func readSysfs(path string) string {
	b, err := os.ReadFile(path)
	if err != nil {
		return ""
	}
	return strings.TrimSpace(string(b))
}

func fmtUnix(ts int64, loc *time.Location) string {
	if ts <= 0 {
		return ""
	}
	return time.Unix(ts, 0).In(loc).Format("02/01/2006 15:04")
}
