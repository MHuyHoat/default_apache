package main

import (
	"context"
	"encoding/json"
	"fmt"
	"net/http"
	"net/http/httptest"
	"strings"
	"sync"
	"testing"
	"time"
)

// fakeTelegram mô phỏng Bot API đủ để chạy hết luồng: khách gửi → bot gửi admin
// → admin reply → web nhận. Không cần token/mạng thật.
type fakeTelegram struct {
	mu       sync.Mutex
	sent     []map[string]any
	nextID   int64
	failSend bool
	srv      *httptest.Server
}

func newFakeTelegram(t *testing.T) *fakeTelegram {
	f := &fakeTelegram{nextID: 1000}

	mux := http.NewServeMux()
	mux.HandleFunc("/", func(w http.ResponseWriter, r *http.Request) {
		method := r.URL.Path[strings.LastIndex(r.URL.Path, "/")+1:]
		f.mu.Lock()
		fail := f.failSend
		f.mu.Unlock()

		w.Header().Set("Content-Type", "application/json")

		switch method {
		case "getWebhookInfo":
			_, _ = w.Write([]byte(`{"ok":true,"result":{"url":""}}`))
		case "getUpdates":
			_, _ = w.Write([]byte(`{"ok":true,"result":[]}`))
		case "sendMessage":
			if fail {
				w.WriteHeader(http.StatusBadGateway)
				_, _ = w.Write([]byte(`{"ok":false,"description":"mock failure"}`))
				return
			}
			var payload map[string]any
			_ = json.NewDecoder(r.Body).Decode(&payload)
			f.mu.Lock()
			f.nextID++
			id := f.nextID
			payload["message_id"] = id
			f.sent = append(f.sent, payload)
			f.mu.Unlock()
			_ = json.NewEncoder(w).Encode(map[string]any{
				"ok":     true,
				"result": map[string]any{"message_id": id, "chat": map[string]any{"id": 1111}},
			})
		default:
			_, _ = w.Write([]byte(`{"ok":true,"result":true}`))
		}
	})
	f.srv = httptest.NewServer(mux)
	t.Cleanup(f.srv.Close)
	return f
}

func (f *fakeTelegram) lastSent() map[string]any {
	f.mu.Lock()
	defer f.mu.Unlock()
	if len(f.sent) == 0 {
		return nil
	}
	return f.sent[len(f.sent)-1]
}

// newE2EApp dựng App với Bot API giả lập (gửi thật, không cần mạng).
func newE2EApp(t *testing.T) (*App, *fakeTelegram) {
	t.Helper()
	app := newTestApp(t)
	fake := newFakeTelegram(t)

	app.cfg.BotToken = "123456:TEST-TOKEN"
	app.cfg.TelegramAPI = fake.srv.URL
	app.cfg.TelegramMode = "polling"
	app.cfg.DryRun = false
	app.cfg.OwnerChatID = "1111"
	app.cfg.AdminIDs = map[string]struct{}{"1111": {}}

	app.tg = NewTelegramClient(app.cfg)
	app.chat = NewChatService(app.cfg, app.store, app.tg)
	return app, fake
}

func TestE2EWebChatToTelegramAndReply(t *testing.T) {
	app, fake := newE2EApp(t)
	ctx := context.Background()

	sid, err := app.chat.CreateSession(ctx, time.Now())
	if err != nil {
		t.Fatal(err)
	}
	sess, _ := app.chat.GetSession(sid)

	if err := app.chat.PostUserMessage(ctx, sess, "Trang bao giờ xong ạ?", time.Now()); err != nil {
		t.Fatal(err)
	}

	sent := fake.lastSent()
	if sent == nil {
		t.Fatal("không gửi tin tới Telegram")
	}
	if got := sent["chat_id"]; got != "1111" {
		t.Fatalf("chat_id sai: %v", got)
	}
	text, _ := sent["text"].(string)
	if !strings.Contains(text, "Trang bao giờ xong ạ?") {
		t.Fatalf("nội dung không chứa tin của khách: %q", text)
	}
	markup, ok := sent["reply_markup"].(map[string]any)
	if !ok {
		t.Fatal("thiếu inline keyboard")
	}
	btnJSON, _ := json.Marshal(markup)
	for _, want := range []string{"Trả lời", "Đang bận", "Khởi động lại", sid} {
		if !strings.Contains(string(btnJSON), want) {
			t.Errorf("keyboard thiếu %q: %s", want, btnJSON)
		}
	}

	// Bot phải map telegram_message_id -> session để route reply.
	var tgMid int64
	if err := app.store.db.QueryRow(
		`SELECT telegram_message_id FROM tg_links WHERE session_id = ?`, sid).Scan(&tgMid); err != nil {
		t.Fatalf("không tìm thấy mapping message_id: %v", err)
	}
	gotSID, err := app.chat.FindSessionByTelegramReply(tgMid)
	if err != nil {
		t.Fatal(err)
	}
	if gotSID != sid {
		t.Fatalf("reply routing sai: %q != %q", gotSID, sid)
	}

	// Admin reply trong Telegram → web GET messages phải thấy role=admin.
	app.handleUpdate(ctx, tgUpdate{
		UpdateID: 1,
		Message: &tgMessage{
			MessageID:      2002,
			From:           &tgUser{ID: 1111, FirstName: "Hoạt"},
			Chat:           &tgChat{ID: 1111, Type: "private"},
			Text:           "Khoảng 18h hôm nay nhé",
			ReplyToMessage: &tgMessage{MessageID: tgMid},
		},
	})

	msgs, err := app.store.MessagesSince(sid, 0, 100)
	if err != nil {
		t.Fatal(err)
	}
	foundAdmin := ""
	for _, m := range msgs {
		if m.Role == "admin" {
			foundAdmin = m.Text
		}
	}
	if foundAdmin != "Khoảng 18h hôm nay nhé" {
		t.Fatalf("web không nhận được tin admin: %q", foundAdmin)
	}

	sess, _ = app.chat.GetSession(sid)
	if got := app.chat.StatusOf(sess, time.Now()); got != "answered" {
		t.Fatalf("status phải answered, nhận %q", got)
	}
}

// Admin bấm "Trả lời" rồi reply vào chính tin prompt (ForceReply) phải tới đúng phiên.
func TestE2EReplyToForceReplyPrompt(t *testing.T) {
	app, fake := newE2EApp(t)
	ctx := context.Background()

	sid, _ := app.chat.CreateSession(ctx, time.Now())
	sess, _ := app.chat.GetSession(sid)
	if err := app.chat.PostUserMessage(ctx, sess, "Cần hỗ trợ", time.Now()); err != nil {
		t.Fatal(err)
	}

	// Bấm nút "✍️ Trả lời".
	app.handleCallback(ctx, &tgCallback{
		ID:      "cb-reply",
		From:    &tgUser{ID: 1111},
		Message: &tgMessage{MessageID: 7007, Chat: &tgChat{ID: 1111}},
		Data:    "reply:" + sid,
	})

	// Tin prompt vừa gửi là tin cuối; reply vào nó.
	prompt := fake.lastSent()
	if prompt == nil {
		t.Fatal("không gửi prompt ForceReply")
	}
	var promptID int64
	switch v := prompt["message_id"].(type) {
	case int64:
		promptID = v
	case float64:
		promptID = int64(v)
	}
	if promptID == 0 {
		t.Fatalf("prompt thiếu message_id: %#v", prompt["message_id"])
	}
	mapped, err := app.chat.FindSessionByTelegramReply(promptID)
	if err != nil || mapped != sid {
		t.Fatalf("prompt phải được map về session: %q err=%v", mapped, err)
	}

	app.handleUpdate(ctx, tgUpdate{
		UpdateID: 11,
		Message: &tgMessage{
			MessageID:      7008,
			From:           &tgUser{ID: 1111},
			Chat:           &tgChat{ID: 1111},
			Text:           "Đã xử lý xong cho bạn",
			ReplyToMessage: &tgMessage{MessageID: promptID},
		},
	})

	msgs, _ := app.store.MessagesSince(sid, 0, 100)
	found := false
	for _, m := range msgs {
		if m.Role == "admin" && m.Text == "Đã xử lý xong cho bạn" {
			found = true
		}
	}
	if !found {
		t.Fatal("reply vào prompt ForceReply không tới được web")
	}
}

// Một số client Telegram gửi tin trơn (không reply_to) sau khi bấm ForceReply.
func TestE2EPlainMessageAfterForceReply(t *testing.T) {
	app, _ := newE2EApp(t)
	ctx := context.Background()

	sid, _ := app.chat.CreateSession(ctx, time.Now())
	sess, _ := app.chat.GetSession(sid)
	if err := app.chat.PostUserMessage(ctx, sess, "Cần hỗ trợ", time.Now()); err != nil {
		t.Fatal(err)
	}

	app.handleCallback(ctx, &tgCallback{
		ID:      "cb-fr",
		From:    &tgUser{ID: 1111},
		Message: &tgMessage{MessageID: 7100, Chat: &tgChat{ID: 1111}},
		Data:    "reply:" + sid,
	})

	// Tin trơn, không có reply_to_message.
	app.handleUpdate(ctx, tgUpdate{
		UpdateID: 12,
		Message: &tgMessage{
			MessageID: 7101,
			From:      &tgUser{ID: 1111},
			Chat:      &tgChat{ID: 1111},
			Text:      "Mình xử lý ngay đây",
		},
	})

	msgs, _ := app.store.MessagesSince(sid, 0, 100)
	found := false
	for _, m := range msgs {
		if m.Role == "admin" && m.Text == "Mình xử lý ngay đây" {
			found = true
		}
	}
	if !found {
		t.Fatal("tin trơn sau ForceReply phải tới đúng phiên")
	}

	// Chỉ áp dụng một lần: tin trơn tiếp theo không được gửi nhầm.
	app.handleUpdate(ctx, tgUpdate{
		UpdateID: 13,
		Message: &tgMessage{
			MessageID: 7102,
			From:      &tgUser{ID: 1111},
			Chat:      &tgChat{ID: 1111},
			Text:      "Ghi chú riêng của admin",
		},
	})
	msgs, _ = app.store.MessagesSince(sid, 0, 100)
	for _, m := range msgs {
		if m.Text == "Ghi chú riêng của admin" {
			t.Fatal("tin thứ hai không được gửi nhầm vào phiên")
		}
	}
}

// Xác nhận restart phải báo cho web user của phiên đang mở.
func TestE2ERestartNotifiesWebSession(t *testing.T) {
	app, fake := newE2EApp(t)
	app.cfg.AllowRestart = true
	app.cfg.DryRun = true
	ctx := context.Background()

	sid, _ := app.chat.CreateSession(ctx, time.Now())

	// Bước 1: bấm nút restart trên tin của phiên.
	app.handleCallback(ctx, &tgCallback{
		ID:      "cb-r1",
		From:    &tgUser{ID: 1111},
		Message: &tgMessage{MessageID: 8008, Chat: &tgChat{ID: 1111}},
		Data:    "restart:" + sid,
	})

	token, err := app.restart.Request(sid, time.Now())
	if err != nil {
		t.Fatal(err)
	}
	_ = fake

	// Bước 2: xác nhận.
	app.handleCallback(ctx, &tgCallback{
		ID:      "cb-r2",
		From:    &tgUser{ID: 1111},
		Message: &tgMessage{MessageID: 8009, Chat: &tgChat{ID: 1111}},
		Data:    "confirm_restart:" + token,
	})

	msgs, _ := app.store.MessagesSince(sid, 0, 100)
	found := false
	for _, m := range msgs {
		if m.Role == "system" && strings.Contains(m.Text, "khởi động lại") {
			found = true
		}
	}
	if !found {
		t.Fatal("web user phải được báo 'server đang khởi động lại'")
	}
}

func TestE2EIgnoresStrangerMessages(t *testing.T) {
	app, fake := newE2EApp(t)
	sid, _ := app.chat.CreateSession(context.Background(), time.Now())
	_ = app.store.LinkTelegram(1001, sid, "user")

	before := len(fake.sent)
	app.handleUpdate(context.Background(), tgUpdate{
		UpdateID: 2,
		Message: &tgMessage{
			MessageID: 3003,
			From:      &tgUser{ID: 999999, FirstName: "Kẻ lạ"},
			Chat:      &tgChat{ID: 999999, Type: "private"},
			Text:      "/reply " + sid + " tin độc hại",
		},
	})
	if len(fake.sent) != before {
		t.Fatalf("không được phản hồi người lạ, nhưng đã gửi %d tin", len(fake.sent)-before)
	}
	msgs, _ := app.store.MessagesSince(sid, 0, 100)
	for _, m := range msgs {
		if m.Role == "admin" {
			t.Fatal("người lạ không được tạo tin admin")
		}
	}
}

func TestE2EAdminReplyCommand(t *testing.T) {
	app, _ := newE2EApp(t)
	sid, _ := app.chat.CreateSession(context.Background(), time.Now())

	app.handleUpdate(context.Background(), tgUpdate{
		UpdateID: 3,
		Message: &tgMessage{
			MessageID: 4004,
			From:      &tgUser{ID: 1111},
			Chat:      &tgChat{ID: 1111},
			Text:      "/reply " + sid + " Đã xong rồi nhé",
		},
	})

	msgs, _ := app.store.MessagesSince(sid, 0, 100)
	found := false
	for _, m := range msgs {
		if m.Role == "admin" && strings.Contains(m.Text, "Đã xong") {
			found = true
		}
	}
	if !found {
		t.Fatal("/reply không tạo được tin admin")
	}
}

func TestE2ETelegramSendFailureKeepsMessage(t *testing.T) {
	app, fake := newE2EApp(t)
	fake.mu.Lock()
	fake.failSend = true
	fake.mu.Unlock()

	ctx := context.Background()
	sid, _ := app.chat.CreateSession(ctx, time.Now())
	sess, _ := app.chat.GetSession(sid)

	if err := app.chat.PostUserMessage(ctx, sess, "Tin khi Telegram sập", time.Now()); err != nil {
		t.Fatalf("không được trả lỗi ra web: %v", err)
	}

	msgs, _ := app.store.MessagesSince(sid, 0, 100)
	if len(msgs) < 2 || msgs[0].Role != "user" {
		t.Fatal("tin của khách phải được lưu dù Telegram lỗi")
	}
	hasSystem := false
	for _, m := range msgs {
		if m.Role == "system" && strings.Contains(m.Text, "Không gửi được") {
			hasSystem = true
		}
	}
	if !hasSystem {
		t.Fatal("phải thông báo cho khách biết tin chưa tới admin")
	}
}

func TestE2ERestartCallbackNeedsSecondStep(t *testing.T) {
	app, fake := newE2EApp(t)
	app.cfg.AllowRestart = true
	app.cfg.DryRun = true // không thực thi thật trong test

	// Bước 1: admin bấm nút "Khởi động lại server".
	app.handleCallback(context.Background(), &tgCallback{
		ID:   "cb1",
		From: &tgUser{ID: 1111},
		Message: &tgMessage{
			MessageID: 5005,
			Chat:      &tgChat{ID: 1111},
		},
		Data: "restart:somesession",
	})

	sent := fake.lastSent()
	if sent == nil {
		t.Fatal("không gửi được bước xác nhận")
	}
	markup, _ := json.Marshal(sent["reply_markup"])
	if !strings.Contains(string(markup), "confirm_restart:") {
		t.Fatalf("bước 1 phải có nút confirm_restart, nhận %s", markup)
	}

	// Trích token từ callback_data.
	var token string
	var rm struct {
		InlineKeyboard [][]struct {
			Text         string `json:"text"`
			CallbackData string `json:"callback_data"`
		} `json:"inline_keyboard"`
	}
	raw, _ := json.Marshal(sent["reply_markup"])
	_ = json.Unmarshal(raw, &rm)
	for _, row := range rm.InlineKeyboard {
		for _, b := range row {
			if strings.HasPrefix(b.CallbackData, "confirm_restart:") {
				token = strings.TrimPrefix(b.CallbackData, "confirm_restart:")
			}
		}
	}
	if token == "" {
		t.Fatal("không lấy được token xác nhận")
	}

	// Bước 2: xác nhận → DRY_RUN nên chỉ báo, không thực thi.
	before := len(fake.sent)
	app.handleCallback(context.Background(), &tgCallback{
		ID:      "cb2",
		From:    &tgUser{ID: 1111},
		Message: &tgMessage{MessageID: 5006, Chat: &tgChat{ID: 1111}},
		Data:    "confirm_restart:" + token,
	})
	if len(fake.sent) == before {
		t.Fatal("phải thông báo kết quả sau xác nhận")
	}

	// Token đã dùng → lần 2 phải bị từ chối.
	if _, ok := app.restart.Consume(token, time.Now()); ok {
		t.Fatal("token không được dùng lại")
	}
}

func TestE2EBusyButton(t *testing.T) {
	app, _ := newE2EApp(t)
	sid, _ := app.chat.CreateSession(context.Background(), time.Now())

	app.handleCallback(context.Background(), &tgCallback{
		ID:      "cb3",
		From:    &tgUser{ID: 1111},
		Message: &tgMessage{MessageID: 6006, Chat: &tgChat{ID: 1111}},
		Data:    "busy:" + sid,
	})

	sess, _ := app.chat.GetSession(sid)
	if got := app.chat.StatusOf(sess, time.Now()); got != "admin_busy" {
		t.Fatalf("nút Đang bận phải đặt admin_busy, nhận %q", got)
	}
	msgs, _ := app.store.MessagesSince(sid, 0, 100)
	if len(msgs) == 0 {
		t.Fatal("phải thêm tin system báo admin bận")
	}
}

func TestE2EWebhookSecretCheck(t *testing.T) {
	app, _ := newE2EApp(t)
	app.cfg.TelegramMode = "webhook"
	app.cfg.WebhookSecret = "hook-secret"

	// Không header → 403
	rec := httptest.NewRecorder()
	req := httptest.NewRequest(http.MethodPost, "/telegram/webhook", strings.NewReader(`{}`))
	app.handleTelegramWebhook(rec, req)
	if rec.Code != http.StatusForbidden {
		t.Fatalf("thiếu secret phải 403, nhận %d", rec.Code)
	}

	// Đúng secret → 200
	rec = httptest.NewRecorder()
	req = httptest.NewRequest(http.MethodPost, "/telegram/webhook", strings.NewReader(`{"update_id":9}`))
	req.Header.Set("X-Telegram-Bot-Api-Secret-Token", "hook-secret")
	app.handleTelegramWebhook(rec, req)
	if rec.Code != http.StatusOK {
		t.Fatalf("secret đúng phải 200, nhận %d", rec.Code)
	}
}

func TestE2ESyncImportsSentMarks(t *testing.T) {
	app, _ := newE2EApp(t)
	body := fmt.Sprintf(`{"snapshot":true,"tasks":[{
		"id":301,"title":"Đã nhắc ở PC","status":"pending",
		"due_at":"2026-12-07T17:00:00+07:00",
		"remind_at":"2026-12-07T16:30:00+07:00",
		"last_reminder_sent_at":%q,
		"last_overdue_sent_at":%q,
		"channels":[{"kind":"telegram","address":"1111"}]}]}`,
		"2026-12-06T10:00:00+07:00", "2026-12-06T11:00:00+07:00")

	req := httptest.NewRequest(http.MethodPost, "/api/tasks/sync", strings.NewReader(body))
	req.Header.Set("X-Sync-Secret", "s3cret")
	rec := httptest.NewRecorder()
	app.HandleSync(rec, req)
	if rec.Code != http.StatusOK {
		t.Fatalf("sync lỗi: %d %s", rec.Code, rec.Body.String())
	}

	var res SyncResponse
	_ = json.Unmarshal(rec.Body.Bytes(), &res)
	if res.Imported != 2 {
		t.Fatalf("phải import 2 mốc đã-gửi, nhận %d", res.Imported)
	}

	// Sync lần 2: không nhân đôi log và không báo imported sai.
	req = httptest.NewRequest(http.MethodPost, "/api/tasks/sync", strings.NewReader(body))
	req.Header.Set("X-Sync-Secret", "s3cret")
	rec = httptest.NewRecorder()
	app.HandleSync(rec, req)
	var res2 SyncResponse
	_ = json.Unmarshal(rec.Body.Bytes(), &res2)
	if res2.Imported != 0 {
		t.Fatalf("sync lặp lại không được báo imported, nhận %d", res2.Imported)
	}

	items, _ := app.store.NotificationsSince(time.Unix(0, 0), 100)
	if len(items) != 2 {
		t.Fatalf("mốc import phải idempotent (2 bản ghi), nhận %d", len(items))
	}
}
