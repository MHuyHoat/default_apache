#!/system/bin/sh
# ============================================================
#  device-control.sh — helper root cho trang /device của admin-phone.
#
#  Go ghi lệnh vào /tmp/device.cmd (trong chroot) =
#  /data/local/cfroot/tmp/device.cmd (ngoài chroot), dạng:
#      <seq> <action> [args...]
#  Helper trả /data/local/cfroot/tmp/device.status (JSON) và
#  ảnh /data/local/cfroot/tmp/device.png.
#
#  Cài: cp vào /data/adb/service.d/device-control.sh, chmod 755.
#  Không nhận shell tự do; chỉ các action cố định.
# ============================================================
PATH=/sbin:/system/bin:/system/xbin:$PATH
export PATH

CFROOT="${CFROOT:-/data/local/cfroot}"
CMD="$CFROOT/tmp/device.cmd"
STATUS="$CFROOT/tmp/device.status"
SHOT="$CFROOT/tmp/device.png"
SIZE="$CFROOT/tmp/device.size"
LOG="/data/local/device-control.log"

W=0
H=0

log() {
    if [ -f "$LOG" ] && [ "$(wc -c < "$LOG")" -gt 1048576 ]; then
        mv -f "$LOG" "$LOG.1" 2>/dev/null
    fi
    echo "[device-control $(date '+%F %T')] $*" >> "$LOG" 2>/dev/null
}

is_num() {
    case "$1" in ''|*[!0-9]*) return 1;; *) return 0;; esac
}

write_status() { # seq ok err
    seq="$1"; ok="$2"; err="$3"
    err=$(printf '%s' "$err" | tr -d '"\\\n\r' | cut -c1-200)
    tmp="$STATUS.tmp.$$"
    printf '{"seq":%s,"ok":%s,"error":"%s","w":%s,"h":%s,"at":%s}\n' \
        "$seq" "$ok" "$err" "$W" "$H" "$(date +%s)" > "$tmp" && mv -f "$tmp" "$STATUS"
    rm -f "$tmp" 2>/dev/null
}

read_size() {
    out=$(wm size 2>/dev/null | sed -n 's/.*: \([0-9][0-9]*\)x\([0-9][0-9]*\).*/\1 \2/p' | tail -1)
    if [ -n "$out" ]; then
        set -- $out
        W="$1"; H="$2"
        printf '%s %s\n' "$W" "$H" > "$SIZE"
    fi
}

mkdir -p "$CFROOT/tmp" 2>/dev/null
read_size
log "===== khởi động (${W}x${H}) ====="

while true; do
    if [ -f "$CMD" ]; then
        work="$CMD.work.$$"
        mv -f "$CMD" "$work" 2>/dev/null || { sleep 0.5; continue; }
        line=$(cat "$work" 2>/dev/null)
        rm -f "$work" 2>/dev/null

        set -- $line
        seq="$1"; action="$2"
        shift 2

        if ! is_num "$seq"; then
            write_status "0" "false" "seq không hợp lệ"
            sleep 0.3
            continue
        fi

        case "$action" in
            size)
                read_size
                write_status "$seq" "true" ""
                ;;
            screenshot)
                tmp="$SHOT.tmp.$$"
                if screencap -p "$tmp" 2>/dev/null && mv -f "$tmp" "$SHOT"; then
                    chmod 644 "$SHOT" 2>/dev/null
                    write_status "$seq" "true" ""
                else
                    rm -f "$tmp" 2>/dev/null
                    write_status "$seq" "false" "screencap lỗi"
                fi
                ;;
            tap)
                x="$1"; y="$2"
                if is_num "$x" && is_num "$y"; then
                    input tap "$x" "$y"
                    write_status "$seq" "true" ""
                else
                    write_status "$seq" "false" "toạ độ không hợp lệ"
                fi
                ;;
            swipe)
                x1="$1"; y1="$2"; x2="$3"; y2="$4"; dur="$5"
                if is_num "$x1" && is_num "$y1" && is_num "$x2" && is_num "$y2" && is_num "$dur"; then
                    input swipe "$x1" "$y1" "$x2" "$y2" "$dur"
                    write_status "$seq" "true" ""
                else
                    write_status "$seq" "false" "swipe không hợp lệ"
                fi
                ;;
            text)
                b64="$1"
                txt=$(printf '%s' "$b64" | base64 -d 2>/dev/null)
                if [ -z "$txt" ]; then
                    write_status "$seq" "false" "text rỗng/không giải mã được"
                else
                    # input text dùng %s cho dấu cách.
                    txt=$(printf '%s' "$txt" | sed 's/ /%s/g')
                    input text "$txt"
                    write_status "$seq" "true" ""
                fi
                ;;
            key)
                code="$1"
                if is_num "$code"; then
                    input keyevent "$code"
                    write_status "$seq" "true" ""
                else
                    write_status "$seq" "false" "key không hợp lệ"
                fi
                ;;
            launch)
                pkg="$1"
                if [ -n "$pkg" ]; then
                    monkey -p "$pkg" -c android.intent.category.LAUNCHER 1 >> "$LOG" 2>&1
                    write_status "$seq" "true" ""
                else
                    write_status "$seq" "false" "package rỗng"
                fi
                ;;
            *)
                write_status "$seq" "false" "action lạ: $action"
                ;;
        esac
    fi
    sleep 0.5
done
