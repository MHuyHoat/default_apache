package main

import (
	"bytes"
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"net/http"
	"os"
	"path/filepath"
	"sync"
	"syscall"
	"time"
)

// RestartService thực hiện "khởi động lại server" sau khi admin xác nhận 2 bước.
//
// Cách an toàn: KHÔNG chạy qua shell, không nội suy tin nhắn. Chỉ:
//  1. syscall.Exec lại chính binary hiện tại (Android không có systemd) hoặc
//  2. gọi RESTART_WEBHOOK tới PC với secret cố định.
type RestartService struct {
	cfg   *Config
	store *Store

	mu      sync.Mutex
	pending map[string]pendingRestart
}

type pendingRestart struct {
	expires   time.Time
	sessionID string
}

func NewRestartService(cfg *Config, store *Store) *RestartService {
	return &RestartService{cfg: cfg, store: store, pending: map[string]pendingRestart{}}
}

// Request tạo yêu cầu chờ xác nhận. Trả về token để đưa vào callback_data.
func (s *RestartService) Request(sessionID string, now time.Time) (string, error) {
	if !s.cfg.AllowRestart {
		return "", errors.New("ALLOW_RESTART=0")
	}
	token, err := NewSessionID()
	if err != nil {
		return "", err
	}
	s.mu.Lock()
	s.pending[token] = pendingRestart{expires: now.Add(2 * time.Minute), sessionID: sessionID}
	// dọn token hết hạn
	for k, p := range s.pending {
		if now.After(p.expires) {
			delete(s.pending, k)
		}
	}
	s.mu.Unlock()

	if s.cfg.DryRun {
		logf("[DRY_RUN] tạo yêu cầu restart cho session=%s token=%s", sessionID, token)
	}
	return token, nil
}

// Consume xác nhận token (dùng 1 lần) và trả về session đã gắn với yêu cầu.
func (s *RestartService) Consume(token string, now time.Time) (string, bool) {
	s.mu.Lock()
	defer s.mu.Unlock()
	p, ok := s.pending[token]
	if !ok || now.After(p.expires) {
		delete(s.pending, token)
		return "", false
	}
	delete(s.pending, token)
	return p.sessionID, true
}

// Execute thực thi hành động restart. Không bao giờ trả lỗi ra web ngoài log.
func (s *RestartService) Execute(ctx context.Context) error {
	if s.cfg.DryRun {
		logf("[DRY_RUN] restart: bỏ qua thực thi (ALLOW_RESTART=%v, cmd=%v, webhook=%q)",
			s.cfg.AllowRestart, s.cfg.RestartCmd, s.cfg.RestartHook)
		return nil
	}
	if !s.cfg.AllowRestart {
		return errors.New("ALLOW_RESTART=0: từ chối thực thi")
	}

	if s.cfg.RestartHook != "" {
		if err := s.callWebhook(ctx); err != nil {
			logf("restart webhook lỗi: %v", err)
			return err
		}
	}

	if len(s.cfg.RestartCmd) > 0 {
		if err := s.runAllowlistedCmd(); err != nil {
			logf("restart cmd lỗi: %v", err)
			return err
		}
		// Nếu lệnh đã lo việc khởi động lại thì không tự exec nữa.
		return nil
	}

	if s.cfg.RestartHook != "" {
		return nil // PC tự khởi động lại
	}

	// Mặc định: exec lại chính binary, giữ nguyên argv/env.
	return s.selfExec()
}

func (s *RestartService) callWebhook(ctx context.Context) error {
	body, _ := json.Marshal(map[string]string{
		"action": "restart",
		"source": "phone-site",
		"at":     time.Now().In(s.cfg.Location).Format(time.RFC3339),
	})
	req, err := http.NewRequestWithContext(ctx, http.MethodPost, s.cfg.RestartHook, bytes.NewReader(body))
	if err != nil {
		return err
	}
	req.Header.Set("Content-Type", "application/json")
	if s.cfg.RestartSecret != "" {
		req.Header.Set("X-Restart-Secret", s.cfg.RestartSecret)
	}
	client := &http.Client{Timeout: 15 * time.Second}
	resp, err := client.Do(req)
	if err != nil {
		return err
	}
	defer resp.Body.Close()
	if resp.StatusCode >= 300 {
		return fmt.Errorf("webhook trả HTTP %d", resp.StatusCode)
	}
	return nil
}

// runAllowlistedCmd chỉ cho phép các binary có basename trong RESTART_CMD_ALLOW.
// Ví dụ RESTART_CMD="/data/local/bin/phone-site --restart" với allow "phone-site".
func (s *RestartService) runAllowlistedCmd() error {
	bin := filepath.Base(s.cfg.RestartCmd[0])
	if _, ok := s.cfg.RestartAllow[bin]; !ok {
		return fmt.Errorf("binary %q không nằm trong RESTART_CMD_ALLOW", bin)
	}
	// Chỉ chấp nhận đường dẫn tuyệt đối để không phụ thuộc PATH bị nhiễm.
	if !filepath.IsAbs(s.cfg.RestartCmd[0]) {
		return fmt.Errorf("RESTART_CMD phải là đường dẫn tuyệt đối, nhận %q", s.cfg.RestartCmd[0])
	}
	if err := syscall.Access(s.cfg.RestartCmd[0], 0o1); err != nil {
		return fmt.Errorf("không có quyền thực thi %s: %w", s.cfg.RestartCmd[0], err)
	}
	// Thay thế process hiện tại bằng lệnh restart — không tạo shell.
	return syscall.Exec(s.cfg.RestartCmd[0], s.cfg.RestartCmd, os.Environ())
}

// selfExec khởi động lại chính service mà không qua shell.
func (s *RestartService) selfExec() error {
	exe, err := os.Executable()
	if err != nil {
		return err
	}
	logf("tự khởi động lại: %s", exe)
	return syscall.Exec(exe, os.Args, os.Environ())
}
