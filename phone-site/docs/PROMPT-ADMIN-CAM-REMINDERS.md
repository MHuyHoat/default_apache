# Prompt giao cho AI — Admin console + camera + nhắc việc

Copy toàn bộ khối dưới đây cho AI đang code trong repo `default_apache`.

```text
Bạn đang làm việc trong repo default_apache, thư mục phone-site (Go + SQLite,
chạy trên LG G8X Android root trong chroot /data/local/cfroot). Hãy triển khai
"Admin console + camera + nhắc việc" theo đúng kiến trúc hiện có.

ĐỌC TRƯỚC KHI CODE (bắt buộc):
- docs/PLAN-ADMIN-CAM-REMINDERS.md   ← plan chi tiết, làm theo đúng
- docs/CAMERA-CONTROL-FINDINGS.md    ← IP Webcam không export activity
- docs/CAMERA-ON-DEMAND.md
- docs/CLOUDFLARE-TUNNEL.md          ← kiến trúc 2 tunnel PC/phone
- docs/SECURITY.md, docs/API.md, docs/DEPLOY.md
- server/main.go, config.go, store.go, sync.go, reminders.go, bot.go, telegram.go
- deploy/phone-site.sh               ← giữ các fix: setsid chroot, stop httpd,
                                        ENV_IN, nhánh token cloudflared

MỤC TIÊU
1. Trang admin riêng trên điện thoại, host riêng, auth riêng (khác trang bảo
   trì công khai):
   - Public:  baotri.maihuyhoat.io.vn  → 127.0.0.1:8080 (giữ nguyên)
   - Admin:   admin-phone.maihuyhoat.io.vn   → 127.0.0.1:8090 (mới)
   - Một binary, hai http.Server; admin bind loopback; /admin trên 8080 = 404.
2. Quản lý thiết bị camera + live view:
   - Bảng cameras (CRUD), seed "phone-cam" base_url http://127.0.0.1:8082.
   - Start/stop qua helper deploy/cam-control.sh (UI automation, KHÔNG dùng
     am start -n .Rolling / start-service .WebServer vì không export).
   - Proxy MJPEG + snapshot qua Go; idle 60s → stop; tối đa 2 viewer; không mở
     8082 ra ngoài; chỉ admin đã đăng nhập xem được.
3. Nhắc việc tạo/sửa/xoá ngay trên điện thoại:
   - Local SQLite; scheduler 30s; gửi Telegram (và email nếu cấu hình).
   - PC tắt vẫn tạo và nhận nhắc bình thường; dùng từ điện thoại khác vẫn được.
   - Telegram inline: ✅ Xong / ⏰ 10 phút / ⏰ 1 giờ.
4. Đồng bộ hai chiều PC ↔ phone:
   - Định danh xuyên hệ thống: uid (UUID); hub_id là id PostgreSQL; id nội bộ
     SQLite không gửi ra ngoài.
   - LWW theo updated_at (ms UTC) + rev; tombstone deleted_at; outbox + cursor.
   - Hop đồng POST {HUB}/api/phone/sync (xem plan mục 9.2). Phối hợp AI làm hub
     PHP để thêm sync_uid, endpoint, heartbeat.
   - Chống trùng thông báo theo (task_uid, occurrence_at, kind, channel).
   - Phone là nơi gửi chính; PC timer chỉ fallback nếu heartbeat phone cũ > 5m
     (hoặc tắt hẳn — chốt với người dùng).

AUTH ADMIN (bắt buộc)
- Argon2id (hoặc bcrypt cost 12), hash trong env ADMIN_PASSWORD_HASH; CLI
  --hash-password đọc stdin. KHÔNG dùng admin/1223, không plaintext.
- Session cookie ps_admin: HttpOnly, Secure, SameSite=Strict, host-only; lưu
  sha256(token) trong admin_sessions; rotate khi login; TTL 7 ngày.
- CSRF header X-CSRF-Token cho mọi POST/PATCH/DELETE.
- Rate limit login 5 lần/15 phút theo IP+user; audit login/CRUD/camera.
- Optional TOTP nếu ADMIN_TOTP_SECRET; CSP hiện có; noindex; không log secret.
- Cloudflare Access (nếu bật) chỉ là lớp thêm, không thay auth Go.

DATA / MIGRATION
- Theo plan mục 3: tasks thêm uid, hub_id, origin, deleted_at, rev, rrule,
  snoozed_until; notifications thêm task_uid, occurrence_at, kind + unique
  partial index cho claim; bảng admin_users/sessions/audit, cameras,
  sync_outbox, sync_state.
- Migration idempotent bằng PRAGMA user_version; backup DB trước; backfill
  uid='hub:'||id, hub_id=id cho task cũ.
- Task tạo trên phone: id tự tăng, uid=UUID, hub_id=NULL, origin='phone'.
- Xoá mềm (deleted_at), không hard-delete.

API / UI
- Làm đủ API trong plan mục 5 và UI mục 6: login, dashboard, reminders
  (list/create/edit/delete/done/snooze/test), cameras (CRUD/start/stop/status),
  live /cam/{uid}/video + /cam/{uid}/shot.jpg, settings, audit.
- Mobile-first, tiếng Việt, không CDN/font ngoài, không inline script/style,
  dùng textContent (chống XSS), datetime-local + offset +07:00.
- Dashboard hiển thị pin/nhiệt (sysfs), cloudflared, sync, camera state.

CAMERA
- deploy/cam-control.sh chạy root ngoài chroot, đọc /data/local/cfroot/tmp/cam.cmd
  (Go ghi /tmp/cam.cmd trong chroot), ghi /tmp/cam.status; start bằng
  wake + dismiss-keyguard + monkey + bỏ quảng cáo + uiautomator "Start server"
  (toạ độ dự phòng 1080x2340: menu 1020,132; item 714,277); stop bằng
  am force-stop com.pas.webcam; ack ready/error; log xoay vòng.
- Go: start idempotent, chờ ready 15s, idle 60s stop, proxy MJPEG flush,
  snapshot, giới hạn viewer, SSRF allowlist (chỉ loopback/allowlist).
- CAM_ENABLED=0 → 404/503; không ảnh hưởng chat/nhắc.

SYNC
- Phone loop 60s: flush outbox → pull since cursor → LWW → lưu cursor.
- Hub offline: backoff 60s→15m, không ảnh hưởng scheduler; dashboard báo trạng
  thái; "Sync now" trong UI.
- Gửi kèm notification marks để PC không gửi lại; PC kiểm tra heartbeat phone.
- Giữ /api/tasks/sync cũ trong giai đoạn chuyển tiếp.

DEPLOY
- Env mới: ADMIN_*, CAM_*, SYNC_HUB_URL, SYNC_DEVICE_ID, SYNC_INTERVAL_SECONDS.
- Cloudflare Phone tunnel thêm admin-phone.maihuyhoat.io.vn → http://localhost:8090.
- service.d: chờ mạng trước cloudflared + retry; start cam-control.sh; giảm
  thời gian chết khi restart.
- Cập nhật .env.example, README, docs/API.md, docs/DEPLOY.md,
  docs/SECURITY.md; ghi test report.

TEST BẮT BUỘC
- go vet ./..., go test ./..., go test -race ./... pass.
- Auth (login/lockout/session/CSRF/TOTP), reminders (due 1 lần, 2 tick không
  trùng, snooze, offline queue, timezone), sync (2 chiều, LWW, tombstone,
  id_map, outbox, hub 500), camera (start/stop/idle/proxy/disconnect/SSRF),
  security (admin 404 trên 8080, không lộ secret).
- E2E: PC tắt → tạo nhắc trên admin từ điện thoại khác → Telegram đúng giờ;
  bật PC → sync 2 chiều ≤60s; camera start → live → đóng tab 60s → force-stop;
  reboot điện thoại → mọi thứ tự lên.

KHÔNG LÀM
- Không mở 8082 ra Internet/LAN; không stream 24/7; không ghi hình dài hạn.
- Không crack quảng cáo IP Webcam; không multi-tenant/đăng ký công khai.
- Không phá chat/nhắc việc/Cloudflare hiện có; không sửa fix deploy.

QUYẾT ĐỊNH MẶC ĐỊNH (có thể đổi nếu người dùng yêu cầu)
- Admin host: admin-phone.maihuyhoat.io.vn
- TOTP: tuỳ chọn (không bắt buộc)
- PC timer: tắt hẳn sau khi phone ổn định; có thể bật fallback theo heartbeat
- Recurrence: giai đoạn 2
- Kênh: Telegram chính, email tuỳ chọn

Hãy code theo thứ tự: schema/migration → auth/admin listener → reminder CRUD/UI
→ camera/helper/live → sync phone → dashboard/settings → tests/docs/deploy.
Sau mỗi bước chạy go vet/test; báo lại file đã sửa và kết quả test.
```
