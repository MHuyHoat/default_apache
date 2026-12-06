package main

import (
	"context"
	"encoding/base64"
	"encoding/json"
	"errors"
	"fmt"
	"net/http"
	"os"
	"regexp"
	"strconv"
	"strings"
	"sync"
	"time"
)

var (
	ErrDeviceDisabled = errors.New("điều khiển điện thoại đang tắt")
	ErrDeviceInvalid  = errors.New("lệnh điều khiển không hợp lệ")
	ErrDeviceTimeout  = errors.New("điện thoại không phản hồi")
)

// DeviceStatus là phản hồi của helper ngoài chroot.
type DeviceStatus struct {
	Seq    int64  `json:"seq"`
	OK     bool   `json:"ok"`
	Error  string `json:"error"`
	Width  int    `json:"w"`
	Height int    `json:"h"`
	At     int64  `json:"at"`
}

// DeviceService điều khiển màn hình qua helper root: chụp ảnh, tap, swipe,
// gõ text, phím. Không nhận shell tự do.
type DeviceService struct {
	cfg *Config

	mu  sync.Mutex
	seq int64

	pkgRE *regexp.Regexp
}

func NewDeviceService(cfg *Config) *DeviceService {
	return &DeviceService{
		cfg:   cfg,
		pkgRE: regexp.MustCompile(`^[A-Za-z0-9._]{1,120}$`),
	}
}

func (d *DeviceService) Enabled() bool { return d.cfg.DeviceEnabled }

func (d *DeviceService) writeCmd(action string, args ...string) (int64, error) {
	d.mu.Lock()
	d.seq++
	seq := d.seq
	d.mu.Unlock()

	parts := append([]string{strconv.FormatInt(seq, 10), action}, args...)
	line := strings.Join(parts, " ") + "\n"
	tmp := d.cfg.DeviceCmdFile + ".tmp"
	if err := os.WriteFile(tmp, []byte(line), 0o644); err != nil {
		return 0, err
	}
	return seq, os.Rename(tmp, d.cfg.DeviceCmdFile)
}

func (d *DeviceService) waitStatus(seq int64) (*DeviceStatus, error) {
	deadline := time.Now().Add(d.cfg.DeviceTimeout)
	for time.Now().Before(deadline) {
		b, err := os.ReadFile(d.cfg.DeviceStatusFile)
		if err == nil {
			var st DeviceStatus
			if json.Unmarshal(b, &st) == nil && st.Seq == seq {
				return &st, nil
			}
		}
		time.Sleep(100 * time.Millisecond)
	}
	return nil, ErrDeviceTimeout
}

func (d *DeviceService) run(ctx context.Context, action string, args ...string) (*DeviceStatus, error) {
	if !d.Enabled() {
		return nil, ErrDeviceDisabled
	}
	seq, err := d.writeCmd(action, args...)
	if err != nil {
		return nil, err
	}
	st, err := d.waitStatus(seq)
	if err != nil {
		return nil, err
	}
	if !st.OK {
		return st, fmt.Errorf("%w: %s", ErrDeviceInvalid, st.Error)
	}
	return st, nil
}

// Size trả kích thước màn hình thật (px).
func (d *DeviceService) Size(ctx context.Context) (int, int, error) {
	st, err := d.run(ctx, "size")
	if err != nil {
		return 0, 0, err
	}
	return st.Width, st.Height, nil
}

// Screenshot chụp màn hình PNG.
func (d *DeviceService) Screenshot(ctx context.Context) ([]byte, error) {
	st, err := d.run(ctx, "screenshot")
	if err != nil {
		return nil, err
	}
	b, err := os.ReadFile(d.cfg.DeviceShotFile)
	if err != nil {
		return nil, fmt.Errorf("đọc ảnh chụp: %w", err)
	}
	if len(b) == 0 {
		return nil, errors.New("ảnh chụp rỗng")
	}
	_ = st
	return b, nil
}

// DeviceInput là body của POST /api/admin/device/input.
type DeviceInput struct {
	Action   string `json:"action"`
	X        int    `json:"x"`
	Y        int    `json:"y"`
	X2       int    `json:"x2"`
	Y2       int    `json:"y2"`
	Duration int    `json:"duration"`
	Text     string `json:"text"`
	Key      int    `json:"key"`
	Package  string `json:"package"`
}

var allowedKeys = map[int]bool{
	3: true, 4: true, 26: true, 82: true, 187: true, // home/back/power/menu/recents
	24: true, 25: true, // volume
	19: true, 20: true, 21: true, 22: true, // dpad
	66: true, 67: true, 122: true, 123: true, // enter/del/home/end
}

func validCoord(n int) bool { return n >= 0 && n <= 20000 }

func (d *DeviceService) Input(ctx context.Context, in DeviceInput) error {
	switch in.Action {
	case "tap":
		if !validCoord(in.X) || !validCoord(in.Y) {
			return fmt.Errorf("%w: toạ độ", ErrDeviceInvalid)
		}
		_, err := d.run(ctx, "tap", strconv.Itoa(in.X), strconv.Itoa(in.Y))
		return err

	case "swipe":
		if !validCoord(in.X) || !validCoord(in.Y) || !validCoord(in.X2) || !validCoord(in.Y2) {
			return fmt.Errorf("%w: toạ độ", ErrDeviceInvalid)
		}
		dur := in.Duration
		if dur <= 0 {
			dur = 300
		}
		if dur < 50 || dur > 3000 {
			return fmt.Errorf("%w: thời gian swipe", ErrDeviceInvalid)
		}
		_, err := d.run(ctx, "swipe", strconv.Itoa(in.X), strconv.Itoa(in.Y),
			strconv.Itoa(in.X2), strconv.Itoa(in.Y2), strconv.Itoa(dur))
		return err

	case "text":
		t := strings.TrimSpace(in.Text)
		if t == "" {
			return fmt.Errorf("%w: text rỗng", ErrDeviceInvalid)
		}
		if len([]rune(t)) > 500 {
			return fmt.Errorf("%w: text quá dài", ErrDeviceInvalid)
		}
		// input text chỉ hỗ trợ ASCII; thay xuống dòng bằng khoảng trắng.
		t = strings.ReplaceAll(t, "\r", " ")
		t = strings.ReplaceAll(t, "\n", " ")
		b64 := base64.RawStdEncoding.EncodeToString([]byte(t))
		_, err := d.run(ctx, "text", b64)
		return err

	case "key":
		if !allowedKeys[in.Key] {
			return fmt.Errorf("%w: phím %d không được phép", ErrDeviceInvalid, in.Key)
		}
		_, err := d.run(ctx, "key", strconv.Itoa(in.Key))
		return err

	case "launch":
		pkg := strings.TrimSpace(in.Package)
		if !d.pkgRE.MatchString(pkg) {
			return fmt.Errorf("%w: package", ErrDeviceInvalid)
		}
		_, err := d.run(ctx, "launch", pkg)
		return err

	default:
		return fmt.Errorf("%w: action %q", ErrDeviceInvalid, in.Action)
	}
}

/* ---------------- HTTP handlers ---------------- */

func (a *AdminServer) handleDeviceStatus(w http.ResponseWriter, r *http.Request) {
	resp := map[string]any{"ok": true, "enabled": a.cfg.DeviceEnabled}
	if a.cfg.DeviceEnabled {
		ctx, cancel := context.WithTimeout(r.Context(), 8*time.Second)
		defer cancel()
		if wpx, hpx, err := a.dev.Size(ctx); err == nil {
			resp["width"] = wpx
			resp["height"] = hpx
		} else {
			resp["error"] = err.Error()
		}
	}
	writeJSON(w, http.StatusOK, resp)
}

func (a *AdminServer) handleDeviceScreenshot(w http.ResponseWriter, r *http.Request) {
	if !a.cfg.DeviceEnabled {
		http.NotFound(w, r)
		return
	}
	ctx, cancel := context.WithTimeout(r.Context(), a.cfg.DeviceTimeout)
	defer cancel()
	png, err := a.dev.Screenshot(ctx)
	if err != nil {
		writeJSON(w, http.StatusBadGateway, map[string]any{"ok": false, "error": err.Error()})
		return
	}
	w.Header().Set("Content-Type", "image/png")
	w.Header().Set("Cache-Control", "no-store")
	w.Header().Set("Content-Length", strconv.Itoa(len(png)))
	_, _ = w.Write(png)
}

func (a *AdminServer) handleDeviceInput(w http.ResponseWriter, r *http.Request) {
	if r.Method != http.MethodPost {
		writeJSON(w, http.StatusMethodNotAllowed, map[string]any{"ok": false, "error": "POST only"})
		return
	}
	if !a.cfg.DeviceEnabled {
		writeJSON(w, http.StatusConflict, map[string]any{"ok": false, "error": "device disabled"})
		return
	}
	var in DeviceInput
	if !decodeJSONLimited(w, r, &in, 16<<10) {
		return
	}
	ctx, cancel := context.WithTimeout(r.Context(), a.cfg.DeviceTimeout+5*time.Second)
	defer cancel()
	if err := a.dev.Input(ctx, in); err != nil {
		code := http.StatusBadRequest
		if errors.Is(err, ErrDeviceTimeout) {
			code = http.StatusGatewayTimeout
		}
		writeJSON(w, code, map[string]any{"ok": false, "error": err.Error()})
		return
	}
	a.auth.Audit(time.Now(), a.cfg.AdminUser, a.clientIP(r), "device_"+in.Action, "", "")
	writeJSON(w, http.StatusOK, map[string]any{"ok": true})
}
