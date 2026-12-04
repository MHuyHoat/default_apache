#!/usr/bin/env bash
# Bật / tắt Ollama từ hub admin.
#   bin/ollama-control.sh [start|stop|restart|status]
#
# Vì www-data không thể điều khiển tiến trình Ollama thuộc user khác, thao tác
# được ủy quyền qua sudoers tới helper này; Ollama vẫn chạy bằng chủ repo.
#
# Script chạy Ollama bằng user sở hữu repo để dùng lại ~/.ollama/models.
set -u

OLLAMA_BIN="/usr/local/bin/ollama"
OLLAMA_HOST_ADDR="127.0.0.1:11434"
OLLAMA_USER="$(stat -c %U "$(dirname "$(readlink -f "$0")")/.." 2>/dev/null || echo root)"
OLLAMA_HOME="$(getent passwd "$OLLAMA_USER" | cut -d: -f6)"
LOG_FILE="/var/log/apache2/ollama-hub.log"
START_WAIT=25

api_up() {
    curl -s -o /dev/null --max-time 2 "http://$OLLAMA_HOST_ADDR/api/version" 2>/dev/null
}

run_as_ollama_user() {
    if [ "$(id -un)" = "$OLLAMA_USER" ]; then
        "$@"
    elif [ "$EUID" -eq 0 ]; then
        runuser -u "$OLLAMA_USER" -- "$@"
    else
        echo "Must run as root or $OLLAMA_USER" >&2
        return 1
    fi
}

# PID đang phục vụ cổng 11434 (rỗng nếu chưa chạy).
listener_pid() {
    ss -lptnH "sport = :${OLLAMA_HOST_ADDR##*:}" 2>/dev/null \
        | grep -o 'pid=[0-9]*' | head -1 | cut -d= -f2
}

# Chỉ trả về PID Ollama thuộc đúng user đang nghe cổng dịch vụ.
serve_pids() {
    local pid owner command
    pid="$(listener_pid)"
    [ -n "$pid" ] || return 0

    owner="$(ps -p "$pid" -o user= 2>/dev/null | xargs)"
    command="$(ps -p "$pid" -o args= 2>/dev/null)"
    if [ "$owner" = "$OLLAMA_USER" ] && [ "$command" = "$OLLAMA_BIN serve" ]; then
        echo "$pid"
    fi
}

status() {
    local pid
    pid="$(listener_pid)"
    if api_up; then
        echo "running${pid:+ (pid $pid)}"
        return 0
    fi
    echo "stopped"
    return 1
}

do_start() {
    if api_up; then
        echo "already-running"
        return 0
    fi

    if [ -z "$OLLAMA_HOME" ] || [ ! -x "$OLLAMA_BIN" ]; then
        echo "Ollama user home or executable is unavailable" >&2
        return 1
    fi
    run_as_ollama_user mkdir -p "$OLLAMA_HOME/.ollama" || return 1

    # Tách hẳn khỏi cây tiến trình của Apache: setsid + nohup, chạy bằng
    # OLLAMA_USER để dùng đúng kho model.
    run_as_ollama_user env HOME="$OLLAMA_HOME" OLLAMA_HOST="$OLLAMA_HOST_ADDR" \
        bash -c 'setsid nohup "$1" serve >>"$2" 2>&1 < /dev/null &' \
        _ "$OLLAMA_BIN" "$LOG_FILE" || return 1

    for _ in $(seq 1 $((START_WAIT * 2))); do
        if api_up; then
            echo "started"
            return 0
        fi
        sleep 0.5
    done

    echo "failed"
    echo "--- $LOG_FILE ---" >&2
    tail -n 15 "$LOG_FILE" >&2 2>/dev/null
    return 1
}

do_stop() {
    if ! api_up && [ -z "$(serve_pids)" ]; then
        echo "already-stopped"
        return 0
    fi

    # Dừng êm trước để Ollama kịp đóng file model.
    local pid
    for pid in $(serve_pids); do
        kill -TERM "$pid" 2>/dev/null || true
    done

    for _ in $(seq 1 20); do
        [ -z "$(serve_pids)" ] && break
        sleep 0.5
    done

    # Còn sống thì kill cứng.
    for pid in $(serve_pids); do
        kill -KILL "$pid" 2>/dev/null || true
    done

    sleep 0.7

    if api_up; then
        echo "failed"
        return 1
    fi
    echo "stopped"
    return 0
}

case "${1:-status}" in
    start)   do_start ;;
    stop)    do_stop ;;
    restart) do_stop >/dev/null; do_start ;;
    status)  status ;;
    *)
        echo "usage: $0 [start|stop|restart|status]" >&2
        exit 2
        ;;
esac
