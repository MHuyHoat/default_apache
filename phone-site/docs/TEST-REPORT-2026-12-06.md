# Test report — phone-site trên LG G8X (2026-12-06)

## Môi trường test

- Android 10, LG G8X ThinQ (LM-G850), arm64, root + Magisk.
- `/data/local/cfroot`: chroot tối giản (cloudflared + CA + resolv.conf).
- phone-site: binary `dev+2cfbc70` (build 17:54) — process đang chạy.
- Cloudflare **quick tunnel** (tạm): `https://thing-kingston-tsunami-alabama.trycloudflare.com`
- Bot: **@HoatMayaBot** — `getWebhookInfo` trống, polling OK.
- `.env`: `DRY_RUN=0`, `TELEGRAM_MODE=polling`, `STATIC_DIR=/opt/phone-site/public`.

## Kết quả

| # | Test | Kết quả |
|---|---|---|
| 1 | `GET /healthz` | **200**, `telegram: polling`, `dry_run: false` |
| 2 | `GET /` | **200**, title “Đang bảo trì — Mai Huy Hoạt” |
| 3 | `POST /api/chat/session` | 200, trả `session_id` |
| 4 | `POST /api/chat/messages` | 200, `status: waiting`; bot gửi Telegram thành công (713 ms) |
| 5 | Admin reply trên Telegram | web nhận đúng phiên: `role: admin`, `status: answered` (round-trip OK) |
| 6 | `POST /api/tasks/sync` | 200, `upserted: 1`, `total_tasks: 1` |
| 7 | Scheduler nhắc việc | `scheduler: sent=1 failed=0`; `notifications` ghi `telegram: sent` |
| 8 | Snapshot rỗng (cleanup) | 200, `total_tasks: 0` |

→ **Chat web ↔ Telegram và cronjob nhắc việc trên điện thoại đều khả thi và đã chạy thật.**

## Lỗi trong `deploy/phone-site.sh` đã sửa

1. `setsid in_chroot …` → `setsid chroot "$CFROOT" …`
   - `setsid` không thực thi được shell function `in_chroot`.
2. `stop_busybox_httpd` dùng `pidof httpd` — process thật tên `busybox` nên không khớp,
   cổng 8080 bị giữ. Đã đổi sang quét `/proc/*/cmdline` tìm `httpd -p`.
3. `ENV_IN` cho phép override: `ENV_IN="${ENV_IN:-$APP_DIR_IN/.env}"`.

Các fix này đã có trong `deploy/phone-site.sh` trên repo và trên điện thoại.

## Ghi chú / việc tiếp theo

- Process đang chạy là binary **17:54**; code + binary đã được AI cập nhật sau đó
  (main.go 18:02, binary 18:02). Cần **rebuild + restart** khi AI hoàn tất để lấy bản mới.
- Cảnh báo trong log (không ảnh hưởng chat/nhắc Telegram):
  - chroot thiếu tzdata → dùng UTC+7 cố định;
  - SMTP chưa cấu hình → chỉ gửi Telegram.
- **Camera on-demand chưa có trong code** — xem `docs/CAMERA-ON-DEMAND.md`.
- Quick tunnel URL sẽ đổi sau reboot; cần **named tunnel + domain** cho URL cố định.
- Khi phone-site gửi nhắc thay PC: **tắt `hub-reminder.timer`** trên PC để tránh gửi 2 lần.
