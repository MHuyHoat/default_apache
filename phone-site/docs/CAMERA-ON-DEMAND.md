# Camera on-demand (chỉ bật khi có người xem)

Mục tiêu: người dùng mở web → bấm “Bật camera” → xem live; đóng tab/không heartbeat
60 s → camera tự tắt (force-stop app). Không quay 24/7.

## Kiến trúc

```
Browser  ⇄  Go phone-site (/cam, /api/cam/*)  ⇄  app camera 127.0.0.1:8082
                    │
                    ├─ ghi lệnh start/stop vào /data/local/cfroot/cam-cmd
                    └─ helper Android (root) đọc file → am start / am force-stop
```

- App camera đề xuất: **IP Webcam** (`com.pas.webcam`), MJPEG tại `http://127.0.0.1:8082/video`,
  ảnh `…/shot.jpg`.
- Go proxy MJPEG (`FlushInterval = -1`), không mở cổng camera ra ngoài.
- Helper chạy ngoài chroot (Magisk service.d) vì `am` không có trong chroot.

## API / env đề xuất

| Biến | Ý nghĩa |
|---|---|
| `CAM_ENABLED` | 1 để bật tính năng |
| `CAM_APP_PKG` | `com.pas.webcam` |
| `CAM_PORT` | `8082` |
| `CAM_CMD_FILE` | `/data/local/cfroot/cam-cmd` (đường dẫn trong/ngoài chroot) |
| `CAM_IDLE_SECONDS` | 60 |
| `CAM_START_CMD` | `am start -n com.pas.webcam/.Rolling` (hoặc broadcast intent của app) |
| `CAM_STOP_CMD` | `am force-stop com.pas.webcam` |

Endpoint:
- `GET /cam` — trang xem (bảo vệ bằng Cloudflare Access hoặc login).
- `POST /api/cam/start` — ghi `start` vào cmd file; chờ `/shot.jpg` sẵn sàng (timeout 10 s).
- `POST /api/cam/stop` — ghi `stop`.
- `POST /api/cam/keepalive` — cập nhật last_seen (mỗi 10 s khi đang xem).
- `GET /api/cam/status` — `{state: off|starting|on|error, viewers, last_seen}`.
- `GET /cam/video` — proxy MJPEG.
- `GET /cam/shot.jpg` — proxy ảnh.

Tự tắt: không có keepalive trong `CAM_IDLE_SECONDS` → ghi `stop`.

## Helper (Android, root)

`/data/adb/service.d/cam-control.sh`:

```sh
#!/system/bin/sh
F=/data/local/cfroot/cam-cmd
while true; do
  if [ -f "$F" ]; then
    cmd=$(cat "$F" 2>/dev/null); rm -f "$F"
    case "$cmd" in
      start) am start -n com.pas.webcam/.Rolling >> /data/local/cam.log 2>&1 ;;
      stop)  am force-stop com.pas.webcam >> /data/local/cam.log 2>&1 ;;
    esac
  fi
  sleep 1
done
```

- Có thể thay `am start` bằng broadcast/intent chính thức của app nếu app hỗ trợ.
- Giới hạn truy cập cổng camera (tuỳ chọn): `iptables -I INPUT -p tcp --dport 8082 ! -s 127.0.0.1 -j DROP`.

## Bảo mật

- `/cam` **không** link từ trang công khai; bảo vệ bằng Cloudflare Access hoặc login riêng.
- Không nhúng token/secret vào `public/`.
- Stream chỉ qua proxy, camera app nghe loopback.

## Test

1. Cài IP Webcam, bật server tại 8082, đặt mật khẩu, start-on-boot, tắt tối ưu pin.
2. Bấm “Bật camera” → ảnh/video xuất hiện; `ps` thấy app chạy.
3. Đóng tab, chờ 60 s → app bị force-stop; `ps` không còn.
4. Nhiệt độ pin/sạc được battery-guard theo dõi (ngưỡng 42/45 °C).
