#!/system/bin/sh
# ============================================================
#  phone-site — trang bảo trì + chat + nhắc việc trên Android
#
#  Cài (idempotent, chạy lại nhiều lần không nhân đôi process):
#     su
#     cp /data/local/phone-site/deploy/phone-site.sh /data/adb/service.d/phone-site.sh
#     chmod 755 /data/adb/service.d/phone-site.sh
#
#  Tắt tạm:  mv /data/adb/service.d/phone-site.sh{,.disabled}
#  Gỡ hẳn:  /data/local/phone-site/deploy/rollback.sh
#
#  Luồng: mount /proc,/dev,/sys trong chroot → tắt busybox httpd (giữ 8080)
#         → chạy Go service trong chroot → chờ /healthz → chạy cloudflared
#         → nếu health fail: rollback busybox httpd (trang tĩnh vẫn lên)
# ============================================================
PATH=/sbin:/system/bin:/system/xbin:/data/local/bin:$PATH
export PATH

CFROOT="${CFROOT:-/data/local/cfroot}"
# Magisk chạy service.d với quyền root. Nếu chạy tay bằng user thường, mount và
# chroot sẽ thất bại — cảnh báo rõ thay vì lặng lẽ hỏng.
APP_DIR_IN="${APP_DIR_IN:-/opt/phone-site}"
BIN_IN="$APP_DIR_IN/phone-site"
ENV_IN="${ENV_IN:-$APP_DIR_IN/.env}"
DATA_IN="${DATA_IN:-/var/lib/phone-site}"
LOG_IN="${LOG_IN:-/var/log/phone-site}"
CF_IN="${CF_IN:-/usr/bin/cloudflared}"
CF_CONFIG_IN="${CF_CONFIG_IN:-/etc/cloudflared/config.yml}"
# Named tunnel tạo từ Zero Trust dashboard: dán token vào file này (chmod 600).
# Có token thì ưu tiên token; không có thì dùng config.yml; không có nữa thì quick tunnel.
CF_TOKEN_IN="${CF_TOKEN_IN:-/etc/cloudflared/token}"

LISTEN_PORT="${LISTEN_PORT:-8080}"
HEALTH_URL="${HEALTH_URL:-http://127.0.0.1:$LISTEN_PORT/healthz}"
HEALTH_TIMEOUT="${HEALTH_TIMEOUT:-20}"
FALLBACK_WWW="${FALLBACK_WWW:-/data/local/www}"

HOST_LOG="$CFROOT$LOG_IN"
mkdir -p "$HOST_LOG" "$CFROOT$DATA_IN" 2>/dev/null

log() { echo "[phone-site $(date '+%Y-%m-%d %H:%M:%S')] $1" >> "$HOST_LOG/service.log"; }

log "===== khởi động ====="
if [ "$(id -u)" != "0" ]; then
    log "CẢNH BÁO: không phải root (uid=$(id -u)); mount/chroot sẽ thất bại. Chạy: su -c 'sh $0'"
fi

# ---------- utilities ----------
in_chroot() { chroot "$CFROOT" "$@"; }

health_ok() {
    curl -fsS -m 3 "$HEALTH_URL" >/dev/null 2>&1 && return 0
    wget -q -O /dev/null -T 3 "$HEALTH_URL" 2>/dev/null && return 0
    return 1
}

is_mounted() { grep -q " $1 " /proc/mounts 2>/dev/null; }

bind_or_proc() {
    src="$1"; dst="$2"; type="$3"
    [ -d "$dst" ] || mkdir -p "$dst" 2>/dev/null || return 0
    is_mounted "$dst" && return 0
    if [ "$type" = "proc" ]; then
        mount -t proc proc "$dst" 2>/dev/null
    else
        mount --bind "$src" "$dst" 2>/dev/null
    fi
    is_mounted "$dst" && log "mount $dst ok" || log "mount $dst thất bại (bỏ qua)"
}

stop_busybox_httpd() {
    for p in /proc/[0-9]*; do
        pid=${p#/proc/}
        [ -r "$p/cmdline" ] || continue
        c=$(tr '\0' ' ' < "$p/cmdline" 2>/dev/null)
        case "$c" in
            *"httpd -p"*) log "dừng busybox httpd pid=$pid"; kill "$pid" 2>/dev/null ;;
        esac
    done
    sleep 1
}

start_fallback_httpd() {
    log "ROLLBACK → busybox httpd phục vụ $FALLBACK_WWW:$LISTEN_PORT"
    if [ -d "$FALLBACK_WWW" ] && ! pidof httpd >/dev/null 2>&1; then
        httpd -p "$LISTEN_PORT" -h "$FALLBACK_WWW" 2>/dev/null \
            || busybox httpd -p "$LISTEN_PORT" -h "$FALLBACK_WWW" 2>/dev/null
    fi
}

# ---------- 0. Chờ mạng ----------
# Sau reboot Wi-Fi có thể lên muộn; cloudflared/Telegram sẽ lỗi nếu chạy sớm.
wait_network() {
    i=0
    while [ $i -lt 40 ]; do
        if ping -c1 -W2 1.1.1.1 >/dev/null 2>&1 || ping -c1 -W2 8.8.8.8 >/dev/null 2>&1; then
            log "mạng đã sẵn sàng (sau ${i}x3s)"
            return 0
        fi
        sleep 3
        i=$((i+1))
    done
    log "CẢNH BÁO: chưa có mạng sau 120s, vẫn tiếp tục"
    return 1
}
wait_network

# ---------- 1. Chờ chroot sẵn sàng ----------
i=0
while [ ! -x "$CFROOT$CF_IN" ] && [ $i -lt 15 ]; do sleep 2; i=$((i+1)); done

# ---------- 2. Mount bắt buộc ----------
bind_or_proc /proc "$CFROOT/proc" proc
bind_or_proc /dev  "$CFROOT/dev"  bind
bind_or_proc /sys  "$CFROOT/sys"  bind
[ -f "$CFROOT/etc/hosts" ] || printf '127.0.0.1 localhost\n' > "$CFROOT/etc/hosts" 2>/dev/null

# ---------- 3. Kiểm tra binary ----------
if [ ! -x "$CFROOT$BIN_IN" ]; then
    log "LỖI: không thấy $CFROOT$BIN_IN — chưa cài đúng? chạy deploy/install-on-phone.sh"
    start_fallback_httpd
    exit 1
fi

# ---------- 4. Go service ----------
if pidof phone-site >/dev/null 2>&1; then
    log "phone-site đã chạy (pid=$(pidof phone-site)), bỏ qua khởi động"
else
    stop_busybox_httpd
    log "khởi động phone-site trong chroot…"
    if command -v setsid >/dev/null 2>&1; then
        setsid chroot "$CFROOT" "$BIN_IN" --env "$ENV_IN" >> "$HOST_LOG/service.log" 2>&1 < /dev/null &
    else
        nohup chroot "$CFROOT" "$BIN_IN" --env "$ENV_IN" >> "$HOST_LOG/service.log" 2>&1 < /dev/null &
    fi
    sleep 1
fi

# ---------- 5. Chờ health ----------
i=0
until health_ok; do
    i=$((i+1))
    if [ $i -ge "$HEALTH_TIMEOUT" ]; then
        log "phone-site KHÔNG phản hồi sau ${HEALTH_TIMEOUT}s"
        tail -n 40 "$HOST_LOG/service.log" >> "$HOST_LOG/rollback.log" 2>/dev/null
        pid=$(pidof phone-site 2>/dev/null)
        [ -n "$pid" ] && kill "$pid" 2>/dev/null
        start_fallback_httpd
        exit 1
    fi
    sleep 1
done
log "phone-site OK: $HEALTH_URL"

# Admin listener (tuỳ chọn) — kiểm tra nhanh, không chặn nếu tắt.
ADMIN_PORT="${ADMIN_PORT:-8090}"
if curl -fsS -m 3 "http://127.0.0.1:$ADMIN_PORT/robots.txt" >/dev/null 2>&1; then
    log "admin console OK: 127.0.0.1:$ADMIN_PORT"
else
    log "admin console không phản hồi trên $ADMIN_PORT (có thể ADMIN_ENABLED=0)"
fi

# ---------- 5b. Camera helper ----------
CAM_HELPER="${CAM_HELPER:-/data/adb/service.d/cam-control.sh}"
if [ -x "$CAM_HELPER" ] && ! pgrep -f '^sh /data/adb/service.d/cam-control.sh$' >/dev/null 2>&1; then
    log "khởi động cam-control.sh"
    if command -v setsid >/dev/null 2>&1; then
        setsid sh "$CAM_HELPER" >> "$HOST_LOG/cam-control.log" 2>&1 < /dev/null &
    else
        nohup sh "$CAM_HELPER" >> "$HOST_LOG/cam-control.log" 2>&1 < /dev/null &
    fi
fi

# ---------- 5c. Device control helper ----------
DEVICE_HELPER="${DEVICE_HELPER:-/data/adb/service.d/device-control.sh}"
if [ -x "$DEVICE_HELPER" ] && ! pgrep -f '^sh /data/adb/service.d/device-control.sh$' >/dev/null 2>&1; then
    log "khởi động device-control.sh"
    if command -v setsid >/dev/null 2>&1; then
        setsid sh "$DEVICE_HELPER" >> "$HOST_LOG/device-control.log" 2>&1 < /dev/null &
    else
        nohup sh "$DEVICE_HELPER" >> "$HOST_LOG/device-control.log" 2>&1 < /dev/null &
    fi
fi

# ---------- 6. cloudflared ----------
if pidof cloudflared >/dev/null 2>&1; then
    log "cloudflared đã chạy (pid=$(pidof cloudflared))"
elif [ -x "$CFROOT$CF_IN" ]; then
    log "khởi động cloudflared…"
    if [ -f "$CFROOT$CF_TOKEN_IN" ]; then
        # Named tunnel (Zero Trust dashboard): token nằm trong file, không lộ trên ps.
        log "dùng named tunnel qua token $CF_TOKEN_IN"
        if command -v setsid >/dev/null 2>&1; then
            setsid chroot "$CFROOT" "$CF_IN" tunnel --no-autoupdate run --token-file "$CF_TOKEN_IN" \
                >> "$HOST_LOG/cloudflared.log" 2>&1 < /dev/null &
        else
            nohup chroot "$CFROOT" "$CF_IN" tunnel --no-autoupdate run --token-file "$CF_TOKEN_IN" \
                >> "$HOST_LOG/cloudflared.log" 2>&1 < /dev/null &
        fi
    elif [ -f "$CFROOT$CF_CONFIG_IN" ]; then
        # named tunnel: cấu hình trong chroot (credentials + ingress)
        if command -v setsid >/dev/null 2>&1; then
            setsid chroot "$CFROOT" "$CF_IN" tunnel --no-autoupdate --config "$CF_CONFIG_IN" run \
                >> "$HOST_LOG/cloudflared.log" 2>&1 < /dev/null &
        else
            nohup chroot "$CFROOT" "$CF_IN" tunnel --no-autoupdate --config "$CF_CONFIG_IN" run \
                >> "$HOST_LOG/cloudflared.log" 2>&1 < /dev/null &
        fi
    else
        log "chưa có config → dùng quick tunnel (URL tạm)"
        if command -v setsid >/dev/null 2>&1; then
            setsid chroot "$CFROOT" "$CF_IN" tunnel --no-autoupdate --url "http://127.0.0.1:$LISTEN_PORT" \
                >> "$HOST_LOG/cloudflared.log" 2>&1 < /dev/null &
        else
            nohup chroot "$CFROOT" "$CF_IN" tunnel --no-autoupdate --url "http://127.0.0.1:$LISTEN_PORT" \
                >> "$HOST_LOG/cloudflared.log" 2>&1 < /dev/null &
        fi
    fi
else
    log "CẢNH BÁO: không thấy cloudflared tại $CFROOT$CF_IN"
fi

# ---------- 6b. Giám sát cloudflared, tự khởi động lại khi exit ----------
# Chạy nền: nếu cloudflared chết (mất mạng, lỗi token…) thì thử lại có backoff.
(
    backoff=10
    while true; do
        sleep 30
        # Watchdog chỉ sống khi phone-site còn chạy (tránh rác sau rollback).
        if ! pgrep -f "phone-site" >/dev/null 2>&1; then
            log "phone-site đã dừng → watchdog cloudflared thoát"
            exit 0
        fi
        if ! pidof cloudflared >/dev/null 2>&1; then
            log "cloudflared đã dừng → thử khởi động lại sau ${backoff}s"
            sleep "$backoff"
            # Gọi lại chính script ở chế độ chỉ-cloudflared để dùng chung logic.
            if [ -x "$CFROOT$CF_IN" ]; then
                if [ -f "$CFROOT$CF_TOKEN_IN" ]; then
                    chroot "$CFROOT" "$CF_IN" tunnel --no-autoupdate run --token-file "$CF_TOKEN_IN" \
                        >> "$HOST_LOG/cloudflared.log" 2>&1 < /dev/null &
                elif [ -f "$CFROOT$CF_CONFIG_IN" ]; then
                    chroot "$CFROOT" "$CF_IN" tunnel --no-autoupdate --config "$CF_CONFIG_IN" run \
                        >> "$HOST_LOG/cloudflared.log" 2>&1 < /dev/null &
                else
                    chroot "$CFROOT" "$CF_IN" tunnel --no-autoupdate --url "http://127.0.0.1:$LISTEN_PORT" \
                        >> "$HOST_LOG/cloudflared.log" 2>&1 < /dev/null &
                fi
            fi
            # Giãn backoff tới 5 phút.
            backoff=$((backoff * 2))
            [ "$backoff" -gt 300 ] && backoff=300
        else
            backoff=10
        fi
    done
) &

log "watchdog cloudflared đã chạy nền"

log "===== hoàn tất ====="
exit 0
