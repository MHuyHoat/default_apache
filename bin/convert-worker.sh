#!/usr/bin/env bash
# Worker chuyển tài liệu Office -> PDF.
# Chạy ngoài sandbox của Apache (Apache bị systemd chặn /proc nên LibreOffice không chạy được).
# Cài: sudo systemctl enable --now hub-convert
set -u

ROOT="/var/www/root"
QUEUE="$ROOT/storage/convert/queue"
DONE="$ROOT/storage/convert/done"
VIEW="$ROOT/storage/lessons/view"
PROFILE_ROOT="$ROOT/storage/convert/profile"
LOG="$ROOT/storage/convert/worker.log"

mkdir -p "$QUEUE" "$DONE" "$VIEW" "$PROFILE_ROOT"

log() { printf '[%s] %s\n' "$(date '+%F %T')" "$*" >> "$LOG"; }

log "worker started (pid $$)"

while true; do
    JOB="$(find "$QUEUE" -maxdepth 1 -type f -name '*.job' -printf '%T@ %p\n' 2>/dev/null | sort -n | head -1 | cut -d' ' -f2-)"

    if [ -z "${JOB:-}" ]; then
        sleep 2
        continue
    fi

    SRC="$(head -1 "$JOB" 2>/dev/null)"
    BASE="$(basename "$JOB" .job)"

    if [ -n "${SRC:-}" ] && [ -f "$SRC" ]; then
        PROFILE="$PROFILE_ROOT/$BASE"
        mkdir -p "$PROFILE"
        if HOME="$PROFILE_ROOT" timeout 180 /usr/bin/soffice \
                --headless --norestore --nologo --nolockcheck \
                "-env:UserInstallation=file://$PROFILE" \
                --convert-to pdf --outdir "$VIEW" "$SRC" >> "$LOG" 2>&1; then
            log "OK $BASE <- $(basename "$SRC")"
        else
            log "FAIL $BASE <- $(basename "$SRC")"
        fi
        rm -rf "$PROFILE"
    else
        log "SKIP $BASE (source missing: ${SRC:-empty})"
    fi

    mv -f "$JOB" "$DONE/" 2>/dev/null
done
