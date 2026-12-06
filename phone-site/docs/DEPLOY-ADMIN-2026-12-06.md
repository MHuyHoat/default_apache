# Deploy admin console — 2026-12-06 19:32

## Đã deploy lên điện thoại

- Binary arm64: `/data/local/cfroot/opt/phone-site/phone-site`
  - MD5 `3d5fdac5bfa0670c52a9bb2b0e729dfd`
  - size ~11.6 MB
- Static admin: `/data/local/cfroot/opt/phone-site/public/admin/`
- Service script: `/data/adb/service.d/phone-site.sh`
  (MD5 `7aad660723fcbdc2d3c0e9228a264c6a`)
- Backup trước deploy:
  `/data/local/backup-admin-20261206-193049/`
  gồm binary cũ, `.env`, DB + WAL/SHM, `service.sh`, `public/`.

## Trạng thái sau deploy

- `phone-site` PID 6097, `cloudflared` PID 28013 (PPID 1).
- `127.0.0.1:8080/healthz` → 200.
- `127.0.0.1:8090/robots.txt` → 200; `/login` → 200.
- Đăng nhập admin trên máy thật: `ok:true`, user `admin`, có CSRF.
- `https://baotri.maihuyhoat.io.vn/healthz` → 200.
- `https://baotri.maihuyhoat.io.vn/admin` → **404** (đúng thiết kế).
- Log không chứa mật khẩu/hash/token.
- `CAM_ENABLED=0` (chưa cấu hình camera vì app đang là bản mod).
- `SYNC_ENABLED=0` (hub PHP chưa có `/api/phone/sync`).
- Watchdog cloudflared chạy nền; service script đã detached khỏi adb.

## Mật khẩu admin tạm

- File trên PC: `/tmp/phone-db-test/admin-password.txt` (mode 600).
- Đọc bằng terminal: `cat /tmp/phone-db-test/admin-password.txt`
- **Đổi ngay** trong admin → Settings sau lần đăng nhập đầu.
- Không dùng lại `admin/1223` của app PC.

## Cập nhật 19:36 — route admin đã thêm

- `admin-phone.maihuyhoat.io.vn` → Phone tunnel → `http://localhost:8090`; DNS OK.
- `/login` 200 (title “Đăng nhập — Quản trị”), `/api/admin/me` 401 khi chưa auth.
- Assets `/assets/app.js`, `/assets/admin.css` 200; `/reminders`, `/cameras`,
  `/settings` redirect 303 → `/login` khi chưa đăng nhập (đúng).
- `https://baotri.../admin` vẫn 404.
- E2E qua Cloudflare: login → me → tạo nhắc → xoá mềm → logout đều 200;
  task test đã xoá.

## Camera — đã bật 21:00

- Cài **IP Webcam free chính thức** `com.pas.webcam` 1.19.0.913 từ Play Store
  (installer `com.android.vending`), không dùng bản mod.
- Cổng HTTP/RTSP = **8082**; `/shot.jpg` 1920×1080, `/video` MJPEG 200.
- `CAM_ENABLED=1`, `CAM_APP_PKG=com.pas.webcam`, `CAM_SKIP_AD=auto`,
  `CAM_READY_TIMEOUT_SECONDS=30`.
- `cam-control.sh` + `cam-firewall.sh` đã cài vào `/data/adb/service.d/`.
- Firewall chặn `8082` ngoài loopback (LAN timeout).
- Test qua admin: stop → off; start → on; snapshot 200 JPEG; idle 60s tự stop.
- Helper xử lý menu tiếng Việt, khoá portrait, bấm Close overlay “Get Pro”.
- Pro (không ad): đặt `CAM_SKIP_AD=0`; helper không gửi BACK/tap Close.

## Mật khẩu admin

- Theo yêu cầu: **1223** (4 số). Đây là mật khẩu rất yếu cho admin public;
  đã cảnh báo. Nên bật TOTP/Cloudflare Access hoặc đổi mật khẩu mạnh.

## Việc còn lại (người dùng)

1. Cloudflare → Phone tunnel (`42f4ded0-...`) → Published application:
   - Subdomain `admin`, Domain `maihuyhoat.io.vn`, Path trống
   - Service `http://localhost:8090`
   - Save; sau đó mở `https://admin-phone.maihuyhoat.io.vn/login`.
2. Camera: chỉ bật khi dùng **IP Webcam chính thức** (free/Pro). Bản mod
   không được cấu hình/hỗ trợ:
   - Gỡ bản mod, cài bản Play Store.
   - Đặt `CAM_ENABLED=1`, `CAM_APP_PKG=com.pas.webcam.pro` (Pro) hoặc
     `com.pas.webcam` (free), `CAM_SKIP_AD=0` (Pro) / `auto` (free).
   - Cài `cam-control.sh` vào `/data/adb/service.d/`, restart.
3. Sync PC ↔ phone: cần endpoint `/api/phone/sync` + heartbeat bên PHP;
   sau đó đặt `SYNC_ENABLED=1`.
4. Remote control: cài Tailscale trên điện thoại + PC theo
   `docs/REMOTE-CONTROL-TAILSCALE-SCRCPY.md`.

## Rollback

```bash
adb shell 'su -c "
  pid=\$(pidof phone-site); [ -n \"\$pid\" ] && kill \$pid
  B=/data/local/backup-admin-20261206-193049
  cp -a \$B/phone-site /data/local/cfroot/opt/phone-site/phone-site
  cp -a \$B/env /data/local/cfroot/opt/phone-site/.env
  cp -a \$B/phone-site.db* /data/local/cfroot/var/lib/phone-site/
  cp -a \$B/service.sh /data/adb/service.d/phone-site.sh
  sh /data/adb/service.d/phone-site.sh
"'
```

- DB backup là bản **trước migration** (user_version=0), an toàn với binary cũ.
- Nếu chỉ muốn tắt admin: đặt `ADMIN_ENABLED=0` trong `.env` rồi restart;
  cổng 8090 không mở, UI admin 404.
