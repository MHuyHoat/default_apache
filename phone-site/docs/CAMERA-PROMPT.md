# Prompt cho AI triển khai camera on-demand (cổng 8082)

Copy khối dưới đây cho AI đang làm phone-site. **Cổng camera = 8082** (8081 là DMOJ).

```text
Bạn đang làm việc trong repo default_apache, thư mục phone-site (Go). Hãy triển khai
tính năng "camera on-demand" theo đúng kiến trúc hiện có, KHÔNG phá vỡ chat/nhắc việc.

ĐỌC TRƯỚC:
- docs/CAMERA-ON-DEMAND.md (spec chi tiết)
- docs/TEST-REPORT-2026-12-06.md (các fix service phải giữ)
- server/main.go, config.go, chat.go, bot.go, store.go, ratelimit.go
- deploy/phone-site.sh (giữ nguyên các fix: setsid chroot, stop httpd quét /proc, ENV_IN)

MỤC TIÊU
- Người dùng mở /cam, bấm "Bật camera" → xem live MJPEG; đóng tab/không heartbeat 60s
  → camera tự tắt (force-stop app). KHÔNG quay 24/7.
- App camera: IP Webcam (com.pas.webcam) chạy 127.0.0.1:8082 (KHÔNG dùng 8081 — DMOJ).
- Go proxy, không mở cổng camera ra ngoài; helper Android (root) start/stop app.
- Bảo vệ /cam bằng Cloudflare Access hoặc login riêng; không link từ trang công khai.

YÊU CẦU CỤ THỂ
1. server/camera.go
   - Env: CAM_ENABLED, CAM_APP_PKG, CAM_PORT (mặc định 8082), CAM_CMD_FILE,
     CAM_IDLE_SECONDS=60, CAM_READY_TIMEOUT_SECONDS=10, CAM_START_CMD, CAM_STOP_CMD.
   - Route: GET /cam, POST /api/cam/start, /api/cam/stop, /api/cam/keepalive,
     GET /api/cam/status, GET /cam/video (proxy MJPEG), GET /cam/shot.jpg.
   - start: ghi "start" vào CAM_CMD_FILE; poll /shot.jpg tới khi sẵn sàng (timeout);
     stop: ghi "stop".
   - Idle: không keepalive trong CAM_IDLE_SECONDS → ghi "stop" (một lần).
   - Proxy MJPEG dùng FlushInterval=-1/http.Flusher, forward content-type, không buffer,
     đóng khi client rời; mọi lỗi trả JSON {ok:false,error}; CAM_ENABLED=0 → 404/503.
   - Rate limit start/keepalive; không lộ đường dẫn nội bộ; escape input.
2. public/cam.html + public/assets/cam.js + cam.css
   - Bật/Tắt, vùng live, chụp ảnh, fullscreen, trạng thái off|starting|on|error,
     banner "Camera đang tắt để tiết kiệm pin/nhiệt".
   - Heartbeat 10s khi xem; đóng tab gửi stop (sendBeacon).
   - Mobile-first, dark/light, WCAG AA, không CDN/font ngoài, không token trong public.
   - Không inline script/style (CSP hiện tại); dùng textContent chống XSS.
3. deploy/cam-control.sh (Magisk service.d)
   - KHÔNG dùng `am start -n com.pas.webcam/.Rolling` hoặc
     `am start-service -n com.pas.webcam/.WebServer`: cả hai KHÔNG export
     (đã test: SecurityException / "app is in background uid null").
   - start (ưu tiên UI automation cho app free):
       input keyevent KEYCODE_WAKEUP
       wm dismiss-keyguard   (hoặc input swipe nếu không có PIN)
       monkey -p com.pas.webcam -c android.intent.category.LAUNCHER 1
       đợi 2–3 s; nếu có quảng cáo: input keyevent 4 hoặc tap nút skip
       dùng `uiautomator dump /sdcard/ui.xml` + parse XML tìm text "Start server"
       trong overflow menu (hoặc tap menu ~1020,132 rồi item ~714,277 trên 1080x2340),
       tap; đợi tới khi curl 127.0.0.1:8082/shot.jpg = 200.
   - stop: `am force-stop com.pas.webcam` (chắc chắn tắt camera), hoặc broadcast
       `am broadcast -n com.pas.webcam/.IPWebcamControl --es action stop`
       (chỉ hiệu lực nếu Rolling đang chạy).
   - Nâng cao (không cần UI, nếu app đang chạy): gửi FIRE_SETTING tới
       com.pas.webcam/.TaskerServiceControlReceiver với Bundle extra
       com.twofortyfouram.locale.intent.extra.BUNDLE chứa string
       tasker_event_mode=start_server|stop_server. `am broadcast` CLI không tạo được
       Bundle — cần helper nhỏ hoặc Tasker. Xem docs/CAMERA-CONTROL-FINDINGS.md.
   - App free có quảng cáo khi mở UI; helper phải bỏ qua quảng cáo.
     Mua IP Webcam Pro sẽ bỏ quảng cáo và làm helper ổn định hơn (không crack).
   - Hướng dẫn cp vào /data/adb/service.d/, chmod 755.
4. config.go/main.go
   - Thêm env + đăng ký route; giữ middleware bảo mật hiện có; không sửa fix deploy.
5. Test
   - Unit/e2e với mock MJPEG (httptest) + fake cmd file: start/stop/idle/status/proxy/disabled.
   - go vet ./..., go test ./..., go test -race ./... phải pass.
6. Docs
   - Cập nhật .env.example, README (Camera), docs/CAMERA-ON-DEMAND.md.

TIÊU CHÍ NGHIỆM THU
- Bật từ web → thấy stream; đóng tab 60s → app bị force-stop (ps không còn).
- CAM_ENABLED=0 → không lộ endpoint; không ảnh hưởng chat/nhắc việc.
- /cam không truy cập được nếu chưa auth; không có secret trong public/.
- go vet/test/race pass; service.d vẫn khởi động phone-site + cloudflared.
```
