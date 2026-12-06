package main

import (
	"context"
	"encoding/json"
	"fmt"
	"net/http"
	"strconv"
	"strings"
	"time"
)

// handleUpdate định tuyến mọi cập nhật từ Telegram.
// Chỉ ADMIN_IDS / OWNER_CHAT_ID mới được điều khiển bot; tin từ người lạ bị bỏ qua
// (không trả lời để tránh dò tìm bot).
func (a *App) handleUpdate(ctx context.Context, u tgUpdate) {
	if u.CallbackQuery != nil {
		a.handleCallback(ctx, u.CallbackQuery)
		return
	}
	msg := u.Message
	if msg == nil {
		msg = u.EditedMessage
	}
	if msg == nil {
		return
	}

	senderID := SenderIDOf(msg)
	chatID := ChatIDOf(msg)
	if !a.cfg.IsAdmin(senderID) && !a.cfg.IsAdmin(chatID) {
		logf("bỏ qua tin từ người lạ chat=%s user=%s", chatID, senderID)
		return
	}

	text := strings.TrimSpace(msg.Text)
	replyTo := int64(0)
	if msg.ReplyToMessage != nil {
		replyTo = msg.ReplyToMessage.MessageID
	}

	// 1) /reply <session_id> <text> hoặc reply trực tiếp vào tin của bot.
	if sid, body, ok := ParseReplyCommand(text); ok {
		if sid == "" {
			// /reply <text> — lấy phiên từ tin được reply
			sid, _ = a.chat.FindSessionByTelegramReply(replyTo)
		}
		if sid == "" {
			_, _ = a.tg.Send(ctx, sendOptions{
				ChatID:  chatID,
				Text:    "Không xác định được phiên chat. Reply trực tiếp vào tin của khách, hoặc dùng <code>/reply &lt;session_id&gt; nội dung</code>.",
				ReplyTo: msg.MessageID,
			})
			return
		}
		a.adminReply(ctx, chatID, msg.MessageID, sid, body)
		return
	}

	// 2) Reply thường vào tin của bot ⇒ chuyển thành câu trả lời cho phiên đó.
	if replyTo != 0 {
		if sid, _ := a.chat.FindSessionByTelegramReply(replyTo); sid != "" {
			a.adminReply(ctx, chatID, msg.MessageID, sid, text)
			return
		}
	}

	// 3) Admin đang có ForceReply chờ (và tin này không phải reply): coi là câu
	// trả lời cho phiên đó. Chỉ hiệu lực 10 phút để tin nhắn rời rạc sau này
	// không bị gửi nhầm cho khách.
	if replyTo == 0 && text != "" && !strings.HasPrefix(text, "/") && a.cfg.IsAdmin(senderID) {
		if sid, ok := a.takePendingReply(); ok {
			if sess, _ := a.store.GetSession(sid); sess != nil {
				a.adminReply(ctx, chatID, msg.MessageID, sid, text)
				return
			}
		}
	}

	// 4) Lệnh quản trị.
	switch firstWord(text) {
	case "/start", "/help":
		_, _ = a.tg.Send(ctx, sendOptions{ChatID: chatID, Text: a.helpText(), ReplyTo: msg.MessageID})
	case "/status":
		a.sendStatus(ctx, chatID, msg.MessageID)
	case "/restart":
		a.requestRestart(ctx, chatID, msg.MessageID, "manual")
	case "/health":
		a.sendHealth(ctx, chatID, msg.MessageID)
	case "/sessions":
		a.sendSessions(ctx, chatID, msg.MessageID)
	case "/reply":
		_, _ = a.tg.Send(ctx, sendOptions{ChatID: chatID,
			Text:    "Cú pháp: <code>/reply &lt;session_id&gt; nội dung</code>, hoặc reply vào tin của khách.",
			ReplyTo: msg.MessageID})
	default:
		if strings.HasPrefix(text, "/") {
			_, _ = a.tg.Send(ctx, sendOptions{ChatID: chatID, Text: a.helpText(), ReplyTo: msg.MessageID})
		}
	}
}

// pendingReplyTTL giới hạn thời gian một lần "chờ trả lời" có hiệu lực.
const pendingReplyTTL = 10 * time.Minute

func (a *App) setPendingReply(sid string, now time.Time) {
	v := sid + "@" + strconv.FormatInt(now.Add(pendingReplyTTL).Unix(), 10)
	if err := a.store.SetKV("pending_reply", v); err != nil {
		logf("lưu pending_reply lỗi: %v", err)
	}
}

// takePendingReply đọc và xoá (dùng một lần) phiên đang chờ trả lời.
func (a *App) takePendingReply() (string, bool) {
	raw, err := a.store.GetKV("pending_reply")
	if err != nil || raw == "" {
		return "", false
	}
	_ = a.store.SetKV("pending_reply", "")
	sid, tsStr, ok := strings.Cut(raw, "@")
	if !ok || sid == "" {
		return "", false
	}
	exp, err := strconv.ParseInt(tsStr, 10, 64)
	if err != nil || time.Now().Unix() > exp {
		return "", false
	}
	return sid, true
}

func (a *App) clearPendingReply() { _ = a.store.SetKV("pending_reply", "") }

func firstWord(text string) string {
	f := strings.Fields(text)
	if len(f) == 0 {
		return ""
	}
	return strings.ToLower(strings.SplitN(f[0], "@", 2)[0])
}

func (a *App) adminReply(ctx context.Context, chatID string, replyTo int64, sid, body string) {
	now := time.Now()
	a.clearPendingReply()
	if err := a.chat.HandleAdminReply(ctx, sid, body, now); err != nil {
		_, _ = a.tg.Send(ctx, sendOptions{
			ChatID: chatID, ReplyTo: replyTo,
			Text: "⚠️ " + EscapeHTML(err.Error()),
		})
		return
	}
	a.notifySession(sid)
	_, _ = a.tg.Send(ctx, sendOptions{
		ChatID: chatID, ReplyTo: replyTo,
		Text: "✅ Đã gửi tới web (phiên <code>" + EscapeHTML(sid) + "</code>).",
	})
}

// notifySession đẩy tin mới nhất xuống các SSE client đang mở.
func (a *App) notifySession(sid string) {
	var last ChatMessage
	rows, err := a.store.db.Query(
		`SELECT id, session_id, role, text, ts FROM messages WHERE session_id = ? ORDER BY id DESC LIMIT 1`, sid)
	if err == nil {
		if rows.Next() {
			_ = rows.Scan(&last.ID, &last.SessionID, &last.Role, &last.Text, &last.TS)
		}
		rows.Close()
	}
	if last.ID > 0 {
		a.publish(sid, last)
	}
}

func (a *App) handleCallback(ctx context.Context, cb *tgCallback) {
	senderID := ""
	if cb.From != nil {
		senderID = strconv.FormatInt(cb.From.ID, 10)
	}
	if !a.cfg.IsAdmin(senderID) && cb.Message != nil && !a.cfg.IsAdmin(ChatIDOf(cb.Message)) {
		_ = a.tg.AnswerCallback(ctx, cb.ID, "Không có quyền.")
		return
	}

	chatID := ""
	var msgID int64
	if cb.Message != nil {
		chatID = ChatIDOf(cb.Message)
		msgID = cb.Message.MessageID
	}

	action, arg, _ := strings.Cut(cb.Data, ":")
	now := time.Now()

	switch action {
	case "reply":
		sid := arg
		if sid == "" {
			_ = a.tg.AnswerCallback(ctx, cb.ID, "Thiếu session.")
			return
		}
		_ = a.tg.AnswerCallback(ctx, cb.ID, "Nhập nội dung trả lời")
		promptID, err := a.tg.Send(ctx, sendOptions{
			ChatID:     chatID,
			ReplyTo:    msgID,
			ForceReply: "Nhập nội dung trả lời khách…",
			Text: "✍️ Trả lời phiên <code>" + EscapeHTML(sid) + "</code>:\n" +
				"Reply vào tin này, hoặc gõ:\n<code>/reply " + EscapeHTML(sid) + " nội dung</code>",
		})
		if err != nil {
			logf("gửi ForceReply lỗi: %v", err)
			return
		}
		// Map cả tin prompt: admin reply vào chính tin này cũng phải định tuyến đúng.
		if err := a.store.LinkTelegram(promptID, sid, "prompt"); err != nil {
			logf("map ForceReply message_id=%d lỗi: %v", promptID, err)
		}
		// Telegram không phải client nào cũng giữ reply_to_message khi ForceReply
		// (một số bản Android gửi tin trơn). Ghi nhớ phiên đang chờ để tin kế
		// tiếp không có reply_to vẫn tới đúng khách.
		a.setPendingReply(sid, time.Now())

	case "busy":
		sid := arg
		if err := a.chat.MarkBusy(sid, now); err != nil {
			_ = a.tg.AnswerCallback(ctx, cb.ID, "Không đánh dấu được: "+err.Error())
			return
		}
		_ = a.tg.AnswerCallback(ctx, cb.ID, "Đã báo khách là admin bận")
		if msgID != 0 {
			_ = a.tg.EditText(ctx, chatID, msgID, "⏳ Đã báo khách: <b>admin đang bận</b>.\nPhiên: <code>"+EscapeHTML(sid)+"</code>")
		}
		a.notifySession(sid)

	case "restart":
		sid := arg
		a.requestRestartConfirm(ctx, cb, sid)

	case "confirm_restart":
		sid, ok := a.restart.Consume(arg, now)
		if !ok {
			_ = a.tg.AnswerCallback(ctx, cb.ID, "Yêu cầu đã hết hạn hoặc không hợp lệ")
			return
		}
		_ = a.tg.AnswerCallback(ctx, cb.ID, "Đang khởi động lại…")
		if cb.Message != nil {
			_ = a.tg.EditText(ctx, chatID, msgID, "🔄 <b>Đang khởi động lại server…</b>")
		}
		a.doRestart(ctx, chatID, sid)

	case "cancel_restart":
		_, _ = a.restart.Consume(arg, now) // huỷ token
		_ = a.tg.AnswerCallback(ctx, cb.ID, "Đã huỷ")
		if cb.Message != nil {
			_ = a.tg.EditText(ctx, chatID, msgID, "❌ <b>Đã huỷ yêu cầu khởi động lại.</b>")
		}

	default:
		_ = a.tg.AnswerCallback(ctx, cb.ID, "Không hiểu hành động")
	}
}

func (a *App) requestRestart(ctx context.Context, chatID string, replyTo int64, sid string) {
	if !a.cfg.AllowRestart {
		_, _ = a.tg.Send(ctx, sendOptions{ChatID: chatID, ReplyTo: replyTo,
			Text: "⛔ ALLOW_RESTART=0 — bot không được phép khởi động lại server."})
		return
	}
	token, err := a.restart.Request(sid, time.Now())
	if err != nil {
		_, _ = a.tg.Send(ctx, sendOptions{ChatID: chatID, ReplyTo: replyTo,
			Text: "⚠️ " + EscapeHTML(err.Error())})
		return
	}
	hint := "Bước 2/2: xác nhận thao tác."
	if a.cfg.DryRun {
		hint += "\n<i>(DRY_RUN=1 — sẽ không thực thi thật)</i>"
	}
	_, err = a.tg.Send(ctx, sendOptions{
		ChatID: chatID, ReplyTo: replyTo,
		Text: "🔄 <b>Yêu cầu khởi động lại server</b>\n\n" +
			(hint) + "\nHết hạn sau 2 phút.",
		Buttons: [][]InlineButton{
			{
				{Text: "✅ Xác nhận khởi động lại", CallbackData: "confirm_restart:" + token},
				{Text: "❌ Huỷ", CallbackData: "cancel_restart:" + token},
			},
		},
	})
	if err != nil {
		logf("gửi xác nhận restart lỗi: %v", err)
	}
}

func (a *App) requestRestartConfirm(ctx context.Context, cb *tgCallback, sid string) {
	chatID := ""
	if cb.Message != nil {
		chatID = ChatIDOf(cb.Message)
	}
	if !a.cfg.AllowRestart {
		_ = a.tg.AnswerCallback(ctx, cb.ID, "ALLOW_RESTART=0")
		return
	}
	token, err := a.restart.Request(sid, time.Now())
	if err != nil {
		_ = a.tg.AnswerCallback(ctx, cb.ID, err.Error())
		return
	}
	_ = a.tg.AnswerCallback(ctx, cb.ID, "Cần xác nhận thêm 1 bước")

	text := "🔄 <b>Xác nhận khởi động lại server</b>\n\nHết hạn sau 2 phút."
	if sid != "" {
		text += "\nPhiên đang mở: <code>" + EscapeHTML(sid) + "</code>"
	}
	if a.cfg.DryRun {
		text += "\n<i>(DRY_RUN=1 — không thực thi thật)</i>"
	}
	_, err = a.tg.Send(ctx, sendOptions{
		ChatID: chatID, Text: text,
		Buttons: [][]InlineButton{
			{
				{Text: "✅ Xác nhận", CallbackData: "confirm_restart:" + token},
				{Text: "❌ Huỷ", CallbackData: "cancel_restart:" + token},
			},
		},
	})
	if err != nil {
		logf("gửi xác nhận restart lỗi: %v", err)
	}
}

// doRestart thực thi và thông báo. Nếu DRY_RUN chỉ báo, không đổi gì.
func (a *App) doRestart(ctx context.Context, chatID, sid string) {
	if sid != "" {
		now := time.Now()
		_, _ = a.store.AddMessage(sid, "system", "Server đang khởi động lại…", now)
		a.notifySession(sid)
	}

	if a.cfg.DryRun {
		_, _ = a.tg.Send(ctx, sendOptions{ChatID: chatID,
			Text: "🧪 <b>DRY_RUN:</b> đã mô phỏng khởi động lại, không thực thi.\n" +
				"Đặt <code>DRY_RUN=0</code> và <code>ALLOW_RESTART=1</code> để bật thật."})
		return
	}

	_, _ = a.tg.Send(ctx, sendOptions{ChatID: chatID,
		Text: "🔄 <b>Server đang khởi động lại…</b>\nBot sẽ trả lời lại sau ~5 giây."})

	// Chạy trong goroutine riêng để kịp gửi thông báo trước khi process bị exec.
	go func() {
		time.Sleep(1500 * time.Millisecond)
		ctx2, cancel := context.WithTimeout(context.Background(), 30*time.Second)
		defer cancel()
		if err := a.restart.Execute(ctx2); err != nil {
			logf("restart lỗi: %v", err)
			_, _ = a.tg.Send(context.Background(), sendOptions{ChatID: chatID,
				Text: "⚠️ Khởi động lại lỗi: " + EscapeHTML(err.Error())})
		}
	}()
}

func (a *App) sendStatus(ctx context.Context, chatID string, replyTo int64) {
	n, _ := a.store.TaskCount()
	var b strings.Builder
	b.WriteString("<b>📊 Trạng thái phone-site</b>\n\n")
	fmt.Fprintf(&b, "Phiên bản: <code>%s</code>\n", EscapeHTML(a.cfg.Version))
	fmt.Fprintf(&b, "Hoạt động: %s\n", fmtDuration(time.Since(a.startedAt)))
	fmt.Fprintf(&b, "Task đã cache: %d\n", n)
	fmt.Fprintf(&b, "Telegram: %s\n", a.cfg.TelegramMode)
	fmt.Fprintf(&b, "DRY_RUN: %v\n", a.cfg.DryRun)
	fmt.Fprintf(&b, "Nhắc việc: mỗi %s\n", a.cfg.TickInterval)
	fmt.Fprintf(&b, "Giờ máy: %s\n", time.Now().In(a.cfg.Location).Format("02/01/2006 15:04:05 MST"))
	_, _ = a.tg.Send(ctx, sendOptions{ChatID: chatID, Text: b.String(), ReplyTo: replyTo})
}

func (a *App) sendHealth(ctx context.Context, chatID string, replyTo int64) {
	text := "❤️ Service phản hồi bình thường."
	if a.cfg.HealthURL != "" {
		client := &http.Client{Timeout: 10 * time.Second}
		req, err := http.NewRequestWithContext(ctx, http.MethodGet, a.cfg.HealthURL, nil)
		if err == nil {
			if resp, err := client.Do(req); err == nil {
				resp.Body.Close()
				if resp.StatusCode < 400 {
					text += "\n" + EscapeHTML(a.cfg.HealthURL) + " → OK"
				} else {
					text += "\n⚠️ " + EscapeHTML(a.cfg.HealthURL) + " → HTTP " + strconv.Itoa(resp.StatusCode)
				}
			} else {
				text += "\n⚠️ " + EscapeHTML(a.cfg.HealthURL) + " → " + EscapeHTML(err.Error())
			}
		}
	}
	_, _ = a.tg.Send(ctx, sendOptions{ChatID: chatID, Text: text, ReplyTo: replyTo})
}

func (a *App) sendSessions(ctx context.Context, chatID string, replyTo int64) {
	rows, err := a.store.db.Query(
		`SELECT id, status, last_seen FROM sessions ORDER BY last_seen DESC LIMIT 10`)
	if err != nil {
		_, _ = a.tg.Send(ctx, sendOptions{ChatID: chatID, Text: "Lỗi đọc phiên.", ReplyTo: replyTo})
		return
	}
	defer rows.Close()

	var b strings.Builder
	b.WriteString("<b>💬 10 phiên gần nhất</b>\n\n")
	n := 0
	for rows.Next() {
		var id, status string
		var seen int64
		if rows.Scan(&id, &status, &seen) != nil {
			continue
		}
		n++
		fmt.Fprintf(&b, "<code>%s</code> · %s · %s\n", id, EscapeHTML(status),
			time.Unix(seen, 0).In(a.cfg.Location).Format("02/01 15:04"))
	}
	if n == 0 {
		b.WriteString("(chưa có phiên nào)")
	}
	_, _ = a.tg.Send(ctx, sendOptions{ChatID: chatID, Text: b.String(), ReplyTo: replyTo})
}

func (a *App) helpText() string {
	return "<b>🤖 Bot hỗ trợ web — Mai Huy Hoạt</b>\n\n" +
		"<b>Trả lời khách:</b>\n" +
		"• Bấm nút <b>✍️ Trả lời</b> rồi gõ nội dung\n" +
		"• Hoặc reply vào tin của khách\n" +
		"• Hoặc <code>/reply &lt;session_id&gt; nội dung</code>\n\n" +
		"<b>Lệnh:</b>\n" +
		"/status — trạng thái service\n" +
		"/sessions — 10 phiên gần nhất\n" +
		"/health — kiểm tra HTTP\n" +
		"/restart — khởi động lại server (2 bước)\n" +
		"/help — trợ giúp"
}

/* ---------------- Webhook mode ---------------- */

func (a *App) handleTelegramWebhook(w http.ResponseWriter, r *http.Request) {
	if a.cfg.TelegramMode != "webhook" {
		http.NotFound(w, r)
		return
	}
	if r.Method != http.MethodPost {
		http.Error(w, "POST only", http.StatusMethodNotAllowed)
		return
	}
	if !secureEqual(r.Header.Get("X-Telegram-Bot-Api-Secret-Token"), a.cfg.WebhookSecret) {
		http.Error(w, "forbidden", http.StatusForbidden)
		return
	}

	var u tgUpdate
	dec := json.NewDecoder(http.MaxBytesReader(w, r.Body, 1<<20))
	if err := dec.Decode(&u); err != nil {
		http.Error(w, "bad json", http.StatusBadRequest)
		return
	}
	ctx, cancel := context.WithTimeout(context.Background(), 20*time.Second)
	defer cancel()
	a.handleUpdate(ctx, u)
	w.WriteHeader(http.StatusOK)
}

func fmtDuration(d time.Duration) string {
	d = d.Round(time.Second)
	days := int(d.Hours()) / 24
	hours := int(d.Hours()) % 24
	mins := int(d.Minutes()) % 60
	if days > 0 {
		return fmt.Sprintf("%d ngày %d giờ", days, hours)
	}
	if hours > 0 {
		return fmt.Sprintf("%d giờ %d phút", hours, mins)
	}
	return fmt.Sprintf("%d phút", mins)
}
