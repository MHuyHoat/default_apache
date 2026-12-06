#!/usr/bin/env bash
# ============================================================
#  Bật / tắt chế độ bảo trì của hub (tầng 2).
#
#  Đây là cách NHANH NHẤT: chỉ tạo/xoá cờ tệp, không sửa .env, không restart.
#  index.php đọc cờ này ở MỌI request (rẻ, 1 lần stat()).
#
#    sudo -u www-data bin/maintenance.sh on          # vô thời hạn
#    sudo -u www-data bin/maintenance.sh on 2h       # tự tắt sau 2 giờ
#    sudo -u www-data bin/maintenance.sh off
#    sudo -u www-data bin/maintenance.sh status
#    sudo -u www-data bin/maintenance.sh bypass-url  # in URL + cookie để admin vào
#
#  Lưu ý: bảo trì chủ động KHÔNG chặn /admin, /login, /api đã có xử lý riêng.
# ============================================================
set -uo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FLAG="${MAINTENANCE_FLAG:-$ROOT/storage/maintenance.flag}"

usage() {
  sed -n '2,17p' "$0"
  exit 2
}

now_human() { date '+%Y-%m-%d %H:%M:%S'; }

case "${1:-}" in
  on|enable)
    seconds=0
    if [ -n "${2:-}" ]; then
      case "$2" in
        *h) seconds=$(( ${2%h} * 3600 )) ;;
        *m) seconds=$(( ${2%m} * 60 )) ;;
        *s) seconds=${2%s} ;;
        *[!0-9]*) echo "Thời lượng không hợp lệ: $2 (dùng 30m, 2h, 3600s)" >&2; exit 2 ;;
        *)  seconds=$2 ;;
      esac
    fi
    mkdir -p "$(dirname "$FLAG")"
    if [ "$seconds" -gt 0 ]; then
      until_iso=$(date -d "@$(( $(date +%s) + seconds ))" -Iseconds 2>/dev/null \
                  || date -u -v+${seconds}S '+%Y-%m-%dT%H:%M:%S+00:00')
      printf '%s\n' "$until_iso" > "$FLAG"
      echo "[maintenance] BẬT đến $until_iso ($2) — $FLAG"
    else
      printf '1\n' > "$FLAG"
      echo "[maintenance] BẬT vô thời hạn — $FLAG"
    fi
    echo "[maintenance] Kiểm tra: curl -sI https://maihuyhoat.io.vn/ | head -3"
    ;;

  off|disable)
    rm -f "$FLAG"
    echo "[maintenance] TẮT bảo trì ($(now_human))"
    ;;

  status|st)
    if [ -f "$FLAG" ]; then
      body=$(cat "$FLAG" 2>/dev/null)
      if [ -z "$body" ] || [ "$body" = "1" ]; then
        echo "[maintenance] ĐANG BẬT (vô thời hạn)"
      else
        until_ts=$(date -d "$body" +%s 2>/dev/null || echo 0)
        if [ "$until_ts" -gt 0 ] && [ "$until_ts" -lt "$(date +%s)" ]; then
          echo "[maintenance] ĐÃ HẾT HẠN ($body) — tệp sẽ tự xoá ở request tới"
        else
          echo "[maintenance] ĐANG BẬT đến $body"
        fi
      fi
    else
      echo "[maintenance] ĐANG TẮT"
    fi
    env_mode=$(grep -E '^MAINTENANCE_MODE=' "$ROOT/.env" 2>/dev/null | cut -d= -f2-)
    [ -n "$env_mode" ] && echo "[maintenance] MAINTENANCE_MODE=$env_mode trong .env"
    exit 0
    ;;

  bypass-url)
    # In URL có cookie bypass (dùng MAINTENANCE_BYPASS_SECRET trong .env).
    secret=$(grep -E '^MAINTENANCE_BYPASS_SECRET=' "$ROOT/.env" 2>/dev/null | cut -d= -f2-)
    if [ -z "$secret" ]; then
      cat >&2 <<'MSG'
[maintenance] Chưa có MAINTENANCE_BYPASS_SECRET trong .env.

Thêm dòng sau vào .env rồi thử lại:
    MAINTENANCE_BYPASS_SECRET=<chuỗi ngẫu nhiên 32+ ký tự>
    # tạo bằng: openssl rand -hex 32

Ngoài ra admin đã đăng nhập (/admin) luôn được miễn, không cần cookie.
MSG
      exit 1
    fi
    token=$(printf '%s' "$secret" | sha256sum | cut -d' ' -f1)
    echo "[maintenance] Dán vào DevTools → Console khi đang ở site:"
    echo "  document.cookie='hub_maint_bypass=$token; path=/; max-age=86400; secure; samesite=lax'"
    echo "[maintenance] Hoặc curl:"
    echo "  curl -sI -b 'hub_maint_bypass=$token' https://maihuyhoat.io.vn/ | head -3"
    ;;

  *)
    usage
    ;;
esac
