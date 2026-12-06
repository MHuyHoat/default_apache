# Checklist bảo mật — phone-site

Đánh dấu ✅ trước khi mở public. Mỗi mục ghi rõ **cách kiểm tra**.

## 1. Bí mật không rò rỉ

| # | Kiểm tra | Cách xác minh |
|---|---|---|
| 1.1 | `.env` không bị commit | `git ls-files phone-site/.env` → rỗng; `.gitignore` có `.env` |
| 1.2 | Không có token trong `public/` | `grep -rEi 'bot[0-9]{8,}:|token|secret' phone-site/public/` → chỉ thấy chuỗi mô tả |
| 1.3 | Token không có trong log | `grep -E '[0-9]{8,}:[A-Za-z0-9_-]{30,}' phone-site/logs/*` → rỗng |
| 1.4 | `DATA_DIR`/`.env` quyền hẹp | `stat -c '%a %n' .env data/` → `600`/`700` |
| 1.5 | `SYNC_SECRET` ≥ 32 ký tự ngẫu nhiên | `openssl rand -hex 32` |

> Server không bao giờ ghi token vào lỗi/log: `TelegramClient` chỉ trả `description` từ Telegram, không log URL chứa token.

## 2. Xác thực & phân quyền

| # | Kiểm tra | Cách xác minh |
|---|---|---|
| 2.1 | Bot chỉ nhận lệnh từ admin | Gửi `/status` từ tài khoản khác → không có phản hồi |
| 2.2 | `ADMIN_IDS`/`OWNER_CHAT_ID` đúng | `/status` chỉ admin thấy |
| 2.3 | `/api/tasks/sync` so sánh secret constant-time | `secureEqual()` dùng `subtle.ConstantTimeCompare` |
| 2.4 | Thiếu `SYNC_SECRET` → 503 (không mở) | `curl -XPOST /api/tasks/sync` → 503 |
| 2.5 | Webhook Telegram kiểm secret header | `curl -XPOST /webhook/telegram` không header → 403 |
| 2.6 | Restart cần 2 bước + hết hạn 2 phút + dùng 1 lần | Test `TestRestartTwoStep` |

## 3. Chống lạm dụng

| # | Kiểm tra | Cách xác minh |
|---|---|---|
| 3.1 | Rate limit tạo phiên theo IP | 11 request liên tiếp → 429 |
| 3.2 | Rate limit gửi tin theo session+IP | 21 tin/phút → 429 |
| 3.3 | `TRUST_PROXY` đúng | Sau Cloudflare phải `true`; nếu bind trực tiếp public → `false` |
| 3.4 | Giới hạn body | `MAX_BODY_BYTES=1048576`; sync 16 MB |
| 3.5 | Giới hạn độ dài tin | `MAX_MESSAGE_LENGTH=2000` (cả server và frontend) |
| 3.6 | Giới hạn số phiên lưu | `PruneSessions(SESSION_TTL_HOURS)` mỗi tick |

## 4. Injection

| # | Kiểm tra | Cách xác minh |
|---|---|---|
| 4.1 | Không nội suy input vào shell | `restart.go` dùng `syscall.Exec` + allowlist; `grep -rn 'sh -c\|exec.Command' server/` → rỗng |
| 4.2 | Escape HTML khi gửi Telegram | `EscapeHTML()` cho mọi text người dùng |
| 4.3 | Frontend dùng `textContent` | `grep -n innerHTML public/assets/app.js` → rỗng |
| 4.4 | SQL dùng prepared statement | `store.go` chỉ có `?` placeholder |
| 4.5 | Path traversal bị chặn | `curl 'http://127.0.0.1:8080/../server/config.go'` → không 200 |
| 4.6 | `session_id` validate dạng UUID | `looksLikeSessionID()`; test `../../etc/passwd` bị loại |

## 5. Header & trình duyệt

| # | Giá trị |
|---|---|
| 5.1 | `Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; frame-ancestors 'none'; base-uri 'none'` |
| 5.2 | `X-Content-Type-Options: nosniff` |
| 5.3 | `X-Frame-Options: DENY` |
| 5.4 | `Referrer-Policy: no-referrer` |
| 5.5 | `Permissions-Policy: geolocation=(), microphone=(), camera=()` |
| 5.6 | `Cross-Origin-Opener-Policy: same-origin` |
| 5.7 | `<meta name="robots" content="noindex, nofollow, noarchive">` |
| 5.8 | Không CDN/font/analytics ngoài; `connect-src 'self'` |

Kiểm tra: `curl -sI http://127.0.0.1:8080/ | grep -i -E 'content-security|x-frame|referrer'`.

## 6. HTTPS & hạ tầng

| # | Kiểm tra |
|---|---|
| 6.1 | Chỉ Cloudflare Tunnel công khai HTTPS; Go chỉ nghe `127.0.0.1:8080` |
| 6.2 | Tunnel dùng named tunnel (không dùng quick tunnel lâu dài) |
| 6.3 | Cloudflare Access/WAF bật cho `/api/*` nếu muốn (tuỳ chọn) |
| 6.4 | Không mở cổng 8080 ra Internet (kiểm tra `ss -lntp`) |
| 6.5 | `chroot` chỉ chứa binary + CA + resolv.conf; không mount `/data` rộng |

## 7. Restart an toàn

| # | Kiểm tra |
|---|---|
| 7.1 | `ALLOW_RESTART=0` mặc định; chỉ bật khi thật cần |
| 7.2 | `DRY_RUN=1` ở dev; xác nhận thật phải qua 2 nút |
| 7.3 | `RESTART_CMD` là đường dẫn tuyệt đối, basename nằm trong `RESTART_CMD_ALLOW` |
| 7.4 | `RESTART_WEBHOOK` dùng `X-Restart-Secret`, không phải URL công khai |
| 7.5 | PC tắt hẳn thì bot chỉ báo lỗi, **không** bịa kết quả (xem README: WOL/smart plug) |

## 8. Chống gửi trùng nhắc việc

| # | Kiểm tra |
|---|---|
| 8.1 | Chạy phone-site thì **tắt** `hub-reminder.timer` trên PC |
| 8.2 | Sync gửi `last_reminder_sent_at` để điện thoại không gửi lại |
| 8.3 | Mỗi task/kênh chỉ 1 bản ghi `sent` (test `TestReminderSentOnlyOnce`) |
| 8.4 | Retry tối đa 5 lần `failed` rồi dừng (test `TestReminderFailureRetryCap`) |
| 8.5 | `DRY_RUN=1` **không** ghi notification (test `TestDryRunDoesNotPoisonNotificationLog`) |

## 9. Vận hành

| # | Kiểm tra |
|---|---|
| 9.1 | Log xoay vòng (`LOG_MAX_BYTES`), quyền 600 |
| 9.2 | Backup `DATA_DIR/phone-site.db` định kỳ (gồm log gửi) |
| 9.3 | Reboot điện thoại → service tự lên; nếu fail → busybox httpd fallback |
| 9.4 | `getWebhookInfo` không báo 409 (không bị chiếm webhook) |
| 9.5 | `curl /healthz` trả `ok:true`, `dry_run:false` khi chạy thật |

## 10. Nếu bị lộ token

```bash
# 1) Thu hồi token
#    @BotFather → /revoke → chọn bot → token mới
# 2) Cập nhật .env trên điện thoại
su -c 'vi /data/local/cfroot/opt/phone-site/.env'
# 3) Khởi động lại
su -c 'sh /data/adb/service.d/phone-site.sh'
# 4) Kiểm tra log xem có dấu hiệu lạ
tail -200 /data/local/cfroot/var/log/phone-site/service.log
```

Với `SYNC_SECRET`/`RESTART_SECRET`: đổi cả hai phía PC + điện thoại trong cùng lúc.

---

# Phần 2 — Admin console, camera, sync (2026-12-06)

## 11. Tách biệt listener

| # | Kiểm tra | Cách xác minh |
|---|---|---|
| 11.1 | Admin chỉ nghe loopback | `ss -lntp \| grep 8090` → `127.0.0.1:8090` |
| 11.2 | `/admin` trên 8080 trả 404 | `curl -o /dev/null -w '%{http_code}' http://127.0.0.1:8080/admin` → 404 |
| 11.3 | `/cam/*` trên 8080 trả 404 | tương tự |
| 11.4 | Admin tắt hẳn khi thiếu hash | `ADMIN_ENABLED=1` + hash rỗng → log cảnh báo, không mở cổng |
| 11.5 | Cloudflare Access chỉ là lớp thêm | Auth Go vẫn bắt buộc dù Access bật/tắt |

## 12. Xác thực admin

| # | Kiểm tra | Cách xác minh |
|---|---|---|
| 12.1 | Mật khẩu argon2id (m=64MB,t=3,p=2) | `grep -c '^\$argon2id\$' .env` |
| 12.2 | Không lưu plaintext | `grep -rn 'ADMIN_PASSWORD=' .env` → rỗng |
| 12.3 | Session token 32B ngẫu nhiên, lưu SHA-256 | bảng `admin_sessions.token_hash` không đọc được token gốc |
| 12.4 | Cookie HttpOnly + Secure + SameSite=Strict | DevTools → Application → Cookies |
| 12.5 | CSRF bắt buộc cho POST/PATCH/DELETE | Thiếu header → 403 |
| 12.6 | Rotate session ID khi login | Mỗi lần login tạo `token_hash` mới |
| 12.7 | Rate limit 5 lần/15 phút (IP+user) | 6 lần sai → 429 |
| 12.8 | Audit login/CRUD/camera | `/audit` có bản ghi |
| 12.9 | TOTP tuỳ chọn, ±1 window | Đặt `ADMIN_TOTP_SECRET` → login cần mã |
| 12.10 | Không log secret | `grep -Ei 'argon2|ps_admin' logs/*.log` → rỗng |

## 13. Chống SSRF (camera)

| # | Kiểm tra |
|---|---|
| 13.1 | Chỉ `http(s)`, host trong `CAM_ALLOWED_HOSTS` hoặc loopback |
| 13.2 | Chặn `169.254.169.254`, `metadata.google.internal` |
| 13.3 | Chặn `file://`, `ftp://` |
| 13.4 | 8082 không mở ra LAN/Internet: `iptables -I INPUT -p tcp --dport 8082 ! -s 127.0.0.1 -j DROP` |
| 13.5 | Stream chỉ sau auth; không có route `/cam` trên listener công khai |

## 14. Toàn vẹn dữ liệu sync

| # | Kiểm tra |
|---|---|
| 14.1 | Tombstone (`deleted_at`) không bị hồi sinh bởi bản cũ |
| 14.2 | LWW theo `updated_at` ms; `updated_at` hỏng → bỏ qua |
| 14.3 | Outbox ghi trước khi gửi; mất mạng không mất dữ liệu |
| 14.4 | Thông báo chống trùng theo `(task_uid, occurrence_at, kind, channel)` |
| 14.5 | Hub dùng `X-Sync-Secret` so sánh constant-time |

## 15. Camera — riêng tư

| # | Kiểm tra |
|---|---|
| 15.1 | Không quay 24/7: idle 60s → `force-stop` |
| 15.2 | Không ghi hình/lưu video |
| 15.3 | Tối đa 2 viewer; vượt → 429 |
| 15.4 | Banner báo "camera tắt để tiết kiệm pin" trong UI |
| 15.5 | Tắt tab → keepalive dừng → camera tự tắt |

## 16. Nếu lộ mật khẩu admin

```bash
# 1) Tạo hash mới
./phone-site --hash-password        # gõ mật khẩu mới

# 2) Cập nhật .env trên điện thoại
su -c 'vi /data/local/cfroot/opt/phone-site/.env'
#    ADMIN_PASSWORD_HASH=<hash mới>

# 3) Khởi động lại
su -c 'sh /data/adb/service.d/phone-site.sh'

# 4) Thu hồi mọi phiên cũ — trong /settings bấm "Đăng xuất mọi thiết bị"
```
