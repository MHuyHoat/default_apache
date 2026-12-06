# PLAN — Admin console (camera + nhắc việc) trên điện thoại

Ngày: 2026-12-06. Đối tượng: AI đang code trong repo `default_apache`, thư mục
`phone-site/`. Mục tiêu: thêm **site quản trị nhỏ, riêng, có auth riêng** trên
điện thoại; quản lý **camera IP Webcam** + **live view**; thêm **nhắc việc tạo
trực tiếp trên điện thoại**; **đồng bộ hai chiều** với app PC để khi PC tắt vẫn
nhắc được.

> Đọc trước: `README.md`, `docs/API.md`, `docs/SECURITY.md`, `docs/DEPLOY.md`,
> `docs/CAMERA-ON-DEMAND.md`, `docs/CAMERA-CONTROL-FINDINGS.md`,
> `docs/CLOUDFLARE-TUNNEL.md`, và code `server/*.go`.

---

## 1. Hiện trạng (đã kiểm tra)

- Một binary Go phục vụ `127.0.0.1:8080` trong chroot `/data/local/cfroot`:
  trang bảo trì + chat công khai + scheduler nhắc việc + SQLite.
- Cloudflare **Phone tunnel** (`42f4ded0-b657-4d96-9e09-3a648534bbe5`) đang route
  `baotri.maihuyhoat.io.vn → http://localhost:8080`.
- PC có tunnel riêng: `maihuyhoat.io.vn → localhost:81`,
  `code.maihuyhoat.io.vn → localhost:8081`.
- Nhắc việc hiện **chỉ nhận từ PC**: hub PHP `POST /api/tasks/sync` (header
  `X-Sync-Secret`), upsert theo `id` số nguyên. Điện thoại **chưa có** API tạo/
  sửa/xoá task, chưa có UI quản trị, chưa push ngược lên PC.
- `reminders.go` + scheduler 30s đã gửi Telegram/email và chống trùng bằng bảng
  `notifications`; `DueReminders`/`OverdueTasks` đã có.
- IP Webcam đã cài, chạy `127.0.0.1:8082`; `.Rolling`/`.WebServer` **không
  export**; phải điều khiển bằng UI automation (xem CAMERA-CONTROL-FINDINGS.md).
- Chưa có `camera.go`, `cam.html`, `cam-control.sh`, chưa có auth admin.

---

## 2. Kiến trúc đích

```
                       Cloudflare (zone maihuyhoat.io.vn)
                         │                         │
      baotri...  ────────┘                         └──────── admin...
      (công khai)                                          (riêng)
          │                                                   │
          ▼                                                   ▼
  phone-site :8080  (trang bảo trì + chat)        phone-site :8090 (admin)
          │                                                   │
          └────────────── cùng process Go ───────────────────┘
                                   │
                    SQLite /var/lib/phone-site/phone-site.db
                    scheduler 30s ──► Telegram / SMTP
                    camera proxy ──► 127.0.0.1:8082 (IP Webcam)
                                   │
                    sync 2 chiều ──► PC hub (HTTPS + X-Sync-Secret)
```

- **Một binary, hai HTTP listener**:
  - `LISTEN_ADDR=127.0.0.1:8080` — công khai (giữ nguyên).
  - `ADMIN_LISTEN_ADDR=127.0.0.1:8090` — **chỉ** phục vụ admin, bind loopback.
- Cloudflare Phone tunnel thêm public hostname:
  - `admin-phone.maihuyhoat.io.vn → http://localhost:8090`
  - (tên khác cũng được; phải khớp `ADMIN_BASE_URL`).
- Trang công khai **không** link tới admin, không serve route admin. Request
  `/admin` trên cổng 8080 phải trả 404.
- Admin có **auth riêng**, không dùng chung phiên/mật khẩu với app PC, không
  dùng `admin/1223`, không dựa vào Cloudflare Access (Access chỉ là lớp thêm).
- Nhắc việc chạy **trên điện thoại**; PC chỉ là nơi đồng bộ khi bật. PC tắt vẫn
  tạo/sửa/xoá/nhận nhắc bình thường qua admin trên điện thoại.
- Dùng từ **điện thoại khác** vẫn được: mở `https://admin...` bằng browser điện
  thoại khác, đăng nhập, tạo nhắc; tin nhắc đến Telegram/email của chủ máy.

### Không làm
- Không mở cổng 8082 ra Internet/LAN; không stream 24/7.
- Không ghi hình/ lưu video dài hạn (riêng tư + dung lượng).
- Không crack quảng cáo IP Webcam; ưu tiên UI automation hoặc bản Pro.
- Không cho đăng ký công khai, không multi-tenant.

---

## 3. Data model & migration (SQLite)

Dùng `PRAGMA user_version` + migration idempotent, chạy lúc mở DB. **Sao lưu
`phone-site.db` trước khi migrate** (service dừng hoặc `sqlite3 .backup`).

### 3.1 `tasks` — thêm cột, giữ `id` làm khoá nội bộ

```sql
ALTER TABLE tasks ADD COLUMN uid         TEXT;
ALTER TABLE tasks ADD COLUMN hub_id      INTEGER;          -- id bên PostgreSQL
ALTER TABLE tasks ADD COLUMN origin      TEXT NOT NULL DEFAULT 'hub'; -- hub|phone
ALTER TABLE tasks ADD COLUMN deleted_at  INTEGER;          -- tombstone
ALTER TABLE tasks ADD COLUMN rev         INTEGER NOT NULL DEFAULT 1;
ALTER TABLE tasks ADD COLUMN rrule       TEXT;             -- tuỳ chọn giai đoạn 2
ALTER TABLE tasks ADD COLUMN snoozed_until INTEGER;
CREATE UNIQUE INDEX IF NOT EXISTS ux_tasks_uid    ON tasks(uid);
CREATE UNIQUE INDEX IF NOT EXISTS ux_tasks_hub_id ON tasks(hub_id) WHERE hub_id IS NOT NULL;
CREATE INDEX IF NOT EXISTS idx_tasks_updated ON tasks(updated_at);
```

- Backfill hàng cũ:
  `uid = 'hub:' || id`, `hub_id = id`, `origin='hub'`.
- Task tạo trên điện thoại: `id` để SQLite tự tăng; `uid = UUIDv4`;
  `hub_id = NULL`; `origin='phone'`. **Không** gán `id = hub_id` cho task mới.
- Task từ PC: upsert theo `hub_id` trước, fallback `uid`; nếu chưa có thì insert
  (id tự tăng) — không giả định `id` trùng `hub_id`.
- `updated_at` là Unix milliseconds (UTC). Mọi so sánh sync dùng trường này.

### 3.2 `notifications` — chống trùng theo occurrence

```sql
ALTER TABLE notifications ADD COLUMN task_uid      TEXT;
ALTER TABLE notifications ADD COLUMN occurrence_at INTEGER; -- remind_at gốc
ALTER TABLE notifications ADD COLUMN kind          TEXT DEFAULT 'reminder'; -- reminder|overdue|snooze|test
CREATE UNIQUE INDEX IF NOT EXISTS ux_notif_once
  ON notifications(task_uid, occurrence_at, kind, channel)
  WHERE status IN ('sending', 'sent');
```

- Trước khi gửi: `INSERT ... status='sending'` (unique) để **claim**; chỉ bên
  claim được mới gửi; gửi xong `UPDATE status='sent'`, lỗi `failed` + đếm.
- Backfill `task_uid` từ `tasks.uid` theo `task_id` cũ.
- Backfill `occurrence_at` phải khớp occurrence mới:
  - channel thường (`telegram`, `email`): lấy `tasks.remind_at`;
  - channel `overdue-*`: lấy `tasks.due_at`;
  - chỉ fallback `notifications.created_at` khi task không còn.
  Nếu lấy `created_at` cho tất cả, claim mới theo `remind_at` sẽ không khớp
  unique index và có thể **gửi lại nhắc cũ** ngay sau migration.
- `notification_key` gửi sang PC = `sha256(task_uid|occurrence_at|kind|channel)`
  (hoặc ghép chuỗi) để PC không gửi lại.

### 3.3 Bảng mới

```sql
CREATE TABLE admin_users (
  id INTEGER PRIMARY KEY,
  username TEXT UNIQUE NOT NULL,
  password_hash TEXT NOT NULL,      -- argon2id
  totp_secret TEXT,                 -- optional, base32
  created_at INTEGER NOT NULL,
  disabled INTEGER NOT NULL DEFAULT 0
);

CREATE TABLE admin_sessions (
  token_hash TEXT PRIMARY KEY,      -- sha256(random 32B)
  user_id INTEGER NOT NULL,
  csrf_token TEXT NOT NULL,
  created_at INTEGER NOT NULL,
  last_seen INTEGER NOT NULL,
  expires_at INTEGER NOT NULL,
  ip TEXT, user_agent TEXT,
  revoked INTEGER NOT NULL DEFAULT 0
);

CREATE TABLE admin_audit (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  at INTEGER NOT NULL, user TEXT, ip TEXT,
  action TEXT NOT NULL, target TEXT, detail TEXT
);

CREATE TABLE cameras (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  uid TEXT UNIQUE NOT NULL,
  name TEXT NOT NULL,
  kind TEXT NOT NULL DEFAULT 'ipwebcam', -- ipwebcam|mjpeg|rtsp|snapshot
  base_url TEXT NOT NULL,                -- http://127.0.0.1:8082
  control TEXT NOT NULL DEFAULT 'cmd_file', -- cmd_file|none
  control_target TEXT,                   -- /tmp/cam.cmd (trong chroot)
  enabled INTEGER NOT NULL DEFAULT 1,
  last_status TEXT, last_error TEXT,
  last_checked_at INTEGER,
  created_at INTEGER NOT NULL, updated_at INTEGER NOT NULL
);

CREATE TABLE sync_outbox (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  created_at INTEGER NOT NULL,
  kind TEXT NOT NULL,               -- task_upsert|task_delete|notification_mark
  payload TEXT NOT NULL,
  attempts INTEGER NOT NULL DEFAULT 0,
  next_attempt_at INTEGER NOT NULL,
  last_error TEXT
);

CREATE TABLE sync_state (
  key TEXT PRIMARY KEY, value TEXT NOT NULL
); -- cursor, last_sync_at, last_error, hub_online
```

- `cameras` seed sẵn 1 bản ghi `phone-cam` nếu bảng trống:
  `base_url=http://127.0.0.1:8082`, `control=cmd_file`,
  `control_target=/tmp/cam.cmd`, `enabled=1`.

---

## 4. Auth admin (bắt buộc)

### 4.1 Đăng nhập
- `POST /api/admin/login` `{username,password,totp?}`.
- Mật khẩu lưu **argon2id** (`golang.org/x/crypto/argon2`), salt 16B, tham số
  m=64MB,t=3,p=2. Không lưu plaintext. Nếu muốn nhận bcrypt `$2...` thì
  `VerifyPassword` phải hỗ trợ bcrypt; tốt nhất chỉ nhận argon2id và từ chối
  `$2...` ngay từ `EnsureAdminUser`.
- CLI tạo hash: `phone-site --hash-password` đọc mật khẩu từ stdin (không echo,
  không nhận qua argv).
- `EnsureAdminUser` **chỉ tạo user khi chưa có**; không ghi đè `password_hash`
  mỗi lần khởi động, nếu không mật khẩu đổi trên UI sẽ bị env ghi đè sau restart.
  Env hash chỉ là bootstrap; muốn reset từ env dùng cờ riêng
  `ADMIN_FORCE_PASSWORD_RESET=1` (một lần).
- Sai TOTP trả lỗi chung (“sai thông tin đăng nhập”), không tiết lộ mật khẩu đã
  đúng.
- Optional TOTP RFC 6238 (HMAC-SHA1, 6 số, 30s, ±1 window) nếu
  `ADMIN_TOTP_SECRET` có giá trị; hiển thị URI `otpauth://` để tự thêm.
- Sai 5 lần / 15 phút theo (IP + username) → 429 + khóa tạm; ghi audit.
- So sánh constant-time; thông báo lỗi chung “sai tên đăng nhập hoặc mật khẩu”.

### 4.2 Session
- Token 32B random; lưu `sha256` trong DB; cookie `ps_admin`:
  `HttpOnly; Secure; SameSite=Strict; Path=/; Max-Age=...` (host-only, không
  Domain). TTL mặc định 7 ngày, sliding nhưng tối đa 30 ngày.
- Login thành công: rotate session ID (chống fixation), tạo CSRF token mới.
- Logout: revoke; “đăng xuất mọi thiết bị” trong Settings.

### 4.3 CSRF & headers
- Mọi mutation (`POST/PATCH/DELETE`) yêu cầu header `X-CSRF-Token` khớp session;
  GET stream ảnh dùng cookie.
- CSP hiện có giữ nguyên; admin pages không inline script/style.
- `X-Robots-Tag: noindex, nofollow`; `robots.txt` chặn toàn bộ admin host.
- Admin listener chỉ bind `127.0.0.1:8090`; không route admin trên 8080.
- Không log mật khẩu/token/session; audit chỉ ghi username/action/IP.

### 4.4 Env mới

```dotenv
ADMIN_ENABLED=1
ADMIN_LISTEN_ADDR=127.0.0.1:8090
ADMIN_BASE_URL=https://admin-phone.maihuyhoat.io.vn
ADMIN_USER=admin
ADMIN_PASSWORD_HASH=$argon2id$v=19$m=65536,t=3,p=2$...
ADMIN_TOTP_SECRET=            # base32, tuỳ chọn
ADMIN_SESSION_TTL_HOURS=168
ADMIN_LOGIN_MAX_ATTEMPTS=5
ADMIN_LOGIN_WINDOW_MINUTES=15
```

- `ADMIN_ENABLED=0` → không mở listener 8090, route admin trả 404.
- Khởi động cảnh báo nếu `ADMIN_PASSWORD_HASH` rỗng hoặc yếu.

---

## 5. API admin

Tất cả dưới host admin, JSON, `Cache-Control: no-store`; lỗi
`{ok:false,error:"..."}`; không lộ stack/đường dẫn nội bộ.

### Auth
| Method | Path | Ghi chú |
|---|---|---|
| POST | `/api/admin/login` | set cookie + trả `csrf_token` |
| POST | `/api/admin/logout` | revoke session |
| GET | `/api/admin/me` | user, csrf, expires |
| POST | `/api/admin/password` | đổi mật khẩu (cần mật khẩu cũ) |
| GET | `/api/admin/sessions` | liệt kê; DELETE `/{id}` revoke |

### Dashboard / status
| GET | `/api/admin/dashboard` | uptime, version, tasks, next reminders, camera state, sync state, battery/temp, cloudflared |
| GET | `/api/admin/status` | health chi tiết (JSON) |

- Đọc pin/nhiệt: `/sys/class/power_supply/battery/{capacity,temp,status}` (đã
  mount trong chroot) — trả `null` nếu không đọc được, không fail endpoint.
- cloudflared: quét `/proc/*/cmdline` tìm `cloudflared` (proc đã mount) hoặc đọc
  status file do service.d ghi; trả `running:true/false`.

### Reminders
| GET | `/api/admin/reminders?status=&from=&to=&q=` | danh sách |
| POST | `/api/admin/reminders` | tạo; sinh `uid` |
| GET/PATCH/DELETE | `/api/admin/reminders/{uid}` | sửa/xoá mềm (tombstone) |
| POST | `/api/admin/reminders/{uid}/done` | status=done |
| POST | `/api/admin/reminders/{uid}/snooze` | `{minutes}` |
| POST | `/api/admin/reminders/{uid}/test` | gửi thử ngay, không đổi lịch |

Body tạo/sửa tối thiểu:
```json
{
  "title": "Họp tổ chuyên môn",
  "detail": "...",
  "due_at": "2026-12-07T08:00:00+07:00",
  "remind_at": "2026-12-07T07:30:00+07:00",
  "category": "meeting",
  "priority": "high",
  "channels": [{"kind":"telegram","address":"<chat_id>"}],
  "rrule": null
}
```
- `due_at`/`remind_at` nhận RFC3339; lưu Unix UTC. Nếu client gửi giờ local
  không offset, hiểu theo `TIMEZONE` (Asia/Ho_Chi_Minh) và cảnh báo trong docs.
- Validate: title ≤ 300, detail ≤ 4000, thời gian hợp lệ, channels allowlist.
- Trả task đầy đủ + `uid`.

### Cameras
| GET | `/api/admin/cameras` | danh sách + trạng thái |
| POST | `/api/admin/cameras` | thêm (chỉ admin) |
| PATCH/DELETE | `/api/admin/cameras/{uid}` | sửa/xoá |
| POST | `/api/admin/cameras/{uid}/start` | ghi lệnh start, chờ ready |
| POST | `/api/admin/cameras/{uid}/stop` | ghi lệnh stop |
| GET | `/api/admin/cameras/{uid}/status` | status + last_error |
| GET | `/cam/{uid}/video` | proxy MJPEG (auth) |
| GET | `/cam/{uid}/shot.jpg` | snapshot (auth) |

- Chỉ chấp nhận `base_url` loopback hoặc allowlist (`CAM_ALLOWED_HOSTS`);
  chặn `169.254.169.254`, file://, ftp://, redirect ra ngoài (SSRF).
- Device `control=none` chỉ xem (MJPEG/snapshot), không start/stop.

---

## 6. Trang UI admin (mobile-first)

Tất cả trong `public/admin/`; không CDN/font ngoài; CSP hiện tại; JS dùng
`textContent`, không `innerHTML` với dữ liệu người dùng.

| Route | Nội dung |
|---|---|
| `/login` | form đăng nhập (user/pass/TOTP), hiển thị lỗi chung |
| `/` | Dashboard: thẻ trạng thái + nhắc sắp tới + camera + sync |
| `/reminders` | danh sách (Hôm nay/Sắp tới/Quá hạn/Đã xong), lọc, tạo/sửa/xoá, done, snooze, test |
| `/cameras` | danh sách thiết bị, bật/tắt, start/stop, snapshot, mở live |
| `/cameras/{uid}` | live MJPEG + nút chụp + fullscreen + trạng thái |
| `/settings` | đổi mật khẩu, TOTP, sessions, quiet hours, kênh mặc định |
| `/audit` | 100 hành động gần nhất |

UX:
- Mobile-first, nút to, form ngày/giờ dùng `<input type="datetime-local">` +
  chuyển sang RFC3339 với offset +07:00.
- Trạng thái camera: `off | starting | on | stopping | error`.
- Banner “Camera tắt để tiết kiệm pin/nhiệt”; đóng tab gửi `sendBeacon` stop.
- Live: heartbeat 10s; idle server 60s → stop; tối đa 2 viewer.
- Nếu MJPEG bị buffer qua Cloudflare, fallback ảnh `/shot.jpg` refresh 1s.
- Không hiển thị token/secret; không có link từ trang công khai.

---

## 7. Camera subsystem

### 7.1 Helper ngoài chroot (`deploy/cam-control.sh`)
- Chạy root, do service.d khởi động (hoặc loop `setsid`), không phụ thuộc Go.
- Theo dõi `/data/local/cfroot/tmp/cam.cmd` (Go ghi trong chroot là `/tmp/cam.cmd`).
  Định dạng: `start <uid> <seq>` / `stop <uid> <seq>`; ghi atomic.
- `start`:
  1. Nếu `curl /shot.jpg` đã 200 → ack ngay.
  2. `input keyevent KEYCODE_WAKEUP`; `wm dismiss-keyguard`.
  3. `monkey -p com.pas.webcam -c android.intent.category.LAUNCHER 1`.
  4. Chờ 2–3s; nếu quảng cáo: `input keyevent 4` hoặc tap skip.
  5. `uiautomator dump` tìm “Start server” (overflow menu), tap; hoặc toạ độ dự
     phòng 1080×2340: menu (1020,132), item (714,277).
  6. Poll `127.0.0.1:8082/shot.jpg` tới 15s; ack `ready`/`error`.
- `stop`: `am force-stop com.pas.webcam`; ack.
- Ghi `/data/local/cfroot/tmp/cam.status` JSON: `{uid,state,seq,at,error}`.
- Không dùng `am start -n .Rolling` / `start-service .WebServer` (không export).
- Log xoay vòng `/data/local/cam-control.log`; không log token.

### 7.2 Go (`server/camera.go`)
- `CameraService`: start/stop (ghi cmd + chờ ack/ready), status, snapshot, proxy.
- Start idempotent; nếu đang `starting` trả 409/202; timeout 10–15s.
- Idle: mỗi 10s kiểm tra không viewer/keepalive > `CAM_IDLE_SECONDS` → stop một lần.
- Proxy MJPEG: `http.Client{Timeout:0}`, copy 32KB + `Flush()`, forward
  `Content-Type`, đóng khi client rời; `X-Accel-Buffering: no`.
- Giới hạn `CAM_MAX_VIEWERS`; vượt → 429.
- `CAM_ENABLED=0` → 404/503, không ảnh hưởng chat/nhắc.
- Không tự start khi có request stream nếu chưa bấm start (tránh camera bật
  ngoài ý muốn).

### 7.3 Env
```dotenv
CAM_ENABLED=1
CAM_PORT=8082
CAM_ALLOWED_HOSTS=127.0.0.1,localhost
CAM_CMD_FILE=/tmp/cam.cmd          # trong chroot
CAM_STATUS_FILE=/tmp/cam.status
CAM_IDLE_SECONDS=60
CAM_READY_TIMEOUT_SECONDS=15
CAM_MAX_VIEWERS=2
```

---

## 8. Nhắc việc trên điện thoại

### 8.1 Tạo/sửa/xoá
- Nguồn: admin UI, API, (tuỳ chọn) lệnh Telegram `/task ...`.
- Task tạo trên phone: `origin=phone`, `uid=UUID`, `hub_id=NULL`,
  `updated_at=now_ms`, `deleted_at=NULL`.
- Sửa: tăng `rev`, cập nhật `updated_at`; ghi outbox `task_upsert`.
- Xoá: **mềm** `deleted_at=now_ms`, `updated_at=now_ms`; outbox `task_delete`.
- Done: `status='done'`, `updated_at`; outbox.
- Không hard-delete để sync không “hồi sinh” task.

### 8.2 Scheduler (điện thoại là nơi gửi chính)
- Tick `SCHEDULER_INTERVAL_SECONDS=30`.
- Mỗi lượt:
  1. Claim các task đến hạn bằng insert unique vào `notifications`
     (`status='sending'`) — tránh 2 tick/2 process gửi trùng.
  2. Gửi Telegram (bắt buộc nếu có `OWNER_CHAT_ID`/channels), email nếu cấu hình.
  3. Thành công → `sent`; lỗi → `failed` + tăng attempts; retry tối đa 5, backoff.
  4. Task quá hạn gửi 1 lần (`kind=overdue`), không lặp vô hạn.
  5. Outbox notification mark để đồng bộ PC.
- Offline: giữ claim `failed`/queue; khi mạng lại gửi bù, gắn nhãn “(gửi bù)”
  nếu trễ > 15 phút; không gửi bù quá 24h (cấu hình).
- Snooze: cập nhật `remind_at=now+minutes`, `snoozed_until`; occurrence mới.
- Recurrence (giai đoạn 2): `rrule` daily/weekly/monthly; sau khi gửi, tính
  occurrence kế tiếp, cập nhật `remind_at`, giữ cùng `uid`; dedupe theo
  `occurrence_at`.
- Timezone: `Asia/Ho_Chi_Minh`; hiển thị `T2, 07/12/2026 07:30`; API nhận
  RFC3339.

### 8.3 Telegram message
- Giữ format hiện tại; thêm inline keyboard:
  - `✅ Xong` → callback `done:<uid>:<occurrence>`
  - `⏰ 10 phút` → `snooze:<uid>:<occurrence>:10`
  - `⏰ 1 giờ` → `snooze:...:60`
  - `👁 Mở admin` → URL `ADMIN_BASE_URL/reminders?uid=...` (chỉ link, không token)
- Callback phải kiểm tra chat ID admin; trả lời `answerCallbackQuery`; idempotent.

---

## 9. Đồng bộ hai chiều PC ↔ phone

### 9.1 Nguyên tắc
- **Phone là nơi nhắc** (24/7). PC là nguồn dữ liệu chính khi bật, nhưng không
  bắt buộc để nhắc.
- Định danh xuyên hệ thống: `uid`. `id` số nguyên chỉ là khoá nội bộ mỗi bên;
  `hub_id` là id PostgreSQL.
- Xung đột: last-write-wins theo `updated_at` (ms, UTC); hoà → `rev` cao hơn,
  rồi `origin`/`device_id` lexical. Tombstone (`deleted_at`) thắng update nếu
  mới hơn; không tự hồi sinh task đã xoá.
- Mọi thao tác ghi outbox trước, gửi sau; mất mạng không mất dữ liệu.
- Idempotency: `uid` unique; request sync có `request_id`; server bỏ qua bản ghi
  trùng.
- Chống trùng thông báo: mark `(task_uid, occurrence_at, kind, channel)` đồng bộ
  hai chiều; PC **không gửi** nếu phone online (heartbeat < 5 phút) trừ khi
  `PC_REMINDER_FALLBACK=1`.
- Endpoint cũ `/api/tasks/sync` với `snapshot=true` **không được xoá** task
  `origin='phone'` hoặc tombstone chưa sync. An toàn nhất: bỏ snapshot, chỉ
  upsert + `deleted_ids`; nếu vẫn giữ, snapshot chỉ áp dụng cho task `hub_id`
  không NULL và phải giữ task phone.

### 9.2 Hợp đồng API (hub PHP cần thêm)
`POST {HUB_BASE}/api/phone/sync`
Headers: `X-Sync-Secret`, `X-Device-Id: phone-lg-g8x`, `Content-Type: application/json`.

Request:
```json
{
  "request_id": "uuid",
  "since": "2026-12-06T11:00:00Z",
  "device_id": "phone-lg-g8x",
  "tasks": [
    {
      "uid": "uuid",
      "hub_id": 123,
      "title": "...",
      "detail": "...",
      "category": "meeting",
      "priority": "high",
      "status": "pending",
      "due_at": "2026-12-07T01:00:00Z",
      "remind_at": "2026-12-07T00:30:00Z",
      "remind_lead": 30,
      "channels": [{"kind":"telegram","address":"..."}],
      "updated_at": "2026-12-06T11:00:00Z",
      "deleted_at": null,
      "rev": 3,
      "origin": "phone"
    }
  ],
  "deleted": [{"uid":"...","deleted_at":"...","updated_at":"..."}],
  "notifications": [
    {"task_uid":"...","occurrence_at":"...","kind":"reminder","channel":"telegram","status":"sent","sent_at":"..."}
  ]
}
```

Response:
```json
{
  "ok": true,
  "server_now": "2026-12-06T11:00:05Z",
  "tasks": [ ...changed since `since`... ],
  "deleted": [ ... ],
  "id_map": {"<uid>": 456},
  "notifications": [ ...marks... ]
}
```

- Hub upsert theo `sync_uid`; tạo mới thì sinh id PostgreSQL và trả `id_map`.
- Phone lưu `hub_id`, `sync_cursor = server_now`.
- Nếu `since` rỗng: hub trả toàn bộ task pending + done gần đây (giới hạn).
- Giới hạn body 16MB; rate limit theo device; log không chứa secret.

### 9.3 Hub PHP cần sửa
- Migration PostgreSQL: thêm `sync_uid UUID DEFAULT gen_random_uuid() UNIQUE`,
  `deleted_at TIMESTAMPTZ`, `sync_rev INT DEFAULT 1`; backfill.
- Endpoint `/api/phone/sync` (hoặc mở rộng `/api/tasks/sync` với `pull=1`),
  service `PhoneSyncServer`; kiểm tra HMAC constant-time.
- `PhoneSyncClient::push` gửi thêm `uid`, `updated_at`, `deleted_at`, `rev`.
- `ReminderDispatcher`: trước khi gửi, kiểm tra heartbeat phone; nếu phone online
  thì bỏ qua (trừ fallback); ghi mark theo `uid/occurrence`.
- Bảng `phone_devices(device_id, last_seen, version, last_sync_at, pending)`.
- Endpoint `POST /api/phone/heartbeat`.
- Giữ `/api/tasks/sync` cũ trong giai đoạn chuyển tiếp; sau khi ổn định có thể
  bỏ.

### 9.4 Phone sync loop
- Mỗi `SYNC_INTERVAL_SECONDS=60` (mặc định) khi có mạng:
  1. Flush outbox (task upsert/delete/marks) → hub.
  2. Pull changes từ `cursor` → áp dụng LWW.
  3. Lưu cursor; cập nhật `sync_state`.
- Hub không truy cập được: backoff 60s → 2m → 5m → 15m; KHÔNG ảnh hưởng
  scheduler.
- Admin dashboard hiển thị: hub online/offline, lần sync cuối, outbox pending,
  lỗi gần nhất.
- “Sync now” trong UI gọi một lần, trả kết quả.

### 9.5 Env phone
```dotenv
SYNC_HUB_URL=https://maihuyhoat.io.vn
SYNC_DEVICE_ID=phone-lg-g8x
SYNC_INTERVAL_SECONDS=60
SYNC_ENABLED=1
SYNC_REQUEST_TIMEOUT_SECONDS=20
PC_REMINDER_FALLBACK=0
```

> `SYNC_SECRET` hiện có dùng chung; giữ nguyên để tương thích, có thể tách
> `PHONE_DEVICE_SECRET` sau.

---

## 10. Triển khai

### 10.1 Cloudflare
- Phone tunnel → thêm public hostname:
  - `admin-phone.maihuyhoat.io.vn → http://localhost:8090`
  - giữ `baotri... → http://localhost:8080`
- (Khuyến nghị) Cloudflare Access cho `admin...` như lớp 2; auth Go vẫn bắt buộc.
- Không thêm route admin vào tunnel PC.

### 10.2 service.d
- `phone-site.sh` khởi động:
  1. Chờ mạng (ping 1.1.1.1, tối đa 2–3 phút) trước cloudflared.
  2. Go service (2 listener trong cùng process).
  3. `cam-control.sh` (ngoài chroot, root) — loop.
  4. cloudflared với token, retry backoff nếu exit.
- Health check admin: `curl 127.0.0.1:8090/login` (200) tùy chọn.
- Giảm thời gian chết khi restart: health check nhanh hơn, không sleep dài.

### 10.3 Env đầy đủ (thêm vào `.env.example`)
Xem mục 4.4, 7.3, 9.5; thêm:
```dotenv
ADMIN_BASE_URL=https://admin-phone.maihuyhoat.io.vn
CAM_ENABLED=1
```
- `.env` thật: `chmod 600`, không commit.
- Hash mật khẩu tạo bằng CLI; không đặt mật khẩu gốc vào file.

### 10.4 Thứ tự rollout
1. Backup DB + code.
2. Migration SQLite + build/deploy binary (chưa bật admin listener).
3. Tạo hash mật khẩu, thêm env, bật `ADMIN_ENABLED=1`, test local 8090.
4. Thêm public hostname admin trên Cloudflare; test từ 4G.
5. Deploy `cam-control.sh`, test start/stop/live.
6. Hub: migration + endpoint sync; test 2 chiều; **tắt `hub-reminder.timer`**
   sau khi xác nhận phone gửi ổn (hoặc bật fallback theo heartbeat).
7. Cập nhật docs + test report.

### 10.5 Rollback
- Giữ binary cũ + DB backup; tắt `ADMIN_ENABLED`, xoá public hostname admin.
- `cam-control.sh` dừng; `am force-stop com.pas.webcam`.
- Sync: tắt `SYNC_ENABLED`; dữ liệu task cũ vẫn còn.

---

## 11. Test & tiêu chí nghiệm thu

### Unit/Integration (Go)
- Auth: login đúng/sai, lockout, session hết hạn, revoke, CSRF, cookie flags,
  TOTP đúng/sai, password hash round-trip.
- Reminders: đến hạn gửi 1 lần; 2 tick đồng thời không gửi trùng; snooze; done;
  overdue 1 lần; retry ≤ 5; offline queue; timezone; test send.
- Sync: tạo/sửa/xoá/done 2 chiều; LWW; tombstone; `id_map`; cursor; outbox;
  hub 500/timeout; clock skew; notification mark chống trùng.
- Camera: start/stop/status; idle stop; proxy flush; client disconnect; max
  viewers; disabled; SSRF allowlist; helper ack timeout.
- Security: route admin 404 trên 8080; không lộ secret trong log; rate limit;
  CSP; audit.

### E2E thủ công
1. PC **tắt** (hoặc chặn hub): mở `https://admin...` từ điện thoại khác, tạo
   nhắc +2 phút → nhận Telegram đúng giờ; sửa/hoàn thành hoạt động.
2. Bật PC: task tạo trên phone xuất hiện trong app PC trong ≤ 60s; sửa trên PC
   → phone cập nhật; không nhân đôi.
3. Xoá task trên PC → phone tombstone, không nhắc lại; xoá trên phone → PC xoá.
4. Camera: bấm Start → live; đóng tab 60s → app bị force-stop; mở lại từ
   điện thoại khác vẫn được; không truy cập được 8082 từ Internet.
5. Sai mật khẩu 5 lần → bị khóa tạm; login đúng từ IP khác vẫn được (nếu muốn).
6. `go vet ./...`, `go test ./...`, `go test -race ./...` pass.
7. Reboot điện thoại → Go + camera helper + cloudflared tự lên; admin 200.

### Tiêu chí nghiệm thu
- [ ] Admin host riêng, bắt buộc đăng nhập; trang công khai không đổi.
- [ ] Tạo nhắc trên điện thoại khi PC tắt, Telegram đến đúng giờ.
- [ ] Sync 2 chiều PC ↔ phone, không trùng, xoá lan truyền.
- [ ] Camera live chỉ sau auth; tự tắt sau idle; không lộ 8082.
- [ ] Không secret trong public/log; `.env` 600; hash mật khẩu.
- [ ] Mobile-first, dùng được từ điện thoại khác.
- [ ] Docs + `.env.example` + test report cập nhật.

---

## 12. Chia việc cho AI (thứ tự đề xuất)

1. **Schema + migration** (`store.go`): uid/hub_id/origin/deleted_at/rev,
   notifications occurrence, admin_users/sessions/audit, cameras, outbox,
   sync_state; seed camera; backup + test migration.
2. **Auth + admin listener** (`auth.go`, `admin.go`, `main.go`): argon2id,
   session, CSRF, rate limit, audit, `ADMIN_LISTEN_ADDR`, middleware riêng.
3. **Reminder CRUD + UI** (`admin_reminders.go`, `public/admin/reminders.*`):
   API + trang + validate + test.
4. **Camera** (`camera.go`, `deploy/cam-control.sh`, `public/admin/cameras.*`,
   `cam.html`): control file, status, snapshot, MJPEG, idle, device CRUD.
5. **Sync phone side** (`sync_v2.go`, `outbox.go`): loop, LWW, cursor,
   notification marks, dashboard status.
6. **Hub side** (PHP, có thể AI khác): migration `sync_uid`, endpoint
   `/api/phone/sync`, heartbeat, fallback timer. Chốt contract trước khi code.
7. **Dashboard/settings/audit UI**.
8. **Tests + docs + deploy script** (wait network, camera helper, admin
   hostname), chạy `go vet/test/race`, test trên máy thật.

## 13. Quyết định cần chốt trước khi code
- Hostname admin: `admin-phone.maihuyhoat.io.vn` (mặc định) hay tên khác?
- Bắt buộc TOTP hay tuỳ chọn?
- Có giữ PC timer làm fallback theo heartbeat không, hay tắt hẳn?
- Recurrence (lặp daily/weekly) làm ngay hay giai đoạn 2?
- Kênh nhắc: Telegram là chính; email có bắt buộc không?
