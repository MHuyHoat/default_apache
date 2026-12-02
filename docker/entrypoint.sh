#!/usr/bin/env bash
set -e

cd /var/www/html

echo "[hub] Khởi động hub — Mai Huy Hoạt"

# ---------- Chờ PostgreSQL ----------
if [ -n "${DB_HOST:-}" ]; then
    echo "[hub] Đợi PostgreSQL tại ${DB_HOST}:${DB_PORT:-5432}..."
    for i in $(seq 1 60); do
        if php -r '
            require "config/Database.php";
            try { Database::pdo(); echo "ok"; } catch (Throwable $e) { exit(1); }
        ' >/dev/null 2>&1; then
            echo "[hub] PostgreSQL sẵn sàng."
            break
        fi
        sleep 1
    done
fi

# ---------- Khởi tạo schema + admin ----------
php -r '
require "config/Database.php";
Database::bootstrap();

$count = (int) Database::scalar("SELECT COUNT(*) FROM users", [], 0);
if ($count === 0) {
    $user = getenv("ADMIN_USER") ?: "admin";
    $pass = getenv("ADMIN_PASSWORD") ?: "123";
    Database::insert("users", [
        "username"  => $user,
        "password"  => password_hash($pass, PASSWORD_BCRYPT),
        "full_name" => "Mai Huy Hoạt",
        "role"      => "teacher",
    ]);
    fwrite(STDERR, "[hub] Đã tạo tài khoản giáo viên: {$user}\n");
}
' || echo "[hub] Cảnh báo: chưa khởi tạo được database."

# ---------- Sinh bộ bài DMOJ nếu chưa có ----------
if [ ! -f storage/dmoj/manifest.json ]; then
    echo "[hub] Sinh bộ bài tập DMOJ..."
    python3 bin/generate_dmoj_problems.py 2>&1 | tail -3 || echo "[hub] Cảnh báo: không sinh được bài DMOJ"
fi

# ---------- Quyền ghi ----------
mkdir -p storage/uploads storage/lessons/view storage/dmoj/problems \
         storage/convert/queue storage/convert/done storage/convert/profile
chown -R www-data:www-data storage data 2>/dev/null || true

# ---------- Worker convert Office → PDF (không có systemd trong container) ----------
if [ ! -f /tmp/hub-worker.pid ] || ! kill -0 "$(cat /tmp/hub-worker.pid 2>/dev/null)" 2>/dev/null; then
    su www-data -s /bin/bash -c "/var/www/html/bin/convert-worker.sh" &
    echo $! > /tmp/hub-worker.pid
    echo "[hub] Worker convert đã chạy (pid $(cat /tmp/hub-worker.pid))."
fi

# ---------- Kiểm tra DMOJ judge ----------
if [ -x "$DMOJ_JUDGE_BIN" ]; then
    echo "[hub] DMOJ judge: $DMOJ_JUDGE_BIN"
else
    echo "[hub] Cảnh báo: chưa thấy DMOJ judge tại $DMOJ_JUDGE_BIN"
fi

echo "[hub] Sẵn sàng tại http://localhost:${HTTP_PORT:-80}"

exec "$@"
