#!/system/bin/sh
# ============================================================
#  cam-control.sh — điều khiển IP Webcam từ lệnh của Go (chroot).
#
#  Vì sao cần file này:
#    com.pas.webcam/.Rolling và .WebServer KHÔNG export → không thể
#    `am start -n` / `am start-service`. Chỉ mở được bằng launcher rồi bấm
#    "Start server" trên UI. Xem docs/CAMERA-CONTROL-FINDINGS.md.
#
#  Cài:
#    su
#    cp deploy/cam-control.sh /data/adb/service.d/cam-control.sh
#    chmod 755 /data/adb/service.d/cam-control.sh
#
#  Giao thức (Go ghi trong chroot là /tmp/cam.cmd):
#    file ngoài chroot: /data/local/cfroot/tmp/cam.cmd
#    nội dung: "<start|stop> <uid> <seq>"
#  Phản hồi: /data/local/cfroot/tmp/cam.status (JSON)
#    {"uid":"...","state":"ready|error|stopped","seq":N,"at":<unix>,"error":""}
# ============================================================
PATH=/sbin:/system/bin:/system/xbin:$PATH
export PATH

CFROOT="${CFROOT:-/data/local/cfroot}"
CMD_FILE="$CFROOT/tmp/cam.cmd"
STATUS_FILE="$CFROOT/tmp/cam.status"
LOG="/data/local/cam-control.log"
# #16: đọc CAM_* từ .env của phone-site (cùng nguồn với Go). Nhờ vậy đổi
# CAM_APP_PKG/CAM_PORT/CAM_SKIP_AD trong .env là helper nhận, không cần sửa script.
ENVFILE="$CFROOT/opt/phone-site/.env"
envval() { sed -n "s/^$1=//p" "$ENVFILE" 2>/dev/null | head -1 | tr -d '\r'; }

PKG="${CAM_APP_PKG:-$(envval CAM_APP_PKG)}"
[ -n "$PKG" ] || PKG=com.pas.webcam
PORT="${CAM_PORT:-$(envval CAM_PORT)}"
[ -n "$PORT" ] || PORT=8082
# #15: bản Pro KHÔNG có quảng cáo → đặt CAM_SKIP_AD=0 để không BACK/Close.
SKIP_AD="${CAM_SKIP_AD:-$(envval CAM_SKIP_AD)}"
[ -n "$SKIP_AD" ] || SKIP_AD=auto

write_status() { # uid state seq err
    ts=$(date +%s)
    # #17: ghi ra file tạm rồi mv (nguyên tử) để Go không đọc phải file dở.
    tmp="$STATUS_FILE.tmp.$$"
    printf '{"uid":"%s","state":"%s","seq":%s,"at":%s,"error":"%s"}\n' \
        "$1" "$2" "$3" "$ts" "$4" > "$tmp" && mv -f "$tmp" "$STATUS_FILE"
    rm -f "$tmp" 2>/dev/null
}

# #17: kiểm tra uid/seq hợp lệ trước khi dùng (tránh injection qua nội dung file).
valid_uid() {
    case "$1" in
        ''|*[!A-Za-z0-9:_-]*) return 1 ;;
        *) return 0 ;;
    esac
}
valid_seq() {
    case "$1" in
        ''|*[!0-9]*) return 1 ;;
        *) return 0 ;;
    esac
}

# #15: có dấu hiệu quảng cáo trên màn hình không.
ad_present() {
    [ "$SKIP_AD" = "0" ] && return 1
    [ "$SKIP_AD" = "1" ] && return 0   # ép buộc bỏ qua
    # auto: thử dump UI, tìm từ khoá quảng cáo.
    uiautomator dump /sdcard/cam-ad.xml >/dev/null 2>&1 || return 1
    grep -qiE 'Skip Ad|Bỏ qua|AdChoices|Sponsored|Quảng cáo' /sdcard/cam-ad.xml 2>/dev/null
}

# Đóng overlay "Get Pro"/quảng cáo: ưu tiên nút Close (content-desc), chỉ BACK
# khi thật sự thấy dấu hiệu ad. Pro (CAM_SKIP_AD=0) không làm gì.
dismiss_ad() {
    [ "$SKIP_AD" = "0" ] && return 0
    uiautomator dump /sdcard/cam-ad.xml >/dev/null 2>&1 || return 0
    coord=$(node_center_desc /sdcard/cam-ad.xml "Close")
    [ "$coord" = "0 0" ] && coord=""
    [ -z "$coord" ] && coord=$(node_center /sdcard/cam-ad.xml "Close")
    [ -z "$coord" ] && coord=$(node_center /sdcard/cam-ad.xml "Skip")
    if [ -n "$coord" ]; then
        log "đóng quảng cáo tại ($coord)"
        input tap $coord 2>/dev/null
        sleep 2
        return 0
    fi
    if ad_present; then
        log "quảng cáo không có Close → BACK"
        input keyevent 4 2>/dev/null
        sleep 1
    fi
}

# Chờ camera lên; thỉnh thoảng đóng ad nếu nó che màn hình.
wait_cam_ads() { # timeout giây
    i=0
    while [ $i -lt "$1" ]; do
        cam_alive && return 0
        if [ $((i % 5)) -eq 0 ]; then dismiss_ad; fi
        sleep 1
        i=$((i + 1))
    done
    return 1
}

# #15: tìm toạ độ tâm của node có text khớp trong XML uiautomator.
node_center() { # file text → "x y"
    awk -v want="$2" '
        index($0, "text=\"" want "\"") > 0 {
            if (match($0, /bounds="\[[0-9]+,[0-9]+\]\[[0-9]+,[0-9]+\]"/)) {
                b = substr($0, RSTART, RLENGTH)
                gsub(/[^0-9]/, " ", b)
                split(b, n, " ")
                # n: x1 y1 x2 y2
                printf "%d %d", (n[1]+n[3])/2, (n[2]+n[4])/2
                exit
            }
        }' "$1" 2>/dev/null
}

# #15: tìm toạ độ tâm của node theo content-desc (menu tiếng Việt:
# "Tùy chọn khác" thay vì "More options").
node_center_desc() { # file desc → "x y"
    awk -v want="$2" '
        index($0, "content-desc=\"" want "\"") > 0 {
            if (match($0, /bounds="\[[0-9]+,[0-9]+\]\[[0-9]+,[0-9]+\]"/)) {
                b = substr($0, RSTART, RLENGTH)
                gsub(/[^0-9]/, " ", b)
                split(b, n, " ")
                printf "%d %d", (n[1]+n[3])/2, (n[2]+n[4])/2
                exit
            }
        }' "$1" 2>/dev/null
}

log() {
    # Xoay vòng log ở 1 MB để không phình.
    if [ -f "$LOG" ] && [ "$(wc -c < "$LOG")" -gt 1048576 ]; then
        mv -f "$LOG" "$LOG.1" 2>/dev/null
    fi
    echo "[cam-control $(date '+%Y-%m-%d %H:%M:%S')] $*" >> "$LOG" 2>/dev/null
}

cam_alive() {
    curl -fsS -m 3 "http://127.0.0.1:$PORT/shot.jpg" -o /dev/null 2>/dev/null && return 0
    wget -q -O /dev/null -T 3 "http://127.0.0.1:$PORT/shot.jpg" 2>/dev/null && return 0
    return 1
}

wait_cam() { # timeout giây
    i=0
    while [ $i -lt "$1" ]; do
        cam_alive && return 0
        sleep 1
        i=$((i + 1))
    done
    return 1
}

# ---------- Bật camera ----------
do_start() { # uid seq
    uid="$1"; seq="$2"

    # Đã chạy sẵn → ack ngay.
    if cam_alive; then
        log "start $uid: đã chạy sẵn"
        write_status "$uid" "ready" "$seq" ""
        return 0
    fi

    log "start $uid: mở app"
    input keyevent KEYCODE_WAKEUP 2>/dev/null
    wm dismiss-keyguard 2>/dev/null
    # Ép portrait: IP Webcam có thể xoay landscape, làm menu/toạ độ lệch.
    settings put system accelerometer_rotation 0 2>/dev/null
    settings put system user_rotation 0 2>/dev/null
    wm set-user-rotation lock 0 2>/dev/null
    sleep 1

    # Mở app qua launcher (activity export duy nhất).
    monkey -p "$PKG" -c android.intent.category.LAUNCHER 1 >> "$LOG" 2>&1
    # App free có thể mất vài giây để load/ad; chờ đủ lâu.
    sleep 6
    # IP Webcam có thể tự xoay landscape; khoá portrait lại sau khi app mở.
    wm set-user-rotation lock 0 2>/dev/null
    settings put system accelerometer_rotation 0 2>/dev/null
    settings put system user_rotation 0 2>/dev/null
    sleep 2

    # Đóng overlay "Get Pro"/quảng cáo nếu có (free). Pro: CAM_SKIP_AD=0.
    dismiss_ad

    # Mở menu bằng KEYCODE_MENU: ổn định hơn content-desc (máy có thể
    # landscape/ngôn ngữ khác, node overflow có bounds 0,0).
    input keyevent 82 2>/dev/null
    sleep 2
    uiautomator dump /sdcard/cam-ui.xml >> "$LOG" 2>&1
    coord=$(node_center /sdcard/cam-ui.xml "Start server")

    if [ -z "$coord" ]; then
        # Menu key có thể không mở trên một số bản; thử overflow content-desc.
        ov=$(node_center_desc /sdcard/cam-ui.xml "Tùy chọn khác")
        [ "$ov" = "0 0" ] && ov=""
        if [ -n "$ov" ]; then
            log "start $uid: mở overflow tại ($ov)"
            input tap $ov 2>/dev/null
            sleep 2
            uiautomator dump /sdcard/cam-ui.xml >> "$LOG" 2>&1
            coord=$(node_center /sdcard/cam-ui.xml "Start server")
        fi
    fi

    if [ -z "$coord" ]; then
        log "start $uid: thử toạ độ overflow dự phòng"
        input tap 1027 139 2>/dev/null
        sleep 2
        uiautomator dump /sdcard/cam-ui.xml >> "$LOG" 2>&1
        coord=$(node_center /sdcard/cam-ui.xml "Start server")
    fi

    if [ -n "$coord" ]; then
        log "start $uid: tap 'Start server' tại ($coord)"
        input tap $coord 2>/dev/null
    else
        log "start $uid: không thấy 'Start server' → tap dự phòng"
        input tap 812 265 2>/dev/null
    fi

    if wait_cam_ads 30; then
        log "start $uid: ready"
        write_status "$uid" "ready" "$seq" ""
        return 0
    fi

    log "start $uid: KHÔNG lên sau 30s"
    write_status "$uid" "error" "$seq" "camera không sẵn sàng sau 30s"
    return 1
}

# ---------- Tắt camera ----------
do_stop() { # uid seq
    uid="$1"; seq="$2"
    log "stop $uid"
    am force-stop "$PKG" >> "$LOG" 2>&1
    write_status "$uid" "stopped" "$seq" ""
    return 0
}

# ---------- Vòng lặp chính ----------
log "===== cam-control khởi động (pkg=$PKG port=$PORT) ====="
mkdir -p "$CFROOT/tmp" 2>/dev/null

while true; do
    if [ -f "$CMD_FILE" ]; then
        # #17: mv sang file đang-xử-lý TRƯỚC khi đọc (nguyên tử). Go ghi bằng
        # rename nên nếu mv thành công là file đã hoàn chỉnh; lệnh mới tới
        # trong lúc xử lý sẽ nằm ở CMD_FILE mới, không bị mất.
        WORK="$CMD_FILE.work.$$"
        if mv -f "$CMD_FILE" "$WORK" 2>/dev/null; then
            cmd=$(cat "$WORK" 2>/dev/null)
            rm -f "$WORK" 2>/dev/null

            set -- $cmd
            action="$1"; uid="$2"; seq="$3"

            if ! valid_uid "$uid" || ! valid_seq "$seq"; then
                log "bỏ qua lệnh không hợp lệ: $cmd"
            else
                case "$action" in
                    start) do_start "$uid" "$seq" ;;
                    stop)  do_stop "$uid" "$seq" ;;
                    *)     log "lệnh lạ: $cmd" ;;
                esac
            fi
        fi
    fi
    sleep 1
done
