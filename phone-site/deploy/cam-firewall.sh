#!/system/bin/sh
# Chặn cổng IP Webcam (8082) khỏi LAN/Internet; chỉ cho loopback.
# Go proxy trong chroot nối 127.0.0.1:8082, cloudflared không cần 8082.
# Cài: cp vào /data/adb/service.d/cam-firewall.sh, chmod 755.

PORT="${CAM_PORT:-8082}"

# Chờ một chút để iptables/network sẵn sàng sau boot.
i=0
while [ $i -lt 15 ]; do
    ip link show lo >/dev/null 2>&1 && break
    sleep 2
    i=$((i+1))
done

if command -v iptables >/dev/null 2>&1; then
    iptables -C INPUT -p tcp --dport "$PORT" ! -i lo -j DROP 2>/dev/null || \
        iptables -I INPUT -p tcp --dport "$PORT" ! -i lo -j DROP
fi

if command -v ip6tables >/dev/null 2>&1; then
    ip6tables -C INPUT -p tcp --dport "$PORT" ! -i lo -j DROP 2>/dev/null || \
        ip6tables -I INPUT -p tcp --dport "$PORT" ! -i lo -j DROP
fi

echo "[cam-firewall $(date '+%F %T')] port $PORT: chỉ loopback" >> /data/local/cam-firewall.log
