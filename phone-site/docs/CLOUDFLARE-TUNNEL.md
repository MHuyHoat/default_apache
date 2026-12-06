# Cloudflare Named Tunnel — URL cố định cho phone-site

Mục tiêu: thay quick tunnel (`https://<random>.trycloudflare.com`, đổi mỗi lần chạy,
có thể bị 429) bằng **named tunnel** có hostname cố định, ví dụ
`https://phone.maihuyhoat.io.vn`.

## Hiện trạng (2026-12-06)

- `maihuyhoat.io.vn` đã dùng nameserver Cloudflare (`amit/dana.ns.cloudflare.com`),
  bản ghi A đang proxy, HTTPS trả 200.
- phone-site (Go) nghe `127.0.0.1:8080` **trong chroot** `/data/local/cfroot`.
- `cloudflared 2026.12.0` nằm tại `/data/local/cfroot/usr/bin/cloudflared`.
- `deploy/phone-site.sh` đã hỗ trợ 3 chế độ, theo thứ tự ưu tiên:
  1. `/etc/cloudflared/token` (named tunnel, khuyến nghị)
  2. `/etc/cloudflared/config.yml` (named tunnel bằng credentials file)
  3. `--url` (quick tunnel, chỉ là fallback)

## Bước 1 — tạo tunnel và lấy token (dashboard)

1. Mở <https://one.dash.cloudflare.com> → chọn tài khoản → **Networks → Tunnels**
   (một số giao diện ghi **Cloudflare One → Networks → Tunnels**).
2. **Create a tunnel** → chọn connector **Cloudflared** → đặt tên, ví dụ
   `phone-lg-g8x` → **Save tunnel**.
3. Ở trang **Install connector**, chọn môi trường bất kỳ (Docker/Debian/Windows).
   Trong lệnh cài sẽ có đoạn:

   ```text
   cloudflared service install eyJhIjoi...<rất dài>...
   ```

   Chuỗi bắt đầu bằng `eyJ` chính là **Tunnel token**. Copy chuỗi đó.
   - Đây **không phải** API Token (loại `cf_...` hoặc tạo ở My Profile → API Tokens).
   - Cũng **không phải** Tunnel ID (UUID dạng `xxxxxxxx-xxxx-...`).
   - Xem lại token sau này: Tunnels → chọn tunnel → **Configure → Installation**.

4. Chuyển sang tab **Public Hostname** → **Add a public hostname**:
   - **Subdomain**: `phone`
   - **Domain**: `maihuyhoat.io.vn`
   - **Path**: để trống
   - **Service**: Type `HTTP`, URL `127.0.0.1:8080`
   - **Save**.

   Cloudflare tự tạo bản ghi CNAME `phone` → `<tunnel-id>.cfargotunnel.com`
   (proxied). Không cần thêm A record thủ công.

> Nếu muốn dùng luôn hostname gốc `maihuyhoat.io.vn` cho điện thoại thì phải bỏ
> bản ghi A hiện tại (đang trỏ site trên PC) — không nên, vì sẽ làm mất site PC.
> Dùng subdomain `phone` là an toàn nhất.

## Bước 2 — cấu hình trên điện thoại

Script đã chuẩn bị sẵn trên máy tính:

```bash
bash /home/maihuyhoat/cf-tunnel-setup.sh --host phone.maihuyhoat.io.vn
```

Script sẽ hỏi token (nhập ẩn, không hiện ra màn hình) rồi:

1. Ghi token vào `/data/local/cfroot/etc/cloudflared/token` (mode `600`).
2. Deploy `phone-site.sh` mới (có nhánh `--token-file`).
3. Kill cloudflared cũ, chạy lại bằng named tunnel.
4. Chờ log có `Registered tunnel connection`.
5. Kiểm tra `https://phone.maihuyhoat.io.vn/healthz` = 200.
6. Cập nhật `PHONE_SYNC_URL` (hub `.env`) và `SITE_URL`/`HEALTH_URL` (phone `.env`).
7. Restart phone-site để nhận cấu hình mới.

Có thể truyền token qua file thay vì gõ:

```bash
bash /home/maihuyhoat/cf-tunnel-setup.sh --host phone.maihuyhoat.io.vn \
     --token-file /duong/dan/token.txt
```

Làm thủ công (nếu cần):

```bash
# 1) ghi token (dán token khi được hỏi; KHÔNG đưa token vào lịch sử shell)
adb shell "su -c 'mkdir -p /data/local/cfroot/etc/cloudflared && cat > /data/local/cfroot/etc/cloudflared/token && chmod 600 /data/local/cfroot/etc/cloudflared/token'"

# 2) restart cloudflared + service
adb shell "su -c 'for p in \$(pidof cloudflared); do kill \$p; done; sh /data/adb/service.d/phone-site.sh'"

# 3) xem log
adb shell "su -c 'tail -f /data/local/cfroot/var/log/phone-site/cloudflared.log'"
```

## Bước 3 — bảo vệ camera (khuyến nghị)

Camera IP Webcam (cổng 8082) được proxy qua phone-site tại `/cam`, nhưng vẫn nên
chặn bằng **Cloudflare Access**:

1. Zero Trust → **Access → Applications → Add an application → Self-hosted**.
2. Application name: `phone-cam`; Domain: `phone.maihuyhoat.io.vn`, path `cam*`.
3. Thêm application thứ hai cho `api/cam/*` (start/stop/keepalive/status/video).
4. Policy: **Allow** → Include → Emails → email của bạn; hoặc One-time PIN.
5. Trang chat công khai (`/`, `/api/chat/*`) để nguyên, không gắn Access.

Nếu chưa dùng Access, ít nhất đặt mật khẩu trong IP Webcam và chỉ proxy qua
phone-site (không mở 8082 ra ngoài).

## Kiểm tra & xử lý lỗi

| Hiện tượng | Nguyên nhân thường gặp |
|---|---|
| `cloudflared` báo `Provided Tunnel token is not valid` | Copy nhầm API token/Tunnel ID, hoặc token đã Revoke |
| Trình duyệt trả **502/1033** | Connector chưa “Healthy”, hoặc Public Hostname trỏ sai cổng (phải `127.0.0.1:8080`) |
| `https://phone...` không phân giải | Chưa thêm Public Hostname (CNAME chưa được tạo) |
| Tunnel “Healthy” nhưng `/healthz` 404 | Origin trỏ nhầm cổng/dịch vụ; kiểm tra `LISTEN_ADDR` trong `.env` |
| MJPEG đứng hình qua Cloudflare | Thử chế độ ảnh `/cam/shot.jpg` (refresh 1s) thay vì stream |

## Bảo mật token

- Token là bí mật: không dán vào chat, không commit, không đặt trong `public/`.
- Lưu file `600`, chỉ root đọc; script chạy cloudflared bằng `--token-file`
  nên token **không xuất hiện trong `ps`**.
- Nếu token lộ: Tunnels → tunnel → **Refresh token** (hoặc xoá tunnel tạo lại),
  cập nhật file trên máy rồi restart.

## Kiến trúc thực tế (2026-12-06)

- **Tunnel PC** (connector chạy trên máy tính):
  - `maihuyhoat.io.vn → localhost:81`
  - `code.maihuyhoat.io.vn → localhost:8081`
- **Tunnel Phone** (ID `42f4ded0-b657-4d96-9e09-3a648534bbe5`, connector chạy
  trong chroot trên điện thoại):
  - `baotri.maihuyhoat.io.vn → http://localhost:8080`
- **Không cài cùng một token trên cả hai máy.** Một tunnel có nhiều connector sẽ
  load-balance mọi route sang cả hai; route 81/8081 rơi vào điện thoại (không có
  dịch vụ) sẽ 502 ngẫu nhiên.
- `localhost` trong ingress được hiểu theo **máy đang chạy connector**. Vì vậy
  `baotri → localhost:8080` chỉ đúng khi connector chạy trên điện thoại.
- Sau khi đổi tunnel, kiểm tra:
  `curl -sS -o /dev/null -w '%{http_code}\n' https://baotri.maihuyhoat.io.vn/healthz`
- Trong lúc restart, phone-site có thể mất ~18 giây (script dừng cổng cũ rồi mới
  start lại); request vào đúng lúc đó sẽ 502 tạm thời.
