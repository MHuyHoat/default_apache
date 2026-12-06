# Test report — Admin console + camera + nhắc việc (2026-12-06)

## Môi trường

- Go 1.27.4 (linux/amd64 để test, cross-build arm64 để deploy)
- SQLite `modernc.org/sqlite` v1.64 (pure Go, không CGO)
- Test chạy trên PC (không cần điện thoại); UI kiểm tra bằng trình duyệt
  viewport 390×780.

## Kết quả (cập nhật vòng 3 — 19:47)

```bash
gofmt -l .            # rỗng
go vet ./...          # PASS
go test ./...         # PASS (76 test)
go test -race ./...   # PASS (21.1s)
```

```
test count: 76  |  failures: 0
```

### Test bổ sung qua 3 vòng review

| Vòng | Mục | Test mới |
|---|---|---|
| 1 | #5 logout CSRF | `TestLogoutRequiresCSRF` |
| 1 | #6 PUT trong CSRF | `TestCSRFAppliesToPUT` |
| 1 | #8 PATCH merge | `TestPatchPartialOnlyStatus` |
| 1 | #9 parseSyncTime ICT | `TestParseSyncTimeTimezone` |
| 1 | #12 Update task đã xoá | `TestUpdateDeletedTaskRejected` |
| 2 | #11 claim occurrence | `TestClaimNotificationPreventsDuplicate`, `TestClaimFailedCanRetry`, `TestStaleSendingClaimReleased`, `TestSchedulerNoDoubleSendAcrossTicks` |
| 2 | #13 marks cursor | `TestMarksSyncedOnlyOnce` |
| 2 | #17 atomic file | `TestWriteCmdAtomicFormat`, `TestWriteCmdConcurrentNoPartialReads`, `TestReadHelperStatus` |
| 3 | P2 #8 TOTP leak | `TestTOTPErrorDoesNotLeak` |
| 3 | P2 #9 Permissions-Policy | `TestPermissionsPolicyNoCamera` |
| 3 | P2 #12 cookie MaxAge | `TestSessionCookieMaxAgeMatchesExpiry` |
| 3 | P2 #13 handleMe totp | `TestHandleMeTOTPFromDB` |
| 3 | BUG EnsureAdminUser | `TestEnsureAdminUserDoesNotOverwriteUIPassword`, `TestEnsureAdminUserForceReset` |

### Bug phát hiện thêm

| # | Bug | Hậu quả |
|---|---|---|
| 7 | `EnsureAdminUser` không đồng bộ TOTP/hash khi user đã tồn tại | Khôi phục mật khẩu bằng `ADMIN_PASSWORD_HASH` **âm thầm không tác dụng**; TOTP bật qua env **không áp dụng** → `VerifyTOTP("")` trả `true`, **bỏ qua 2 lớp** |

Đã sửa: TOTP đồng bộ từ env; hash chỉ ghi đè khi `ADMIN_FORCE_PASSWORD_RESET=1`.

## Phân nhóm test

| Nhóm | Số test | Nội dung |
|---|---|---|
| Migration | 3 | DB cũ có dữ liệu → thêm cột, backfill `uid`/`hub_id`, notification `task_uid`; DB mới; `newUID` unique |
| Auth | 7 | argon2id round-trip; login/logout/me; lockout 5 lần → 429; CSRF thiếu/sai → 403; session TTL; TOTP (±1 window); route admin 404 trên 8080 |
| Reminders | 6 | tạo/sửa/xoá mềm/done/snooze; validate (title, due_at, status); `remind_at` suy từ `due_at`; outbox; chặn uid traversal |
| Camera | 6 | SSRF allowlist (7 URL xấu); ghi cmd file; `CAM_ENABLED=0` → 404; idle stop; max viewers; seed dùng CAM_CMD_FILE |
| Sync | 5 | LWW mới/thắng; bản cũ bị bỏ; tombstone; `updated_at` hỏng bị bỏ qua; outbox backoff + dedupe |
| Dashboard/Audit | 3 | dashboard đủ khoá; audit ghi `login_ok`; noindex header; không lộ secret |
| Cũ (chat/reminder/cron) | 27 | giữ nguyên, không hồi quy |

## Bug thật phát hiện & sửa trong quá trình test

| # | Bug | Hậu quả | Sửa |
|---|---|---|---|
| 1 | `msToRFC` dùng `RFC3339` (chỉ tới giây) | LWW so sánh ms sai → bản cập nhật trong cùng giây bị coi là cũ | Dùng `RFC3339Nano` |
| 2 | `updated_at` không parse được → fallback `now()` | **Bản cũ ghi đè bản mới** | Bỏ qua bản ghi có `updated_at` hỏng |
| 3 | `seedCamera` hardcode `/tmp/cam.cmd` | Bỏ qua `CAM_CMD_FILE` cấu hình | Truyền qua `StoreOption` |
| 4 | Mọi route HTML trả `login.html` | **Vòng lặp chuyển trang vô hạn** | Bảng `adminPages` map route → file |
| 5 | `initLogin()` không được gọi | Submit form mặc định (GET) → **mật khẩu lộ trong URL** | `autoInit()` tự gọi + `preventDefault` |
| 6 | `sendBeacon` không đặt được header CSRF | Keepalive khi đóng tab bị 403 | Chấp nhận `?csrf=` riêng cho `/keepalive` |

## Kiểm chứng end-to-end (binary thật, trình duyệt thật)

| # | Việc | Kết quả |
|---|---|---|
| 1 | `--hash-password` qua stdin | ✅ in `$argon2id$v=19$m=65536,t=3,p=2$...` |
| 2 | Mở cổng 8090 + 8080 cùng lúc | ✅ hai listener trong một process |
| 3 | `POST /api/admin/login` | ✅ 200 + cookie + `csrf_token` |
| 4 | `/admin` trên 8080 | ✅ **404** |
| 5 | Đăng nhập qua UI (390×780) | ✅ chuyển `/`, không lộ mật khẩu URL |
| 6 | Dashboard | ✅ số liệu, camera state, sync, battery (null trên PC), cloudflared |
| 7 | Tạo nhắc qua UI | ✅ `remind_at` tự = `due_at − 30 phút` |
| 8 | Snooze 10 phút | ✅ hiện "đã dời", giờ mới 19:25 |
| 9 | Sửa/xoá mềm | ✅ `deleted_at` set, biến mất khỏi danh sách |
| 10 | Trang camera | ✅ danh sách + "Bật camera" |
| 11 | Trang cài đặt | ✅ phiên đăng nhập liệt kê, đổi mật khẩu, trạng thái sync |
| 12 | Trang nhật ký | ✅ login/tạo/dời hiển thị đúng |
| 13 | Mobile layout 390px | ✅ không tràn ngang (`scrollWidth == innerWidth`) |
| 14 | Năm route HTML | ✅ mỗi route trả đúng `<title>` |

## Chưa kiểm chứng được trên máy thật (cần điện thoại)

| # | Việc | Lý do |
|---|---|---|
| 1 | Bật/tắt IP Webcam qua `cam-control.sh` | Cần Android root + app đã cài |
| 2 | Toạ độ UI automation (1020,132 → 714,277) | Phụ thuộc bản IP Webcam + độ phân giải |
| 3 | Live MJPEG qua Cloudflare | Cần tunnel thật |
| 4 | Battery/nhiệt từ sysfs | Không có trên PC |
| 5 | Sync với hub PHP `/api/phone/sync` | **Hub chưa có endpoint** (xem cảnh báo dưới) |

## ⚠️ Việc còn lại phía hub PHP

Endpoint `POST /api/phone/sync` + `/api/phone/heartbeat`, migration
`sync_uid`/`deleted_at`/`sync_rev`, và sửa `ReminderDispatcher` theo heartbeat
**chưa được làm** trong lần này (thuộc repo PHP chính, tách khỏi phone-site).
Cho đến khi có, `SYNC_ENABLED=1` sẽ báo lỗi "hub trả HTTP 404" trong dashboard —
scheduler nhắc việc trên điện thoại **vẫn chạy bình thường**.

Hợp đồng đầy đủ để làm phía PHP: [API-ADMIN.md](API-ADMIN.md#hợp-đồng-post-sync_hub_urlapiphonesync).

## Ghi chú vận hành

- `ADMIN_ENABLED=1` + hash rỗng → **không mở cổng** (an toàn), có log cảnh báo.
- `CAM_ENABLED=0` → mọi endpoint camera 404; chat/nhắc không ảnh hưởng.
- Migration tự sao lưu DB (`*.bak`) trước khi đổi cấu trúc, giữ 3 bản gần nhất.
- Log xoay vòng; không ghi mật khẩu/token/session.
