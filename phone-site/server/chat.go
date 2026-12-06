package main

import (
	"context"
	"crypto/rand"
	"encoding/hex"
	"errors"
	"fmt"
	"strings"
	"time"
)

// ChatService điều phối phiên chat web ↔ Telegram.
//
// Luồng:
//
//	khách gửi tin ──▶ lưu SQLite ──▶ sendMessage(OWNER_CHAT_ID) kèm inline keyboard
//	                                 └─ lưu tg_links[message_id] = session_id
//	admin reply vào tin đó ──▶ tra tg_links ──▶ lưu role=admin ──▶ web polling nhận
type ChatService struct {
	cfg   *Config
	store *Store
	tg    *TelegramClient
}

func NewChatService(cfg *Config, store *Store, tg *TelegramClient) *ChatService {
	return &ChatService{cfg: cfg, store: store, tg: tg}
}

var (
	ErrSessionNotFound = errors.New("phiên chat không tồn tại hoặc đã hết hạn")
	ErrEmptyMessage    = errors.New("tin nhắn rỗng")
	ErrMessageTooLong  = errors.New("tin nhắn quá dài")
)

// NewSessionID sinh UUID v4 không cần thư viện ngoài.
func NewSessionID() (string, error) {
	var b [16]byte
	if _, err := rand.Read(b[:]); err != nil {
		return "", err
	}
	b[6] = (b[6] & 0x0f) | 0x40
	b[8] = (b[8] & 0x3f) | 0x80
	h := hex.EncodeToString(b[:])
	return h[0:8] + "-" + h[8:12] + "-" + h[12:16] + "-" + h[16:20] + "-" + h[20:32], nil
}

func (s *ChatService) CreateSession(ctx context.Context, now time.Time) (string, error) {
	id, err := NewSessionID()
	if err != nil {
		return "", err
	}
	if err := s.store.CreateSession(id, now); err != nil {
		return "", err
	}
	return id, nil
}

func (s *ChatService) GetSession(id string) (*Session, error) {
	return s.store.GetSession(id)
}

// StatusOf suy ra trạng thái hiển thị, tự chuyển sang admin_busy khi quá hạn.
func (s *ChatService) StatusOf(session *Session, now time.Time) string {
	switch session.Status {
	case "answered", "closed", "admin_busy":
		return session.Status
	}
	if session.BusyUntil > 0 && now.Unix() > session.BusyUntil {
		return "admin_busy"
	}
	return "waiting"
}

// PostUserMessage lưu tin của khách và chuyển tiếp tới Telegram.
func (s *ChatService) PostUserMessage(ctx context.Context, session *Session, text string, now time.Time) error {
	text = strings.TrimSpace(text)
	if text == "" {
		return ErrEmptyMessage
	}
	if len([]rune(text)) > s.cfg.MaxMsgLen {
		return ErrMessageTooLong
	}

	if _, err := s.store.AddMessage(session.ID, "user", text, now); err != nil {
		return err
	}

	busyUntil := now.Add(s.cfg.BusyTimeout)
	if err := s.store.SetSessionWaiting(session.ID, now, busyUntil); err != nil {
		return err
	}

	if !s.tg.Enabled() || s.cfg.OwnerChatID == "" {
		_, _ = s.store.AddMessage(session.ID, "system",
			"Kênh Telegram chưa được cấu hình trên máy chủ. Vui lòng liên hệ admin.", now)
		return nil
	}

	if s.cfg.DryRun {
		logf("[DRY_RUN] sẽ gửi Telegram tới %s: session=%s text=%q", s.cfg.OwnerChatID, session.ID, truncate(text, 120))
		return nil
	}

	msgID, err := s.tg.Send(ctx, sendOptions{
		ChatID: s.cfg.OwnerChatID,
		Text:   s.renderForAdmin(session.ID, text, now),
		Buttons: [][]InlineButton{
			{
				{Text: "✍️ Trả lời", CallbackData: "reply:" + session.ID},
				{Text: "⏳ Đang bận", CallbackData: "busy:" + session.ID},
			},
			{
				{Text: "🔄 Khởi động lại server", CallbackData: "restart:" + session.ID},
			},
		},
	})
	if err != nil {
		logf("gửi Telegram thất bại (session=%s): %v", session.ID, err)
		_, _ = s.store.AddMessage(session.ID, "system",
			"Không gửi được tin tới admin. Tin của bạn đã được lưu, admin sẽ thấy khi kết nối lại.", now)
		return nil // vẫn giữ tin để admin xem sau; không lộ lỗi hạ tầng ra web
	}

	if err := s.store.LinkTelegram(msgID, session.ID, "user"); err != nil {
		logf("không map được telegram_message_id=%d: %v", msgID, err)
	}
	return nil
}

// renderForAdmin tạo nội dung HTML an toàn (input người dùng luôn được escape).
func (s *ChatService) renderForAdmin(sessionID, text string, now time.Time) string {
	var b strings.Builder
	b.WriteString("<b>💬 Tin nhắn mới từ web</b>\n\n")
	b.WriteString(EscapeHTML(text))
	b.WriteString("\n\n<i>Phiên:</i> <code>")
	b.WriteString(EscapeHTML(sessionID))
	b.WriteString("</code>\n<i>Lúc:</i> ")
	b.WriteString(now.In(s.cfg.Location).Format("02/01/2006 15:04"))
	b.WriteString("\n\n<i>Bấm “Trả lời” rồi gõ nội dung, hoặc dùng:</i>\n<code>/reply ")
	b.WriteString(EscapeHTML(sessionID))
	b.WriteString(" nội dung</code>")
	return b.String()
}

// HandleAdminReply gửi nội dung admin trả lời xuống web.
func (s *ChatService) HandleAdminReply(ctx context.Context, sessionID, text string, now time.Time) error {
	session, err := s.store.GetSession(sessionID)
	if err != nil {
		return err
	}
	if session == nil {
		return ErrSessionNotFound
	}
	text = strings.TrimSpace(text)
	if text == "" {
		return ErrEmptyMessage
	}
	if _, err := s.store.AddMessage(sessionID, "admin", truncate(text, s.cfg.MaxMsgLen), now); err != nil {
		return err
	}
	if err := s.store.SetSessionStatus(sessionID, "answered", time.Time{}); err != nil {
		return err
	}
	logf("admin trả lời session=%s (%d ký tự)", sessionID, len([]rune(text)))

	// Không chuyển echo về Telegram để tránh vòng lặp; nếu muốn xác nhận,
	// dùng nút trả lời trực tiếp (tin đã hiện trong khung chat của admin).
	return nil
}

// MarkBusy đánh dấu admin đang bận ngay lập tức (nút bấm) và báo cho web.
func (s *ChatService) MarkBusy(sessionID string, now time.Time) error {
	session, err := s.store.GetSession(sessionID)
	if err != nil {
		return err
	}
	if session == nil {
		return ErrSessionNotFound
	}
	if err := s.store.SetSessionStatus(sessionID, "admin_busy", time.Time{}); err != nil {
		return err
	}
	_, err = s.store.AddMessage(sessionID, "system",
		"Admin đang bận. Bạn có thể để lại lời nhắn — admin sẽ trả lời khi rảnh.", now)
	return err
}

// SweepTimeouts chuyển các phiên quá BUSY_TIMEOUT_SECONDS sang admin_busy.
// Trả về số phiên vừa đổi trạng thái.
func (s *ChatService) SweepTimeouts(now time.Time) (int, error) {
	rows, err := s.store.db.Query(
		`SELECT id, busy_until FROM sessions WHERE status = 'waiting' AND busy_until > 0 AND busy_until < ?`,
		now.Unix())
	if err != nil {
		return 0, err
	}
	var ids []struct {
		id     string
		remain int64
	}
	for rows.Next() {
		var it struct {
			id     string
			remain int64
		}
		if err := rows.Scan(&it.id, &it.remain); err != nil {
			rows.Close()
			return 0, err
		}
		ids = append(ids, it)
	}
	rows.Close()
	if err := rows.Err(); err != nil {
		return 0, err
	}

	for _, it := range ids {
		if err := s.store.SetSessionStatus(it.id, "admin_busy", time.Time{}); err != nil {
			return 0, err
		}
		_, _ = s.store.AddMessage(it.id, "system",
			"Admin đang bận, vui lòng chờ hoặc để lại lời nhắn. Tin mới vẫn được chuyển tới admin.", now)
	}
	if len(ids) > 0 {
		logf("chuyển %d phiên sang admin_busy do quá %s", len(ids), s.cfg.BusyTimeout)
	}
	return len(ids), nil
}

// FindSessionByTelegramReply tra phiên từ tin admin reply vào.
func (s *ChatService) FindSessionByTelegramReply(replyTo int64) (string, error) {
	if replyTo == 0 {
		return "", nil
	}
	return s.store.SessionByTelegram(replyTo)
}

// ParseReplyCommand hiểu "/reply <session_id> <text>" và "/reply <text>" (khi
// admin đang có ForceReply trỏ tới phiên).
func ParseReplyCommand(text string) (sessionID, body string, ok bool) {
	fields := strings.SplitN(strings.TrimSpace(text), " ", 3)
	if len(fields) < 2 {
		return "", "", false
	}
	cmd := strings.ToLower(fields[0])
	cmd = strings.TrimPrefix(cmd, "/")
	cmd = strings.SplitN(cmd, "@", 2)[0] // /reply@MyBot
	if cmd != "reply" {
		return "", "", false
	}
	if len(fields) >= 3 && looksLikeSessionID(fields[1]) {
		return fields[1], fields[2], true
	}
	return "", strings.Join(fields[1:], " "), true
}

func looksLikeSessionID(s string) bool {
	if len(s) != 36 {
		return false
	}
	for i, r := range s {
		switch i {
		case 8, 13, 18, 23:
			if r != '-' {
				return false
			}
		default:
			if !((r >= '0' && r <= '9') || (r >= 'a' && r <= 'f')) {
				return false
			}
		}
	}
	return true
}

func fmtSessionNotFound(id string) string {
	return fmt.Sprintf("Không tìm thấy phiên <code>%s</code>.", EscapeHTML(id))
}
