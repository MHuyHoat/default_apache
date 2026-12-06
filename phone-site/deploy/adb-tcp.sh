#!/system/bin/sh
# Chỉ bật ADB TCP (5555) KHI đã có interface Tailscale, và chặn 5555 ngoài
# tailnet. Nếu chưa cài/đăng nhập Tailscale → không làm gì (an toàn).
# Cài: cp vào /data/adb/service.d/adb-tcp.sh, chmod 755.

LOG=/data/local/adb-tcp.log
log() { echo "[adb-tcp $(date '+%F %T')] $*" >> "$LOG" 2>/dev/null; }

# Cổng an toàn: chỉ bật khi có flag. Tránh reboot tự mở 5555 khi PC chưa vào
# tailnet (sẽ mất ADB USB mà không kết nối được).
if [ ! -f /data/local/adb-tcp.enable ]; then
    log "chưa có /data/local/adb-tcp.enable — không bật ADB TCP"
    exit 0
fi

IFACE=""
i=0
while [ $i -lt 90 ]; do
    # Android VpnService có thể đổi tên tun0 → tun1 → tun2 sau mỗi lần reconnect.
    for x in tun0 tun1 tun2 tun3 tun4 tun5 tun6 tun7 tun8 tun9 tailscale0; do
        if ip link show "$x" >/dev/null 2>&1; then IFACE="$x"; break; fi
    done
    [ -n "$IFACE" ] && break
    sleep 2
    i=$((i+1))
done

if [ -z "$IFACE" ]; then
    log "không thấy interface Tailscale — KHÔNG bật ADB TCP"
    exit 0
fi

setprop service.adb.tcp.port 5555
stop adbd
start adbd
log "adbd TCP 5555, chỉ cho interface $IFACE"

if command -v iptables >/dev/null 2>&1; then
    # Rule dùng wildcard tun+ để không chết khi interface đổi tun1→tun2.
    iptables -C INPUT -p tcp --dport 5555 ! -i "tun+" -j DROP 2>/dev/null || \
        iptables -I INPUT -p tcp --dport 5555 ! -i "tun+" -j DROP
fi
if command -v ip6tables >/dev/null 2>&1; then
    ip6tables -C INPUT -p tcp --dport 5555 ! -i "tun+" -j DROP 2>/dev/null || \
        ip6tables -I INPUT -p tcp --dport 5555 ! -i "tun+" -j DROP
fi
