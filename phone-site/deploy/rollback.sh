#!/system/bin/sh
# ============================================================
#  rollback.sh — quay lại busybox httpd + cloudflared như trước.
#
#     su
#     sh /data/local/phone-site/deploy/rollback.sh
#
#  Không xoá dữ liệu (SQLite trong chroot) để có thể bật lại sau.
# ============================================================
PATH=/sbin:/system/bin:/system/xbin:/data/local/bin:$PATH
export PATH

CFROOT="${CFROOT:-/data/local/cfroot}"
WWW="${WWW:-/data/local/www}"
PORT="${PORT:-8080}"
CF_IN="${CF_IN:-/usr/bin/cloudflared}"
LOG_IN="${LOG_IN:-/var/log/phone-site}"

log() { echo "[rollback $(date '+%Y-%m-%d %H:%M:%S')] $1" >> "$CFROOT$LOG_IN/rollback.log" 2>/dev/null; }

echo "==> Dừng phone-site"
for pid in $(pidof phone-site 2>/dev/null); do
    kill "$pid" 2>/dev/null && echo "   killed phone-site pid=$pid"
done
sleep 1

echo "==> Gỡ service.d của phone-site"
if [ -f /data/adb/service.d/phone-site.sh ]; then
    rm -f /data/adb/service.d/phone-site.sh
    echo "   đã xoá /data/adb/service.d/phone-site.sh"
fi

echo "==> Bật lại static-web.sh cũ"
if [ -f /data/adb/service.d/static-web.sh.disabled ]; then
    mv -f /data/adb/service.d/static-web.sh.disabled /data/adb/service.d/static-web.sh
    echo "   khôi phục static-web.sh"
fi

echo "==> Khởi động busybox httpd phục vụ $WWW:$PORT"
if [ -d "$WWW" ] && ! pidof httpd >/dev/null 2>&1; then
    httpd -p "$PORT" -h "$WWW" 2>/dev/null || busybox httpd -p "$PORT" -h "$WWW" 2>/dev/null
    echo "   httpd pid=$(pidof httpd 2>/dev/null)"
else
    echo "   httpd đã chạy hoặc không thấy $WWW"
fi

echo "==> Kiểm tra cloudflared"
if ! pidof cloudflared >/dev/null 2>&1 && [ -x "$CFROOT$CF_IN" ]; then
    echo "   khởi động lại cloudflared (quick tunnel)"
    chroot "$CFROOT" "$CF_IN" tunnel --no-autoupdate --url "http://127.0.0.1:$PORT" \
        >> "$CFROOT$LOG_IN/cloudflared.log" 2>&1 < /dev/null &
else
    echo "   cloudflared đang chạy hoặc không cài"
fi

echo "==> Kiểm tra cổng $PORT"
if curl -fsS -m 3 "http://127.0.0.1:$PORT/" >/dev/null 2>&1; then
    echo "   ✅ trang tĩnh phản hồi"
else
    echo "   ⚠️  chưa phản hồi — kiểm tra log httpd"
fi

log "rollback hoàn tất"
echo
echo "Rollback xong. Muốn bật lại: sh /data/adb/service.d/phone-site.sh.disabled (sau khi cài lại)"
