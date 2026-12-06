# Prompt phối hợp AI code ↔ Claude reviewer (chạy đến khi DONE)

Copy khối dưới đây cho AI đang code trong VS Code. Nó sẽ lặp: đọc review → sửa →
test → cập nhật trạng thái → làm tiếp cho đến khi hết mục OPEN.

```text
Bạn đang code repo default_apache, thư mục phone-site (Go + SQLite, chạy trên
LG G8X root trong chroot /data/local/cfroot). Bạn phối hợp với Claude Code
(reviewer) cho đến khi task hoàn thành.

NGUỒN CHUẨN (đọc lại trước mỗi vòng):
1. docs/PLAN-ADMIN-CAM-REMINDERS.md        — kiến trúc & yêu cầu
2. docs/REVIEW-ADMIN-2026-12-06.md         — danh sách lỗi + trạng thái
3. docs/AI-STATUS.md                       — bàn giao hiện tại
4. docs/API-ADMIN.md, docs/TEST-REPORT-ADMIN-2026-12-06.md
5. Code hiện tại trong server/, public/admin/, deploy/

QUY TRÌNH LẶP (KHÔNG dừng khi còn mục OPEN):
B1. Đọc REVIEW + AI-STATUS. Lấy các mục P1/P2 chưa FIXED/WONTFIX.
B2. Chọn tối đa 3 mục, sửa đúng phạm vi; không sửa file ngoài phạm vi.
B3. Chạy: gofmt; go vet ./...; go test ./...; go test -race ./...
B4. Cập nhật REVIEW: mỗi mục đã sửa → FIXED (file:line + test nào chứng minh);
    không sửa → WONTFIX kèm lý do; cần quyết định → BLOCKED.
B5. Cập nhật docs/AI-STATUS.md: current, done, testing, blocked, next.
B6. Nếu còn mục OPEN → quay lại B1. Chỉ dừng khi tất cả FIXED/WONTFIX và test
    PASS, rồi ghi DONE + thời điểm vào AI-STATUS.md.

QUY TẮC BẮT BUỘC:
- Không revert thay đổi của Claude trong các file đã ghi FIXED. Nếu thấy xung
  đột, ghi BLOCKED vào AI-STATUS.md và dừng, không tự đoán.
- Không sửa .env thật, không đổi token/secret, không commit secret.
- Không deploy lên điện thoại, không đổi Cloudflare, không chạy migration trên
  DB thật khi chưa được người dùng duyệt. Test migration trên bản copy.
- Không crack/mod APK IP Webcam; không hỗ trợ bản pirated.
- Không mở 8082 ra ngoài; không stream 24/7; không ghi hình dài hạn.
- Không log mật khẩu/token/session; admin listener chỉ bind loopback.
- Giữ nguyên các fix cũ: setsid chroot, stop busybox httpd quét /proc, ENV_IN,
  nhánh token cloudflared, wait_network + watchdog.

THỨ TỰ ƯU TIÊN CÁC MỤC OPEN (theo REVIEW 19:20):
P1: #11 claim notification theo occurrence; #5 logout CSRF; #6 PUT trong CSRF;
    #8 PATCH merge; #9 parseSyncTime không offset; #12 Update task đã xoá.
P2: #13 cursor notification marks; #15 helper UI automation (đọc bounds, chỉ
    Back khi có ad); #16 CAM_APP_PKG cho Pro; #17 atomic status/cmd file.

ĐIỀU KIỆN DONE:
- Không còn mục OPEN trong REVIEW (P1 FIXED hết; P2 FIXED/WONTFIX có lý do).
- go vet/test/race PASS; test report cập nhật.
- docs/AI-STATUS.md ghi DONE.
- Không có secret trong public/ hay log.

SAU MỖI VÒNG: in ngắn gọn "vòng N: đã sửa X, test PASS/FAIL, còn Y mục" để
người dùng chuyển cho Claude review. Nếu bị chặn >10 phút, ghi BLOCKED và dừng.
```
