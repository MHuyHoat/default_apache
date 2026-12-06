# Triển khai phone-site lên điện thoại

Mục tiêu: điện thoại Android 10 (LG G8X, arm64) đã root + Magisk chạy **một**
site Go phục vụ trang bảo trì + chat + nhắc việc 24/7, thay cho busybox httpd.

```
┌─────────────────── ĐIỆN THOẠI ───────────────────┐
│ Magisk service.d/phone-site.sh                   │
│   ├─ mount /proc /dev /sys vào chroot            │
│   ├─ /data/local/cfroot/opt/phone-site/phone-site│  ← Go static binary
│   │      listen 127.0.0.1:8080                   │
│   └─ /data/local/cfroot/usr/bin/cloudflared      │
│          tunnel → http://127.0.0.1:8080          │
│                                                  │
│  data (SQLite + log): cfroot/var/lib/phone-site  │
└──────────────────────────────────────────────────┘
                        ▲
                        │ POST /api/tasks/sync
                        │ X-Sync-Secret
┌───────────────────────┴──────────────────────────┐
│ PC: PHP + PostgreSQL (hub)                       │
│   bin/phone-sync.sh  (systemd hub-sync.timer)    │
└──────────────────────────────────────────────────┘
```

---

## 0. Điều kiện

| Thành phần | Yêu cầu |
|---|---|
| PC | Go ≥ 1.26 (do `modernc.org/sqlite` v1.64); `adb` hoặc `ssh` tới điện thoại |
| Điện thoại | Root + Magisk; `/data/local/cfroot` với cloudflared + CA + resolv.conf |
| Mạng | Điện thoại ra được `api.telegram.org` (chroot có CA certs) |
| Bot | Token từ @BotFather; đã biết `OWNER_CHAT_ID` |

Lấy `OWNER_CHAT_ID`: chat với bot 1 lần rồi mở
`https://api.telegram.org/bot<TOKEN>/getUpdates`, đọc `message.chat.id`.

> ⚠️ **Không bấm "Tự lấy chat ID" trên trang `/admin/tasks` của hub khi
> phone-site đang chạy.** Trang đó cũng gọi `getUpdates` và sẽ giành mất tin
> nhắn của admin. Một bot chỉ nên có **một** poller.

---

## 1. Build & cài (1 lệnh)

```bash
cd phone-site
cp .env.example .env
$EDITOR .env      # BOT_TOKEN, OWNER_CHAT_ID, SYNC_SECRET, DRY_RUN=0

./deploy/install-on-phone.sh --dev-id 192.168.1.23
# hoặc qua adb:
./deploy/install-on-phone.sh --adb
```

Script làm:

1. `CGO_ENABLED=0 GOOS=linux GOARCH=arm64 go build -trimpath -ldflags="-s -w"`
2. Tạo `cfroot/opt/phone-site/{,public/assets}` và `cfroot/var/{lib,log}/phone-site`
3. Đẩy binary, `public/*`, `.env` (chmod 600), `deploy/*`
4. Vô hiệu hoá `/data/adb/service.d/static-web.sh` (giữ 8080)
5. Cài `/data/adb/service.d/phone-site.sh`
6. Chạy ngay + kiểm tra `/healthz`

Cài lại: chạy lại đúng lệnh trên (idempotent).

---

## 2. Cấu hình cloudflared

**Named tunnel (khuyến nghị lâu dài)** — tạo trên PC:

```bash
cloudflared tunnel create phone-site
cloudflared tunnel route dns phone-site maihuyhoat.io.vn
```

`cfroot/etc/cloudflared/config.yml` (trên điện thoại):

```yaml
tunnel: phone-site
credentials-file: /etc/cloudflared/<tunnel-id>.json

ingress:
  - hostname: maihuyhoat.io.vn
    service: http://127.0.0.1:8080
  - service: http_status:404
```

Đẩy credentials + config vào chroot rồi khởi động lại service.

**Quick tunnel** (chỉ để thử): không có `config.yml` → script chạy
`cloudflared tunnel --url http://127.0.0.1:8080`; URL tạm nằm trong
`cfroot/var/log/phone-site/cloudflared.log`.

---

## 3. Đồng bộ tasks từ PC

Thêm vào `.env` của hub (PC):

```env
PHONE_SYNC_URL=http://127.0.0.1:8080
PHONE_SYNC_SECRET=<trùng SYNC_SECRET bên điện thoại>
PHONE_SYNC_SNAPSHOT=0
```

Kiểm tra tay:

```bash
sudo -u www-data bin/phone-sync.sh --test
sudo -u www-data bin/phone-sync.sh
```

Bật timer mỗi 2 phút:

```bash
sudo cp phone-site/deploy/hub-sync.service phone-site/deploy/hub-sync.timer /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable --now hub-sync.timer
systemctl list-timers hub-sync.timer
journalctl -u hub-sync.service -n 20
```

---

## 4. Tắt nhắc việc trùng trên PC ⚠️

Từ lúc điện thoại gửi nhắc, **phải** tắt timer cũ, nếu không sẽ gửi 2 lần:

```bash
sudo systemctl disable --now hub-reminder.timer
systemctl status hub-reminder.timer   # phải là "inactive (dead)"
```

Muốn quay lại PC: `sudo systemctl enable --now hub-reminder.timer` và
`sudo systemctl disable --now hub-sync.timer`.

---

## 5. Kiểm tra

```bash
# trên điện thoại
su -c 'curl -s http://127.0.0.1:8080/healthz'
tail -f /data/local/cfroot/var/log/phone-site/service.log
```

| Việc | Lệnh |
|---|---|
| Cấu hình đúng? | `su -c 'cfroot/opt/phone-site/phone-site --env cfroot/opt/phone-site/.env --check'` |
| Gửi nhắc ngay | `su -c 'cfroot/opt/phone-site/phone-site --env ... --once'` |
| Xem process | `su -c 'ps -A \| grep -E "phone-site\|cloudflared"'` |

---

## 6. Reboot & rollback

Reboot: Magisk chạy `service.d/phone-site.sh` → health fail thì tự bật lại
busybox httpd (trang tĩnh cũ vẫn lên).

```bash
# quay lại hoàn toàn như trước
su -c 'sh /data/local/phone-site/deploy/rollback.sh'
```

Rollback làm: dừng Go service → xoá `service.d/phone-site.sh` → khôi phục
`static-web.sh.disabled` → bật `httpd` cổng 8080. **Không xoá** SQLite.

---

## 7. Khởi động lại server từ Telegram

`.env`:

```env
ALLOW_RESTART=1
DRY_RUN=0
# Ưu tiên 1: gọi webhook tới PC (nếu PC cần restart)
RESTART_WEBHOOK=http://127.0.0.1:8081/internal/restart
RESTART_SECRET=<bí mật riêng>
# Ưu tiên 2: script restart có allowlist (đường dẫn tuyệt đối)
# RESTART_CMD=/data/local/bin/phone-site-restart
# RESTART_CMD_ALLOW=phone-site-restart
```

Không cấu hình gì thêm ⇒ bot `syscall.Exec` lại chính binary Go (không shell).

**PC đã tắt hẳn?** Bot **không** thể bật PC. Ghi rõ trong README: dùng
Wake-on-LAN qua LAN hoặc smart plug (Tuya/TP-Link) nếu cần; bot chỉ báo
"không kết nối được" chứ không bịa kết quả.

---

## 8. Sự cố thường gặp

| Triệu chứng | Nguyên nhân | Xử lý |
|---|---|---|
| `healthz` fail, httpd cũ chạy | binary sai arch / thiếu quyền | `file phone-site` phải là `ARM aarch64` |
| Log: `telegram 409` | bot bị webhook chiếm | `curl -XPOST api.telegram.org/bot<TOKEN>/deleteWebhook` |
| Không gửi được Telegram | chroot thiếu CA | kiểm tra `cfroot/etc/ssl/certs` |
| Chat không tới admin | `OWNER_CHAT_ID` sai | `/status` trong bot, hoặc `getUpdates` |
| Nhắc việc gửi 2 lần | chưa tắt `hub-reminder.timer` | mục 4 |
| Nhắc việc không gửi | `DRY_RUN=1` | đặt `DRY_RUN=0` |
| `database is locked` | nhiều writer | đã giới hạn 1 conn + WAL; không mở SQLite ngoài |
| Trang trắng | CSP chặn inline | không thêm `<script>` inline; dùng file trong `assets/` |

---

## 9. Vòng đời file trên điện thoại

```
/data/local/cfroot/opt/phone-site/
    phone-site          # binary (755)
    .env                # bí mật (600)
    public/{index.html,config.js,assets/}
/data/local/cfroot/var/lib/phone-site/
    phone-site.db (+ -wal/-shm)   # 700
/data/local/cfroot/var/log/phone-site/
    service.log, cloudflared.log, rollback.log   # 700, xoay vòng
/data/local/phone-site/deploy/     # bản sao script để rollback
/data/adb/service.d/phone-site.sh  # entrypoint Magisk (755)
```

---

# Phần 2 — Admin console + camera + sync (2026-12-06)

## 10. Bật admin console (cổng 8090)

### 10.1 Tạo mật khẩu

```bash
# Trên PC (hoặc trên điện thoại nếu có binary)
./phone-site --hash-password
# Nhập mật khẩu (không hiện) → in ra:
# $argon2id$v=19$m=65536,t=3,p=2$<salt>$<hash>
```

### 10.2 Sửa `.env` trên điện thoại

```bash
su -c 'vi /data/local/cfroot/opt/phone-site/.env'
```

```dotenv
ADMIN_ENABLED=1
ADMIN_LISTEN_ADDR=127.0.0.1:8090
ADMIN_BASE_URL=https://admin-phone.maihuyhoat.io.vn
ADMIN_USER=admin
ADMIN_PASSWORD_HASH=$argon2id$v=19$m=65536,t=3,p=2$...   # dán nguyên, giữ dấu $
# ADMIN_TOTP_SECRET=            # tuỳ chọn
```

> ⚠️ Trong `.env`, ký tự `$` của hash **không cần escape**.
> Nếu dùng `docker-compose`/`systemd EnvironmentFile` thì phải escape `$` → `$$`.

### 10.3 Thêm hostname trên Cloudflare (Phone tunnel)

Zero Trust → Networks → Tunnels → tunnel điện thoại → **Public Hostname**:

| Subdomain | Domain | Service |
|---|---|---|
| `admin` | `maihuyhoat.io.vn` | `HTTP` → `localhost:8090` |

Giữ nguyên `baotri → localhost:8080`.

### 10.4 Kiểm tra

```bash
# Trên điện thoại
su -c 'curl -s -o /dev/null -w "%{http_code}\n" http://127.0.0.1:8090/login'   # 200
su -c 'curl -s -o /dev/null -w "%{http_code}\n" http://127.0.0.1:8080/admin'   # 404

# Từ 4G
curl -s -o /dev/null -w "%{http_code}\n" https://admin-phone.maihuyhoat.io.vn/login
```

---

## 11. Bật camera

### 11.1 Cài helper

```bash
adb shell "su -c 'cp /data/local/phone-site/deploy/cam-control.sh /data/adb/service.d/ && chmod 755 /data/adb/service.d/cam-control.sh'"
```

Helper chạy root **ngoài chroot** vì `am`/`input`/`uiautomator` không có trong
chroot.

### 11.2 Bật trong `.env`

```dotenv
CAM_ENABLED=1
CAM_PORT=8082
CAM_ALLOWED_HOSTS=127.0.0.1,localhost,::1
CAM_CMD_FILE=/tmp/cam.cmd          # trong chroot
CAM_STATUS_FILE=/tmp/cam.status
CAM_IDLE_SECONDS=60
CAM_MAX_VIEWERS=2
```

Hai đường dẫn `CAM_CMD_FILE`/`CAM_STATUS_FILE` là **trong chroot**; helper đọc
bản ngoài tương ứng `/data/local/cfroot/tmp/cam.cmd`.

### 11.3 Chặn LAN (khuyến nghị)

```bash
su -c 'iptables -I INPUT -p tcp --dport 8082 ! -s 127.0.0.1 -j DROP'
```

### 11.4 Kiểm tra

```bash
# Bật từ web → app IP Webcam mở, server lên 8082
su -c 'curl -s -o /dev/null -w "%{http_code}\n" http://127.0.0.1:8082/shot.jpg'
# Đóng tab 60s → app bị force-stop
su -c 'ps -A | grep pas.webcam'
```

> IP Webcam **free** hiện quảng cáo khi mở UI. Helper cố gắng bỏ qua bằng
> `input keyevent 4`. Mua **Pro** sẽ ổn định hơn (không crack).

---

## 12. Bật đồng bộ 2 chiều

### 12.1 Phía điện thoại

```dotenv
SYNC_ENABLED=1
SYNC_HUB_URL=https://maihuyhoat.io.vn
SYNC_DEVICE_ID=phone-lg-g8x
SYNC_INTERVAL_SECONDS=60
PC_REMINDER_FALLBACK=0
SYNC_SECRET=<trùng với hub>
```

### 12.2 Phía PC (hub PHP)

Cần thêm endpoint `POST /api/phone/sync` + heartbeat (xem
[PLAN-ADMIN-CAM-REMINDERS.md](PLAN-ADMIN-CAM-REMINDERS.md) mục 9.3). Hợp đồng
đầy đủ ở [API-ADMIN.md](API-ADMIN.md).

### 12.3 Sau khi ổn định

```bash
# PC: tắt timer nhắc cũ để không gửi 2 lần
sudo systemctl disable --now hub-reminder.timer
```

Muốn giữ PC làm fallback: đặt `PC_REMINDER_FALLBACK=1` và PC chỉ gửi khi
heartbeat phone cũ > 5 phút.

---

## 13. Rollback

```bash
# 1. Tắt admin (không mở cổng 8090)
#    ADMIN_ENABLED=0 → restart

# 2. Tắt camera
#    CAM_ENABLED=0 → restart
#    su -c 'am force-stop com.pas.webcam'
#    su -c 'rm -f /data/adb/service.d/cam-control.sh'

# 3. Tắt sync
#    SYNC_ENABLED=0

# 4. Xoá public hostname admin trên Cloudflare (nếu cần)

# 5. Khôi phục DB trước migration (nếu cần)
ls /data/local/cfroot/var/lib/phone-site/*.bak
cp phone-site.db.pre-migrate-v1.<ts>.bak phone-site.db
```

DB có bản sao tự động trước migration (`*.bak`, giữ 3 bản gần nhất).
