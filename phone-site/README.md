# phone-site

Site độc lập cho điện thoại Android đã root (Magisk, arm64): **trang bảo trì +
chat hỗ trợ qua Telegram + cronjob nhắc việc chạy 24/7**.

Không cần PHP/PostgreSQL trên điện thoại. Một binary Go tĩnh (CGO_ENABLED=0)
phục vụ HTTP + SQLite, chạy trong `/data/local/cfroot`, công khai qua
Cloudflare Tunnel.

```
PC (PHP + PostgreSQL) ──POST /api/tasks/sync (X-Sync-Secret)──▶  Phone (Go + SQLite)
                                                                   │
                                    trang bảo trì + widget chat ◀──┤
                                    nhắc việc Telegram/email   ◀───┤
                                    admin reply (getUpdates)   ◀───┘
```

| | |
|---|---|
| Go | 1.26+ (bắt buộc bởi modernc.org/sqlite v1.64; dev/test với 1.27) |
| DB | SQLite pure-Go (`modernc.org/sqlite`) — không cần CGO |
| Binary | ~11 MB arm64, static |
| Frontend | HTML/CSS/JS thuần, **< 30 KB**, không CDN/font ngoài |
| Telegram | polling (mặc định) hoặc webhook |

---

## Nhanh

```bash
cd phone-site
cp .env.example .env        # BOT_TOKEN, OWNER_CHAT_ID, SYNC_SECRET, DRY_RUN=0
cd server && go test ./... && cd ..

# chạy thử trên PC
go run ./server --env .env --check     # kiểm tra cấu hình
go run ./server --env .env             # http://127.0.0.1:8080

# build + cài lên điện thoại
./deploy/install-on-phone.sh --dev-id 192.168.1.23
```

Chi tiết: [docs/DEPLOY.md](docs/DEPLOY.md) · API: [docs/API.md](docs/API.md) ·
Bảo mật: [docs/SECURITY.md](docs/SECURITY.md)

---

## Cấu trúc

```
phone-site/
├── public/                   # tĩnh, an toàn để công khai
│   ├── index.html            # trang bảo trì + widget chat
│   ├── config.js             # cấu hình CÔNG KHAI (không token)
│   ├── assets/{app.css,app.js,icon.svg}
│   └── admin/                # ADMIN CONSOLE (serve trên cổng 8090)
│       ├── {login,index,reminders,cameras,settings,audit}.html
│       └── assets/{admin.css,app.js,dashboard.js,reminders.js,cameras.js,settings.js,audit.js}
├── server/                   # Go
│   ├── main.go               # router, middleware, SSE, CLI
│   ├── config.go             # .env, allowlist restart, fallback TZ
│   ├── telegram.go           # sendMessage, getUpdates, ForceReply, 409
│   ├── chat.go               # session, timeout admin_busy, reply routing
│   ├── bot.go                # lệnh admin, callback, restart 2 bước
│   ├── reminders.go          # port ReminderDispatcher.php
│   ├── sender.go             # Sender interface (test offline)
│   ├── mail.go               # SMTP STARTTLS/SSL thuần
│   ├── store.go              # SQLite: tasks, notifications, chat
│   ├── sync.go               # /api/tasks/sync idempotent
│   ├── restart.go            # syscall.Exec + allowlist, webhook
│   ├── ratelimit.go          # cửa sổ trượt + IP sau proxy
│   ├── log.go                # log xoay vòng
│   ├── phone_site_test.go    # unit + bảo mật
│   └── e2e_test.go           # luồng Telegram với Bot API giả lập
├── deploy/
│   ├── install-on-phone.sh   # build arm64 + push + service.d
│   ├── phone-site.sh         # service.d: chờ mạng, start, health, rollback
│   ├── cam-control.sh        # helper root điều khiển IP Webcam (UI automation)
│   ├── rollback.sh           # về busybox httpd
│   ├── hub-sync.{service,timer}  # timer PC mỗi 2 phút
├── docs/{API,SECURITY,DEPLOY}.md
├── .env.example · .gitignore
```

Phía PHP (tách biệt, **không sửa logic cũ**):

```
service/Task/PhoneSyncClient.php   # chỉ đọc PostgreSQL + POST JSON
bin/phone-sync.php                 # CLI
bin/phone-sync.sh                  # wrapper
```

---

## Chức năng

### A. Trang bảo trì
Brand + domain, badge "Đang bảo trì", mô tả, ETA, cập nhật lần cuối, trạng thái
máy chủ (`/healthz`), nút chat, nút kiểm tra lại, tự kiểm tra mỗi 60 s.
Mobile-first, dark/light, WCAG AA, `noindex`, **hoạt động khi tắt JS**
(link Telegram tĩnh vẫn dùng được).

### B. Chat web ↔ Telegram
- `POST /api/chat/session` → UUID, rate limit theo IP (đọc `CF-Connecting-IP`).
- `POST /api/chat/messages` → lưu SQLite **trước**, rồi gửi Telegram kèm
  inline keyboard: ✍️ Trả lời · ⏳ Đang bận · 🔄 Khởi động lại.
- `GET /api/chat/messages?since=` · `/api/chat/status` · `/api/chat/stream` (SSE).
- Admin reply (reply vào tin bot, hoặc `/reply <session> <text>`) → web nhận đúng
  phiên nhờ `tg_links[telegram_message_id] = session_id`.
- Quá `BUSY_TIMEOUT_SECONDS` (mặc định 180 s) → `admin_busy`, web hiện banner;
  admin reply muộn **vẫn** tới web.
- Chỉ `OWNER_CHAT_ID`/`ADMIN_IDS` điều khiển được bot; người lạ bị bỏ qua.

### C. Nhắc việc 24/7
Port 1:1 logic `TaskRepository::dueReminders` / `overdueTasks`:
`status='pending'`, chưa có `sent` kể từ `remind_at - 60s`, `failed < 5`, limit 50.
Gửi Telegram (bắt buộc) + SMTP (nếu cấu hình), log `sent`/`failed` **không gửi trùng**.
Scheduler tick 30–60 s, timezone `Asia/Ho_Chi_Minh`.

Sync từ PC: `snapshot` hoặc upsert + `deleted_ids`, idempotent, kèm
`last_reminder_sent_at` / `last_overdue_sent_at` để không gửi lại khi chuyển.

### D. Admin console riêng (cổng 8090)

Một binary, hai listener:

```
baotri.maihuyhoat.io.vn → 127.0.0.1:8080   (công khai: bảo trì + chat)
admin-phone.maihuyhoat.io.vn  → 127.0.0.1:8090   (riêng: auth argon2id)
```

- Auth **riêng**, không dùng chung mật khẩu với hub PC; không phụ thuộc
  Cloudflare Access.
- Trên cổng 8080, `/admin` và `/cam/*` trả **404**.
- Trang: Tổng quan · Nhắc việc · Camera · Cài đặt · Nhật ký.

```bash
# Tạo hash mật khẩu (gõ mật khẩu, không hiện ra màn hình)
./phone-site --hash-password
# → dán vào .env: ADMIN_PASSWORD_HASH=$argon2id$v=19$m=65536,t=3,p=2$...
```

### E. Nhắc việc tạo trực tiếp trên điện thoại

PC **tắt** vẫn tạo/nhận nhắc bình thường. Task tạo trên điện thoại có
`uid=UUID`, `origin=phone`, `hub_id=NULL`; xoá là **xoá mềm** (tombstone) để
sync không hồi sinh.

### F. Đồng bộ hai chiều với PC

```
phone (mỗi 60s): outbox → POST {HUB}/api/phone/sync → áp dụng LWW → lưu cursor
```

- Định danh xuyên hệ thống: **`uid`**. `id` SQLite chỉ là khoá nội bộ,
  `hub_id` là id PostgreSQL.
- Xung đột: LWW theo `updated_at` (ms UTC); hoà → `rev` cao hơn thắng.
- Tombstone thắng — task đã xoá không hồi sinh.
- Hub offline: backoff 60s → 15m; **không ảnh hưởng scheduler nhắc việc**.
- Nút **"Đồng bộ ngay"** trong dashboard.

### G. Camera on-demand

- Chỉ bật khi bấm; **tự tắt sau 60s** không có người xem (tiết kiệm pin/nhiệt).
- Proxy MJPEG + snapshot qua Go; **không mở 8082** ra ngoài.
- SSRF allowlist: chỉ loopback/`CAM_ALLOWED_HOSTS`.
- Tối đa 2 viewer.
- Helper `cam-control.sh` chạy root ngoài chroot, dùng UI automation vì
  `.Rolling`/`.WebServer` **không export** (xem `docs/CAMERA-CONTROL-FINDINGS.md`).

### H. Khởi động lại từ Telegram
2 bước (nút → nút xác nhận, token 1 lần, hết hạn 2 phút). Thực thi **không qua
shell**: `syscall.Exec` chính binary, hoặc `RESTART_CMD` (đường dẫn tuyệt đối +
allowlist basename), hoặc `RESTART_WEBHOOK`. `DRY_RUN=1` mặc định.

---

## CLI

```bash
phone-site --env .env --check    # kiểm tra cấu hình, không chạy server
phone-site --env .env            # chạy server
phone-site --env .env --once     # gửi nhắc 1 lượt rồi thoát
phone-site --version
```

---

## Kiểm thử

```bash
cd server
go vet ./... && go test ./... && go test -race ./...
```

**57 test** bao phủ: migration trên DB cũ · auth (argon2id, lockout, session, CSRF,
TOTP) · CRUD nhắc việc · SSRF camera · LWW/tombstone/outbox · dashboard/audit.
**e2e**: khách gửi → bot gửi admin kèm
keyboard → admin reply vào tin gốc/prompt ForceReply/tin trơn → web nhận đúng
phiên; người lạ bị bỏ qua; Telegram lỗi vẫn giữ tin; nút "Đang bận"; restart 2
bước báo cả web lẫn bot; webhook secret. **Đơn vị**: sync idempotent + snapshot +
import mốc đã-gửi 1 lần, secret sai → 401, nhắc gửi đúng 1 lần, retry dừng ở 5
lần failed, DRY_RUN không ghi DB, timeout → `admin_busy` → reply muộn vẫn tới,
parse `/reply`, validate UUID (chặn path traversal), rate limit, `TRUST_PROXY`,
chặn binary ngoài allowlist, CSP/header, chặn `..` và tệp ẩn.

---

## Biến môi trường

Xem [.env.example](.env.example) — đầy đủ chú thích. Nhóm chính:

| Nhóm | Biến |
|---|---|
| HTTP | `LISTEN_ADDR`, `STATIC_DIR`, `DATA_DIR`, `TRUST_PROXY` |
| Bot | `BOT_TOKEN`, `OWNER_CHAT_ID`, `ADMIN_IDS`, `TELEGRAM_MODE` |
| Chat | `BUSY_TIMEOUT_SECONDS`, `SESSION_TTL_HOURS`, rate limit |
| Nhắc việc | `TIMEZONE`, `SCHEDULER_INTERVAL_SECONDS`, `SMTP_*`, `DRY_RUN` |
| Sync | `SYNC_SECRET` (+ PC: `PHONE_SYNC_URL`, `PHONE_SYNC_SECRET`) |
| Restart | `ALLOW_RESTART`, `RESTART_CMD`/`RESTART_WEBHOOK`, `RESTART_SECRET` |

---

## ⚠️ Ba điều bắt buộc nhớ

1. **Tắt `hub-reminder.timer` trên PC** khi điện thoại đã gửi nhắc
   (`sudo systemctl disable --now hub-reminder.timer`) — nếu không sẽ **gửi 2 lần**.
2. **Một bot = một poller.** Đừng bấm "Tự lấy chat ID" trên hub khi phone-site
   đang chạy (cả hai gọi `getUpdates`, sẽ nuốt mất tin admin).
3. **`DRY_RUN=1` là mặc định** để an toàn khi phát triển. Chạy thật phải đặt
   `DRY_RUN=0`, nếu không sẽ không gửi gì.

---

## Giới hạn đã biết

- Không thể bật PC đã tắt: cần Wake-on-LAN hoặc smart plug (ngoài phạm vi).
- SQLite là single-writer (đã giới hạn 1 conn + WAL) — đủ cho một người dùng.
- Chat lưu tối đa `SESSION_TTL_HOURS`; phiên cũ tự dọn mỗi tick.
- `public/config.js` là cấu hình công khai: chỉ đặt tên site, domain, link bot.
