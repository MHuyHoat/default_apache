package main

import (
	"bytes"
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"html"
	"io"
	"net/http"
	"net/url"
	"strconv"
	"strings"
	"sync"
	"time"
)

// TelegramClient gọi Bot API. Không log token, không đưa token vào lỗi.
type TelegramClient struct {
	cfg  *Config
	http *http.Client
	api  string

	mu     sync.Mutex
	offset int64
}

func NewTelegramClient(cfg *Config) *TelegramClient {
	return &TelegramClient{
		cfg: cfg,
		http: &http.Client{
			Timeout: 70 * time.Second, // getUpdates long-poll 50s + dư
			Transport: &http.Transport{
				MaxIdleConns:        10,
				IdleConnTimeout:     90 * time.Second,
				ForceAttemptHTTP2:   true,
				TLSHandshakeTimeout: 10 * time.Second,
			},
		},
		api: cfg.TelegramAPI + "/bot" + cfg.BotToken,
	}
}

func (c *TelegramClient) Enabled() bool { return c.cfg.BotToken != "" }

/* ---------------- Kiểu dữ liệu update ---------------- */

type tgUser struct {
	ID        int64  `json:"id"`
	FirstName string `json:"first_name"`
	LastName  string `json:"last_name"`
	Username  string `json:"username"`
}

type tgChat struct {
	ID   int64  `json:"id"`
	Type string `json:"type"`
}

type tgMessage struct {
	MessageID      int64      `json:"message_id"`
	From           *tgUser    `json:"from"`
	Chat           *tgChat    `json:"chat"`
	Text           string     `json:"text"`
	ReplyToMessage *tgMessage `json:"reply_to_message"`
	Date           int64      `json:"date"`
}

type tgCallback struct {
	ID      string     `json:"id"`
	From    *tgUser    `json:"from"`
	Message *tgMessage `json:"message"`
	Data    string     `json:"data"`
}

type tgUpdate struct {
	UpdateID      int64       `json:"update_id"`
	Message       *tgMessage  `json:"message"`
	EditedMessage *tgMessage  `json:"edited_message"`
	CallbackQuery *tgCallback `json:"callback_query"`
}

/* ---------------- Gửi tin ---------------- */

type sendOptions struct {
	ChatID     string
	Text       string
	Buttons    [][]InlineButton
	ReplyTo    int64
	ForceReply string // placeholder text của ô trả lời, rỗng = không ForceReply
	ThreadID   int64
}

type InlineButton struct {
	Text         string `json:"text"`
	CallbackData string `json:"callback_data,omitempty"`
	URL          string `json:"url,omitempty"`
}

// Send gửi tin nhắn HTML tới chat. Trả message_id để map reply.
func (c *TelegramClient) Send(ctx context.Context, o sendOptions) (int64, error) {
	if !c.Enabled() {
		return 0, errors.New("bot chưa cấu hình BOT_TOKEN")
	}
	if o.ChatID == "" {
		return 0, errors.New("thiếu chat_id")
	}

	payload := map[string]any{
		"chat_id":                  o.ChatID,
		"text":                     o.Text,
		"parse_mode":               "HTML",
		"disable_web_page_preview": true,
	}
	if o.ReplyTo != 0 {
		payload["reply_to_message_id"] = o.ReplyTo
		payload["allow_sending_without_reply"] = true
	}
	if len(o.Buttons) > 0 {
		payload["reply_markup"] = map[string]any{"inline_keyboard": o.Buttons}
	}
	if o.ForceReply != "" {
		payload["reply_markup"] = map[string]any{
			"force_reply":             true,
			"input_field_placeholder": truncate(o.ForceReply, 64),
			"selective":               true,
		}
	}

	var out struct {
		OK     bool `json:"ok"`
		Result struct {
			MessageID int64 `json:"message_id"`
		} `json:"result"`
		Description string `json:"description"`
	}
	if err := c.post(ctx, "sendMessage", payload, &out); err != nil {
		return 0, err
	}
	if !out.OK {
		return 0, fmt.Errorf("telegram: %s", out.Description)
	}
	return out.Result.MessageID, nil
}

// SendPlain gửi tin không markup (dùng cho thông báo lỗi nội bộ).
func (c *TelegramClient) SendPlain(ctx context.Context, chatID, text string) error {
	_, err := c.Send(ctx, sendOptions{ChatID: chatID, Text: EscapeHTML(text)})
	return err
}

func (c *TelegramClient) AnswerCallback(ctx context.Context, id, text string) error {
	return c.post(ctx, "answerCallbackQuery", map[string]any{
		"callback_query_id": id,
		"text":              text,
	}, nil)
}

func (c *TelegramClient) EditText(ctx context.Context, chatID string, messageID int64, text string) error {
	return c.post(ctx, "editMessageText", map[string]any{
		"chat_id":    chatID,
		"message_id": messageID,
		"text":       text,
		"parse_mode": "HTML",
	}, nil)
}

func (c *TelegramClient) post(ctx context.Context, method string, payload any, out any) error {
	body, err := json.Marshal(payload)
	if err != nil {
		return err
	}
	req, err := http.NewRequestWithContext(ctx, http.MethodPost, c.api+"/"+method, bytes.NewReader(body))
	if err != nil {
		return c.safeErr(err)
	}
	req.Header.Set("Content-Type", "application/json")

	resp, err := c.http.Do(req)
	if err != nil {
		return fmt.Errorf("gọi %s: %w", method, c.safeErr(err))
	}
	defer resp.Body.Close()

	raw, err := io.ReadAll(io.LimitReader(resp.Body, 1<<20))
	if err != nil {
		return err
	}
	if resp.StatusCode == http.StatusConflict {
		return fmt.Errorf("telegram %s: HTTP 409 — bot đang bị webhook chiếm; chạy deleteWebhook hoặc đặt TELEGRAM_MODE=webhook", method)
	}
	if out == nil {
		if resp.StatusCode >= 400 {
			return fmt.Errorf("telegram %s: HTTP %d %s", method, resp.StatusCode, trimAPIError(raw))
		}
		return nil
	}
	if err := json.Unmarshal(raw, out); err != nil {
		return fmt.Errorf("telegram %s: phản hồi không phải JSON (HTTP %d)", method, resp.StatusCode)
	}
	return nil
}

// redact loại bỏ bot token khỏi chuỗi trước khi trả về hoặc ghi log.
func (c *TelegramClient) redact(s string) string {
	if c == nil || c.cfg == nil || c.cfg.BotToken == "" {
		return s
	}
	return strings.ReplaceAll(s, c.cfg.BotToken, "<redacted>")
}

// safeErr bảo đảm lỗi không bao giờ chứa bot token (http.Client.Do thường
// nhúng URL đầy đủ, trong đó có token).
func (c *TelegramClient) safeErr(err error) error {
	if err == nil {
		return nil
	}
	return errors.New(c.redact(err.Error()))
}

func trimAPIError(raw []byte) string {
	var x struct {
		Description string `json:"description"`
	}
	if json.Unmarshal(raw, &x) == nil && x.Description != "" {
		return truncate(x.Description, 200)
	}
	return truncate(string(raw), 200)
}

/* ---------------- Webhook info ---------------- */

// CheckWebhook cảnh báo nếu bot đã bị setWebhook ở nơi khác: getUpdates sẽ 409.
func (c *TelegramClient) CheckWebhook(ctx context.Context) (string, error) {
	if !c.Enabled() {
		return "", nil
	}
	var out struct {
		OK     bool `json:"ok"`
		Result struct {
			URL           string `json:"url"`
			PendingCount  int    `json:"pending_update_count"`
			LastErrorDate int64  `json:"last_error_date"`
			LastErrorMsg  string `json:"last_error_message"`
		} `json:"result"`
	}
	if err := c.post(ctx, "getWebhookInfo", map[string]any{}, &out); err != nil {
		return "", err
	}
	if out.Result.URL != "" {
		return out.Result.URL, nil
	}
	return "", nil
}

func (c *TelegramClient) DeleteWebhook(ctx context.Context) error {
	return c.post(ctx, "deleteWebhook", map[string]any{"drop_pending_updates": false}, nil)
}

/* ---------------- Polling ---------------- */

// Poll chạy vòng getUpdates và đẩy từng update vào handler. Chỉ trả khi ctx hủy.
func (c *TelegramClient) Poll(ctx context.Context, handler func(context.Context, tgUpdate)) error {
	if !c.Enabled() {
		return errors.New("polling cần BOT_TOKEN")
	}

	var backoff time.Duration
	for {
		if ctx.Err() != nil {
			return nil
		}

		updates, err := c.getUpdates(ctx, 50)
		if err != nil {
			if ctx.Err() != nil {
				return nil
			}
			if backoff == 0 {
				backoff = time.Second
			} else if backoff < 60*time.Second {
				backoff *= 2
			}
			logf("telegram polling lỗi: %v (thử lại sau %s)", err, backoff)
			select {
			case <-ctx.Done():
				return nil
			case <-time.After(backoff):
			}
			continue
		}
		backoff = 0

		for _, u := range updates {
			c.mu.Lock()
			if u.UpdateID >= c.offset {
				c.offset = u.UpdateID + 1
			}
			c.mu.Unlock()
			// Lưu offset để không xử lý lại sau khi service restart.
			c.onOffset(u.UpdateID + 1)
			handler(ctx, u)
		}
	}
}

// onOffset là hook cho main lưu offset vào store.
var onOffsetHook func(int64)

func (c *TelegramClient) onOffset(v int64) {
	if onOffsetHook != nil {
		onOffsetHook(v)
	}
}

func (c *TelegramClient) SetOffset(v int64) {
	c.mu.Lock()
	c.offset = v
	c.mu.Unlock()
}

func (c *TelegramClient) getUpdates(ctx context.Context, timeoutSec int) ([]tgUpdate, error) {
	c.mu.Lock()
	off := c.offset
	c.mu.Unlock()

	q := url.Values{}
	q.Set("timeout", strconv.Itoa(timeoutSec))
	q.Set("allowed_updates", `["message","edited_message","callback_query"]`)
	q.Set("limit", "50")
	if off > 0 {
		q.Set("offset", strconv.FormatInt(off, 10))
	}

	req, err := http.NewRequestWithContext(ctx, http.MethodGet, c.api+"/getUpdates?"+q.Encode(), nil)
	if err != nil {
		return nil, c.safeErr(err)
	}
	resp, err := c.http.Do(req)
	if err != nil {
		return nil, c.safeErr(err)
	}
	defer resp.Body.Close()

	raw, err := io.ReadAll(io.LimitReader(resp.Body, 4<<20))
	if err != nil {
		return nil, err
	}
	if resp.StatusCode == http.StatusConflict {
		return nil, errors.New("HTTP 409: bot đã bị setWebhook nơi khác — chạy deleteWebhook hoặc dùng webhook mode")
	}
	var out struct {
		OK          bool       `json:"ok"`
		Result      []tgUpdate `json:"result"`
		Description string     `json:"description"`
	}
	if err := json.Unmarshal(raw, &out); err != nil {
		return nil, fmt.Errorf("getUpdates: HTTP %d, phản hồi lạ", resp.StatusCode)
	}
	if !out.OK {
		return nil, fmt.Errorf("getUpdates: %s", out.Description)
	}
	return out.Result, nil
}

/* ---------------- Tiện ích ---------------- */

// EscapeHTML escape theo đúng 3 ký tự Bot API HTML mode yêu cầu.
func EscapeHTML(s string) string { return html.EscapeString(s) }

// truncate tính theo rune để không cắt giữa ký tự UTF-8 (tên tiếng Việt).
func truncate(s string, n int) string {
	if n <= 0 {
		return ""
	}
	r := []rune(s)
	if len(r) <= n {
		return s
	}
	return string(r[:n])
}

// ChatIDOf trả ID dạng chuỗi của người gửi hoặc chat.
func ChatIDOf(m *tgMessage) string {
	if m == nil || m.Chat == nil {
		return ""
	}
	return strconv.FormatInt(m.Chat.ID, 10)
}

// SenderIDOf trả ID người gửi (fallback chat ID).
func SenderIDOf(m *tgMessage) string {
	if m == nil {
		return ""
	}
	if m.From != nil {
		return strconv.FormatInt(m.From.ID, 10)
	}
	return ChatIDOf(m)
}

func displayName(u *tgUser) string {
	if u == nil {
		return "admin"
	}
	name := strings.TrimSpace(u.FirstName + " " + u.LastName)
	if name == "" {
		name = u.Username
	}
	if name == "" {
		name = "admin"
	}
	return name
}
