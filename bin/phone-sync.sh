#!/usr/bin/env bash
# ============================================================
#  Đẩy tasks từ PostgreSQL sang phone-site (điện thoại).
#
#  Chạy bởi systemd timer phone-sync.timer (mỗi 2 phút):
#     systemctl status phone-sync.timer
#     journalctl -u phone-sync.service
#
#  Hoặc bằng tay:
#     sudo -u www-data bin/phone-sync.php
#     sudo -u www-data bin/phone-sync.php --snapshot   # gửi toàn bộ, xoá phần thừa
#     sudo -u www-data bin/phone-sync.php --test       # chỉ kiểm tra cấu hình
#
#  KHÔNG ảnh hưởng ReminderDispatcher. Tắt bằng cách để trống PHONE_SYNC_URL.
# ============================================================
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PHP_BIN="${PHP_BIN:-/usr/bin/php}"

if ! command -v "$PHP_BIN" >/dev/null 2>&1; then
  echo "Không tìm thấy PHP tại $PHP_BIN (đặt PHP_BIN=...)" >&2
  exit 1
fi

exec "$PHP_BIN" -d display_errors=1 -d error_reporting=E_ALL "$ROOT/bin/phone-sync.php" "$@"
