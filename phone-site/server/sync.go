package main

import (
	"crypto/subtle"
	"encoding/json"
	"fmt"
	"net/http"
	"strings"
	"time"
)

// SyncRequest là body của POST /api/tasks/sync từ app chính.
//
// snapshot=true: thay toàn bộ danh sách. snapshot=false: upsert + xoá deleted_ids.
// last_reminder_sent_at / last_overdue_sent_at giúp điện thoại biết task nào đã
// được PC gửi rồi, tránh gửi lại ngay sau khi chuyển (idempotent chuyển đổi).
type SyncRequest struct {
	Snapshot bool       `json:"snapshot"`
	Tasks    []SyncTask `json:"tasks"`
	Deleted  []int64    `json:"deleted_ids"`
	Source   string     `json:"source,omitempty"`
}

type SyncTask struct {
	ID                 int64     `json:"id"`
	UserID             int64     `json:"user_id"`
	Title              string    `json:"title"`
	Detail             string    `json:"detail"`
	Category           string    `json:"category"`
	Priority           string    `json:"priority"`
	Status             string    `json:"status"`
	DueAt              string    `json:"due_at"`
	RemindAt           string    `json:"remind_at"`
	RemindLead         int       `json:"remind_lead"`
	Channels           []Channel `json:"channels"`
	LastReminderSentAt string    `json:"last_reminder_sent_at,omitempty"`
	LastOverdueSentAt  string    `json:"last_overdue_sent_at,omitempty"`
}

type SyncResponse struct {
	OK        bool   `json:"ok"`
	Upserted  int    `json:"upserted"`
	Removed   int    `json:"removed"`
	Imported  int    `json:"imported_marks"`
	Total     int    `json:"total_tasks"`
	ServerNow string `json:"server_now"`
}

// HandleSync xử lý POST /api/tasks/sync. Bảo vệ bằng header X-Sync-Secret.
func (a *App) HandleSync(w http.ResponseWriter, r *http.Request) {
	if a.cfg.SyncSecret == "" {
		writeJSON(w, http.StatusServiceUnavailable, map[string]any{
			"ok": false, "error": "SYNC_SECRET chưa được cấu hình trên điện thoại",
		})
		return
	}
	if !secureEqual(r.Header.Get("X-Sync-Secret"), a.cfg.SyncSecret) {
		writeJSON(w, http.StatusUnauthorized, map[string]any{"ok": false, "error": "secret không đúng"})
		return
	}

	var req SyncRequest
	dec := json.NewDecoder(http.MaxBytesReader(w, r.Body, 16<<20))
	dec.DisallowUnknownFields()
	if err := dec.Decode(&req); err != nil {
		writeJSON(w, http.StatusBadRequest, map[string]any{"ok": false, "error": "JSON không hợp lệ: " + err.Error()})
		return
	}

	tasks := make([]Task, 0, len(req.Tasks))
	for i, st := range req.Tasks {
		if st.ID <= 0 {
			writeJSON(w, http.StatusUnprocessableEntity, map[string]any{
				"ok": false, "error": fmt.Sprintf("tasks[%d]: thiếu id", i),
			})
			return
		}
		if strings.TrimSpace(st.Title) == "" {
			writeJSON(w, http.StatusUnprocessableEntity, map[string]any{
				"ok": false, "error": fmt.Sprintf("tasks[%d]: thiếu title", i),
			})
			return
		}
		due, err := parseSyncTime(st.DueAt)
		if err != nil {
			writeJSON(w, http.StatusUnprocessableEntity, map[string]any{
				"ok": false, "error": fmt.Sprintf("tasks[%d].due_at: %v", i, err),
			})
			return
		}
		remind, err := parseSyncTime(st.RemindAt)
		if err != nil {
			writeJSON(w, http.StatusUnprocessableEntity, map[string]any{
				"ok": false, "error": fmt.Sprintf("tasks[%d].remind_at: %v", i, err),
			})
			return
		}
		status := strings.TrimSpace(st.Status)
		if status == "" {
			status = "pending"
		}
		cat := strings.TrimSpace(st.Category)
		if cat == "" {
			cat = "khac"
		}
		prio := strings.TrimSpace(st.Priority)
		if prio == "" {
			prio = "normal"
		}
		tasks = append(tasks, Task{
			ID:         st.ID,
			UserID:     st.UserID,
			Title:      truncate(strings.TrimSpace(st.Title), 300),
			Detail:     truncate(strings.TrimSpace(st.Detail), 4000),
			Category:   cat,
			Priority:   prio,
			Status:     status,
			DueAt:      due,
			RemindAt:   remind,
			RemindLead: st.RemindLead,
			Channels:   normalizeChannels(st.Channels),
		})
	}

	upserted, removed, err := a.store.UpsertTasks(tasks, req.Deleted, req.Snapshot)
	if err != nil {
		logf("sync thất bại: %v", err)
		writeJSON(w, http.StatusInternalServerError, map[string]any{"ok": false, "error": err.Error()})
		return
	}

	// Import mốc "đã gửi" của PC để không gửi lại.
	imported := 0
	for _, st := range req.Tasks {
		if ts, err := parseSyncTime(st.LastReminderSentAt); err == nil && ts != nil {
			if created, err := a.store.MarkNotificationSent(st.ID, "telegram", time.Unix(*ts, 0)); err == nil && created {
				imported++
			}
		}
		if ts, err := parseSyncTime(st.LastOverdueSentAt); err == nil && ts != nil {
			if created, err := a.store.MarkNotificationSent(st.ID, "overdue-telegram", time.Unix(*ts, 0)); err == nil && created {
				imported++
			}
		}
	}

	total, _ := a.store.TaskCount()
	logf("sync ok: snapshot=%v upserted=%d removed=%d imported_marks=%d total=%d",
		req.Snapshot, upserted, removed, imported, total)

	writeJSON(w, http.StatusOK, SyncResponse{
		OK: true, Upserted: upserted, Removed: removed, Imported: imported,
		Total: total, ServerNow: time.Now().In(a.cfg.Location).Format(time.RFC3339),
	})
}

// HandleNotifications trả log gửi để app chính đồng bộ ngược.
func (a *App) HandleNotifications(w http.ResponseWriter, r *http.Request) {
	if a.cfg.SyncSecret == "" || !secureEqual(r.Header.Get("X-Sync-Secret"), a.cfg.SyncSecret) {
		writeJSON(w, http.StatusUnauthorized, map[string]any{"ok": false, "error": "unauthorized"})
		return
	}
	since := time.Unix(0, 0)
	if v := r.URL.Query().Get("since"); v != "" {
		if ts, err := time.Parse(time.RFC3339, v); err == nil {
			since = ts
		} else if unix, err2 := time.ParseDuration(v + "s"); err2 == nil {
			since = time.Now().Add(-unix)
		}
	}
	limit := 500
	items, err := a.store.NotificationsSince(since, limit)
	if err != nil {
		writeJSON(w, http.StatusInternalServerError, map[string]any{"ok": false, "error": err.Error()})
		return
	}
	writeJSON(w, http.StatusOK, map[string]any{"ok": true, "notifications": items})
}

func normalizeChannels(in []Channel) []Channel {
	out := make([]Channel, 0, len(in))
	for _, ch := range in {
		kind := strings.ToLower(strings.TrimSpace(ch.Kind))
		addr := strings.TrimSpace(ch.Address)
		if addr == "" || (kind != "email" && kind != "telegram") {
			continue
		}
		out = append(out, Channel{Kind: kind, Address: truncate(addr, 200)})
	}
	return out
}

// parseSyncTime nhận RFC3339 (ưu tiên, có offset) hoặc chuỗi rỗng.
func parseSyncTime(v string) (*int64, error) {
	v = strings.TrimSpace(v)
	if v == "" {
		return nil, nil
	}
	if ts, ok := parseTimeWithOffset(v); ok {
		return &ts, nil
	}
	// Layout KHÔNG có offset (datetime-local của trình duyệt): hiểu theo múi giờ
	// của ứng dụng (Asia/Ho_Chi_Minh), không phải UTC — nếu không sẽ lệch 7 giờ.
	for _, l := range []string{"2006-01-02T15:04:05", "2006-01-02T15:04", "2006-01-02 15:04:05", "2006-01-02 15:04"} {
		if t, err := time.ParseInLocation(l, v, appLocation()); err == nil {
			ts := t.Unix()
			return &ts, nil
		}
	}
	return nil, fmt.Errorf("định dạng thời gian không hỗ trợ: %q (dùng RFC3339)", v)
}

// parseTimeWithOffset chỉ nhận các layout CÓ offset tường minh.
func parseTimeWithOffset(v string) (int64, bool) {
	for _, l := range []string{time.RFC3339Nano, time.RFC3339, "2006-01-02 15:04:05Z07:00", "2006-01-02T15:04:05Z07:00"} {
		if t, err := time.Parse(l, v); err == nil {
			return t.Unix(), true
		}
	}
	return 0, false
}

// appLocation trả múi giờ ứng dụng; mặc định ICT (UTC+7) khi chưa nạp config.
func appLocation() *time.Location {
	if cfgLocation != nil {
		return cfgLocation
	}
	return time.FixedZone("ICT", 7*3600)
}

func secureEqual(a, b string) bool {
	return subtle.ConstantTimeCompare([]byte(a), []byte(b)) == 1
}
