# Security / reliability findings — 2026-12-06

## P0 — Bot token bị ghi nguyên văn vào log

- `service.log` có các dòng lỗi `getWebhookInfo` / `getUpdates` chứa **URL đầy đủ**
  `https://api.telegram.org/bot<TOKEN>/...` → token lộ trong log.
- Hành động ngay:
  1. Vào Telegram → **@BotFather** → `/mybots` → bot → **API Token** → **Revoke** token cũ,
     lấy token mới.
  2. Cập nhật token mới vào:
     - `/var/www/root/.env` → `TELEGRAM_BOT_TOKEN=...`
     - `/var/www/root/phone-site/.env` → `BOT_TOKEN=...`
     (không commit; giữ quyền 600)
  3. Restart phone-site (`sh /data/adb/service.d/phone-site.sh`).
  4. Xoá log cũ chứa token: `su -c ': > /data/cfroot/var/log/phone-site/service.log'`
     (đường dẫn thực tế `/data/local/cfroot/var/log/phone-site/service.log`).
- Sửa code (telegram.go): trước khi trả/log lỗi, thay `bot<token>` bằng `bot<redacted>`;
  không log URL đầy đủ. Thêm test cho việc redaction.

## P1 — service.d khởi động trước khi có mạng, cloudflared không retry

- Sau reboot, service.d chạy khi Wi-Fi chưa lên → `dial tcp: lookup ... network is unreachable`;
  cloudflared thoát và **không được thử lại**; quick tunnel có lúc bị **429 rate limit**.
- Fix đề xuất:
  - Trước khi start Go/cloudflared: chờ mạng (ví dụ `until ping -c1 -W2 1.1.1.1; do sleep 3; done`,
    tối đa 2–3 phút).
  - Chạy cloudflared trong vòng retry có backoff; nếu exit thì log và thử lại.
  - Dùng **named tunnel** (token + hostname) thay quick tunnel để URL cố định và tránh 429.
- Go service tự retry Telegram polling; đã phục hồi khi mạng lên.

## P1 — Điều khiển IP Webcam

- `.Rolling` và `.WebServer` **không export**; helper không thể `am start -n` / start-service.
   Xem `docs/CAMERA-CONTROL-FINDINGS.md` để dùng UI automation hoặc Tasker FIRE_SETTING Bundle.

## P2 — Quyền file

- `/var/www/root/.env`: đã `600` + ACL `www-data:r--` (chỉ Apache đọc).
- `/var/www/root/phone-site/.env`: `600`.
- Không đưa `.env`/log/token vào git; `.gitignore` của phone-site đã chặn.
