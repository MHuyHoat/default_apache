package main

import (
	"bufio"
	"crypto/hmac"
	"crypto/rand"
	"crypto/sha1"
	"crypto/sha256"
	"crypto/subtle"
	"database/sql"
	"encoding/base32"
	"encoding/base64"
	"encoding/binary"
	"encoding/hex"
	"errors"
	"fmt"
	"net/http"
	"os"
	"strconv"
	"strings"
	"sync"
	"time"

	"golang.org/x/crypto/argon2"
	"golang.org/x/term"
)

/* ============================================================
   Mật khẩu — argon2id
   ============================================================ */

const (
	argonTime    = 3
	argonMemory  = 64 * 1024 // 64 MB
	argonThreads = 2
	argonKeyLen  = 32
	argonSaltLen = 16
)

// HashPassword tạo chuỗi PHC: $argon2id$v=19$m=65536,t=3,p=2$<salt>$<hash>
func HashPassword(password string) (string, error) {
	if len(password) < 8 {
		return "", errors.New("mật khẩu phải có ít nhất 8 ký tự")
	}
	salt := make([]byte, argonSaltLen)
	if _, err := rand.Read(salt); err != nil {
		return "", err
	}
	key := argon2.IDKey([]byte(password), salt, argonTime, argonMemory, argonThreads, argonKeyLen)
	return fmt.Sprintf("$argon2id$v=%d$m=%d,t=%d,p=%d$%s$%s",
		argon2.Version, argonMemory, argonTime, argonThreads,
		base64.RawStdEncoding.EncodeToString(salt),
		base64.RawStdEncoding.EncodeToString(key)), nil
}

// VerifyPassword so sánh constant-time.
func VerifyPassword(password, encoded string) bool {
	parts := strings.Split(encoded, "$")
	if len(parts) != 6 || parts[1] != "argon2id" {
		return false
	}
	var version int
	if _, err := fmt.Sscanf(parts[2], "v=%d", &version); err != nil || version != argon2.Version {
		return false
	}
	var m, t uint32
	var p uint8
	if _, err := fmt.Sscanf(parts[3], "m=%d,t=%d,p=%d", &m, &t, &p); err != nil {
		return false
	}
	salt, err := base64.RawStdEncoding.DecodeString(parts[4])
	if err != nil {
		return false
	}
	want, err := base64.RawStdEncoding.DecodeString(parts[5])
	if err != nil || len(want) == 0 {
		return false
	}
	got := argon2.IDKey([]byte(password), salt, t, m, p, uint32(len(want)))
	return subtle.ConstantTimeCompare(got, want) == 1
}

/* ============================================================
   TOTP (RFC 6238) — tuỳ chọn
   ============================================================ */

// VerifyTOTP kiểm tra mã 6 số với cửa sổ ±1 bước (30s).
func VerifyTOTP(secret, code string, now time.Time) bool {
	secret = strings.ToUpper(strings.TrimSpace(secret))
	if secret == "" {
		return true // TOTP không bật
	}
	code = strings.TrimSpace(code)
	if len(code) != 6 {
		return false
	}
	key, err := base32.StdEncoding.WithPadding(base32.NoPadding).DecodeString(secret)
	if err != nil {
		return false
	}
	for _, offset := range []int64{-1, 0, 1} {
		if subtle.ConstantTimeCompare([]byte(totpAt(key, now.Unix()/30+offset)), []byte(code)) == 1 {
			return true
		}
	}
	return false
}

func totpAt(key []byte, counter int64) string {
	var buf [8]byte
	binary.BigEndian.PutUint64(buf[:], uint64(counter))
	mac := hmac.New(sha1.New, key)
	mac.Write(buf[:])
	sum := mac.Sum(nil)
	off := sum[len(sum)-1] & 0x0f
	v := (uint32(sum[off]&0x7f) << 24) |
		(uint32(sum[off+1]) << 16) |
		(uint32(sum[off+2]) << 8) |
		uint32(sum[off+3])
	return fmt.Sprintf("%06d", v%1000000)
}

// TOTPURI trả URI otpauth:// để thêm vào app xác thực.
func TOTPURI(secret, account string) string {
	return "otpauth://totp/" + account + "?secret=" + secret + "&issuer=phone-site&digits=6&period=30"
}

/* ============================================================
   Auth service
   ============================================================ */

var (
	ErrAuthInvalid    = errors.New("sai tên đăng nhập hoặc mật khẩu")
	ErrAuthLocked     = errors.New("đăng nhập sai quá nhiều lần, thử lại sau")
	ErrSessionInvalid = errors.New("phiên đăng nhập không hợp lệ hoặc đã hết hạn")
	ErrCSRF           = errors.New("CSRF token không hợp lệ")
	ErrTOTPRequired   = errors.New("cần mã xác thực 2 lớp")
)

// AdminUser là người dùng khu quản trị.
type AdminUser struct {
	ID           int64
	Username     string
	PasswordHash string
	TOTPSecret   string
	Disabled     bool
}

// AdminSession là phiên đăng nhập đã lưu DB.
type AdminSession struct {
	TokenHash string
	UserID    int64
	CSRFToken string
	CreatedAt int64
	LastSeen  int64
	ExpiresAt int64
	IP        string
	UserAgent string
}

type loginAttempt struct {
	count int
	until time.Time
}

// AuthService xử lý đăng nhập, phiên, CSRF, TOTP và audit.
type AuthService struct {
	cfg   *Config
	store *Store

	mu       sync.Mutex
	attempts map[string]*loginAttempt
}

func NewAuthService(cfg *Config, store *Store) *AuthService {
	return &AuthService{cfg: cfg, store: store, attempts: map[string]*loginAttempt{}}
}

// EnsureAdminUser tạo/cập nhật tài khoản admin từ env khi khởi động.
// Nếu ADMIN_PASSWORD_HASH rỗng thì KHÔNG tạo (và admin listener không mở).
func (a *AuthService) EnsureAdminUser() error {
	username := a.cfg.AdminUser
	hash := a.cfg.AdminPasswordHash
	if username == "" || hash == "" {
		return errors.New("thiếu ADMIN_USER hoặc ADMIN_PASSWORD_HASH")
	}
	if !strings.HasPrefix(hash, "$argon2id$") {
		return errors.New("ADMIN_PASSWORD_HASH phải là argon2id (tạo bằng --hash-password); không hỗ trợ bcrypt $2...")
	}

	now := time.Now().Unix()
	var id int64
	var storedHash, storedTOTP string
	err := a.store.db.QueryRow(
		`SELECT id, password_hash, COALESCE(totp_secret,'') FROM admin_users WHERE username = ?`,
		username).Scan(&id, &storedHash, &storedTOTP)
	if errors.Is(err, sql.ErrNoRows) {
		_, err = a.store.db.Exec(
			`INSERT INTO admin_users(username, password_hash, totp_secret, created_at, disabled)
			 VALUES(?,?,?,?,0)`,
			username, hash, strings.TrimSpace(a.cfg.AdminTOTPSecret), now)
		return err
	}
	if err != nil {
		return err
	}

	// Đã có user. Hai trường hợp được đồng bộ từ env:
	//  1) Hash trong env KHÁC hash đã lưu → người dùng đã đổi ADMIN_PASSWORD_HASH
	//     (thường sau khi quên mật khẩu). Đồng bộ để hash env là nguồn chuẩn khi
	//     khôi phục. Khi mật khẩu đổi trên UI, DB đổi nhưng env không đổi —
	//     lúc đó env vẫn giữ hash cũ nên KHÔNG ghi đè (so sánh thấy khác thì
	//     ... xem dưới).
	//  2) TOTP trong env khác DB → đồng bộ (bật/tắt 2 lớp qua env).
	//
	// Quy tắc an toàn: nếu env trùng hash đang lưu thì không làm gì. Nếu khác,
	// ưu tiên DB (đã đổi qua UI) TRỪ KHI ADMIN_FORCE_PASSWORD_RESET=1.
	if a.cfg.AdminForceReset && storedHash != hash {
		_, err = a.store.db.Exec(
			`UPDATE admin_users SET password_hash = ?, disabled = 0 WHERE id = ?`, hash, id)
		if err != nil {
			return err
		}
	}
	// TOTP luôn đồng bộ từ env (bật: có giá trị; tắt: rỗng) — nhưng chỉ khi
	// env có ý định rõ ràng (khác DB).
	wantTOTP := strings.TrimSpace(a.cfg.AdminTOTPSecret)
	if wantTOTP != storedTOTP {
		_, err = a.store.db.Exec(`UPDATE admin_users SET totp_secret = ? WHERE id = ?`, wantTOTP, id)
	}
	return err
}

func (a *AuthService) adminByID(id int64) (*AdminUser, error) {
	var u AdminUser
	var totp sql.NullString
	var disabled int
	err := a.store.db.QueryRow(
		`SELECT id, username, password_hash, totp_secret, disabled FROM admin_users WHERE id = ?`, id).
		Scan(&u.ID, &u.Username, &u.PasswordHash, &totp, &disabled)
	if errors.Is(err, sql.ErrNoRows) {
		return nil, nil
	}
	if err != nil {
		return nil, err
	}
	u.TOTPSecret = totp.String
	u.Disabled = disabled != 0
	return &u, nil
}

func (a *AuthService) adminByUsername(username string) (*AdminUser, error) {
	var u AdminUser
	var totp sql.NullString
	var disabled int
	err := a.store.db.QueryRow(
		`SELECT id, username, password_hash, totp_secret, disabled FROM admin_users WHERE username = ?`,
		username).Scan(&u.ID, &u.Username, &u.PasswordHash, &totp, &disabled)
	if errors.Is(err, sql.ErrNoRows) {
		return nil, nil
	}
	if err != nil {
		return nil, err
	}
	u.TOTPSecret = totp.String
	u.Disabled = disabled != 0
	return &u, nil
}

/* ---------------- Rate limit đăng nhập ---------------- */

func (a *AuthService) attemptKey(ip, username string) string {
	return ip + "|" + strings.ToLower(username)
}

func (a *AuthService) locked(ip, username string, now time.Time) bool {
	a.mu.Lock()
	defer a.mu.Unlock()
	k := a.attemptKey(ip, username)
	at, ok := a.attempts[k]
	if !ok {
		return false
	}
	if now.After(at.until) {
		delete(a.attempts, k)
		return false
	}
	return at.count >= a.cfg.AdminLoginMaxAttempts
}

func (a *AuthService) recordFailure(ip, username string, now time.Time) {
	a.mu.Lock()
	defer a.mu.Unlock()
	k := a.attemptKey(ip, username)
	at := a.attempts[k]
	if at == nil {
		at = &loginAttempt{}
		a.attempts[k] = at
	}
	at.count++
	at.until = now.Add(a.cfg.AdminLoginWindow)
}

func (a *AuthService) clearFailures(ip, username string) {
	a.mu.Lock()
	defer a.mu.Unlock()
	delete(a.attempts, a.attemptKey(ip, username))
}

/* ---------------- Login / logout ---------------- */

// Login kiểm tra thông tin, tạo phiên mới và trả token gốc + session.
func (a *AuthService) Login(ip, username, password, totp string, ua string, now time.Time) (string, *AdminSession, error) {
	if a.locked(ip, username, now) {
		a.audit(now, username, ip, "login_locked", "", "")
		return "", nil, ErrAuthLocked
	}

	u, err := a.adminByUsername(username)
	if err != nil {
		return "", nil, err
	}
	if u == nil || u.Disabled || !VerifyPassword(password, u.PasswordHash) {
		a.recordFailure(ip, username, now)
		a.audit(now, username, ip, "login_failed", "", "")
		return "", nil, ErrAuthInvalid
	}

	if !VerifyTOTP(u.TOTPSecret, totp, now) {
		a.recordFailure(ip, username, now)
		a.audit(now, username, ip, "login_totp_failed", "", "")
		return "", nil, ErrTOTPRequired
	}

	a.clearFailures(ip, username)

	token := randomToken(32)
	csrf := randomToken(32)
	sess := &AdminSession{
		TokenHash: hashToken(token),
		UserID:    u.ID,
		CSRFToken: csrf,
		CreatedAt: now.Unix(),
		LastSeen:  now.Unix(),
		ExpiresAt: now.Add(a.cfg.AdminSessionTTL).Unix(),
		IP:        ip,
		UserAgent: truncate(ua, 200),
	}
	if _, err := a.store.db.Exec(
		`INSERT INTO admin_sessions(token_hash, user_id, csrf_token, created_at, last_seen,
		                             expires_at, ip, user_agent, revoked)
		 VALUES(?,?,?,?,?,?,?,?,0)`,
		sess.TokenHash, sess.UserID, sess.CSRFToken, sess.CreatedAt, sess.LastSeen,
		sess.ExpiresAt, sess.IP, sess.UserAgent); err != nil {
		return "", nil, err
	}

	a.audit(now, u.Username, ip, "login_ok", "", "")
	return token, sess, nil
}

// Lookup xác thực cookie phiên và trượt hạn (sliding, tối đa 30 ngày).
func (a *AuthService) Lookup(token string, now time.Time) (*AdminSession, error) {
	if token == "" {
		return nil, ErrSessionInvalid
	}
	var s AdminSession
	var revoked int
	err := a.store.db.QueryRow(
		`SELECT token_hash, user_id, csrf_token, created_at, last_seen, expires_at, revoked
		 FROM admin_sessions WHERE token_hash = ?`, hashToken(token)).
		Scan(&s.TokenHash, &s.UserID, &s.CSRFToken, &s.CreatedAt, &s.LastSeen, &s.ExpiresAt, &revoked)
	if errors.Is(err, sql.ErrNoRows) {
		return nil, ErrSessionInvalid
	}
	if err != nil {
		return nil, err
	}
	if revoked != 0 || now.Unix() > s.ExpiresAt {
		return nil, ErrSessionInvalid
	}

	// Sliding expiry nhưng không quá 30 ngày kể từ khi tạo.
	newExp := now.Add(a.cfg.AdminSessionTTL)
	maxExp := now.Add(30 * 24 * time.Hour)
	hardCap := time.Unix(s.CreatedAt, 0).Add(30 * 24 * time.Hour)
	if newExp.After(maxExp) {
		newExp = maxExp
	}
	if newExp.After(hardCap) {
		newExp = hardCap
	}
	if newExp.Unix() > s.ExpiresAt {
		s.ExpiresAt = newExp.Unix()
		_, _ = a.store.db.Exec(`UPDATE admin_sessions SET last_seen = ?, expires_at = ? WHERE token_hash = ?`,
			now.Unix(), s.ExpiresAt, s.TokenHash)
	} else if now.Unix()-s.LastSeen > 60 {
		_, _ = a.store.db.Exec(`UPDATE admin_sessions SET last_seen = ? WHERE token_hash = ?`,
			now.Unix(), s.TokenHash)
	}
	return &s, nil
}

func (a *AuthService) Logout(token string, now time.Time) error {
	_, err := a.store.db.Exec(`UPDATE admin_sessions SET revoked = 1 WHERE token_hash = ?`, hashToken(token))
	return err
}

// RevokeAll huỷ mọi phiên của user (trừ phiên hiện tại nếu giữ).
func (a *AuthService) RevokeAll(userID int64, exceptToken string, now time.Time) error {
	_, err := a.store.db.Exec(
		`UPDATE admin_sessions SET revoked = 1 WHERE user_id = ? AND token_hash <> ?`,
		userID, hashToken(exceptToken))
	return err
}

// ChangePassword đổi mật khẩu (yêu cầu mật khẩu cũ).
func (a *AuthService) ChangePassword(userID int64, oldPass, newPass string, now time.Time) error {
	var hash string
	if err := a.store.db.QueryRow(`SELECT password_hash FROM admin_users WHERE id = ?`, userID).Scan(&hash); err != nil {
		return err
	}
	if !VerifyPassword(oldPass, hash) {
		return ErrAuthInvalid
	}
	newHash, err := HashPassword(newPass)
	if err != nil {
		return err
	}
	_, err = a.store.db.Exec(`UPDATE admin_users SET password_hash = ? WHERE id = ?`, newHash, userID)
	return err
}

// SessionList trả các phiên đang hoạt động.
func (a *AuthService) SessionList(userID int64, now time.Time) ([]map[string]any, error) {
	rows, err := a.store.db.Query(
		`SELECT token_hash, created_at, last_seen, expires_at, ip, user_agent
		 FROM admin_sessions WHERE user_id = ? AND revoked = 0 AND expires_at > ?
		 ORDER BY last_seen DESC LIMIT 50`, userID, now.Unix())
	if err != nil {
		return nil, err
	}
	defer rows.Close()

	out := []map[string]any{}
	for rows.Next() {
		var th, ip, ua sql.NullString
		var created, last, exp int64
		if err := rows.Scan(&th, &created, &last, &exp, &ip, &ua); err != nil {
			return nil, err
		}
		out = append(out, map[string]any{
			"id":         shortHash(th.String),
			"created_at": created,
			"last_seen":  last,
			"expires_at": exp,
			"ip":         ip.String,
			"user_agent": ua.String,
		})
	}
	return out, rows.Err()
}

// RevokeSessionByID huỷ một phiên theo hash rút gọn.
func (a *AuthService) RevokeSessionByID(userID int64, id string) error {
	_, err := a.store.db.Exec(
		`UPDATE admin_sessions SET revoked = 1 WHERE user_id = ? AND substr(token_hash, 1, 12) = ?`,
		userID, id)
	return err
}

/* ---------------- CSRF ---------------- */

// CheckCSRF so sánh constant-time.
func (a *AuthService) CheckCSRF(sess *AdminSession, header string) error {
	if sess == nil || header == "" {
		return ErrCSRF
	}
	if subtle.ConstantTimeCompare([]byte(header), []byte(sess.CSRFToken)) != 1 {
		return ErrCSRF
	}
	return nil
}

/* ---------------- Audit ---------------- */

func (a *AuthService) audit(now time.Time, user, ip, action, target, detail string) {
	_, _ = a.store.db.Exec(
		`INSERT INTO admin_audit(at, user, ip, action, target, detail) VALUES(?,?,?,?,?,?)`,
		now.Unix(), truncate(user, 100), truncate(ip, 60),
		truncate(action, 60), truncate(target, 200), truncate(detail, 500))
}

// Audit ghi một hành động (dùng từ các handler khác).
func (a *AuthService) Audit(now time.Time, user, ip, action, target, detail string) {
	a.audit(now, user, ip, action, target, detail)
}

// AuditList trả các hành động gần nhất.
func (a *AuthService) AuditList(limit int) ([]map[string]any, error) {
	if limit <= 0 || limit > 500 {
		limit = 100
	}
	rows, err := a.store.db.Query(
		`SELECT at, user, ip, action, target, detail FROM admin_audit ORDER BY id DESC LIMIT ?`, limit)
	if err != nil {
		return nil, err
	}
	defer rows.Close()

	out := []map[string]any{}
	for rows.Next() {
		var at int64
		var user, ip, action, target, detail sql.NullString
		if err := rows.Scan(&at, &user, &ip, &action, &target, &detail); err != nil {
			return nil, err
		}
		out = append(out, map[string]any{
			"at": at, "user": user.String, "ip": ip.String,
			"action": action.String, "target": target.String, "detail": detail.String,
		})
	}
	return out, rows.Err()
}

/* ---------------- Cookie helpers ---------------- */

func setSessionCookie(w http.ResponseWriter, cfg *Config, token string) {
	setSessionCookieExpiry(w, cfg, token, cfg.AdminSessionTTL)
}

// setSessionCookieExpiry đặt MaxAge đúng theo thời hạn còn lại của phiên
// (phiên có thể bị cap 30 ngày, khi đó MaxAge không được dài hơn thực tế).
func setSessionCookieExpiry(w http.ResponseWriter, cfg *Config, token string, remaining time.Duration) {
	maxAge := int(remaining.Seconds())
	if maxAge <= 0 {
		maxAge = 1
	}
	http.SetCookie(w, &http.Cookie{
		Name:     AdminCookieName,
		Value:    token,
		Path:     "/",
		HttpOnly: true,
		Secure:   true,
		SameSite: http.SameSiteStrictMode,
		MaxAge:   maxAge,
	})
}

func clearSessionCookie(w http.ResponseWriter) {
	http.SetCookie(w, &http.Cookie{
		Name:     AdminCookieName,
		Value:    "",
		Path:     "/",
		HttpOnly: true,
		Secure:   true,
		SameSite: http.SameSiteStrictMode,
		MaxAge:   -1,
	})
}

const AdminCookieName = "ps_admin"

/* ---------------- Token utils ---------------- */

func randomToken(n int) string {
	b := make([]byte, n)
	if _, err := rand.Read(b); err != nil {
		// Không bao giờ xảy ra trên Linux; nếu có thì thoát an toàn.
		panic("crypto/rand lỗi: " + err.Error())
	}
	return base64.RawURLEncoding.EncodeToString(b)
}

func hashToken(token string) string {
	sum := sha256.Sum256([]byte(token))
	return hex.EncodeToString(sum[:])
}

func shortHash(h string) string {
	if len(h) <= 12 {
		return h
	}
	return h[:12]
}

func parsePositiveInt(s string) (int, bool) {
	n, err := strconv.Atoi(strings.TrimSpace(s))
	if err != nil || n <= 0 {
		return 0, false
	}
	return n, true
}

/* ---------------- CLI ---------------- */

// runHashPassword đọc mật khẩu từ stdin (không echo, không qua argv),
// in hash argon2id để dán vào ADMIN_PASSWORD_HASH.
func runHashPassword() {
	fmt.Fprintln(os.Stderr, "Nhập mật khẩu admin (tối thiểu 8 ký tự):")
	pw, err := readPasswordNoEcho(os.Stdin)
	if err != nil {
		fmt.Fprintln(os.Stderr, "lỗi đọc mật khẩu:", err)
		os.Exit(1)
	}
	if strings.TrimSpace(pw) == "" {
		fmt.Fprintln(os.Stderr, "mật khẩu rỗng")
		os.Exit(1)
	}
	hash, err := HashPassword(pw)
	if err != nil {
		fmt.Fprintln(os.Stderr, "lỗi:", err)
		os.Exit(1)
	}
	fmt.Fprintln(os.Stderr, "\nADMIN_PASSWORD_HASH (dán vào .env, không commit):")
	fmt.Println(hash)
}

// readPasswordNoEcho tắt echo trên terminal; với pipe thì đọc bình thường.
func readPasswordNoEcho(f *os.File) (string, error) {
	fd := int(f.Fd())
	old, err := term.MakeRaw(fd)
	if err != nil {
		// Không phải TTY (pipe) → đọc một dòng.
		r := bufio.NewReader(f)
		line, rerr := r.ReadString('\n')
		if rerr != nil && line == "" {
			return "", rerr
		}
		return strings.TrimRight(line, "\r\n"), nil
	}
	defer term.Restore(fd, old)

	var buf []byte
	one := make([]byte, 1)
	for {
		if _, err := f.Read(one); err != nil {
			return string(buf), err
		}
		switch one[0] {
		case '\r', '\n':
			return string(buf), nil
		case 127, 8: // backspace
			if len(buf) > 0 {
				buf = buf[:len(buf)-1]
			}
		case 3: // Ctrl-C
			return "", errors.New("đã huỷ")
		default:
			buf = append(buf, one[0])
		}
	}
}
