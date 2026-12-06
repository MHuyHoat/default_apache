# Theo dõi & review tiến độ admin console — 2026-12-06

Trạng thái: AI đang code trực tiếp trong `server/`. Ghi chú này để review nhanh,
**không sửa file khi AI còn đang ghi** (tránh conflict); áp dụng sau khi AI dừng
hoặc khi được bàn giao.

Đã có: `migrate.go`, `migrate_test.go`, `auth.go`, `admin.go`, cập nhật
`store.go`/`config.go`/`go.mod`.

## P1 — phải sửa trước khi chạy thật

| # | File:dòng | Vấn đề | Cách sửa |
|---|---|---|---|
| 1 | `auth.go:202` | `EnsureAdminUser` ghi đè `password_hash`/`totp_secret` từ env **mỗi lần khởi động** → đổi mật khẩu trên UI mất sau restart | Chỉ INSERT khi chưa có user; env chỉ bootstrap. Reset từ env bằng cờ `ADMIN_FORCE_PASSWORD_RESET=1` (một lần) |
| 2 | `auth.go:184` | Chấp nhận hash `$2...` (bcrypt) nhưng `VerifyPassword` chỉ hỗ trợ argon2id → login luôn fail | Từ chối `$2...` ngay, hoặc implement verify bcrypt |
| 3 | `migrate.go:181` | Backfill `occurrence_at = created_at` cho mọi notification cũ → claim mới theo `remind_at`/`due_at` không khớp unique index, có thể gửi lại nhắc cũ | Backfill theo task: channel `overdue-*` lấy `due_at`, còn lại lấy `remind_at`; fallback `created_at` |
| 4 | `store.go:300,312` | `UpsertTasks(snapshot=true)` xoá **toàn bộ** tasks, gồm task `origin='phone'` chưa sync và tombstone | Bỏ snapshot hoặc chỉ snapshot task `hub_id` không NULL; luôn giữ task phone + tombstone |
| 5 | `admin.go:41` | `/api/admin/logout` không yêu cầu CSRF | Bọc `requireAuthCSRF` (hoặc kiểm tra CSRF trong handler) |
| 6 | `admin.go:137` | `requireAuthCSRF` chỉ chặn POST/PATCH/DELETE, bỏ qua PUT | Thêm `http.MethodPut` |
| 7 | `config.go:153` + `admin.go:68` | `ADMIN_STATIC_DIR` mặc định rỗng → `/login` và UI 404 nếu quên env | Mặc định `public/admin`; thêm vào `.env.example` |
| 8 | `admin_reminders.go:269` | Handler `PATCH /reminders/{uid}` gọi `Update` với `TaskInput` đầy đủ; PATCH chỉ gửi `{status:"done"}` sẽ báo “thiếu tiêu đề” | Merge với `cur` cho các trường rỗng, hoặc đổi contract thành PUT/full body và ghi rõ trong API.md |
| 9 | `sync.go:199` | `parseSyncTime` parse `"2006-01-02T15:04:05"` (không offset) thành **UTC**, không phải Asia/Ho_Chi_Minh → lệch 7 giờ nếu UI gửi datetime-local thiếu offset | Parse layout không offset bằng `time.ParseInLocation(..., cfg.Location)`; hoặc từ chối và bắt client gửi offset |
| 10 | `store.go:386,411` | `DueReminders`/`OverdueTasks` **không lọc `deleted_at IS NULL`** → task đã xoá mềm vẫn bị nhắc | Thêm `AND deleted_at IS NULL` vào cả 2 query |
| 11 | `reminders.go:30` | Scheduler vẫn dùng logic cũ (`notifications.created_at`), **chưa claim theo `occurrence_at`** và chưa dùng unique index mới → 2 tick/2 process vẫn có thể gửi trùng | Chuyển sang claim `INSERT ... status='sending'` theo `(task_uid, occurrence_at, kind, channel)` trước khi gửi; cập nhật `sent/failed` |
| 12 | `admin_reminders.go:269` | `Update` cho phép sửa task đã `deleted_at` (WHERE chỉ `uid`), dù sync sẽ gửi tombstone → sửa đổi bị mất | Thêm `AND deleted_at IS NULL`; trả `ErrTaskNotFound` nếu đã xoá |
| 13 | `sync_v2.go:538` | `UngsyncedMarks` lấy **mọi** notification `sent` mỗi lần sync (limit 200), không có cursor/flag → lặp vô ích, mark cũ có thể bị bỏ sót | Thêm `synced_at`/cursor cho marks, chỉ gửi mark mới; hub vẫn idempotent |
| 14 | `migrate.go:seedCamera` | Seed camera hardcode `control_target='/tmp/cam.cmd'`; nếu đổi `CAM_CMD_FILE` thì helper và Go lệch path. Test `TestCameraStartWritesCmdFile` fail vì ghi vào `/tmp/cam.cmd` thay vì temp của test | Seed `control_target=''` để `writeCmd` fallback `cfg.CamCmdFile`, hoặc seed theo config; test set control target temp |
| 15 | `deploy/cam-control.sh:88` | Dump UI có chữ “Start server” nhưng **luôn tap toạ độ cố định** (1020,132 → 714,277); layout Pro/ad khác sẽ bấm sai. `input keyevent 4` sau 3s có thể **thoát app Pro** (không có quảng cáo) | Parse `bounds` từ XML và tap đúng node; chỉ gửi BACK khi phát hiện ad; thêm biến `CAM_SKIP_AD=0` cho Pro |
| 16 | `deploy/cam-control.sh:20` | Mặc định `CAM_APP_PKG=com.pas.webcam` (bản free). Pro chính thức là `com.pas.webcam.pro` → helper sẽ mở nhầm/không thấy app | Export `CAM_APP_PKG=com.pas.webcam.pro` trong service.d khi dùng Pro; ghi vào docs/deploy |
| 17 | `deploy/cam-control.sh` | `write_status` ghi trực tiếp (Go có thể đọc file dở), `cat` rồi `rm` cmd file có cửa sổ mất lệnh mới | Ghi status bằng temp + `mv`; `mv` cmd sang file đang xử lý trước khi đọc; validate `seq` là số, `uid` an toàn |

## P2 — nên sửa

| # | File:dòng | Vấn đề | Cách sửa |
|---|---|---|---|
| 8 | `admin.go:218` | Sai TOTP trả “Mã xác thực 2 lớp không đúng” → lộ mật khẩu đã đúng | Trả lỗi chung như sai mật khẩu |
| 9 | `admin.go:98` | `Permissions-Policy camera=(self)` không cần cho trang admin | Đổi `camera=()` |
| 10 | `auth.go` rate limit | `attempts` lưu memory, reset khi restart → có thể brute-force sau reboot | Ghi DB hoặc chấp nhận (ghi docs) |
| 11 | `migrate.go` backup | Fallback `copyFile` khi `VACUUM INTO` lỗi không copy `-wal/-shm` → bản backup có thể không nhất quán | Test `VACUUM INTO ?` với modernc; nếu không hỗ trợ, dùng `sqlite3 .backup` hoặc copy cả WAL |
| 12 | `auth.go` cookie | `MaxAge` luôn bằng TTL, trong khi `ExpiresAt` bị cap 30 ngày | Set MaxAge theo `expiresAt - now` |
| 13 | `admin.go:handleMe` | `totp` lấy từ env, không lấy từ DB user | Lấy `u.TOTPSecret != ""` |
| 14 | `migrate.go:seedCamera` | `control_target=/tmp/cam.cmd` (trong chroot) phải khớp helper ngoài `/data/local/cfroot/tmp/cam.cmd` | Kiểm tra mount/chroot; ghi docs |

## Đã ổn (đã đọc code)

- Migration có `user_version`, backup trước khi đổi, backfill `uid`/`hub_id`.
- `auth.go`: argon2id, session hash SHA-256, cookie HttpOnly/Secure/SameSite=Strict,
  CSRF constant-time, lockout, audit, TOTP ±1 window.
- `admin.go`: listener riêng, không route admin trên 8080; CSP/noindex; API 401
  JSON, trang HTML redirect `/login`; media `/cam/` chỉ cần cookie.

## Trạng thái cập nhật 19:20 (Claude đã vá một phần)

- **FIXED**: #1 `EnsureAdminUser` không ghi đè hash; #2 từ chối `$2...`;
  #3 backfill `occurrence_at` theo `remind_at`/`due_at` + `kind` overdue;
  #4 snapshot không xoá task `origin='phone'`; #7 `ADMIN_STATIC_DIR` mặc định
  `STATIC_DIR/admin`; #10 `DueReminders`/`OverdueTasks` lọc `deleted_at IS NULL`;
  #14 seed dùng `CAM_CMD_FILE` (AI đã sửa).
- Các mục còn lại (#11, #13, #15, #16, #17) đã được AI xử lý ở vòng 3 — xem
  bảng trạng thái bên dưới; không còn OPEN.
- Sau khi vá: `go build ./...` và `go test ./...` **PASS** (19:20); sau vòng 3:
  `go vet` + `go test` + `go test -race` **PASS**, 76 test (19:47).

## Vòng 1 — AI (2026-12-06 19:26)

| # | Trạng thái | Bằng chứng |
|---|---|---|
| 5 | **FIXED** | `admin.go:44` — `/api/admin/logout` bọc `requireAuthCSRF`. Test `TestLogoutRequiresCSRF`: thiếu CSRF → 403 + phiên sống; có CSRF → 200 + phiên chết |
| 6 | **FIXED** | `admin.go:131` — `isMutatingMethod()` gồm `PUT`; `requireAuthCSRF` dùng hàm này. Test `TestCSRFAppliesToPUT` |
| 8 | **FIXED** | `admin_reminders.go:182` — `TaskPatchInput` (con trỏ) + `merge()`; handler PATCH gọi `UpdatePatch`. Test `TestPatchPartialOnlyStatus`: `{status:"done"}` giữ nguyên title/detail/category/due/remind |
| 9 | **FIXED** | `sync.go:194` — layout không offset dùng `time.ParseInLocation(..., appLocation())`; `config.go` set `cfgLocation`. Test `TestParseSyncTimeTimezone`: `2026-12-07T08:00` == `08:00+07:00` |
| 12 | **FIXED** | `admin_reminders.go:270,392` — `Update`/`UpdatePatch` trả `ErrTaskNotFound` khi `DeletedAt != nil`. Test `TestUpdateDeletedTaskRejected` |

Test: `go vet` + `go test` + `go test -race` PASS (19:26).

## Vòng 2 — AI (2026-12-06 19:35)

| # | Trạng thái | Bằng chứng |
|---|---|---|
| 11 | **FIXED** | `store.go:483` — `ClaimNotification()` INSERT `status='sending'` (unique partial index `ux_notif_once`); `FinishNotification()` → sent/failed; tự nhả claim treo >15 phút. `reminders.go:86` claim TRƯỚC khi gửi, `occurrenceFor()` lấy `remind_at`/`due_at`. Tests: `TestClaimNotificationPreventsDuplicate`, `TestClaimFailedCanRetry`, `TestStaleSendingClaimReleased`, `TestSchedulerNoDoubleSendAcrossTicks` (4 tick → đúng 1 sent) |
| 13 | **FIXED** | `sync_v2.go:355` — `MarkMarksSynced()` set `synced_to_hub=1` sau khi hub nhận; `UngsyncedMarks` chỉ lấy `COALESCE(synced_to_hub,0)=0`. Test `TestMarksSyncedOnlyOnce` (không lặp, mark mới vẫn gửi) |
| 15 | **FIXED** | `deploy/cam-control.sh:64` — `node_center()` parse `bounds` từ XML uiautomator, tap đúng node; `ad_present()` chỉ gửi BACK khi có quảng cáo; `CAM_SKIP_AD=auto\|0\|1`. Toạ độ cứng chỉ là fallback khi dump thất bại (đã kiểm chứng: toạ độ dự phòng 714,277 chính là tâm node thật) |
| 16 | **FIXED** | `deploy/cam-control.sh:31` — `CAM_APP_PKG` override (`com.pas.webcam.pro` cho Pro); ghi chú trong `.env.example` + `config.go` thêm `CamSkipAD` |
| 17 | **FIXED** | `deploy/cam-control.sh:33` — `write_status` ghi tmp + `mv`; cmd file `mv` sang `.work.$$` trước khi đọc; `valid_uid`/`valid_seq` chặn nội dung xấu. Go: `camera.go:writeCmd` đã dùng `os.CreateTemp` + `os.Rename`. Tests: `TestWriteCmdAtomicFormat`, `TestWriteCmdConcurrentNoPartialReads`, `TestReadHelperStatus` |

**Tổng: 70 test PASS.** `go vet` + `go test` + `go test -race` PASS (19:35).

## Vòng 3 — AI (2026-12-06 19:47) — P2

| # (P2) | Trạng thái | Bằng chứng |
|---|---|---|
| 8 TOTP leak | **FIXED** | `admin.go:228` — TOTP sai trả **cùng** thông báo chung "Sai tên đăng nhập, mật khẩu hoặc mã xác thực". Test `TestTOTPErrorDoesNotLeak` (body không chứa "2 lớp"/"totp") |
| 9 Permissions-Policy | **FIXED** | `admin.go:98` — `camera=()`. Test `TestPermissionsPolicyNoCamera` |
| 11 backup WAL | **FIXED** | `migrate.go:218` — `VACUUM INTO` (nhất quán, gộp WAL); fallback copy cả `-wal`/`-shm` |
| 12 cookie MaxAge | **FIXED** | `auth.go:508` — `setSessionCookieExpiry(..., time.Until(expiresAt))`. Test `TestSessionCookieMaxAgeMatchesExpiry` |
| 13 handleMe totp | **FIXED** | `admin.go:261` — đọc `totp_secret` từ DB qua `adminByID`. Test `TestHandleMeTOTPFromDB` |
| 14 seed target docs | **WONTFIX** | Đã sửa xong ở vòng trước: seed dùng `CAM_CMD_FILE` qua `StoreOption` (`store.go:WithCameraSeed`). Đường dẫn `/tmp/cam.cmd` (trong chroot) ↔ `/data/local/cfroot/tmp/cam.cmd` (ngoài) là **cùng một tệp** vì chroot; đã ghi ở `DEPLOY.md` mục 11.2 |
| 10 rate-limit RAM | **WONTFIX** | Lockout lưu trong RAM. Với 1 tiến trình + admin duy nhất, rủi ro thấp; brute-force sau reboot còn bị chặn bởi argon2id 64MB/t=3 (~0.2s/lần) + 5 lần/15 phút. Ghi rõ ở `SECURITY.md` §12.7. Persist sang DB là cải tiến tương lai, không cần cho nghiệm thu |

## Bug nghiêm trọng phát hiện thêm trong vòng 3

**`EnsureAdminUser` không cập nhật TOTP/hash khi DB đã có user** → khôi phục mật
khẩu bằng cách sửa `ADMIN_PASSWORD_HASH` **không có tác dụng** (âm thầm), và TOTP
bật qua env **không được áp dụng** → `VerifyTOTP("")` trả `true` (TOTP "tắt"),
làm test `TestTOTPErrorDoesNotLeak` fail với 200 thay vì 401.

Đã sửa (`auth.go:181`):
- TOTP đồng bộ từ env khi khác DB (bật/tắt 2 lớp qua env vẫn hiệu lực).
- Hash **chỉ** ghi đè khi `ADMIN_FORCE_PASSWORD_RESET=1` → mật khẩu đổi trên UI
  vẫn giữ sau restart. Tests: `TestEnsureAdminUserDoesNotOverwriteUIPassword`,
  `TestEnsureAdminUserForceReset`.

## Trạng thái cuối

**P1 #1–#14: FIXED.** **P2 #8–#14: FIXED/WONTFIX có lý do.**
`go vet` + `go test` (**76 test**) + `go test -race` PASS (19:47).

## Chờ AI hoàn tất rồi làm

- [ ] `go vet ./...`, `go test ./...`, `go test -race ./...` (cần Go trong PATH;
      shell hiện tại chưa có `go`).
- [ ] Review `reminders_admin.go` / `camera.go` / `sync_v2.go` khi xuất hiện.
- [ ] Test migration trên **bản copy** DB thật trước khi chạy trên điện thoại.
- [ ] Test login/lockout/CSRF/TOTP; camera start/stop/idle; sync 2 chiều.
- [ ] Áp dụng các fix P1 ở trên sau khi AI dừng ghi file.
