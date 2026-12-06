# AI-STATUS — bàn giao giữa AI code và Claude (reviewer)

AI code cập nhật tệp này sau **mỗi** vòng sửa. Claude đọc tệp này + REVIEW để
biết đang ở đâu. Không ghi secret/token vào đây.

```text
last_update: 2026-12-06 19:47
current: DONE
done:
  - #1 EnsureAdminUser không ghi đè hash
  - #2 từ chối bcrypt $2
  - #3 backfill occurrence_at/kind
  - #4 snapshot giữ task phone
  - #7 ADMIN_STATIC_DIR mặc định STATIC_DIR/admin
  - #10 Due/Overdue lọc deleted_at
  - #14 seed dùng CAM_CMD_FILE
  - #5 logout yêu cầu CSRF
  - #6 PUT nằm trong isMutatingMethod
  - #8 PATCH merge từng phần (TaskPatchInput)
  - #9 parseSyncTime không offset hiểu theo ICT
  - #12 Update/UpdatePatch chặn task đã xoá mềm
  - #11 claim notification theo occurrence (sending→sent/failed, nhả claim treo)
  - #13 notification marks có synced_to_hub cursor
  - #15 helper đọc bounds từ uiautomator, chỉ BACK khi có ad
  - #16 CAM_APP_PKG override (Pro) + CAM_SKIP_AD
  - #17 atomic status/cmd file + validate uid/seq
  - P2 #8 TOTP sai trả lỗi chung (không lộ mật khẩu đúng)
  - P2 #9 Permissions-Policy camera=()
  - P2 #11 backup fallback copy cả -wal/-shm
  - P2 #12 cookie MaxAge theo expires_at thật
  - P2 #13 handleMe lấy TOTP từ DB
  - BUG: EnsureAdminUser không đồng bộ TOTP/hash khi user đã có
    → sửa: TOTP sync từ env; hash chỉ ghi đè khi ADMIN_FORCE_PASSWORD_RESET=1
testing: go vet + go test + go test -race PASS (19:47), 76 test
blocked: (nếu có, ghi rõ cần quyết định gì; không đoán)
next:
  - (không còn mục OPEN)
blocked:
  - Không có
done_at: 2026-12-06 19:47
status: DONE
```

## Quy ước trạng thái trong REVIEW

- `FIXED` — đã sửa, có test hoặc giải thích; ghi file:line.
- `WONTFIX` — không sửa, ghi lý do rõ (ví dụ single-process nên chưa cần).
- `BLOCKED` — cần người dùng quyết định (hostname, TOTP, quyền deploy...).
- Còn bất kỳ mục nào không FIXED/WONTFIX ⇒ **chưa xong**, tiếp tục vòng lặp.

## Điều kiện DONE

1. Tất cả mục P1 trong REVIEW là `FIXED`; P2 là `FIXED` hoặc `WONTFIX` có lý do.
2. `go vet ./...`, `go test ./...`, `go test -race ./...` PASS.
3. `docs/TEST-REPORT-ADMIN-2026-12-06.md` cập nhật kết quả mới.
4. Ghi dòng `DONE` + thời điểm vào tệp này.
