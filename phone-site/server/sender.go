package main

import "context"

// Sender tách phần gửi ra khỏi ReminderService để test được logic chống trùng
// mà không cần mạng / token thật.
type Sender interface {
	TelegramReady() bool
	EmailReady() bool
	SendTelegram(ctx context.Context, chatID string, t Task, kind string) error
	SendEmail(to, subject, htmlBody, plainBody string) error
}

// liveSender gửi thật qua Bot API + SMTP.
type liveSender struct {
	cfg  *Config
	tg   *TelegramClient
	mail *Mailer
}

func newLiveSender(cfg *Config, tg *TelegramClient, mail *Mailer) *liveSender {
	return &liveSender{cfg: cfg, tg: tg, mail: mail}
}

func (s *liveSender) TelegramReady() bool { return s.tg.Enabled() }
func (s *liveSender) EmailReady() bool    { return s.mail.Configured() }

func (s *liveSender) SendTelegram(ctx context.Context, chatID string, t Task, kind string) error {
	_, err := s.tg.Send(ctx, sendOptions{
		ChatID: chatID,
		Text:   telegramReminderText(t, kind, s.cfg),
		Buttons: [][]InlineButton{
			{{Text: "✅ Mở trang công việc", URL: s.cfg.SiteURL + "/admin/tasks"}},
		},
	})
	return err
}

func (s *liveSender) SendEmail(to, subject, htmlBody, plainBody string) error {
	return s.mail.Send(to, subject, htmlBody, plainBody)
}
