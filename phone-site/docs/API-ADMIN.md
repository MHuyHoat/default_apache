# API — Admin console (cổng 8090)

Mọi endpoint dưới host admin (`ADMIN_LISTEN_ADDR`, mặc định `127.0.0.1:8090`).
`Cache-Control: no-store`, `X-Robots-Tag: noindex`. Lỗi dạng
`{"ok":false,"error":"..."}`.

> Trên cổng công khai 8080, `/admin`, `/admin/*`, `/cam/*` đều trả **404**.

---

## Xác thực

| Method | Path | Ghi chú |
|---|---|---|
| POST | `/api/admin/login` | `{username,password,totp?}` → set cookie `ps_admin` + trả `csrf_token` |
| POST | `/api/admin/logout` | thu hồi phiên |
| GET | `/api/admin/me` | `{user, csrf_token, created_at, expires_at, totp}` |
| POST | `/api/admin/password` | `{old_password,new_password}` |
| GET | `/api/admin/sessions` | danh sách phiên đang hoạt động |
| POST | `/api/admin/sessions/revoke` | `{id}` hoặc `{all:true}` |

**Cookie `ps_admin`**: `HttpOnly; Secure; SameSite=Strict; Path=/` (host-only).
TTL 168 giờ, trượt nhưng tối đa 30 ngày.

**CSRF**: mọi `POST/PATCH/DELETE` cần header `X-CSRF-Token`.
Ngoại lệ: `/keepalive` chấp nhận `?csrf=` (vì `sendBeacon` không đặt được header).

```bash
# Ví dụ đăng nhập
curl -c jar -X POST http://127.0.0.1:8090/api/admin/login \
  -H 'Content-Type: application/json' \
  -d '{"username":"admin","password":"..."}'
# → {"ok":true,"csrf_token":"...","user":"admin"}
```

Sai 5 lần/15 phút theo (IP+user) → **429**.

---

## Dashboard

| Method | Path | Trả về |
|---|---|---|
| GET | `/api/admin/dashboard` | counts, upcoming, camera_state, sync, battery, cloudflared, version, uptime |
| GET | `/api/admin/status` | health JSON gọn |
| GET | `/api/admin/audit?limit=` | nhật ký (mặc định 100) |

`battery` đọc sysfs `/sys/class/power_supply/battery/*`; trả `null` nếu không đọc
được (không làm fail endpoint).

---

## Nhắc việc

| Method | Path | Ghi chú |
|---|---|---|
| GET | `/api/admin/reminders?status=&q=&from=&to=` | `status` = `today\|upcoming\|overdue\|done\|all\|pending` |
| POST | `/api/admin/reminders` | tạo; sinh `uid` (UUID), `origin=phone`, `hub_id=NULL` |
| GET | `/api/admin/reminders/{uid}` | chi tiết |
| PATCH | `/api/admin/reminders/{uid}` | sửa; `rev` +1 |
| DELETE | `/api/admin/reminders/{uid}` | **xoá mềm** (`deleted_at`) |
| POST | `/api/admin/reminders/{uid}/done` | `status=done` |
| POST | `/api/admin/reminders/{uid}/reopen` | về `pending` |
| POST | `/api/admin/reminders/{uid}/snooze` | `{minutes}` |
| POST | `/api/admin/reminders/{uid}/test` | gửi thử ngay (không đổi lịch) |

Body tạo/sửa:

```json
{
  "title": "Họp tổ chuyên môn",
  "detail": "Phòng 12",
  "category": "meeting",
  "priority": "high",
  "due_at": "2026-12-07T08:00:00+07:00",
  "remind_at": "2026-12-07T07:30:00+07:00",
  "remind_lead": 30,
  "channels": [{"kind": "telegram", "address": "123456789"}]
}
```

- **`remind_at` bỏ trống** → tự tính `due_at − remind_lead` phút.
- Thời gian nhận RFC3339 có offset. Không offset → hiểu là giờ máy client.
- Validate: `title` ≤ 300, `detail` ≤ 4000, `status ∈ {pending,done}`,
  `channels` chỉ `telegram|email` (tối đa 20).

Mọi thay đổi ghi vào `sync_outbox` để đồng bộ PC.

---

## Camera

| Method | Path | Ghi chú |
|---|---|---|
| GET | `/api/admin/cameras` | danh sách + `state` runtime |
| POST | `/api/admin/cameras` | `{name, base_url, kind?, control?}` |
| PATCH | `/api/admin/cameras/{uid}` | sửa |
| DELETE | `/api/admin/cameras/{uid}` | xoá |
| POST | `/api/admin/cameras/{uid}/start` | ghi lệnh, chờ `/shot.jpg` sẵn sàng (≤15s) |
| POST | `/api/admin/cameras/{uid}/stop` | `am force-stop` qua helper |
| POST | `/api/admin/cameras/{uid}/keepalive` | gia hạn (chấp nhận `?csrf=`) |
| GET | `/api/admin/cameras/{uid}/status` | `{state, viewers, idle_seconds, max_viewers}` |
| GET | `/cam/{uid}/video` | proxy MJPEG (cookie) |
| GET | `/cam/{uid}/shot.jpg` | snapshot (cookie) |

**Trạng thái**: `off | starting | on | stopping | error`.

**SSRF**: chỉ chấp nhận `http(s)` tới host trong `CAM_ALLOWED_HOSTS`
(mặc định `127.0.0.1,localhost,::1`) hoặc IP loopback. Chặn
`169.254.169.254`, `metadata.google.internal`, `file://`, `ftp://`.

**Idle**: không viewer/keepalive trong `CAM_IDLE_SECONDS` (60) → tự `stop`.
Tối đa `CAM_MAX_VIEWERS` (2) → vượt trả **429**.

`CAM_ENABLED=0` → tất cả endpoint camera trả **404**.

---

## Sync (điện thoại → hub)

| Method | Path | Ghi chú |
|---|---|---|
| POST | `/api/admin/sync/now` | chạy một lượt ngay |
| GET | `/api/admin/sync/status` | enabled, last_ok, last_error, pending_outbox, cursor, backoff |

### Hợp đồng `POST {SYNC_HUB_URL}/api/phone/sync`

Header: `X-Sync-Secret`, `X-Device-Id`, `Content-Type: application/json`.

```json
{
  "request_id": "uuid",
  "since": "2026-12-06T11:00:00Z",
  "device_id": "phone-lg-g8x",
  "tasks": [{
    "uid": "uuid", "hub_id": 123, "title": "...", "detail": "...",
    "category": "meeting", "priority": "high", "status": "pending",
    "due_at": "2026-12-07T01:00:00Z", "remind_at": "2026-12-07T00:30:00Z",
    "remind_lead": 30, "channels": [{"kind":"telegram","address":"..."}],
    "updated_at": "2026-12-06T11:00:00.123Z", "deleted_at": null,
    "rev": 3, "origin": "phone"
  }],
  "deleted": [{"uid":"...","deleted_at":"...","updated_at":"..."}],
  "notifications": [
    {"task_uid":"...","occurrence_at":"...","kind":"reminder",
     "channel":"telegram","status":"sent","sent_at":"..."}
  ]
}
```

Phản hồi:

```json
{ "ok": true, "server_now": "2026-12-06T11:00:05Z",
  "tasks": [...], "deleted": [...],
  "id_map": {"<uid>": 456}, "notifications": [...] }
```

### Quy tắc LWW

- So sánh `updated_at` (milisecond, UTC).
- Bản remote **cũ hơn** → bỏ qua.
- **Hoà** → `rev` cao hơn thắng.
- `updated_at` **không parse được** → bỏ qua (không coi là mới nhất — tránh
  bản cũ ghi đè bản mới).
- **Tombstone thắng**: task đã xoá trên hub không bị hồi sinh.
- Ghép theo `hub_id` trước, fallback `uid`.

---

## Trang UI

| Route | Nội dung |
|---|---|
| `/login` | đăng nhập (user/pass/TOTP) |
| `/` | dashboard: số liệu, trạng thái, nhắc sắp tới |
| `/reminders` | danh sách + tạo/sửa/xoá/done/snooze/gửi thử |
| `/cameras` | bật/tắt camera, live, snapshot |
| `/settings` | đổi mật khẩu, phiên, trạng thái sync |
| `/audit` | 100 hành động gần nhất |

`/robots.txt` trên host admin trả `Disallow: /`.

---

## CLI

```bash
phone-site --hash-password     # đọc mật khẩu từ stdin → in hash argon2id
phone-site --env .env --check  # kiểm tra cấu hình
phone-site --env .env --once   # gửi nhắc 1 lượt
```
