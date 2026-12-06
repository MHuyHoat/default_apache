#!/usr/bin/env bash
# ============================================================
#  Cài phone-site lên điện thoại Android đã root (Magisk).
#
#  Chạy TỪ PC (Linux/macOS/WSL), điện thoại kết nối adb:
#
#     cd phone-site
#     cp .env.example .env      # rồi điền BOT_TOKEN, OWNER_CHAT_ID, SYNC_SECRET…
#     ./deploy/install-on-phone.sh --dev-id 192.168.1.23
#     ./deploy/install-on-phone.sh --adb        # dùng adb thay vì ssh
#
#  Tuỳ chọn:
#     --dev-id <host>   host/IP (mặc định đọc PHONE_HOST hoặc 127.0.0.1)
#     --adb             đẩy/phát lệnh qua adb thay vì ssh
#     --no-cloudflared  không đụng vào cloudflared
#     --dry-run         chỉ in việc sẽ làm
#
#  Script idempotent: chạy lại sẽ cập nhật binary + env, không nhân đôi service.
# ============================================================
set -euo pipefail

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SITE_DIR="$(cd "$HERE/.." && pwd)"
REPO_ROOT="$(cd "$SITE_DIR/.." && pwd)"

PHONE_HOST="${PHONE_HOST:-127.0.0.1}"
USE_ADB=0
DRY_RUN=0
SKIP_CF=0

while [ $# -gt 0 ]; do
  case "$1" in
    --dev-id) PHONE_HOST="$2"; shift 2 ;;
    --adb) USE_ADB=1; shift ;;
    --dry-run) DRY_RUN=1; shift ;;
    --no-cloudflared) SKIP_CF=1; shift ;;
    -h|--help) sed -n '2,26p' "$0"; exit 0 ;;
    *) echo "Tham số lạ: $1" >&2; exit 2 ;;
  esac
done

CFROOT="${CFROOT:-/data/local/cfroot}"
APP_STAGE="/data/local/phone-site"
REMOTE_APP="$CFROOT/opt/phone-site"

say() { printf '\n\033[1;34m==> %s\033[0m\n' "$*"; }
warn() { printf '\033[1;33m!!  %s\033[0m\n' "$*"; }

run_remote() {
  # Chạy lệnh trên điện thoại bằng root.
  if [ "$USE_ADB" = 1 ]; then
    adb shell "su -c $(printf '%q' "$*")"
  else
    ssh -o BatchMode=no -o StrictHostKeyChecking=accept-new "root@$PHONE_HOST" "$*"
  fi
}

push_file() { # <local> <remote-dir>
  if [ "$DRY_RUN" = 1 ]; then
    echo "  [dry-run] push $1 -> $2"
    return
  fi
  if [ "$USE_ADB" = 1 ]; then
    adb push "$1" "$2/"
  else
    scp -q -o StrictHostKeyChecking=accept-new "$1" "root@$PHONE_HOST:$2/"
  fi
}

# ---------- 0. Kiểm tra công cụ ----------
say "Kiểm tra công cụ"
command -v go >/dev/null || { warn "Chưa có Go. Cài: https://go.dev/dl/ (>=1.26, do modernc.org/sqlite v1.64)"; exit 1; }
[ "$USE_ADB" = 1 ] && { command -v adb >/dev/null || { warn "Thiếu adb"; exit 1; }; } \
                   || { command -v ssh >/dev/null || { warn "Thiếu ssh/scp"; exit 1; }; }
echo "  go: $(go version)"

[ -f "$SITE_DIR/.env" ] || { warn "Chưa có $SITE_DIR/.env — cp .env.example .env rồi điền."; exit 1; }

# ---------- 1. Build arm64 ----------
say "Build GOOS=linux GOARCH=arm64 CGO_ENABLED=0"
mkdir -p "$SITE_DIR/bin"
(
  cd "$SITE_DIR/server"
  CGO_ENABLED=0 GOOS=linux GOARCH=arm64 \
    go build -trimpath -ldflags="-s -w" -o "$SITE_DIR/bin/phone-site-arm64" .
)
ls -lh "$SITE_DIR/bin/phone-site-arm64"

# ---------- 2. Chuẩn bị thư mục trên điện thoại ----------
say "Tạo thư mục trên điện thoại"
run_remote "mkdir -p $REMOTE_APP/public/assets $CFROOT/var/lib/phone-site $CFROOT/var/log/phone-site $APP_STAGE/deploy"
run_remote "chmod 700 $CFROOT/var/lib/phone-site $CFROOT/var/log/phone-site"
run_remote "chmod 755 $REMOTE_APP $REMOTE_APP/public $REMOTE_APP/public/assets"

# ---------- 3. Đẩy file ----------
say "Đẩy binary + public + deploy + .env"
push_file "$SITE_DIR/bin/phone-site-arm64" "$REMOTE_APP"
push_file "$SITE_DIR/public/index.html"    "$REMOTE_APP/public"
push_file "$SITE_DIR/public/config.js"     "$REMOTE_APP/public"
push_file "$SITE_DIR/public/assets/app.css"  "$REMOTE_APP/public/assets"
push_file "$SITE_DIR/public/assets/app.js"   "$REMOTE_APP/public/assets"
push_file "$SITE_DIR/public/assets/icon.svg" "$REMOTE_APP/public/assets"
run_remote "mkdir -p $REMOTE_APP/public/admin/assets"
for f in "$SITE_DIR"/public/admin/*.html; do
  push_file "$f" "$REMOTE_APP/public/admin"
done
for f in "$SITE_DIR"/public/admin/assets/*; do
  push_file "$f" "$REMOTE_APP/public/admin/assets"
done
push_file "$SITE_DIR/deploy/phone-site.sh"   "$APP_STAGE/deploy"
push_file "$SITE_DIR/deploy/rollback.sh"     "$APP_STAGE/deploy"
push_file "$SITE_DIR/deploy/cam-control.sh"  "$APP_STAGE/deploy"

# .env chứa bí mật: đẩy riêng, chmod 600, không đưa vào git.
push_file "$SITE_DIR/.env" "$REMOTE_APP"

run_remote "mv -f $REMOTE_APP/phone-site-arm64 $REMOTE_APP/phone-site 2>/dev/null || true"
run_remote "chmod 755 $REMOTE_APP/phone-site"
run_remote "chmod 600 $REMOTE_APP/.env"
run_remote "chmod 644 $REMOTE_APP/public/index.html $REMOTE_APP/public/config.js $REMOTE_APP/public/assets/*"
run_remote "chmod -R 644 $REMOTE_APP/public/admin/*.html $REMOTE_APP/public/admin/assets/*"

# ---------- 4. Cấu hình cloudflared (tuỳ chọn) ----------
if [ "$SKIP_CF" = 0 ]; then
  say "Kiểm tra cloudflared trong chroot"
  if run_remote "test -x $CFROOT/usr/bin/cloudflared"; then
    echo "  cloudflared: OK"
    if run_remote "test -f $CFROOT/etc/cloudflared/config.yml"; then
      echo "  named tunnel đã có config"
    else
      warn "Chưa có $CFROOT/etc/cloudflared/config.yml → service sẽ dùng quick tunnel (URL tạm)."
      warn "Muốn named tunnel: cloudflared tunnel create + tạo config.yml trỏ tới http://127.0.0.1:8080"
    fi
  else
    warn "Không thấy $CFROOT/usr/bin/cloudflared — service vẫn chạy HTTP nội bộ."
  fi
fi

# ---------- 5. Tắt script static-web.sh cũ (nếu còn) ----------
say "Vô hiệu hoá static-web.sh cũ (nếu có)"
run_remote "if [ -f /data/adb/service.d/static-web.sh ]; then mv -f /data/adb/service.d/static-web.sh /data/adb/service.d/static-web.sh.disabled; fi || true"

# ---------- 6. Cài service.d ----------
say "Cài /data/adb/service.d/phone-site.sh"
if [ "$DRY_RUN" = 1 ]; then
  echo "  [dry-run] cp $APP_STAGE/deploy/phone-site.sh /data/adb/service.d/phone-site.sh"
else
  run_remote "cp -f $APP_STAGE/deploy/phone-site.sh /data/adb/service.d/phone-site.sh"
  run_remote "chmod 755 /data/adb/service.d/phone-site.sh"
fi

# ---------- 6b. Camera helper (ngoài chroot, chạy root) ----------
say "Cài camera helper"
if [ "$DRY_RUN" = 1 ]; then
  echo "  [dry-run] cp $APP_STAGE/deploy/cam-control.sh /data/adb/service.d/cam-control.sh"
else
  run_remote "cp -f $APP_STAGE/deploy/cam-control.sh /data/adb/service.d/cam-control.sh"
  run_remote "chmod 755 /data/adb/service.d/cam-control.sh"
fi

# ---------- 7. Khởi động ngay ----------
say "Khởi động service ngay (không cần reboot)"
if [ "$DRY_RUN" = 1 ]; then
  echo "  [dry-run] sh /data/adb/service.d/phone-site.sh"
else
  run_remote "sh /data/adb/service.d/phone-site.sh" || true
fi

# ---------- 8. Kiểm tra ----------
say "Kiểm tra /healthz"
sleep 3
if run_remote "curl -fsS -m 5 http://127.0.0.1:8080/healthz"; then
  echo
  echo "  ✅ phone-site đang chạy"
else
  warn "Chưa phản hồi — xem log: $CFROOT/var/log/phone-site/service.log"
  warn "Nếu lỗi, chạy: $APP_STAGE/deploy/rollback.sh"
fi

cat <<EOF

============================================================
Tiếp theo:
  1) Bật named tunnel (khi sẵn sàng):
       $CFROOT/etc/cloudflared/config.yml
       ingress: maihuyhoat.io.vn -> http://127.0.0.1:8080
  2) Tắt nhắc việc trùng trên PC:
       sudo systemctl disable --now hub-reminder.timer
  3) Bật sync từ PC sang điện thoại:
       .env (PC): PHONE_SYNC_URL=... PHONE_SYNC_SECRET=...
       cài timer: phone-site/deploy/hub-sync.*
  4) Xem log:
       $CFROOT/var/log/phone-site/service.log
       $CFROOT/var/log/phone-site/cloudflared.log

Rollback: $APP_STAGE/deploy/rollback.sh
============================================================
EOF
