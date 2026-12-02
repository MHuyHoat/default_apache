#!/usr/bin/env bash
# Bật / tắt DMOJ qua systemd (5 service)
#   bin/dmoj-start.sh [start|stop|restart|status]
set -u
SERVICES="dmoj-events dmoj-celery dmoj-bridged dmoj-site dmoj-judge"

case "${1:-start}" in
    start)
        sudo systemctl start dmoj-events 2>/dev/null
        sudo systemctl start dmoj-celery 2>/dev/null
        sleep 2
        sudo systemctl start dmoj-bridged 2>/dev/null
        sleep 2
        sudo systemctl start dmoj-site 2>/dev/null
        sleep 2
        sudo systemctl start dmoj-judge 2>/dev/null
        ;;
    stop)
        for s in dmoj-judge dmoj-site dmoj-bridged dmoj-celery dmoj-events; do
            sudo systemctl stop "$s" 2>/dev/null
        done
        ;;
    restart)
        "$0" stop; sleep 3; "$0" start
        ;;
esac

echo
for s in $SERVICES; do
    printf '%-16s %s\n' "$s:" "$(systemctl is-active "$s" 2>/dev/null)"
done
echo
echo "DMOJ site: http://127.0.0.1:8081"
