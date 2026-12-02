#!/usr/bin/env bash
# ============================================================
#  Cài đặt DMOJ site + judge vào thư mục dự án: dmoj/
#  Chạy 1 lần sau khi đã cài gói hệ thống (xem docs/PROJECT.md)
#
#    sudo bin/dmoj-setup.sh
#
#  Kết quả:
#    dmoj/site/          - Django site (github.com/DMOJ/site)
#    dmoj/site-venv/     - virtualenv Python 3.11 cho site
#    dmoj/judge-server/  - judge (github.com/DMOJ/judge-server)
#    dmoj/judge.yml      - cấu hình judge
#    dmoj/media,static,logs,run
# ============================================================
set -euo pipefail

ROOT="/var/www/root"
DMOJ="$ROOT/dmoj"
VENV="$DMOJ/site-venv"
JUDGE_VENV="$DMOJ/judge-server/venv"
USER_NAME="dmoj-judge"

echo "==> Kiểm tra user $USER_NAME"
id -u "$USER_NAME" >/dev/null 2>&1 || useradd -r -m -d /home/$USER_NAME -s /bin/bash "$USER_NAME"

mkdir -p "$DMOJ"/{media,static,logs,run}
chown -R "$USER_NAME:$USER_NAME" "$DMOJ"

# ---------- 1. Clone site ----------
if [ ! -d "$DMOJ/site/.git" ]; then
    echo "==> Clone DMOJ site"
    sudo -u "$USER_NAME" git clone --depth 1 https://github.com/DMOJ/site.git "$DMOJ/site"
    sudo -u "$USER_NAME" git -C "$DMOJ/site" submodule update --init --recursive
else
    echo "==> DMOJ site đã có"
fi

# ---------- 2. Virtualenv + requirements ----------
if [ ! -x "$VENV/bin/python" ]; then
    echo "==> Tạo virtualenv Python 3.11"
    sudo -u "$USER_NAME" python3.11 -m venv "$VENV"
    sudo -u "$USER_NAME" "$VENV/bin/pip" install -q --upgrade pip setuptools wheel
    echo "==> Cài dependencies (mất vài phút)"
    sudo -u "$USER_NAME" "$VENV/bin/pip" install -q -r "$DMOJ/site/requirements.txt"
    # Bổ sung driver PostgreSQL + redis nếu chưa có
    sudo -u "$USER_NAME" "$VENV/bin/pip" install -q "psycopg[binary]" redis pymysql mysqlclient
fi

# ---------- 3. Clone judge-server ----------
if [ ! -d "$DMOJ/judge-server/.git" ]; then
    echo "==> Clone DMOJ judge-server"
    sudo -u "$USER_NAME" git clone --depth 1 https://github.com/DMOJ/judge-server.git "$DMOJ/judge-server"
    sudo -u "$USER_NAME" python3.11 -m venv "$JUDGE_VENV"
    sudo -u "$USER_NAME" "$JUDGE_VENV/bin/pip" install -q -e "$DMOJ/judge-server"
fi

# ---------- 4. Cấu hình judge ----------
cat > "$DMOJ/judge.yml" <<'YML'
id: hub
key: hub-local-key-2026
problem_storage_globs:
  - /var/www/root/storage/dmoj/problems/*
runtime:
  python3: /usr/bin/python3
  g++: /usr/bin/g++
  gcc: /usr/bin/gcc
YML
chown "$USER_NAME:$USER_NAME" "$DMOJ/judge.yml"
chmod 644 "$DMOJ/judge.yml"

# ---------- 5. Database ----------
echo "==> Kiểm tra database dmoj"
if ! sudo -u postgres psql -tAc "SELECT 1 FROM pg_database WHERE datname='dmoj'" | grep -q 1; then
    sudo -u postgres psql -c "CREATE ROLE dmoj LOGIN PASSWORD 'dmoj_secure_2026';" || true
    sudo -u postgres createdb -O dmoj dmoj
    sudo -u postgres psql -d dmoj -c "GRANT ALL ON SCHEMA public TO dmoj;"
fi

# ---------- 6. Build style + static ----------
echo "==> Build CSS và collectstatic"
sudo -u "$USER_NAME" PATH="$PATH" bash -c "cd '$DMOJ/site' && ./make_style.sh" || true
sudo -u "$USER_NAME" bash -c "cd '$DMOJ/site' && '$VENV/bin/python' manage.py compilejsi18n" || true
sudo -u "$USER_NAME" bash -c "cd '$DMOJ/site' && '$VENV/bin/python' manage.py collectstatic --noinput" || true

echo
echo "==============================================="
echo " Cài đặt xong. Bước tiếp theo:"
echo "   cd $DMOJ/site"
echo "   sudo -u $USER_NAME $VENV/bin/python manage.py migrate"
echo "   sudo -u $USER_NAME $VENV/bin/python manage.py import_hub_problems"
echo "   sudo -u $USER_NAME $VENV/bin/python manage.py attach_hub_data"
echo "   sudo -u $USER_NAME $VENV/bin/python manage.py addjudge hub hub-local-key-2026"
echo
echo " Sau đó bật: sudo bin/dmoj-start.sh"
echo "==============================================="
