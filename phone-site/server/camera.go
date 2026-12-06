package main

import (
	"context"
	"database/sql"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"net"
	"net/http"
	"net/url"
	"os"
	"path/filepath"
	"strconv"
	"strings"
	"sync"
	"sync/atomic"
	"time"
)

// Camera là thiết bị camera đã cấu hình (IP Webcam hoặc MJPEG bất kỳ).
type Camera struct {
	ID            int64  `json:"id"`
	UID           string `json:"uid"`
	Name          string `json:"name"`
	Kind          string `json:"kind"`
	BaseURL       string `json:"base_url"`
	Control       string `json:"control"`
	ControlTarget string `json:"control_target,omitempty"`
	Enabled       bool   `json:"enabled"`
	LastStatus    string `json:"last_status,omitempty"`
	LastError     string `json:"last_error,omitempty"`
	LastCheckedAt *int64 `json:"last_checked_at,omitempty"`
	CreatedAt     int64  `json:"created_at"`
	UpdatedAt     int64  `json:"updated_at"`
}

// Trạng thái camera hiển thị cho UI.
const (
	CamOff      = "off"
	CamStarting = "starting"
	CamOn       = "on"
	CamStopping = "stopping"
	CamError    = "error"
)

var (
	ErrCameraNotFound   = errors.New("không tìm thấy camera")
	ErrCameraDisabled   = errors.New("camera đang tắt")
	ErrTooManyViewers   = errors.New("đã đủ người xem camera")
	ErrCameraBadURL     = errors.New("địa chỉ camera không được phép")
	ErrCameraNotControl = errors.New("camera này không hỗ trợ bật/tắt từ xa")
)

type camRuntime struct {
	state     string
	lastSeen  int64 // unix nano của viewer cuối
	viewers   int32
	lastError string
	startedAt int64
	seq       int64
}

// CameraService điều khiển và proxy camera.
type CameraService struct {
	cfg   *Config
	store *Store

	client *http.Client

	mu sync.Mutex
	rt map[string]*camRuntime

	stopIdle chan struct{}
}

func NewCameraService(cfg *Config, store *Store) *CameraService {
	s := &CameraService{
		cfg:   cfg,
		store: store,
		rt:    map[string]*camRuntime{},
		client: &http.Client{
			// Timeout 0 cho MJPEG; riêng snapshot đặt timeout ngắn.
			Timeout: 0,
			Transport: &http.Transport{
				DialContext:        (&net.Dialer{Timeout: 5 * time.Second}).DialContext,
				MaxIdleConns:       4,
				IdleConnTimeout:    30 * time.Second,
				DisableCompression: true,
			},
		},
	}
	if cfg.CamEnabled {
		s.stopIdle = make(chan struct{})
		go s.idleLoop()
	}
	return s
}

func (c *CameraService) runtime(uid string) *camRuntime {
	c.mu.Lock()
	defer c.mu.Unlock()
	r := c.rt[uid]
	if r == nil {
		r = &camRuntime{state: CamOff}
		c.rt[uid] = r
	}
	return r
}

/* ---------------- Truy vấn DB ---------------- */

const camColumns = `id, uid, name, kind, base_url, control, COALESCE(control_target,''),
	enabled, COALESCE(last_status,''), COALESCE(last_error,''), last_checked_at,
	created_at, updated_at`

func scanCamera(sc interface{ Scan(...any) error }) (Camera, error) {
	var c Camera
	var enabled int
	var lastChecked sql.NullInt64
	if err := sc.Scan(&c.ID, &c.UID, &c.Name, &c.Kind, &c.BaseURL, &c.Control,
		&c.ControlTarget, &enabled, &c.LastStatus, &c.LastError, &lastChecked,
		&c.CreatedAt, &c.UpdatedAt); err != nil {
		return c, err
	}
	c.Enabled = enabled != 0
	c.LastCheckedAt = int64Ptr(lastChecked)
	return c, nil
}

func (c *CameraService) List() ([]Camera, error) {
	rows, err := c.store.db.Query(`SELECT ` + camColumns + ` FROM cameras ORDER BY id`)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []Camera{}
	for rows.Next() {
		cam, err := scanCamera(rows)
		if err != nil {
			return nil, err
		}
		out = append(out, cam)
	}
	return out, rows.Err()
}

func (c *CameraService) Get(uid string) (*Camera, error) {
	row := c.store.db.QueryRow(`SELECT `+camColumns+` FROM cameras WHERE uid = ?`, uid)
	cam, err := scanCamera(row)
	if errors.Is(err, sql.ErrNoRows) {
		return nil, ErrCameraNotFound
	}
	if err != nil {
		return nil, err
	}
	return &cam, nil
}

// Create thêm camera (validate SSRF ngay khi lưu).
func (c *CameraService) Create(in Camera) (*Camera, error) {
	in.UID = newUID()
	if strings.TrimSpace(in.Name) == "" {
		return nil, fmt.Errorf("%w: thiếu tên", ErrTaskInvalid)
	}
	if err := c.validateBaseURL(in.BaseURL); err != nil {
		return nil, err
	}
	if in.Kind == "" {
		in.Kind = "ipwebcam"
	}
	if in.Control == "" {
		in.Control = "cmd_file"
	}
	if in.Control == "cmd_file" && in.ControlTarget == "" {
		in.ControlTarget = c.cfg.CamCmdFile
	}
	now := time.Now().Unix()
	enabled := 1
	if !in.Enabled {
		enabled = 0
	}
	_, err := c.store.db.Exec(`
		INSERT INTO cameras(uid, name, kind, base_url, control, control_target,
			enabled, created_at, updated_at)
		VALUES(?,?,?,?,?,?,?,?,?)`,
		in.UID, strings.TrimSpace(in.Name), in.Kind, in.BaseURL, in.Control,
		in.ControlTarget, enabled, now, now)
	if err != nil {
		return nil, err
	}
	return c.Get(in.UID)
}

func (c *CameraService) Update(uid string, in Camera) (*Camera, error) {
	cur, err := c.Get(uid)
	if err != nil {
		return nil, err
	}
	if strings.TrimSpace(in.Name) != "" {
		cur.Name = strings.TrimSpace(in.Name)
	}
	if in.BaseURL != "" && in.BaseURL != cur.BaseURL {
		if err := c.validateBaseURL(in.BaseURL); err != nil {
			return nil, err
		}
		cur.BaseURL = in.BaseURL
	}
	if in.Kind != "" {
		cur.Kind = in.Kind
	}
	if in.Control != "" {
		cur.Control = in.Control
	}
	enabled := 1
	if !in.Enabled {
		enabled = 0
	}
	_, err = c.store.db.Exec(`
		UPDATE cameras SET name=?, base_url=?, kind=?, control=?, control_target=?,
			enabled=?, updated_at=? WHERE uid=?`,
		cur.Name, cur.BaseURL, cur.Kind, cur.Control, cur.ControlTarget,
		enabled, time.Now().Unix(), uid)
	if err != nil {
		return nil, err
	}
	return c.Get(uid)
}

func (c *CameraService) Delete(uid string) error {
	res, err := c.store.db.Exec(`DELETE FROM cameras WHERE uid = ?`, uid)
	if err != nil {
		return err
	}
	if n, _ := res.RowsAffected(); n == 0 {
		return ErrCameraNotFound
	}
	return nil
}

/* ---------------- SSRF ---------------- */

// validateBaseURL chỉ cho phép http(s) tới host trong allowlist.
func (c *CameraService) validateBaseURL(raw string) error {
	raw = strings.TrimSpace(raw)
	if raw == "" {
		return fmt.Errorf("%w: địa chỉ rỗng", ErrCameraBadURL)
	}
	u, err := url.Parse(raw)
	if err != nil {
		return fmt.Errorf("%w: %v", ErrCameraBadURL, err)
	}
	if u.Scheme != "http" && u.Scheme != "https" {
		return fmt.Errorf("%w: chỉ hỗ trợ http/https", ErrCameraBadURL)
	}
	host := u.Hostname()
	if host == "" {
		return fmt.Errorf("%w: thiếu host", ErrCameraBadURL)
	}
	// Chặn metadata endpoint và các dải đặc biệt.
	if host == "169.254.169.254" || host == "metadata.google.internal" {
		return fmt.Errorf("%w: host bị chặn", ErrCameraBadURL)
	}
	if !c.hostAllowed(host) {
		return fmt.Errorf("%w: host %q không nằm trong CAM_ALLOWED_HOSTS", ErrCameraBadURL, host)
	}
	return nil
}

func (c *CameraService) hostAllowed(host string) bool {
	host = strings.ToLower(strings.Trim(host, "[]"))
	for _, h := range c.cfg.CamAllowedHosts {
		h = strings.ToLower(strings.Trim(h, "[]"))
		if h == host {
			return true
		}
	}
	// IP loopback bất kỳ
	if ip := net.ParseIP(host); ip != nil && ip.IsLoopback() {
		return true
	}
	return false
}

/* ---------------- Điều khiển ---------------- */

// writeCmd ghi lệnh nguyên tử vào cmd file cho helper ngoài chroot.
func (c *CameraService) writeCmd(cam *Camera, action string) (int64, error) {
	if cam.Control != "cmd_file" {
		return 0, ErrCameraNotControl
	}
	target := cam.ControlTarget
	if target == "" {
		target = c.cfg.CamCmdFile
	}

	c.mu.Lock()
	r := c.rt[cam.UID]
	if r == nil {
		r = &camRuntime{state: CamOff}
		c.rt[cam.UID] = r
	}
	r.seq++
	seq := r.seq
	c.mu.Unlock()

	payload := fmt.Sprintf("%s %s %d\n", action, cam.UID, seq)
	dir := filepath.Dir(target)
	if err := os.MkdirAll(dir, 0o755); err != nil {
		return 0, err
	}
	tmp, err := os.CreateTemp(dir, ".camcmd-*")
	if err != nil {
		return 0, err
	}
	tmpName := tmp.Name()
	defer os.Remove(tmpName) // dọn nếu rename thất bại
	if _, err := tmp.WriteString(payload); err != nil {
		tmp.Close()
		return 0, err
	}
	if err := tmp.Sync(); err != nil {
		tmp.Close()
		return 0, err
	}
	if err := tmp.Close(); err != nil {
		return 0, err
	}
	if err := os.Chmod(tmpName, 0o644); err != nil {
		return 0, err
	}
	// rename nguyên tử — helper chỉ thấy file hoàn chỉnh.
	if err := os.Rename(tmpName, target); err != nil {
		return 0, err
	}
	return seq, nil
}

// Start bật camera: ghi lệnh, chờ /shot.jpg sẵn sàng.
func (c *CameraService) Start(ctx context.Context, uid string) (string, error) {
	if !c.cfg.CamEnabled {
		return CamOff, ErrCameraDisabled
	}
	cam, err := c.Get(uid)
	if err != nil {
		return CamOff, err
	}
	if !cam.Enabled {
		return CamOff, ErrCameraDisabled
	}

	// Đã chạy sẵn thì trả on ngay (idempotent).
	if c.probeSnapshot(ctx, cam) == nil {
		c.setState(uid, CamOn, "")
		return CamOn, nil
	}

	r := c.runtime(uid)
	c.mu.Lock()
	if r.state == CamStarting {
		c.mu.Unlock()
		return CamStarting, nil
	}
	r.state = CamStarting
	r.startedAt = time.Now().Unix()
	r.lastError = ""
	c.mu.Unlock()

	seq, err := c.writeCmd(cam, "start")
	if err != nil {
		c.setState(uid, CamError, err.Error())
		return CamError, err
	}

	if err := c.waitReady(ctx, cam, seq); err != nil {
		c.setState(uid, CamError, err.Error())
		return CamError, err
	}
	c.setState(uid, CamOn, "")
	return CamOn, nil
}

// Stop tắt camera.
func (c *CameraService) Stop(ctx context.Context, uid string) error {
	if !c.cfg.CamEnabled {
		return ErrCameraDisabled
	}
	cam, err := c.Get(uid)
	if err != nil {
		return err
	}
	c.setState(uid, CamStopping, "")
	if _, err := c.writeCmd(cam, "stop"); err != nil {
		c.setState(uid, CamError, err.Error())
		return err
	}
	c.setState(uid, CamOff, "")
	return nil
}

// waitReady chờ tới khi snapshot trả 200 hoặc hết hạn/lệnh bị thay.
func (c *CameraService) waitReady(ctx context.Context, cam *Camera, seq int64) error {
	deadline := time.Now().Add(c.cfg.CamReadyTimeout)
	for time.Now().Before(deadline) {
		if ctx.Err() != nil {
			return ctx.Err()
		}
		// Nếu helper báo lỗi trong status file → dừng sớm.
		if st, ok := c.readHelperStatus(); ok && st.Seq == seq && st.State == "error" {
			return fmt.Errorf("helper báo lỗi: %s", st.Error)
		}
		if c.probeSnapshot(ctx, cam) == nil {
			return nil
		}
		select {
		case <-ctx.Done():
			return ctx.Err()
		case <-time.After(700 * time.Millisecond):
		}
	}
	return fmt.Errorf("camera không sẵn sàng sau %s", c.cfg.CamReadyTimeout)
}

type helperStatus struct {
	UID   string `json:"uid"`
	State string `json:"state"`
	Seq   int64  `json:"seq"`
	At    int64  `json:"at"`
	Error string `json:"error"`
}

func (c *CameraService) readHelperStatus() (helperStatus, bool) {
	var st helperStatus
	b, err := os.ReadFile(c.cfg.CamStatusFile)
	if err != nil {
		return st, false
	}
	if err := json.Unmarshal(b, &st); err != nil {
		return st, false
	}
	return st, true
}

func (c *CameraService) probeSnapshot(ctx context.Context, cam *Camera) error {
	reqCtx, cancel := context.WithTimeout(ctx, 3*time.Second)
	defer cancel()
	req, err := http.NewRequestWithContext(reqCtx, http.MethodGet,
		strings.TrimRight(cam.BaseURL, "/")+"/shot.jpg", nil)
	if err != nil {
		return err
	}
	resp, err := c.client.Do(req)
	if err != nil {
		return err
	}
	defer resp.Body.Close()
	_, _ = io.Copy(io.Discard, io.LimitReader(resp.Body, 64<<10))
	if resp.StatusCode != http.StatusOK {
		return fmt.Errorf("snapshot HTTP %d", resp.StatusCode)
	}
	return nil
}

func (c *CameraService) setState(uid, state, errMsg string) {
	c.mu.Lock()
	r := c.rt[uid]
	if r == nil {
		r = &camRuntime{}
		c.rt[uid] = r
	}
	r.state = state
	if errMsg != "" {
		r.lastError = errMsg
	}
	if state == CamOn {
		r.lastError = ""
		// Vừa bật: cho người dùng CAM_IDLE_SECONDS giây để mở stream.
		// Không set thì checkIdle thấy lastSeen=0 và tắt ngay lập tức.
		r.lastSeen = time.Now().UnixNano()
	}
	c.mu.Unlock()

	// Ghi lại trạng thái vào DB để dashboard/history đọc được.
	_, _ = c.store.db.Exec(
		`UPDATE cameras SET last_status = ?, last_error = ?, last_checked_at = ? WHERE uid = ?`,
		state, truncate(errMsg, 300), time.Now().Unix(), uid)
}

// State trả trạng thái hiện tại (kèm kiểm tra thật khi đang on/off).
func (c *CameraService) State(ctx context.Context, uid string) (string, int32, error) {
	if !c.cfg.CamEnabled {
		return CamOff, 0, ErrCameraDisabled
	}
	cam, err := c.Get(uid)
	if err != nil {
		return CamOff, 0, err
	}
	r := c.runtime(uid)

	c.mu.Lock()
	state := r.state
	viewers := atomic.LoadInt32(&r.viewers)
	c.mu.Unlock()

	// Nếu đang "on" nhưng app đã bị đóng (force-stop) → phản ánh đúng.
	if state == CamOn {
		if c.probeSnapshot(ctx, cam) != nil {
			c.setState(uid, CamOff, "")
			return CamOff, viewers, nil
		}
	}
	if state == "" {
		state = CamOff
	}
	return state, viewers, nil
}

/* ---------------- Idle ---------------- */

func (c *CameraService) idleLoop() {
	ticker := time.NewTicker(10 * time.Second)
	defer ticker.Stop()
	for {
		select {
		case <-c.stopIdle:
			return
		case <-ticker.C:
			c.checkIdle()
		}
	}
}

func (c *CameraService) checkIdle() {
	c.mu.Lock()
	type victim struct{ uid string }
	var toStop []victim
	now := time.Now().UnixNano()
	idleNanos := int64(c.cfg.CamIdleSeconds) * int64(time.Second)
	for uid, r := range c.rt {
		if atomic.LoadInt32(&r.viewers) > 0 {
			r.lastSeen = now
			continue
		}
		if r.state != CamOn {
			continue
		}
		// lastSeen=0 chỉ xảy ra khi trạng thái on được set từ nơi khác;
		// không tắt ngay, chờ đủ idle kể từ lần start (setState đã set lastSeen).
		if r.lastSeen > 0 && now-r.lastSeen > idleNanos {
			toStop = append(toStop, victim{uid})
		}
	}
	c.mu.Unlock()

	for _, v := range toStop {
		ctx, cancel := context.WithTimeout(context.Background(), 10*time.Second)
		if err := c.Stop(ctx, v.uid); err != nil {
			logf("camera idle stop %s lỗi: %v", v.uid, err)
		} else {
			logf("camera %s tự tắt sau %ds không có người xem", v.uid, c.cfg.CamIdleSeconds)
		}
		cancel()
	}
}

// Touch ghi nhận còn người xem (heartbeat).
func (c *CameraService) Touch(uid string) {
	c.mu.Lock()
	defer c.mu.Unlock()
	if r := c.rt[uid]; r != nil {
		r.lastSeen = time.Now().UnixNano()
	}
}

func (c *CameraService) Close() {
	if c.stopIdle != nil {
		close(c.stopIdle)
	}
}

/* ---------------- Proxy ---------------- */

// addViewer tăng bộ đếm, trả lỗi nếu vượt giới hạn.
func (c *CameraService) addViewer(uid string) error {
	c.mu.Lock()
	defer c.mu.Unlock()
	r := c.rt[uid]
	if r == nil {
		r = &camRuntime{state: CamOff}
		c.rt[uid] = r
	}
	if int(atomic.LoadInt32(&r.viewers)) >= c.cfg.CamMaxViewers {
		return ErrTooManyViewers
	}
	atomic.AddInt32(&r.viewers, 1)
	r.lastSeen = time.Now().UnixNano()
	return nil
}

func (c *CameraService) removeViewer(uid string) {
	c.mu.Lock()
	defer c.mu.Unlock()
	if r := c.rt[uid]; r != nil {
		if n := atomic.AddInt32(&r.viewers, -1); n < 0 {
			atomic.StoreInt32(&r.viewers, 0)
		}
		r.lastSeen = time.Now().UnixNano()
	}
}

// StreamMJPEG proxy luồng multipart/x-mixed-replace từ camera.
func (c *CameraService) StreamMJPEG(ctx context.Context, w http.ResponseWriter, cam *Camera, flush func()) error {
	reqCtx, cancel := context.WithCancel(ctx)
	defer cancel()

	req, err := http.NewRequestWithContext(reqCtx, http.MethodGet,
		strings.TrimRight(cam.BaseURL, "/")+"/video", nil)
	if err != nil {
		return err
	}
	resp, err := c.client.Do(req)
	if err != nil {
		return err
	}
	defer resp.Body.Close()

	if resp.StatusCode != http.StatusOK {
		return fmt.Errorf("camera trả HTTP %d", resp.StatusCode)
	}

	ct := resp.Header.Get("Content-Type")
	if ct == "" {
		ct = "multipart/x-mixed-replace; boundary=--BoundaryString"
	}
	h := w.Header()
	h.Set("Content-Type", ct)
	h.Set("Cache-Control", "no-store")
	h.Set("X-Accel-Buffering", "no")
	h.Set("Pragma", "no-cache")
	w.WriteHeader(http.StatusOK)

	buf := make([]byte, 32*1024)
	lastTouch := time.Now()
	for {
		n, rerr := resp.Body.Read(buf)
		if n > 0 {
			if _, werr := w.Write(buf[:n]); werr != nil {
				return nil // client rời
			}
			flush()
			if time.Since(lastTouch) > 5*time.Second {
				c.Touch(cam.UID)
				lastTouch = time.Now()
			}
		}
		if rerr != nil {
			if rerr == io.EOF {
				return nil
			}
			return rerr
		}
		if reqCtx.Err() != nil {
			return nil
		}
	}
}

// Snapshot lấy một khung hình JPEG.
func (c *CameraService) Snapshot(ctx context.Context, cam *Camera) ([]byte, string, error) {
	reqCtx, cancel := context.WithTimeout(ctx, 8*time.Second)
	defer cancel()

	req, err := http.NewRequestWithContext(reqCtx, http.MethodGet,
		strings.TrimRight(cam.BaseURL, "/")+"/shot.jpg", nil)
	if err != nil {
		return nil, "", err
	}
	resp, err := c.client.Do(req)
	if err != nil {
		return nil, "", err
	}
	defer resp.Body.Close()
	if resp.StatusCode != http.StatusOK {
		return nil, "", fmt.Errorf("camera trả HTTP %d", resp.StatusCode)
	}
	body, err := io.ReadAll(io.LimitReader(resp.Body, 8<<20))
	if err != nil {
		return nil, "", err
	}
	ct := resp.Header.Get("Content-Type")
	if ct == "" {
		ct = "image/jpeg"
	}
	return body, ct, nil
}

func parseCamPort(s string) int {
	if n, err := strconv.Atoi(s); err == nil && n > 0 && n < 65536 {
		return n
	}
	return 8082
}
