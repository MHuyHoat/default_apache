# phone-site — API

Mọi endpoint trả JSON `{"ok": true, ...}` hoặc `{"ok": false, "error": "..."}`.
Không có endpoint nào nhận token qua query string; secret luôn ở header.

---

## 1. Sơ đồ luồng

```
                    ┌──────────────────────────────────────────┐
   khách (trình duyệt)                    │            PC (PHP/PostgreSQL)          │
        │                                 │                                          │
        │ GET /  (public/index.html)      │  bin/phone-sync.sh (timer 2 phút)        │
        ├────────────────────────────────▶│        │                                 │
        │                                 │        │ POST /api/tasks/sync             │
        │ POST /api/chat/session          │        │ X-Sync-Secret: ***               │
        ├────────────────────────────────▶│        ▼                                 │
        │   {session_id}                  │  ┌──────────────┐                        │
        │                                 │  │  phone-site  │                        │
        │ POST /api/chat/messages         │  │   Go service │                        │
        ├────────────────────────────────▶│  │  (SQLite)    │                        │
        │                                 │  └──────┬───────┘                        │
        │ GET /api/chat/messages?since=    │         │                                │
        ├────────────────────────────────▶│         │ sendMessage                    │
        │                                 │         ▼                                │
        │ GET /api/chat/stream (SSE)      │   Telegram Bot API                       │
        ├────────────────────────────────▶│         │                                │
        │                                 │         ▼                                │
        │                                 │   admin (OWNER_CHAT_ID)                   │
        │                                 │         │                                │
        │                                 │         │ reply vào tin bot                │
        │                                 │         ▼                                │
        │◀────────────────────────────────┤   getUpdates  (map reply_to → session)    │
        │   admin trả lời hiện trong widget│                                          │
        └─────────────────────────────────┴──────────────────────────────────────────┘
```

Timeout: nếu admin không reply trong `BUSY_TIMEOUT_SECONDS`, phiên → `admin_busy`;
admin reply muộn vẫn được nhận (session còn mở).

---

## 2. HTTP API

### `GET /healthz` (công khai)

```json
{
  "ok": true,
  "version": "dev+2cfbc70",
  "uptime_s": 123,
  "tasks": 42,
  "telegram": "polling",
  "dry_run": false,
  "server_now": "2026-12-06T17:44:59+07:00"
}
```

Dùng cho service.d (`HEALTH_URL`) và lệnh `/health` trong bot.

---

### `POST /api/chat/session` (công khai, rate limit theo IP)

Body: `{}` (có thể bỏ trống).

```json
{ "ok": true, "session_id": "0b7c5f2a-1c2d-4e5f-8a9b-0c1d2e3f4a5b",
  "expires_at": "2026-12-07T17:44:59+07:00" }
```

| Mã | Ý nghĩa |
|---|---|
| 200 | Tạo phiên OK |
| 429 | Vượt `RATE_SESSIONS_PER_HOUR` |

---

### `POST /api/chat/messages` (công khai)

```json
{ "session_id": "0b7c5f2a-...", "text": "Xin chào, trang bao giờ xong?" }
```

Phản hồi:

```json
{ "ok": true, "status": "waiting", "busy_until": "2026-12-06T17:47:59+07:00" }
```

- Tin được lưu vào SQLite **trước**, rồi mới gửi Telegram (không mất tin khi mất mạng).
- HTML được escape khi đưa vào Telegram; giới hạn `MAX_MESSAGE_LENGTH`.
- Rate limit theo `(session, IP)`.

| Mã | Ý nghĩa |
|---|---|
| 422 | Rỗng hoặc quá dài |
| 404/410 | Phiên không tồn tại / hết hạn |
| 429 | Gửi quá nhanh |

---

### `GET /api/chat/messages?session_id=...&since=<id>`

```json
{
  "ok": true,
  "status": "answered",
  "busy_until": "",
  "messages": [
    { "id": 1, "role": "user",    "text": "Xin chào", "ts": "2026-12-06T17:44:59+07:00" },
    { "id": 2, "role": "system",  "text": "Admin đang bận...", "ts": "..." },
    { "id": 3, "role": "admin",   "text": "Mình đang xử lý", "ts": "..." }
  ]
}
```

`role` ∈ `user | admin | system`. `since` = id lớn nhất client đã có (tăng dần).

---

### `GET /api/chat/status?session_id=...`

```json
{ "ok": true, "status": "waiting", "busy_until": "2026-12-06T17:47:59+07:00" }
```

`status` ∈ `waiting | admin_busy | answered | closed`.

---

### `GET /api/chat/stream?session_id=...&since=<id>` (SSE, tuỳ chọn)

```
event: message
data: {"id":4,"role":"admin","text":"...","ts":"..."}

event: status
data: {"status":"waiting"}

: ping            ← keep-alive mỗi 25s
```

Bật ở client bằng `config.js → useSSE: true`; nếu không, widget dùng polling 4s.

---

### `POST /api/tasks/sync` (X-Sync-Secret)

```json
{
  "snapshot": false,
  "tasks": [
    {
      "id": 101,
      "user_id": 1,
      "title": "Nộp báo cáo tháng 12",
      "detail": "Gửi kèm bảng điểm",
      "category": "admin",
      "priority": "high",
      "status": "pending",
      "due_at": "2026-12-07T17:00:00+07:00",
      "remind_at": "2026-12-07T16:30:00+07:00",
      "remind_lead": 30,
      "channels": [{ "kind": "telegram", "address": "123456789" }],
      "last_reminder_sent_at": "",
      "last_overdue_sent_at": ""
    }
  ],
  "deleted_ids": [99, 100]
}
```

| Trường | Ý nghĩa |
|---|---|
| `snapshot: true` | Xoá toàn bộ task cũ rồi thay bằng danh sách này |
| `snapshot: false` | Upsert theo `id` + xoá các id trong `deleted_ids` |
| `last_*_sent_at` | Mốc PC đã gửi thành công → điện thoại ghi nhận, **không gửi lại** (idempotent, chỉ ghi 1 lần) |

Phản hồi:

```json
{ "ok": true, "upserted": 1, "removed": 0, "imported_marks": 0,
  "total_tasks": 1, "server_now": "2026-12-06T17:44:59+07:00" }
```

| Mã | Ý nghĩa |
|---|---|
| 401 | Sai/thiếu secret |
| 503 | `SYNC_SECRET` chưa cấu hình |
| 422 | Task thiếu `id`/`title`, sai định dạng thời gian |

Thời gian: RFC3339 có offset (`2026-12-07T17:00:00+07:00`) — **bắt buộc** để không lệch múi giờ.

---

### `GET /api/notifications?since=<RFC3339>` (X-Sync-Secret)

```json
{
  "ok": true,
  "notifications": [
    { "id": 1, "task_id": 101, "channel": "telegram", "target": "123456789",
      "status": "sent", "detail": "", "created_at": 1765000000, "sent_at": 1765000000 }
  ]
}
```

Cho phép app chính kéo log gửi ngược về để hiển thị "đã nhắc trên điện thoại".

---

### `POST /webhook/telegram` (chỉ `TELEGRAM_MODE=webhook`)

Header: `X-Telegram-Bot-Api-Secret-Token: <TELEGRAM_WEBHOOK_SECRET>`. 404 ở polling mode.

---

## 3. Lệnh bot (chỉ `OWNER_CHAT_ID` / `ADMIN_IDS`)

| Lệnh / thao tác | Chức năng |
|---|---|
| *(reply vào tin của khách)* | Trả lời phiên tương ứng |
| `/reply <session_id> <nội dung>` | Trả lời khi biết session |
| Nút **✍️ Trả lời** | Bot gửi ForceReply, reply vào đó |
| Nút **⏳ Đang bận** | Phiên → `admin_busy` ngay |
| Nút **🔄 Khởi động lại server** | Bước 1 → nút xác nhận (bước 2) |
| `/status` | Uptime, số task, cấu hình |
| `/sessions` | 10 phiên gần nhất |
| `/health` | Gọi `HEALTH_URL` |
| `/restart` | Yêu cầu restart (2 bước) |
| `/help` | Trợ giúp |

Tin từ người lạ bị **bỏ qua im lặng** (không phản hồi để tránh dò bot).
