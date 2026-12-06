package main

import (
	"bufio"
	"fmt"
	"os"
	"path/filepath"
	"strconv"
	"strings"
	"time"
)

// SMTPConfig là cấu hình gửi email dự phòng cho nhắc việc.
type SMTPConfig struct {
	Host        string
	Port        int
	User        string
	Pass        string
	From        string
	FromName    string
	ImplicitTLS bool // true: TLS ngay từ đầu (465); false: STARTTLS (587)
}

func (s SMTPConfig) Enabled() bool {
	return s.Host != "" && s.From != ""
}

// Config gom toàn bộ biến môi trường server-side. Không có giá trị nào trong
// đây được phép lộ ra frontend (public/config.js chỉ chứa thông tin công khai).
type Config struct {
	ListenAddr  string
	StaticDir   string
	DataDir     string
	LogDir      string
	BotToken    string
	TelegramAPI string
	BotUsername string
	OwnerChatID string
	AdminIDs    map[string]struct{}
	SyncSecret  string

	BusyTimeout time.Duration
	TimeZone    string
	Location    *time.Location
	SiteURL     string

	SMTP             SMTPConfig
	TaskDefaultEmail string

	HealthURL     string
	AllowRestart  bool
	RestartCmd    []string
	RestartAllow  map[string]struct{}
	RestartHook   string
	RestartSecret string

	DryRun        bool
	TelegramMode  string // polling | webhook | off
	WebhookURL    string
	WebhookSecret string

	TrustProxy   bool
	TickInterval time.Duration
	SessionTTL   time.Duration

	MaxBodyBytes int64
	MaxMsgLen    int

	RateSessionsPerHour int
	RateMessagesPerMin  int

	LogMaxBytes int64
	Version     string
	TZFallback  bool

	// ---- Admin console (listener riêng) ----
	AdminEnabled          bool
	AdminListenAddr       string
	AdminBaseURL          string
	AdminUser             string
	AdminPasswordHash     string
	AdminForceReset       bool
	AdminTOTPSecret       string
	AdminSessionTTL       time.Duration
	AdminLoginMaxAttempts int
	AdminLoginWindow      time.Duration
	AdminStaticDir        string

	// ---- Camera ----
	CamEnabled      bool
	CamPort         int
	CamAllowedHosts []string
	CamCmdFile      string
	CamStatusFile   string
	CamIdleSeconds  int
	CamReadyTimeout time.Duration
	CamMaxViewers   int
	CamAppPkg       string

	// ---- Device control (screenshot + input qua helper root) ----
	DeviceEnabled    bool
	DeviceCmdFile    string
	DeviceStatusFile string
	DeviceShotFile   string
	DeviceSizeFile   string
	DeviceTimeout    time.Duration

	// ---- Sync 2 chiều ----
	SyncHubURL   string
	SyncDeviceID string
	SyncInterval time.Duration
	SyncEnabled  bool
	SyncTimeout  time.Duration
	PCFallback   bool
}

// LoadConfig đọc .env (nếu có) rồi đọc biến môi trường thật. Biến môi trường
// thật luôn thắng .env, giống helpers/Env.php của app PHP.
func LoadConfig(envFile string) (*Config, error) {
	if envFile != "" {
		if err := loadDotEnv(envFile); err != nil {
			return nil, fmt.Errorf("đọc %s: %w", envFile, err)
		}
	}

	c := &Config{
		ListenAddr:            envStr("LISTEN_ADDR", "127.0.0.1:8080"),
		StaticDir:             envStr("STATIC_DIR", "public"),
		DataDir:               envStr("DATA_DIR", "/var/lib/phone-site"),
		BotToken:              envStr("BOT_TOKEN", ""),
		TelegramAPI:           strings.TrimRight(envStr("TELEGRAM_API_BASE", "https://api.telegram.org"), "/"),
		BotUsername:           strings.TrimPrefix(envStr("BOT_USERNAME", ""), "@"),
		OwnerChatID:           envStr("OWNER_CHAT_ID", ""),
		SyncSecret:            envStr("SYNC_SECRET", ""),
		TimeZone:              envStr("TIMEZONE", "Asia/Ho_Chi_Minh"),
		SiteURL:               strings.TrimRight(envStr("SITE_URL", "https://maihuyhoat.io.vn"), "/"),
		HealthURL:             envStr("HEALTH_URL", ""),
		RestartHook:           envStr("RESTART_WEBHOOK", ""),
		RestartSecret:         envStr("RESTART_SECRET", ""),
		WebhookURL:            envStr("TELEGRAM_WEBHOOK_URL", ""),
		WebhookSecret:         envStr("TELEGRAM_WEBHOOK_SECRET", ""),
		TelegramMode:          strings.ToLower(envStr("TELEGRAM_MODE", "polling")),
		AllowRestart:          envBool("ALLOW_RESTART", false),
		DryRun:                envBool("DRY_RUN", true),
		TrustProxy:            envBool("TRUST_PROXY", true),
		BusyTimeout:           time.Duration(envInt("BUSY_TIMEOUT_SECONDS", 180)) * time.Second,
		TickInterval:          time.Duration(envInt("SCHEDULER_INTERVAL_SECONDS", 30)) * time.Second,
		SessionTTL:            time.Duration(envInt("SESSION_TTL_HOURS", 24)) * time.Hour,
		MaxBodyBytes:          int64(envInt("MAX_BODY_BYTES", 1<<20)),
		MaxMsgLen:             envInt("MAX_MESSAGE_LENGTH", 2000),
		RateSessionsPerHour:   envInt("RATE_SESSIONS_PER_HOUR", 10),
		RateMessagesPerMin:    envInt("RATE_MESSAGES_PER_MINUTE", 20),
		LogMaxBytes:           int64(envInt("LOG_MAX_BYTES", 5<<20)),
		AdminEnabled:          envBool("ADMIN_ENABLED", false),
		AdminListenAddr:       envStr("ADMIN_LISTEN_ADDR", "127.0.0.1:8090"),
		AdminBaseURL:          strings.TrimRight(envStr("ADMIN_BASE_URL", ""), "/"),
		AdminUser:             envStr("ADMIN_USER", "admin"),
		AdminPasswordHash:     envStr("ADMIN_PASSWORD_HASH", ""),
		AdminForceReset:       envBool("ADMIN_FORCE_PASSWORD_RESET", false),
		AdminTOTPSecret:       envStr("ADMIN_TOTP_SECRET", ""),
		AdminSessionTTL:       time.Duration(envInt("ADMIN_SESSION_TTL_HOURS", 168)) * time.Hour,
		AdminLoginMaxAttempts: envInt("ADMIN_LOGIN_MAX_ATTEMPTS", 5),
		AdminLoginWindow:      time.Duration(envInt("ADMIN_LOGIN_WINDOW_MINUTES", 15)) * time.Minute,
		AdminStaticDir:        envStr("ADMIN_STATIC_DIR", ""),
		CamEnabled:            envBool("CAM_ENABLED", false),
		CamPort:               envInt("CAM_PORT", 8082),
		CamCmdFile:            envStr("CAM_CMD_FILE", "/tmp/cam.cmd"),
		CamStatusFile:         envStr("CAM_STATUS_FILE", "/tmp/cam.status"),
		CamIdleSeconds:        envInt("CAM_IDLE_SECONDS", 60),
		CamReadyTimeout:       time.Duration(envInt("CAM_READY_TIMEOUT_SECONDS", 15)) * time.Second,
		CamMaxViewers:         envInt("CAM_MAX_VIEWERS", 2),
		CamAppPkg:             envStr("CAM_APP_PKG", "com.pas.webcam"),
		DeviceEnabled:         envBool("DEVICE_ENABLED", false),
		DeviceCmdFile:         envStr("DEVICE_CMD_FILE", "/tmp/device.cmd"),
		DeviceStatusFile:      envStr("DEVICE_STATUS_FILE", "/tmp/device.status"),
		DeviceShotFile:        envStr("DEVICE_SHOT_FILE", "/tmp/device.png"),
		DeviceSizeFile:        envStr("DEVICE_SIZE_FILE", "/tmp/device.size"),
		DeviceTimeout:         time.Duration(envInt("DEVICE_TIMEOUT_SECONDS", 10)) * time.Second,
		SyncHubURL:            strings.TrimRight(envStr("SYNC_HUB_URL", ""), "/"),
		SyncDeviceID:          envStr("SYNC_DEVICE_ID", "phone-lg-g8x"),
		SyncInterval:          time.Duration(envInt("SYNC_INTERVAL_SECONDS", 60)) * time.Second,
		SyncEnabled:           envBool("SYNC_ENABLED", false),
		SyncTimeout:           time.Duration(envInt("SYNC_REQUEST_TIMEOUT_SECONDS", 20)) * time.Second,
		PCFallback:            envBool("PC_REMINDER_FALLBACK", false),
		Version:               envStr("PHONE_SITE_VERSION", "dev"),
	}

	if c.LogDir = envStr("LOG_DIR", ""); c.LogDir == "" {
		c.LogDir = c.DataDir + "/logs"
	}
	// Mặc định admin UI nằm ngay dưới STATIC_DIR (vd /opt/phone-site/public/admin).
	// Trước đây mặc định rỗng khiến /login và toàn bộ UI admin trả 404.
	if c.AdminStaticDir == "" {
		c.AdminStaticDir = filepath.Join(c.StaticDir, "admin")
	}

	// Camera: danh sách host được phép proxy (chống SSRF).
	for _, part := range strings.Split(envStr("CAM_ALLOWED_HOSTS", "127.0.0.1,localhost,::1"), ",") {
		if v := strings.TrimSpace(part); v != "" {
			c.CamAllowedHosts = append(c.CamAllowedHosts, v)
		}
	}

	// Admin: nếu bật mà thiếu hash thì tắt hẳn (an toàn) và cảnh báo.
	if c.AdminEnabled && c.AdminPasswordHash == "" {
		c.AdminEnabled = false
	}

	loc, err := time.LoadLocation(c.TimeZone)
	if err != nil {
		// Môi trường chroot tối giản có thể thiếu tzdata; VN không có DST nên
		// UTC+7 cố định là chính xác.
		loc = time.FixedZone("ICT", 7*60*60)
		c.TimeZone = "Asia/Ho_Chi_Minh"
		c.TZFallback = true
	}
	c.Location = loc
	cfgLocation = loc

	// Admin: OWNER_CHAT_ID luôn là admin, cộng thêm ADMIN_IDS (cách nhau dấu phẩy).
	c.AdminIDs = map[string]struct{}{}
	for _, part := range strings.Split(envStr("ADMIN_IDS", ""), ",") {
		if v := strings.TrimSpace(part); v != "" {
			c.AdminIDs[v] = struct{}{}
		}
	}
	if c.OwnerChatID != "" {
		c.AdminIDs[c.OwnerChatID] = struct{}{}
	}

	// RESTART_CMD phải chạy không qua shell; chỉ cho phép basename trong allowlist.
	for _, f := range strings.Fields(envStr("RESTART_CMD", "")) {
		c.RestartCmd = append(c.RestartCmd, f)
	}
	c.RestartAllow = map[string]struct{}{}
	for _, part := range strings.Split(envStr("RESTART_CMD_ALLOW", "phone-site"), ",") {
		if v := strings.TrimSpace(part); v != "" {
			c.RestartAllow[v] = struct{}{}
		}
	}

	c.SMTP = SMTPConfig{
		Host:     envStr("SMTP_HOST", ""),
		Port:     envInt("SMTP_PORT", 587),
		User:     envStr("SMTP_USER", ""),
		Pass:     envStr("SMTP_PASS", ""),
		From:     envStr("SMTP_FROM", envStr("MAIL_FROM", "")),
		FromName: envStr("SMTP_FROM_NAME", "Hub Mai Huy Hoạt"),
	}
	c.TaskDefaultEmail = envStr("TASK_DEFAULT_EMAIL", "")
	if c.TaskDefaultEmail == "" {
		c.TaskDefaultEmail = c.SMTP.From
	}
	c.SMTP.ImplicitTLS = strings.EqualFold(envStr("SMTP_SECURE", "tls"), "ssl") || c.SMTP.Port == 465

	if c.BotToken == "" || c.TelegramMode == "off" {
		c.TelegramMode = "off"
	}
	switch c.TelegramMode {
	case "off":
	case "polling", "webhook":
	default:
		return nil, fmt.Errorf("TELEGRAM_MODE=%q không hợp lệ (polling|webhook|off)", c.TelegramMode)
	}
	if c.TelegramAPI == "" || !strings.HasPrefix(c.TelegramAPI, "http") {
		return nil, fmt.Errorf("TELEGRAM_API_BASE không hợp lệ: %q", c.TelegramAPI)
	}
	if c.TelegramMode == "webhook" && (c.WebhookURL == "" || c.WebhookSecret == "") {
		return nil, fmt.Errorf("TELEGRAM_MODE=webhook cần TELEGRAM_WEBHOOK_URL và TELEGRAM_WEBHOOK_SECRET")
	}

	if err := os.MkdirAll(c.DataDir, 0o700); err != nil {
		return nil, fmt.Errorf("tạo DATA_DIR: %w", err)
	}
	if err := os.MkdirAll(c.LogDir, 0o700); err != nil {
		return nil, fmt.Errorf("tạo LOG_DIR: %w", err)
	}
	return c, nil
}

// Warnings trả về các điểm cấu hình nên cảnh báo nhưng không chặn khởi động.
func (c *Config) Warnings() []string {
	var out []string
	if c.TelegramMode == "off" {
		out = append(out, "Telegram đang tắt (thiếu BOT_TOKEN hoặc TELEGRAM_MODE=off): web chat sẽ không gửi được.")
	}
	if c.SyncSecret == "" {
		out = append(out, "Thiếu SYNC_SECRET: endpoint /api/tasks/sync sẽ trả 503.")
	}
	if c.DryRun {
		out = append(out, "DRY_RUN=1: mọi lần gửi Telegram/email chỉ được ghi log, không gửi thật.")
	}
	if !c.SMTP.Enabled() {
		out = append(out, "SMTP chưa cấu hình: nhắc việc chỉ gửi Telegram.")
	}
	if !c.AdminEnabled {
		out = append(out, "Admin console TẮT (ADMIN_ENABLED=0 hoặc thiếu ADMIN_PASSWORD_HASH): không mở cổng 8090.")
	}
	if !c.CamEnabled {
		out = append(out, "Camera TẮT (CAM_ENABLED=0): /api/admin/cameras/* và /cam/* trả 404.")
	}
	if c.SyncEnabled && (c.SyncHubURL == "" || c.SyncSecret == "") {
		out = append(out, "Sync bật nhưng thiếu SYNC_HUB_URL/SYNC_SECRET: sync loop sẽ không chạy.")
	}
	if c.AllowRestart && c.RestartHook == "" && len(c.RestartCmd) == 0 && !c.DryRun {
		out = append(out, "ALLOW_RESTART=1 nhưng không có RESTART_CMD/RESTART_WEBHOOK: lệnh restart sẽ chỉ tự chạy lại process.")
	}
	return out
}

// IsAdmin kiểm tra chat/user ID có quyền điều khiển bot.
func (c *Config) IsAdmin(id string) bool {
	if id == "" {
		return false
	}
	_, ok := c.AdminIDs[id]
	return ok
}

// envStr đọc biến môi trường, cắt khoảng trắng.
func envStr(key, def string) string {
	if v, ok := os.LookupEnv(key); ok {
		return strings.TrimSpace(v)
	}
	return def
}

func envInt(key string, def int) int {
	if v, ok := os.LookupEnv(key); ok {
		if n, err := strconv.Atoi(strings.TrimSpace(v)); err == nil {
			return n
		}
	}
	return def
}

func envBool(key string, def bool) bool {
	v, ok := os.LookupEnv(key)
	if !ok {
		return def
	}
	switch strings.ToLower(strings.TrimSpace(v)) {
	case "1", "true", "yes", "on":
		return true
	case "0", "false", "no", "off":
		return false
	}
	return def
}

// loadDotEnv nạp tệp KEY=VALUE đơn giản. Không ghi đè biến đã tồn tại.
func loadDotEnv(path string) error {
	f, err := os.Open(path)
	if err != nil {
		if os.IsNotExist(err) {
			return nil
		}
		return err
	}
	defer f.Close()

	sc := bufio.NewScanner(f)
	sc.Buffer(make([]byte, 64*1024), 1024*1024)
	for sc.Scan() {
		line := strings.TrimSpace(sc.Text())
		if line == "" || strings.HasPrefix(line, "#") {
			continue
		}
		line = strings.TrimPrefix(line, "export ")
		key, val, ok := strings.Cut(line, "=")
		if !ok {
			continue
		}
		key = strings.TrimSpace(key)
		val = strings.TrimSpace(val)
		if key == "" {
			continue
		}
		if len(val) >= 2 && (val[0] == '"' || val[0] == '\'') && val[len(val)-1] == val[0] {
			quoted := val[0]
			val = val[1 : len(val)-1]
			if quoted == '"' {
				val = strings.NewReplacer(`\n`, "\n", `\t`, "\t", `\"`, `"`, `\\`, `\`).Replace(val)
			}
		}
		if _, exists := os.LookupEnv(key); exists {
			continue
		}
		_ = os.Setenv(key, val)
	}
	return sc.Err()
}

// cfgLocation là múi giờ đã nạp từ config, dùng cho các hàm parse thời gian
// không có tham số location (giữ chữ ký cũ). Được set trong LoadConfig.
var cfgLocation *time.Location
