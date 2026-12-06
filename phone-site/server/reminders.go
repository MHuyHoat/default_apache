package main

import (
	"context"
	"fmt"
	"html"
	"strings"
	"time"
)

// ReminderService port logic ReminderDispatcher.php: quét dueReminders và
// overdueTasks, gửi Telegram (bắt buộc) + email (nếu có), ghi log chống trùng.
type ReminderService struct {
	cfg    *Config
	store  *Store
	sender Sender
}

func NewReminderService(cfg *Config, store *Store, tg *TelegramClient, mail *Mailer) *ReminderService {
	return &ReminderService{cfg: cfg, store: store, sender: newLiveSender(cfg, tg, mail)}
}

type RunResult struct {
	Sent   int
	Failed int
	Detail []string
}

// RunOnce quét và gửi một lượt (dùng bởi scheduler và CLI --once).
func (r *ReminderService) RunOnce(ctx context.Context, limit int) (RunResult, error) {
	var res RunResult
	now := time.Now()

	due, err := r.store.DueReminders(now, limit)
	if err != nil {
		return res, fmt.Errorf("truy vấn dueReminders: %w", err)
	}
	for _, t := range due {
		ok, detail := r.notify(ctx, t, "reminder", now)
		if ok {
			res.Sent++
		} else {
			res.Failed++
		}
		res.Detail = append(res.Detail, fmt.Sprintf("[reminder] #%d %s => %s", t.ID, t.Title, detail))
	}

	overdue, err := r.store.OverdueTasks(now, limit)
	if err != nil {
		return res, fmt.Errorf("truy vấn overdueTasks: %w", err)
	}
	for _, t := range overdue {
		ok, detail := r.notify(ctx, t, "overdue", now)
		if ok {
			res.Sent++
		} else {
			res.Failed++
		}
		res.Detail = append(res.Detail, fmt.Sprintf("[overdue] #%d %s => %s", t.ID, t.Title, detail))
	}

	return res, nil
}

// notify gửi trên mọi kênh; trả true nếu ít nhất một kênh thành công.
func (r *ReminderService) notify(ctx context.Context, t Task, kind string, now time.Time) (bool, string) {
	channels := r.resolveChannels(t)
	if len(channels) == 0 {
		// Không có kênh thì ghi failed để retry sau khi bổ sung cấu hình,
		// đồng thời không vượt ngưỡng 5 lần.
		_ = r.store.LogNotification(t.ID, kind+"/telegram", "", false, "chưa cấu hình kênh nhận nhắc")
		return false, "chưa có kênh nhận nhắc"
	}

	subject, htmlBody, plain := composeReminder(t, kind, r.cfg)

	// DRY_RUN: chỉ mô phỏng, KHÔNG ghi notification để không làm bẩn dữ liệu
	// thật (bật DRY_RUN rồi tắt không được khiến nhắc việc bị coi là đã gửi).
	if r.cfg.DryRun {
		parts := make([]string, 0, len(channels))
		for _, ch := range channels {
			parts = append(parts, ch.Kind+" "+ch.Address+": dry-run")
		}
		return true, "DRY_RUN (không ghi DB) " + strings.Join(parts, " | ")
	}

	// occurrence_at = mốc gốc của lần nhắc này (remind_at hoặc due_at). Mọi
	// kênh của cùng occurrence dùng chung mốc này để unique index chặn trùng.
	occ := occurrenceFor(t, kind)

	anyOK := false
	var results []string

	for _, ch := range channels {
		label := channelLabel(kind, ch.Kind)

		// Claim TRƯỚC khi gửi: nếu người khác (tick khác/process khác) đã
		// claim hoặc đã gửi thành công thì bỏ qua, không gửi trùng.
		claimID, won, err := r.store.ClaimNotification(t.UID, t.ID, occ, kind, label, ch.Address, now)
		if err != nil {
			results = append(results, label+": lỗi claim "+errString(err))
			continue
		}
		if !won {
			results = append(results, label+": đã gửi/đang gửi")
			anyOK = true // coi như đã xử lý, không tính là lỗi
			continue
		}

		switch ch.Kind {
		case "telegram":
			if !r.sender.TelegramReady() {
				_ = r.store.FinishNotification(claimID, false, "BOT_TOKEN chưa cấu hình", now)
				results = append(results, "telegram: chưa cấu hình")
				continue
			}
			sendErr := r.sender.SendTelegram(ctx, ch.Address, t, kind)
			_ = r.store.FinishNotification(claimID, sendErr == nil, errString(sendErr), now)
			if sendErr == nil {
				anyOK = true
				results = append(results, "telegram: đã gửi")
			} else {
				results = append(results, "telegram: "+errString(sendErr))
			}

		case "email":
			if !r.sender.EmailReady() {
				_ = r.store.FinishNotification(claimID, false, "SMTP chưa cấu hình", now)
				results = append(results, "email: chưa cấu hình")
				continue
			}
			sendErr := r.sender.SendEmail(ch.Address, subject, htmlBody, plain)
			_ = r.store.FinishNotification(claimID, sendErr == nil, errString(sendErr), now)
			if sendErr == nil {
				anyOK = true
				results = append(results, "email "+ch.Address+": đã gửi")
			} else {
				results = append(results, "email "+ch.Address+": "+errString(sendErr))
			}
		}
	}

	return anyOK, strings.Join(results, " | ")
}

// resolveChannels dùng đúng quy tắc app PHP: kênh riêng của task → nếu trống
// thì fallback TASK_DEFAULT_EMAIL + TELEGRAM_CHAT_ID.
func (r *ReminderService) resolveChannels(t Task) []Channel {
	var out []Channel
	for _, ch := range t.Channels {
		if strings.TrimSpace(ch.Address) == "" {
			continue
		}
		kind := strings.ToLower(strings.TrimSpace(ch.Kind))
		if kind != "email" && kind != "telegram" {
			continue
		}
		out = append(out, Channel{Kind: kind, Address: strings.TrimSpace(ch.Address)})
	}
	if len(out) > 0 {
		return out
	}

	// Fallback môi trường: trên điện thoại dùng OWNER_CHAT_ID làm kênh Telegram.
	if r.cfg.TaskDefaultEmail != "" {
		out = append(out, Channel{Kind: "email", Address: r.cfg.TaskDefaultEmail})
	}
	if r.cfg.OwnerChatID != "" {
		out = append(out, Channel{Kind: "telegram", Address: r.cfg.OwnerChatID})
	}
	return out
}

// occurrenceFor trả mốc gốc (Unix giây) của lần nhắc: remind_at cho nhắc
// thường, due_at cho quá hạn. Fallback now khi thiếu (không nên xảy ra vì
// truy vấn đã lọc NOT NULL).
func occurrenceFor(t Task, kind string) int64 {
	if kind == "overdue" {
		if t.DueAt != nil {
			return *t.DueAt
		}
	} else if t.RemindAt != nil {
		return *t.RemindAt
	}
	if t.RemindAt != nil {
		return *t.RemindAt
	}
	if t.DueAt != nil {
		return *t.DueAt
	}
	return time.Now().Unix()
}

func errString(err error) string {
	if err == nil {
		return ""
	}
	return truncate(err.Error(), 300)
}

/* ---------------- Soạn nội dung ---------------- */

func categoryLabel(key string) string {
	switch key {
	case "day":
		return "Dạy học"
	case "grading":
		return "Chấm bài"
	case "exam":
		return "Thi cử"
	case "meeting":
		return "Họp"
	case "admin":
		return "Hành chính"
	case "personal":
		return "Cá nhân"
	default:
		return "Khác"
	}
}

func priorityLabel(key string) string {
	switch key {
	case "high":
		return "Cao"
	case "low":
		return "Thấp"
	default:
		return "Bình thường"
	}
}

func vnDateTime(ts *int64, loc *time.Location) string {
	if ts == nil {
		return ""
	}
	t := time.Unix(*ts, 0).In(loc)
	days := [...]string{"CN", "T2", "T3", "T4", "T5", "T6", "T7"}
	return days[int(t.Weekday())] + ", " + t.Format("02/01/2006 15:04")
}

func composeReminder(t Task, kind string, cfg *Config) (subject, htmlBody, plain string) {
	isOverdue := kind == "overdue"
	due := vnDateTime(t.DueAt, cfg.Location)
	cat := categoryLabel(t.Category)
	prio := priorityLabel(t.Priority)

	subject = "⏰ Nhắc việc: " + t.Title
	if isOverdue {
		subject = "⚠️ Quá hạn: " + t.Title
	}

	heading := "⏰ Nhắc việc"
	color := "#4f46e5"
	if isOverdue {
		heading = "⚠️ Công việc quá hạn"
		color = "#dc2626"
	}

	var rows strings.Builder
	if due != "" {
		rows.WriteString(`<tr><td style="padding:6px 0;color:#64748b">Hạn</td><td style="padding:6px 0;font-weight:600">` + html.EscapeString(due) + `</td></tr>`)
	}
	rows.WriteString(`<tr><td style="padding:6px 0;color:#64748b">Nhóm</td><td style="padding:6px 0">` + html.EscapeString(cat) + `</td></tr>`)
	rows.WriteString(`<tr><td style="padding:6px 0;color:#64748b">Ưu tiên</td><td style="padding:6px 0">` + html.EscapeString(prio) + `</td></tr>`)

	detail := ""
	if strings.TrimSpace(t.Detail) != "" {
		detail = `<p style="margin:0 0 14px;color:#475569;line-height:1.65">` +
			strings.ReplaceAll(html.EscapeString(t.Detail), "\n", "<br>") + `</p>`
	}

	htmlBody = `<div style="font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;max-width:560px;margin:0 auto;padding:24px;background:#f8fafc;border-radius:14px">` +
		`<div style="background:` + color + `;color:#fff;padding:16px 20px;border-radius:10px;font-size:16px;font-weight:700">` + heading + `</div>` +
		`<div style="background:#fff;padding:20px;border-radius:10px;margin-top:12px">` +
		`<h2 style="margin:0 0 12px;font-size:19px;color:#0f172a">` + html.EscapeString(t.Title) + `</h2>` +
		detail +
		`<table style="font-size:14px;border-collapse:collapse">` + rows.String() + `</table>` +
		`<div style="margin-top:18px"><a href="` + cfg.SiteURL + `/admin/tasks" style="background:#4f46e5;color:#fff;padding:9px 16px;border-radius:8px;text-decoration:none;font-size:14px;font-weight:600">Mở danh sách công việc</a></div>` +
		`</div><p style="text-align:center;color:#94a3b8;font-size:12px;margin-top:16px">Hub Giáo viên Tin học — Mai Huy Hoạt</p></div>`

	prefix := "[NHẮC VIỆC] "
	if isOverdue {
		prefix = "[QUÁ HẠN] "
	}
	plain = prefix + t.Title + "\n"
	if due != "" {
		plain += "Hạn: " + due + "\n"
	}
	plain += "Nhóm: " + cat + " · Ưu tiên: " + prio + "\n"
	if t.Detail != "" {
		plain += "\n" + t.Detail + "\n"
	}
	return subject, htmlBody, plain
}

func telegramReminderText(t Task, kind string, cfg *Config) string {
	isOverdue := kind == "overdue"
	head := "⏰ <b>Nhắc việc</b>"
	if isOverdue {
		head = "⚠️ <b>Công việc quá hạn</b>"
	}
	var b strings.Builder
	b.WriteString(head + "\n\n<b>" + EscapeHTML(t.Title) + "</b>\n")
	if due := vnDateTime(t.DueAt, cfg.Location); due != "" {
		b.WriteString("\n<i>Hạn:</i> " + EscapeHTML(due) + "\n")
	}
	b.WriteString("<i>Nhóm:</i> " + EscapeHTML(categoryLabel(t.Category)))
	b.WriteString(" · <i>Ưu tiên:</i> " + EscapeHTML(priorityLabel(t.Priority)) + "\n")
	if t.Detail != "" {
		b.WriteString("\n" + EscapeHTML(truncate(t.Detail, 600)) + "\n")
	}
	b.WriteString("\n<i>Task #" + fmt.Sprint(t.ID) + "</i>")
	return b.String()
}
