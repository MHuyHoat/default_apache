# Điều khiển LG G8X từ xa — Tailscale + scrcpy + ws-scrcpy

Mục tiêu: từ máy tính (hoặc browser) điều khiển màn hình điện thoại LG G8X
(Android 10, root) khi không cùng Wi-Fi, **không mở ADB ra Internet**.

## Kiến trúc

```
Laptop/PC (Tailscale 100.x) ──tailnet──▶ Phone (Tailscale 100.y)
   scrcpy ──ADB 5555 qua tailnet──▶ adbd trên phone
   browser ──HTTPS (Tailscale Serve)──▶ ws-scrcpy trên PC ──ADB──▶ phone
```

- Tailscale tạo mạng riêng WireGuard; chỉ thiết bị trong tailnet thấy nhau.
- ADB **không có mật khẩu**, chỉ dựa vào khoá RSA → phải chặn ngoài tailnet.
- ws-scrcpy **không có auth** → chỉ nghe trong tailnet hoặc sau Cloudflare
  Access; tuyệt đối không public trực tiếp.

## 0. Chuẩn bị

- Điện thoại: Android 10, đã root/Magisk, đang bật ADB (USB hiện có).
- PC: Linux, có `adb`; cần cài `tailscale`, `scrcpy`; Node 20 nếu dùng ws-scrcpy.
- Cùng một tài khoản Tailscale cho PC và điện thoại.

## 1. Cài Tailscale

### Điện thoại
1. Cài **Tailscale** từ Play Store (bản chính thức).
2. Đăng nhập cùng tài khoản; bật VPN.
3. Bật **Always-on VPN** cho Tailscale; tắt tối ưu pin cho Tailscale
   (Settings → Apps → Tailscale → Battery → Unrestricted).
4. Kiểm tra trên PC: `tailscale status` phải thấy điện thoại.

> Nếu máy không có Play Store, tải APK chính thức từ GitHub
> `tailscale/tailscale-android` releases; không dùng APK mod.

### PC
```bash
curl -fsSL https://tailscale.com/install.sh | sh
sudo tailscale up
tailscale status
```
Ghi lại IP Tailscale của điện thoại (dạng `100.x.y.z`) và của PC.

### ACL (khuyến nghị)
Trong Tailscale admin → Access Controls, gắn tag cho điện thoại (`tag:phone`)
và chỉ cho thiết bị của bạn vào cổng 5555:

```json
{
  "tagOwners": { "tag:phone": ["autogroup:owner"] },
  "acls": [
    { "action": "accept", "src": ["autogroup:owner"], "dst": ["tag:phone:5555"] }
  ]
}
```

## 2. Bật ADB qua TCP (chỉ trong tailnet)

Trên PC (đang nối USB):
```bash
adb tcpip 5555
adb connect <IP-Tailscale-của-điện-thoại>:5555
adb devices
```

Kiểm tra interface Tailscale trên điện thoại:
```bash
adb shell 'ip -o link show | grep -E "tun|tailscale"'
```
Thường là `tun0` (VpnService) hoặc `tailscale0`.

### Chặn 5555 ngoài tailnet
Chỉ mở ADB TCP sau khi đã có interface Tailscale. Tạo
`/data/adb/service.d/adb-tcp.sh` (root):

```sh
#!/system/bin/sh
LOG=/data/local/adb-tcp.log
log() { echo "[$(date '+%F %T')] $*" >> "$LOG"; }

# Chờ Tailscale lên (tối đa 3 phút)
IFACE=""
i=0
while [ $i -lt 90 ]; do
    for x in tun0 tailscale0; do
        if ip link show "$x" >/dev/null 2>&1; then IFACE="$x"; break; fi
    done
    [ -n "$IFACE" ] && break
    sleep 2; i=$((i+1))
done

if [ -z "$IFACE" ]; then
    log "không thấy interface Tailscale — KHÔNG bật ADB TCP"
    exit 0
fi

setprop service.adb.tcp.port 5555
stop adbd
start adbd
log "adbd TCP 5555, chỉ cho $IFACE"

# Chặn mọi interface khác (Wi-Fi/mobile) tới 5555.
iptables -C INPUT -p tcp --dport 5555 ! -i "$IFACE" -j DROP 2>/dev/null || \
iptables -I INPUT -p tcp --dport 5555 ! -i "$IFACE" -j DROP
```

Cài:
```bash
adb push adb-tcp.sh /data/local/tmp/
adb shell 'su -c "cp /data/local/tmp/adb-tcp.sh /data/adb/service.d/adb-tcp.sh && chmod 755 /data/adb/service.d/adb-tcp.sh"'
adb shell 'su -c "sh /data/adb/service.d/adb-tcp.sh"'
```

Kiểm tra:
```bash
# Từ PC trong tailnet: phải kết nối được
adb connect <IP-Tailscale>:5555

# Từ máy khác trong LAN (không tailnet): phải bị từ chối
nc -vz <IP-LAN-của-điện-thoại> 5555   # timeout/refused
```

> Lưu ý: `adb tcpip` làm rớt kết nối ADB USB hiện tại; chạy khi bạn sẵn sàng.
> Nếu `iptables` không có, kiểm tra `su -c iptables -L`; Android 10 thường có.

## 3. scrcpy trên PC

```bash
sudo apt install scrcpy
adb connect <IP-Tailscale>:5555
scrcpy --no-audio --max-size=1280 --max-fps=30 --video-bit-rate=4M --stay-awake
```

- Android 10 không hỗ trợ audio forwarding → dùng `--no-audio`.
- Có thể tạo alias:
  ```bash
  alias phone-remote='adb connect 100.x.y.z:5555 && scrcpy --no-audio --max-size=1280'
  ```

## 4. Web bằng ws-scrcpy (tuỳ chọn)

ws-scrcpy là web client cho scrcpy; chạy trên PC, không cần cài gì trên phone.

```bash
# Khuyến nghị Node 20 (Node 22 có thể lỗi với bản cũ)
git clone https://github.com/NetrisTV/ws-scrcpy.git
cd ws-scrcpy
npm ci || npm install
npm run dist
npm start          # mặc định http://127.0.0.1:8000
```

Chỉ nghe localhost (kiểm tra config/`--host`). Truy cập an toàn:

```bash
# Cách 1: Tailscale Serve (chỉ thiết bị trong tailnet)
tailscale serve --bg 8000
tailscale serve status
# → https://<ten-pc>.<tailnet>.ts.net/

# Cách 2: SSH tunnel từ laptop
ssh -L 8000:127.0.0.1:8000 user@<IP-Tailscale-PC>
# mở http://127.0.0.1:8000
```

Nếu buộc phải dùng Cloudflare Tunnel:
- Tạo public hostname trỏ `http://127.0.0.1:8000`.
- Bật **Cloudflare Access** (email OTP) cho hostname đó.
- Không dùng nếu chưa có Access; ws-scrcpy không có auth riêng.
- Không dùng Tailscale Funnel (public) nếu chưa có lớp auth.

## 5. Sau reboot

- Tailscale Always-on VPN tự lên.
- `adb-tcp.sh` chờ interface Tailscale rồi bật adbd + firewall.
- PC: `adb connect` lại (ADB TCP không tự reconnect sau reboot).
- Kiểm tra log: `adb shell 'su -c "tail -n 20 /data/local/adb-tcp.log"'`.

## 6. Checklist bảo mật

- [ ] Không port-forward 5555 trên router.
- [ ] ACL Tailscale chỉ cho thiết bị của bạn vào `tag:phone:5555`.
- [ ] Firewall chặn 5555 ngoài interface Tailscale.
- [ ] ws-scrcpy chỉ localhost + Tailscale Serve/Access; không public.
- [ ] Khoá màn hình điện thoại; không dùng ADB không khoá.
- [ ] Khi mất máy: revoke thiết bị trong Tailscale admin + xoá khoá ADB
      (`~/.android/adbkey` trên PC) + đổi mật khẩu admin.
- [ ] Không bật micro 24/7; không ghi âm bí mật.
- [ ] Stream màn hình tốn pin/nhiệt → dùng khi cần, không 24/7.

## 7. Test nghiệm thu

1. Laptop dùng 4G (không cùng Wi-Fi), Tailscale bật → `scrcpy` điều khiển được.
2. Máy khác trong LAN không tailnet → `nc -vz <IP-LAN> 5555` thất bại.
3. Reboot điện thoại → Tailscale + adbd + firewall tự lên; PC `adb connect` lại.
4. Mở ws-scrcpy qua Tailscale Serve từ laptop → xem/điều khiển được; truy cập
   từ Internet không qua tailnet/Access bị chặn.
5. Theo dõi pin/nhiệt khi stream 10–15 phút; không vượt ngưỡng battery-guard.

## 8. Prompt cho AI (làm sau khi phone-site DONE)

```text
Sau khi task admin/camera DONE, hãy triển khai remote control theo
docs/REMOTE-CONTROL-TAILSCALE-SCRCPY.md:
- Tạo deploy/adb-tcp.sh đúng nội dung trong docs (chờ interface Tailscale,
  setprop adb tcp 5555, iptables chặn ngoài tailnet, log).
- Không tự cài Tailscale; người dùng cài từ Play Store và đăng nhập.
- Test: adb connect qua IP Tailscale; nc tới IP LAN:5555 phải fail; reboot
  điện thoại rồi kiểm tra lại; log /data/local/adb-tcp.log.
- Không mở 5555/ws-scrcpy ra Internet; nếu dùng web, chỉ Tailscale Serve
  hoặc Cloudflare Access.
- Cập nhật docs/DEPLOY.md và docs/SECURITY.md; không đụng .env/token.
```

## 9. noVNC on-demand (2026-12-06)

Kiến trúc thực tế trên PC:

- `phone-remote-agent.service` (systemd user, nhẹ ~vài MB): nghe
  `127.0.0.1:6081`, trang có nút **Bật/Tắt điều khiển**; mọi request cần
  `?token=` trong `~/.config/phone-control/agent-token`.
- Khi bấm Bật → gọi `phone-remote-start`:
  - Xvfb `:99`, scrcpy `--hwdec=disabled` trong Xvfb, x11vnc `127.0.0.1:5900`,
    websockify/noVNC `127.0.0.1:6080`.
- Khi bấm Tắt → `phone-remote-stop`.
- `phone-remote.service` (watch always-on) đã **disable**; agent chạy khi
  đăng nhập/boot (Linger=yes) nhưng không bật scrcpy cho tới khi có người bấm.
- VNC password: `~/.config/phone-control/vnc-password` (hiện là `1223` — yếu).

Cloudflare (tunnel **PC**):

| Hostname | Service |
|---|---|
| `remote-start.maihuyhoat.io.vn` | `http://127.0.0.1:6081` (agent) |
| `remote-phone.maihuyhoat.io.vn` | `http://127.0.0.1:6080` (noVNC) |

Admin hub `.env`:
```dotenv
PHONE_REMOTE_URL=https://remote-start.maihuyhoat.io.vn
PHONE_REMOTE_TOKEN=<agent-token>
```
Sidebar hiện link **Bật điều khiển live** → agent; trang agent khi chạy hiện
nút mở noVNC.

Lệnh:
```bash
systemctl --user status phone-remote-agent.service
systemctl --user restart phone-remote-agent.service
phone-remote-start   # bật trực tiếp
phone-remote-stop
```

Bảo mật: nên bật Cloudflare Access cho cả `remote-start` và `remote-phone`;
token agent chỉ bảo vệ nút start/stop, không bảo vệ màn hình (VNC password
`1223` rất yếu).

