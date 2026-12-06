package main

import (
	"context"
	"errors"
	"net/http"
	"os"
	"sort"
	"strconv"
	"strings"
	"time"
)

/* ============================================================
   Camera API
   ============================================================ */

func (a *AdminServer) handleCameras(w http.ResponseWriter, r *http.Request) {
	if !a.cfg.CamEnabled {
		writeJSON(w, http.StatusNotFound, map[string]any{"ok": false, "error": "camera tắt"})
		return
	}
	switch r.Method {
	case http.MethodGet:
		cams, err := a.cam.List()
		if err != nil {
			writeJSON(w, http.StatusInternalServerError, map[string]any{"ok": false, "error": err.Error()})
			return
		}
		// Kèm trạng thái runtime.
		out := make([]map[string]any, 0, len(cams))
		ctx, cancel := context.WithTimeout(r.Context(), 8*time.Second)
		defer cancel()
		for _, c := range cams {
			st, viewers, _ := a.cam.State(ctx, c.UID)
			out = append(out, map[string]any{
				"id": c.ID, "uid": c.UID, "name": c.Name, "kind": c.Kind,
				"base_url": c.BaseURL, "control": c.Control, "enabled": c.Enabled,
				"state": st, "viewers": viewers,
				"last_error": c.LastError, "last_checked_at": c.LastCheckedAt,
			})
		}
		writeJSON(w, http.StatusOK, map[string]any{"ok": true, "items": out})

	case http.MethodPost:
		var in Camera
		if !decodeJSONLimited(w, r, &in, 32<<10) {
			return
		}
		c, err := a.cam.Create(in)
		if err != nil {
			adminErr(w, err)
			return
		}
		a.auth.Audit(time.Now(), a.cfg.AdminUser, a.clientIP(r), "camera_create", c.UID, c.Name)
		writeJSON(w, http.StatusOK, map[string]any{"ok": true, "camera": c})

	default:
		writeJSON(w, http.StatusMethodNotAllowed, map[string]any{"ok": false, "error": "GET or POST"})
	}
}

// handleCameraByUID: /api/admin/cameras/{uid}[/start|/stop|/status]
func (a *AdminServer) handleCameraByUID(w http.ResponseWriter, r *http.Request) {
	if !a.cfg.CamEnabled {
		writeJSON(w, http.StatusNotFound, map[string]any{"ok": false, "error": "camera tắt"})
		return
	}
	rest := strings.TrimPrefix(r.URL.Path, "/api/admin/cameras/")
	uid, action, _ := strings.Cut(rest, "/")
	if !looksLikeUID(uid) {
		writeJSON(w, http.StatusBadRequest, map[string]any{"ok": false, "error": "uid không hợp lệ"})
		return
	}

	ctx, cancel := context.WithTimeout(r.Context(), 40*time.Second)
	defer cancel()
	now := time.Now()

	switch {
	case action == "" && r.Method == http.MethodPatch:
		var in Camera
		if !decodeJSONLimited(w, r, &in, 32<<10) {
			return
		}
		c, err := a.cam.Update(uid, in)
		if err != nil {
			adminErr(w, err)
			return
		}
		a.auth.Audit(now, a.cfg.AdminUser, a.clientIP(r), "camera_update", uid, c.Name)
		writeJSON(w, http.StatusOK, map[string]any{"ok": true, "camera": c})

	case action == "" && r.Method == http.MethodDelete:
		if err := a.cam.Delete(uid); err != nil {
			adminErr(w, err)
			return
		}
		a.auth.Audit(now, a.cfg.AdminUser, a.clientIP(r), "camera_delete", uid, "")
		writeJSON(w, http.StatusOK, map[string]any{"ok": true})

	case action == "start" && r.Method == http.MethodPost:
		state, err := a.cam.Start(ctx, uid)
		if err != nil {
			a.auth.Audit(now, a.cfg.AdminUser, a.clientIP(r), "camera_start_fail", uid, err.Error())
			code := http.StatusInternalServerError
			if errors.Is(err, ErrCameraDisabled) || errors.Is(err, ErrCameraNotControl) {
				code = http.StatusConflict
			}
			writeJSON(w, code, map[string]any{"ok": false, "error": err.Error(), "state": state})
			return
		}
		a.auth.Audit(now, a.cfg.AdminUser, a.clientIP(r), "camera_start", uid, state)
		writeJSON(w, http.StatusOK, map[string]any{"ok": true, "state": state})

	case action == "stop" && r.Method == http.MethodPost:
		if err := a.cam.Stop(ctx, uid); err != nil {
			writeJSON(w, http.StatusInternalServerError, map[string]any{"ok": false, "error": err.Error()})
			return
		}
		a.auth.Audit(now, a.cfg.AdminUser, a.clientIP(r), "camera_stop", uid, "")
		writeJSON(w, http.StatusOK, map[string]any{"ok": true, "state": CamOff})

	case action == "keepalive" && r.Method == http.MethodPost:
		a.cam.Touch(uid)
		writeJSON(w, http.StatusOK, map[string]any{"ok": true})

	case action == "status" && r.Method == http.MethodGet:
		st, viewers, err := a.cam.State(ctx, uid)
		if err != nil {
			adminErr(w, err)
			return
		}
		writeJSON(w, http.StatusOK, map[string]any{
			"ok": true, "state": st, "viewers": viewers,
			"idle_seconds": a.cfg.CamIdleSeconds, "max_viewers": a.cfg.CamMaxViewers,
		})

	default:
		writeJSON(w, http.StatusNotFound, map[string]any{"ok": false, "error": "route không tồn tại"})
	}
}

// handleCamMedia: /cam/{uid}/video | /cam/{uid}/shot.jpg (auth bằng cookie)
func (a *AdminServer) handleCamMedia(w http.ResponseWriter, r *http.Request) {
	if !a.cfg.CamEnabled {
		http.NotFound(w, r)
		return
	}
	if r.Method != http.MethodGet {
		http.Error(w, "method not allowed", http.StatusMethodNotAllowed)
		return
	}
	rest := strings.TrimPrefix(r.URL.Path, "/cam/")
	uid, action, _ := strings.Cut(rest, "/")
	if !looksLikeUID(uid) {
		http.NotFound(w, r)
		return
	}
	cam, err := a.cam.Get(uid)
	if err != nil {
		http.NotFound(w, r)
		return
	}
	if !cam.Enabled {
		http.Error(w, "camera tắt", http.StatusServiceUnavailable)
		return
	}

	switch action {
	case "video":
		if err := a.cam.addViewer(uid); err != nil {
			writeJSON(w, http.StatusTooManyRequests, map[string]any{"ok": false, "error": err.Error()})
			return
		}
		defer a.cam.removeViewer(uid)

		flusher, _ := w.(http.Flusher)
		flush := func() {
			if flusher != nil {
				flusher.Flush()
			}
		}
		if err := a.cam.StreamMJPEG(r.Context(), w, cam, flush); err != nil {
			// Header có thể đã gửi; chỉ log.
			logf("camera stream %s: %v", uid, err)
		}
		return

	case "shot.jpg":
		a.cam.Touch(uid)
		buf, ct, err := a.cam.Snapshot(r.Context(), cam)
		if err != nil {
			writeJSON(w, http.StatusBadGateway, map[string]any{"ok": false, "error": err.Error()})
			return
		}
		w.Header().Set("Content-Type", ct)
		w.Header().Set("Cache-Control", "no-store")
		w.WriteHeader(http.StatusOK)
		_, _ = w.Write(buf)
		return

	default:
		http.NotFound(w, r)
	}
}

/* ============================================================
   Sync API
   ============================================================ */

func (a *AdminServer) handleSyncNow(w http.ResponseWriter, r *http.Request) {
	if r.Method != http.MethodPost {
		writeJSON(w, http.StatusMethodNotAllowed, map[string]any{"ok": false, "error": "POST only"})
		return
	}
	ctx, cancel := context.WithTimeout(r.Context(), 60*time.Second)
	defer cancel()
	res := a.sync.SyncNow(ctx)
	a.auth.Audit(time.Now(), a.cfg.AdminUser, a.clientIP(r), "sync_now", "",
		map[bool]string{true: "ok", false: res.Error}[res.OK])
	writeJSON(w, http.StatusOK, map[string]any{"ok": true, "result": res})
}

func (a *AdminServer) handleSyncStatus(w http.ResponseWriter, r *http.Request) {
	writeJSON(w, http.StatusOK, map[string]any{"ok": true, "sync": a.sync.Status()})
}

/* ============================================================
   Dashboard
   ============================================================ */

func (a *AdminServer) dashboardData() (map[string]any, error) {
	now := time.Now()
	loc := a.cfg.Location

	// Đếm task theo nhóm.
	var pending, overdue, todayCount, doneWeek int
	_ = a.store.db.QueryRow(`SELECT COUNT(*) FROM tasks WHERE deleted_at IS NULL AND status='pending'`).Scan(&pending)
	_ = a.store.db.QueryRow(
		`SELECT COUNT(*) FROM tasks WHERE deleted_at IS NULL AND status='pending'
		   AND due_at IS NOT NULL AND due_at < ?`, now.Unix()).Scan(&overdue)
	start := time.Date(now.Year(), now.Month(), now.Day(), 0, 0, 0, 0, loc).Unix()
	_ = a.store.db.QueryRow(
		`SELECT COUNT(*) FROM tasks WHERE deleted_at IS NULL AND status='pending'
		   AND remind_at >= ? AND remind_at < ?`, start, start+86400).Scan(&todayCount)
	_ = a.store.db.QueryRow(
		`SELECT COUNT(*) FROM tasks WHERE deleted_at IS NULL AND status='done'
		   AND updated_at > ?`, now.AddDate(0, 0, -7).UnixMilli()).Scan(&doneWeek)

	// Nhắc sắp tới (5 mục).
	upcoming, _ := a.rem.List(ListTaskFilter{Status: "upcoming", Limit: 5})

	// Camera.
	camState := "off"
	camList, _ := a.cam.List()
	if len(camList) > 0 && a.cfg.CamEnabled {
		ctx, cancel := context.WithTimeout(context.Background(), 5*time.Second)
		st, _, _ := a.cam.State(ctx, camList[0].UID)
		cancel()
		camState = st
	}

	// Sync.
	syncStatus := a.sync.Status()

	// Pin / nhiệt (sysfs).
	battery := map[string]any{
		"capacity": parseOptionalInt(readSysfs("/sys/class/power_supply/battery/capacity")),
		"temp":     batteryTempC(readSysfs("/sys/class/power_supply/battery/temp")),
		"status":   readSysfs("/sys/class/power_supply/battery/status"),
	}

	return map[string]any{
		"version":    a.cfg.Version,
		"uptime_s":   int(now.Sub(startedAtGlobal).Seconds()),
		"server_now": now.In(loc).Format(time.RFC3339),
		"counts": map[string]int{
			"pending": pending, "overdue": overdue,
			"today": todayCount, "done_week": doneWeek,
		},
		"upcoming":      upcoming,
		"camera_state":  camState,
		"camera_count":  len(camList),
		"cam_enabled":   a.cfg.CamEnabled,
		"sync":          syncStatus,
		"battery":       battery,
		"cloudflared":   cloudflaredRunning(),
		"telegram_mode": a.cfg.TelegramMode,
		"dry_run":       a.cfg.DryRun,
	}, nil
}

// batteryTempC đổi temp sysfs (phần mười độ C) sang °C.
func batteryTempC(raw string) any {
	n := parseOptionalInt(raw)
	if n == nil {
		return nil
	}
	return float64(*n) / 10.0
}

func parseOptionalInt(s string) *int {
	s = strings.TrimSpace(s)
	if s == "" {
		return nil
	}
	n, err := strconv.Atoi(s)
	if err != nil {
		return nil
	}
	return &n
}

// cloudflaredRunning quét /proc để tìm tiến trình cloudflared.
func cloudflaredRunning() bool {
	entries, err := os.ReadDir("/proc")
	if err != nil {
		return false
	}
	for _, e := range entries {
		if !e.IsDir() || e.Name()[0] < '0' || e.Name()[0] > '9' {
			continue
		}
		b, err := os.ReadFile("/proc/" + e.Name() + "/cmdline")
		if err != nil {
			continue
		}
		if strings.Contains(string(b), "cloudflared") {
			return true
		}
	}
	return false
}

// startedAtGlobal để dashboard tính uptime.
var startedAtGlobal = time.Now()

/* ============================================================
   Test send
   ============================================================ */

// testSendTask gửi thử thông báo cho một task, không đổi lịch.
func (a *AdminServer) testSendTask(t AdminTask, now time.Time) (bool, string) {
	subject, htmlBody, plain := composeReminder(Task{
		ID: t.ID, Title: t.Title, Detail: t.Detail, Category: t.Category,
		Priority: t.Priority, DueAt: t.DueAt, RemindAt: t.RemindAt,
		Channels: t.Channels,
	}, "reminder", a.cfg)

	channels := t.Channels
	if len(channels) == 0 {
		if a.cfg.OwnerChatID != "" {
			channels = []Channel{{Kind: "telegram", Address: a.cfg.OwnerChatID}}
		} else if a.cfg.TaskDefaultEmail != "" {
			channels = []Channel{{Kind: "email", Address: a.cfg.TaskDefaultEmail}}
		}
	}
	if len(channels) == 0 {
		return false, "chưa cấu hình kênh nhận (OWNER_CHAT_ID / TASK_DEFAULT_EMAIL)"
	}

	var results []string
	anyOK := false
	for _, ch := range channels {
		switch ch.Kind {
		case "telegram":
			if a.cfg.DryRun {
				results = append(results, "telegram "+ch.Address+": dry-run")
				anyOK = true
				continue
			}
			tg := NewTelegramClient(a.cfg)
			if !tg.Enabled() {
				results = append(results, "telegram: chưa cấu hình BOT_TOKEN")
				continue
			}
			_, err := tg.Send(context.Background(), sendOptions{
				ChatID: ch.Address,
				Text:   "[THỬ] " + telegramReminderText(taskFromAdmin(t), "reminder", a.cfg),
			})
			if err != nil {
				results = append(results, "telegram "+ch.Address+": "+err.Error())
			} else {
				results = append(results, "telegram "+ch.Address+": đã gửi")
				anyOK = true
			}
		case "email":
			mail := NewMailer(a.cfg.SMTP)
			if !mail.Configured() {
				results = append(results, "email: chưa cấu hình SMTP")
				continue
			}
			if a.cfg.DryRun {
				results = append(results, "email "+ch.Address+": dry-run")
				anyOK = true
				continue
			}
			if err := mail.Send(ch.Address, "[THỬ] "+subject, htmlBody, plain); err != nil {
				results = append(results, "email "+ch.Address+": "+err.Error())
			} else {
				results = append(results, "email "+ch.Address+": đã gửi")
				anyOK = true
			}
		}
	}
	return anyOK, strings.Join(results, " | ")
}

func taskFromAdmin(t AdminTask) Task {
	return Task{
		ID: t.ID, Title: t.Title, Detail: t.Detail, Category: t.Category,
		Priority: t.Priority, DueAt: t.DueAt, RemindAt: t.RemindAt,
		Channels: t.Channels,
	}
}

var _ = sort.Strings
