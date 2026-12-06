# Camera control — kết quả kiểm tra thực tế (2026-12-06)

Thiết bị: LG G8X, Android 10, root + Magisk. App: **IP Webcam** (`com.pas.webcam`)
đã cài từ Play Store, quyền CAMERA/RECORD_AUDIO/READ/WRITE_EXTERNAL_STORAGE đã cấp.

## Đã cấu hình

- **HTTP/RTSP port = 8082** (8081 là DMOJ trên PC; 8080 là phone-site).
- Server IP Webcam chạy `127.0.0.1:8082` (bind 0.0.0.0).
- Kiểm chứng:
  - `GET /` → 200
  - `GET /shot.jpg` → 200, JPEG **1920×1080**
  - `GET /video` → `Content-Type: multipart/x-mixed-replace; boundary=...`

## Thành phần export / điều khiển (quan trọng cho helper)

| Thành phần | Kết quả |
|---|---|
| Launcher activity `com.pas.webcam/.Configuration` | **exported** — mở được bằng `monkey`/launcher intent |
| `com.pas.webcam/.Rolling` (camera preview/server) | **KHÔNG export** — `am start -n` báo SecurityException |
| `com.pas.webcam/.WebServer` (service, action `android.intent.webcam.MAIN`) | **KHÔNG export** — `am start-service` báo lỗi/không chạy |
| `com.pas.webcam.IPWebcamControl` (BroadcastReceiver) | đọc string extra `action=start|stop`; `start` mở Rolling từ bên trong app. Broadcast từ ngoài **không kích hoạt** trong test (receiver không active khi chỉ ở Configuration) |
| `com.pas.webcam.TaskerServiceControlReceiver` | nghe `com.twofortyfouram.locale.intent.action.FIRE_SETTING`; đọc Bundle extra `com.twofortyfouram.locale.intent.extra.BUNDLE`, key `tasker_event_mode=start_server|stop_server`; sau đó gửi nội bộ broadcast tới `IPWebcamControl` |
| `com.pas.webcam/.BootUpReceiver` | nghe BOOT_COMPLETED (app có thể tự chạy nếu bật setting) |

Kết luận:
- Helper **không thể** điều khiển bằng `am start -n .Rolling` hay start-service.
- Cách chạy được (đã thử thủ công): mở app bằng launcher → overflow menu →
  **Start server**; server lên 8082. Dừng bằng `am force-stop`.
- Cách “không UI” cần gửi **Bundle** tới `TaskerServiceControlReceiver` (FIRE_SETTING);
  `am broadcast` CLI không tạo được Bundle → cần helper nhỏ (dex) hoặc Tasker.

## Gợi ý helper (shell, root)

1. Wake + dismiss keyguard:
   `input keyevent KEYCODE_WAKEUP; wm dismiss-keyguard`
2. Mở app:
   `monkey -p com.pas.webcam -c android.intent.category.LAUNCHER 1`
3. Đợi 2–3 s; nếu quảng cáo: `input keyevent 4` (back) hoặc tap nút skip.
4. Tìm và bấm “Start server”:
   - `uiautomator dump /sdcard/ui.xml` → parse XML tìm node text `Start server`
     (menu overflow đã mở; có thể phải tap menu trước).
   - Hoặc toạ độ cố định trên 1080×2340: menu ~ (1020,132), item ~ (714,277).
5. Chờ `curl -fsS http://127.0.0.1:8082/shot.jpg >/dev/null`.
6. Stop: `am force-stop com.pas.webcam`.

Lưu ý:
- `force-stop` đưa app vào trạng thái stopped; lần start sau phải qua launcher/monkey
  (broadcast không “unstop” app).
- App free hiện quảng cáo khi mở UI; helper phải chịu được/skip. **Không crack**;
  mua **IP Webcam Pro** để bỏ quảng cáo (khuyến nghị, một lần).
- Cổng 8082 đang không có auth; chỉ dùng qua proxy nội bộ. Có thể thêm iptables
  `-p tcp --dport 8082 ! -i lo -j DROP` để chặn LAN, hoặc đặt login/password trong app
  (khi đó proxy cần Basic Auth).
- Nhiệt/pin: battery-guard đang giữ 50–75%, cắt sạc khi pin ≥42°C / sạc ≥45°C.
  Camera + sạc 24/7 sẽ nóng; on-demand giúp giảm tải.
