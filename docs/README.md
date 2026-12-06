# Hub Giáo viên Tin học — Mai Huy Hoạt

Website portfolio + hệ thống quản lý dạy học cá nhân: quản lý lớp & học sinh, nhập điểm từ Excel,
nộp bài theo kỳ thi, tài liệu buổi học (xem PDF/Word online), trợ lý AI nội bộ với RAG + GraphRAG.

**Chấm code không tự viết** — hub tích hợp **DMOJ** (site + judge-server chính thức, AGPL-3.0)
cài ngay trong thư mục `dmoj/`. Học sinh bấm nút sang DMOJ để làm bài; hub chỉ làm
cổng vào, thống kê và bảng điều khiển bật/tắt service.

**Stack:** PHP 8.5 thuần (MVC tự viết) · PostgreSQL 18 + pgvector · Ollama · DMOJ · Apache hoặc Docker

---

## 0. Kiến trúc 2 hệ thống

```
┌───────────── HUB (repo này, :81) ─────────┐
│  Apache + PHP 8.5                        │
│  index.php → Controller → Service → Repo │
│         │           │           │        │
│    PostgreSQL    Ollama     LibreOffice  │
│    (+pgvector)   (RAG)      (Word→PDF)   │
└──────────────┬───────────────────────────┘
               │ ① link sang DMOJ
               │ ② SELECT từ DB "dmoj" (thống kê)
               │ ③ sudo systemctl bật/tắt
               ▼
┌────────── DMOJ (dmoj/, :8081) ───────────┐
│  dmoj-site   Django + Celery queue       │
│  dmoj-bridged  cầu nối site ↔ judge      │
│  dmoj-judge  sandbox seccomp chấm code   │
│  PostgreSQL DB "dmoj"                    │
└──────────────────────────────────────────┘
```

| Thành phần | Trách nhiệm |
|---|---|
| **Hub** | Lớp, học sinh, điểm, tài liệu, blog, AI, thống kê, cấp tài khoản DMOJ |
| **DMOJ site** | Làm bài, nộp bài, chấm, xếp hạng, tổ chức cuộc thi |
| **DMOJ judge** | Chạy code trong sandbox, so test, trả kết quả |

**Hub KHÔNG chấm code.** Trang `/dmoj` trong hub chỉ công bố danh sách bài + nút
**"Vào luyện code ngay"** trỏ sang DMOJ site. Trang `/dmoj/{code}` trả `302` sang DMOJ.

---

## 1. Tính năng

### Công khai (học sinh, phụ huynh, nhà tuyển dụng)

| Trang | Đường dẫn | Mô tả |
|---|---|---|
| Trang chủ | `/` | Giới thiệu, số liệu hub, kỳ thi đang mở, tài nguyên, thành tích |
| CV | `/cv` | Bản CV in được + tải PDF/Word |
| Kho tài nguyên | `/tai-nguyen` | Website, công cụ, tài liệu; lọc theo nhóm, đếm lượt mở |
| Nộp bài | `/ky-thi`, `/ky-thi/{id}` | Nộp nhiều tệp theo kỳ thi, có hạn nộp |
| Tài liệu buổi học | `/bai-giang`, `/bai-giang/{id}/xem` | Tài liệu theo buổi, xem PDF online, tải bản gốc |
| **Luyện code công khai** | `/judge`, `/judge/{code}` | Chấm Python ngay trên hub, **không cần đăng nhập** (sandbox bwrap) |
| Luyện code có tài khoản | `/dmoj` | 119 bài theo 10 chủ đề, thống kê, bảng xếp hạng; nút sang DMOJ |
| Chi tiết bài | `/dmoj/{code}` | `302` sang DMOJ site — nơi thực sự làm bài & chấm |
| Bảng xếp hạng | `/dmoj/leaderboard` | Đọc trực tiếp DB DMOJ, tính điểm AC |
| Bài nộp gần đây | `/dmoj/submissions` | 50 bài nộp mới nhất từ DMOJ |
| Ôn tập trắc nghiệm | `/on-tap` | Quiz tự chấm, xem giải thích ngay, theo dõi điểm |
| Thời khoá biểu | `/thoi-khoa-bieu` | Lịch học theo tuần 7 ngày |
| Lịch thi | `/lich-thi` | Kỳ thi sắp tới + đã diễn ra |
| Tra cứu chứng nhận | `/chung-nhan?code=...` | Kiểm tra tính xác thực của chứng nhận số |
| Góc học tập | `/blog`, `/blog/{slug}` | Bài viết kỹ thuật / sư phạm |
| **Trợ lý học tập (widget)** | nút nổi góc dưới phải | Hỏi đáp **chỉ dựa trên tài liệu** (RAG), không cần đăng nhập |

### Chỉ giáo viên (đăng nhập `/admin/login`)

| Khu vực | Đường dẫn | Mô tả |
|---|---|---|
| Tổng quan | `/admin` | Số liệu, bài chờ chấm |
| Bài nộp | `/admin/submissions` | Chấm điểm, nhận xét, tải ZIP |
| Kỳ thi | `/admin/contests` | Tạo/sửa, hạn nộp, đóng/mở |
| Học sinh | `/admin/students` | Cấp tài khoản hub + DMOJ, import Excel, reset MK, xuất CSV |
| Điểm | `/admin/grades` | Đầu điểm, nhập từ Excel (tự map học sinh), báo cáo lớp |
| **Máy chủ DMOJ** | `/admin/dmoj` | Bật/tắt 4 service, xem judge online, thống kê, đồng bộ bài & tài khoản |
| Lớp học | `/admin/classes` | Danh sách lớp, sĩ số, phòng |
| Thời khoá biểu | `/admin/timetable` | Xếp tiết theo tuần |
| Điểm danh | `/admin/attendance` | Điểm danh theo lớp/buổi + tổng hợp tỉ lệ |
| Lịch thi | `/admin/exams` | Công bố lịch thi |
| Ngân hàng câu hỏi | `/admin/questions` | Câu hỏi trắc nghiệm theo chủ đề/độ khó |
| Chứng nhận số | `/admin/certificates` | Cấp mã chứng nhận để phụ huynh tra cứu |
| Tài nguyên | `/admin/resources` | Kho tài nguyên |
| Thành tích | `/admin/achievements` | Bảng vàng |
| Tài liệu buổi học | `/admin/lessons` | Tạo buổi, tải nhiều tệp (tự chuyển PDF) |
| Bài viết | `/admin/posts` | Blog |
| Trợ lý AI | `/admin/ai` | Bật/tắt Ollama, chọn model, bảng giá, kho tri thức |
| Thống kê AI | `/admin/ai/stats` | Token, chi phí theo ngày/model |
| Phân quyền | `/admin/access` | Công khai hay chỉ giáo viên |
| **Cài đặt** | `/admin/settings` | Tên miền hub/DMOJ, WebSocket realtime, liên kết website & tool ngoài |
| **Trợ lý AI** | `/admin/ai/chat` | Chat, đọc tệp, tạo Word/PowerPoint, sửa slide trực tiếp |
| **Công việc** | `/admin/tasks` | Nhập bằng câu nói, AI hiểu → tạo việc, nhắc qua email/Telegram |

### Trợ lý AI (`/ai` — chỉ giáo viên)

- Chat giữ ngữ cảnh 10 lượt gần nhất.
- **RAG**: chunk → embed `nomic-embed-text` (768 chiều) → `pgvector` cosine → trích `[Nguồn N]`.
- **GraphRAG**: LLM trích thực thể/quan hệ → `ai_entities` / `ai_relations` → mở rộng ngữ cảnh theo đồ thị.
- **Thống kê**: token vào/ra, thời gian, chi phí theo bảng giá từng model.
- **Bật/tắt service từ web** (`ollama serve` / dừng).

---

## 2. Yêu cầu

| Thành phần | Phiên bản | Ghi chú |
|---|---|---|
| PHP | ≥ 8.2 (test 8.5) | `pdo_pgsql`, `gd`, `zip`, `mbstring`, `curl` |
| PostgreSQL | ≥ 15 (test 18) | extension `vector` (pgvector ≥ 0.7) |
| Ollama | mới nhất | model chat + `nomic-embed-text` |
| LibreOffice | bất kỳ | chuyển Office → PDF |
| Python | 3.11 | chạy DMOJ site + judge (venv riêng) |
| Node.js + npm | ≥ 18 | biên dịch style DMOJ (`sass`, `postcss-cli`) |
| Redis | ≥ 6 | hàng đợi Celery của DMOJ |
| gcc/g++ | bất kỳ | executor C/C++ của DMOJ |
| git | bất kỳ | clone DMOJ site + judge |

---

## 3. Cài trên Ubuntu/Debian

### 3.1 Gói hệ thống

```bash
sudo apt update
sudo apt install -y \
    php8.5 php8.5-cli php8.5-pgsql php8.5-gd php8.5-zip php8.5-mbstring php8.5-curl \
    apache2 libapache2-mod-php8.5 \
    postgresql postgresql-18-pgvector \
    libreoffice-writer libreoffice-calc libreoffice-impress \
    python3.11 python3.11-venv python3.11-dev build-essential \
    redis-server git curl unzip \
    gcc g++ make

# Công cụ biên dịch style của DMOJ
sudo npm install -g sass postcss-cli autoprefixer
```

### 3.2 Cơ sở dữ liệu

```bash
sudo -u postgres psql -c "CREATE ROLE hub_app LOGIN PASSWORD 'doi_mat_khau_nay';"
sudo -u postgres createdb -O hub_app hub
sudo -u postgres psql -d hub -c "CREATE EXTENSION IF NOT EXISTS vector;"
```

Schema tự tạo ở lần chạy đầu (`Database::bootstrap()`), hoặc thủ công:

```bash
psql "postgresql://hub_app:mat_khau@127.0.0.1:5432/hub" -f config/schema_pg.sql
```

### 3.3 Biến môi trường

```env
DB_HOST=127.0.0.1
DB_PORT=5432
DB_NAME=hub
DB_USER=hub_app
DB_PASSWORD=doi_mat_khau_nay
OLLAMA_HOST=http://127.0.0.1:11434
ADMIN_USER=admin
ADMIN_PASSWORD=mat_khau_manh
APP_DEBUG=0
```

### 3.4 Ollama + model

```bash
curl -fsSL https://ollama.com/install.sh | sh
ollama pull qwen2.5-coder:7b     # chat chính
ollama pull qwen2.5-coder:1.5b   # chat nhanh
ollama pull nomic-embed-text     # BẮT BUỘC cho RAG
```

### 3.5 Quyền thư mục

```bash
sudo chown -R www-data:www-data data storage
sudo chmod -R 775 data storage
```

### 3.6 Worker chuyển Office → PDF

Apache bị systemd chặn `/proc` nên LibreOffice không chạy được trong request → cần worker ngoài:

```bash
sudo systemctl enable --now hub-convert
```

Unit mẫu:

```ini
[Unit]
Description=Hub convert worker (Office -> PDF)
After=network.target

[Service]
Type=simple
User=www-data
Group=www-data
ExecStart=/var/www/root/bin/convert-worker.sh
Restart=always
RestartSec=3
PrivateTmp=no

[Install]
WantedBy=multi-user.target
```

Log: `storage/convert/worker.log`

### 3.7 Apache VirtualHost

```apache
<VirtualHost *:80>
    DocumentRoot /var/www/root
    <Directory /var/www/root>
        Options FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```

### 3.8 Tạo tài khoản giáo viên

```bash
php -r '
require "config/Database.php";
Database::bootstrap();
if ((int) Database::scalar("SELECT COUNT(*) FROM users", [], 0) === 0) {
    Database::insert("users", [
        "username"  => "admin",
        "password"  => password_hash("mat_khau_manh", PASSWORD_BCRYPT),
        "full_name" => "Mai Huy Hoạt",
        "role"      => "teacher",
    ]);
    echo "Đã tạo tài khoản admin\n";
}
'
```

### 3.9 Cài DMOJ (site + judge)

DMOJ nằm **trong thư mục dự án** (`dmoj/`) nhưng chạy **độc lập** với hub: database riêng,
venv riêng, user hệ thống riêng, port riêng.

**Bước 1 — clone source**

```bash
cd /var/www/root
sudo bin/dmoj-setup.sh
```

Script sẽ:

| Việc | Kết quả |
|---|---|
| Clone `DMOJ/site` → `dmoj/site` | Django app |
| Clone `DMOJ/judge-server` → `dmoj/judge-server` | Bộ chấm |
| `git submodule update --init --recursive` | `resources/libs` cho frontend |
| Tạo venv Python 3.11 → `dmoj/site-venv` | Cô lập dependency |
| `pip install -r requirements.txt` | Django 4.2, Celery, psycopg2… |
| Tạo user hệ thống `dmoj-judge` | Chạy judge không phải root |
| Tạo `dmoj/media`, `dmoj/static`, `dmoj/logs`, `dmoj/run` | Thư mục ghi |

**Bước 2 — database riêng**

```bash
sudo -u postgres psql -c "CREATE ROLE dmoj LOGIN PASSWORD 'dmoj_secure_2026';"
sudo -u postgres createdb -O dmoj dmoj
```

**Bước 3 — cấu hình**

`dmoj/site/dmoj/local_settings.py`:

```python
DATABASES = {
    'default': {
        'ENGINE': 'django.db.backends.postgresql',
        'NAME': 'dmoj', 'USER': 'dmoj', 'PASSWORD': 'dmoj_secure_2026',
        'HOST': '127.0.0.1', 'PORT': '5432',
        'ATOMIC_REQUESTS': True,
    }
}
SECRET_KEY = '<chuỗi ngẫu nhiên>'
SITE_NAME = 'Luyện code — Newton 5'
LANGUAGE_CODE = 'en'          # DMOJ không có locale 'vi' cho jsi18n
STATICFILES_FINDERS = (
    'django.contrib.staticfiles.finders.FileSystemFinder',
    'django.contrib.staticfiles.finders.AppDirectoriesFinder',
    'compressor.finders.CompressorFinder',
)
COMPRESS_ENABLED = False       # tránh lỗi offline compress
ALLOWED_HOSTS = ['*']
```

`dmoj/judge.yml` — **runtime phải phẳng**, không lồng dict:

```yaml
id: hub
key: hub-local-key-2026
problem_storage_globs:
  - /var/www/root/storage/dmoj/problems/*
runtime:
  python3: /usr/bin/python3
  g++: /usr/bin/g++
  gcc: /usr/bin/gcc
extra_fs: {}
```

**Bước 4 — migrate + nạp 119 bài**

```bash
cd /var/www/root/dmoj/site

# 4.1 Schema
sudo -u dmoj-judge ../site-venv/bin/python manage.py migrate

# 4.2 Biên dịch style (script shell, KHÔNG phải manage.py)
sudo -u dmoj-judge ./make_style.sh

# 4.3 Static + i18n
sudo -u dmoj-judge ../site-venv/bin/python manage.py collectstatic --noinput
sudo -u dmoj-judge ../site-venv/bin/python manage.py compilejsi18n

# 4.4 Nạp 119 bài từ storage/dmoj/problems
sudo -u dmoj-judge ../site-venv/bin/python manage.py import_hub_problems
sudo -u dmoj-judge ../site-venv/bin/python manage.py attach_hub_data

# 4.5 Judge kết nối site + tài khoản quản trị
sudo -u dmoj-judge ../site-venv/bin/python manage.py addjudge hub hub-local-key-2026
sudo -u dmoj-judge ../site-venv/bin/python manage.py createsuperuser --username admin
```

> `make_style.sh` cần `sass`, `postcss-cli`, `autoprefixer` cài **global** qua npm.
> Nếu thiếu, site vẫn chạy nhưng giao diện sẽ mất style.

**Bước 5 — 4 systemd service**

| Service | Vai trò | Cổng |
|---|---|---|
| `dmoj-bridged` | Cầu nối site ↔ judge (`runbridged`) | 9998/9999 |
| `dmoj-site` | Django `runserver` | 8081 |
| `dmoj-celery` | Worker hàng đợi (Redis) | — |
| `dmoj-judge` | Sandbox chấm code | outbound |

Tất cả chạy dưới user `dmoj-judge`, không phải root.
**Quan trọng:** phải `ProtectSystem=false` + `PrivateTmp=false`, nếu không judge
không tạo được sandbox và site không ghi được file.

```bash
sudo tee /etc/systemd/system/dmoj-bridged.service > /dev/null <<'EOF'
[Unit]
Description=DMOJ Bridged (site <-> judge)
After=network.target postgresql.service redis-server.service

[Service]
Type=simple
User=dmoj-judge
Group=dmoj-judge
WorkingDirectory=/var/www/root/dmoj/site
ExecStart=/var/www/root/dmoj/site-venv/bin/python manage.py runbridged
Restart=on-failure
RestartSec=5
StandardOutput=append:/var/www/root/dmoj/logs/bridged.log
StandardError=append:/var/www/root/dmoj/logs/bridged.log

[Install]
WantedBy=multi-user.target
EOF

sudo tee /etc/systemd/system/dmoj-site.service > /dev/null <<'EOF'
[Unit]
Description=DMOJ Django Site (runserver)
After=network.target postgresql.service redis-server.service dmoj-bridged.service
Requires=dmoj-bridged.service

[Service]
Type=simple
User=dmoj-judge
Group=dmoj-judge
WorkingDirectory=/var/www/root/dmoj/site
ExecStart=/var/www/root/dmoj/site-venv/bin/python manage.py runserver 127.0.0.1:8081 --noreload
Restart=on-failure
RestartSec=5
StandardOutput=append:/var/www/root/dmoj/logs/site.log
StandardError=append:/var/www/root/dmoj/logs/site.log

[Install]
WantedBy=multi-user.target
EOF

sudo tee /etc/systemd/system/dmoj-celery.service > /dev/null <<'EOF'
[Unit]
Description=DMOJ Celery Worker
After=network.target postgresql.service redis-server.service

[Service]
Type=simple
User=dmoj-judge
Group=dmoj-judge
WorkingDirectory=/var/www/root/dmoj/site
Environment=DJANGO_SETTINGS_MODULE=dmoj.settings
ExecStart=/var/www/root/dmoj/site-venv/bin/celery -A dmoj worker -l info --concurrency=4
Restart=on-failure
RestartSec=10
StandardOutput=append:/var/www/root/dmoj/logs/celery.log
StandardError=append:/var/www/root/dmoj/logs/celery.log
ProtectSystem=false
ProtectHome=false
PrivateTmp=false

[Install]
WantedBy=multi-user.target
EOF

sudo tee /etc/systemd/system/dmoj-judge.service > /dev/null <<'EOF'
[Unit]
Description=DMOJ Judge Server
After=network.target dmoj-bridged.service
Requires=dmoj-bridged.service

[Service]
Type=simple
User=dmoj-judge
Group=dmoj-judge
WorkingDirectory=/var/www/root/dmoj
ExecStart=/var/www/root/dmoj/judge-server/venv/bin/dmoj \
          -c /var/www/root/dmoj/judge.yml \
          127.0.0.1 hub hub-local-key-2026
Restart=always
RestartSec=10
StandardOutput=append:/var/www/root/dmoj/logs/judge.log
StandardError=append:/var/www/root/dmoj/logs/judge.log
ProtectSystem=false
ProtectHome=false
PrivateTmp=false

[Install]
WantedBy=multi-user.target
EOF

# Nới lỏng bảo vệ cho site (DMOJ cần ghi media/static + tạo sandbox)
sudo mkdir -p /etc/systemd/system/dmoj-site.service.d
sudo tee /etc/systemd/system/dmoj-site.service.d/override.conf > /dev/null <<'EOF'
[Service]
ProtectSystem=false
ProtectHome=false
PrivateTmp=false
ReadWritePaths=/var/www/root/dmoj /var/www/root/storage
EOF

sudo chown -R dmoj-judge:dmoj-judge /var/www/root/dmoj
sudo systemctl daemon-reload
sudo bin/dmoj-start.sh          # bật cả 4
sudo bin/dmoj-start.sh status   # kiểm tra
```

Log từng service: `dmoj/logs/{site,bridged,celery,judge}.log`.

**Bước 6 — cấp quyền cho hub bật/tắt từ web**

```bash
sudo tee /etc/sudoers.d/hub-dmoj > /dev/null <<'EOF'
# Cho phép www-data bật/tắt DMOJ từ hub admin
www-data ALL=(root) NOPASSWD: /usr/bin/systemctl start dmoj-bridged dmoj-site dmoj-judge
www-data ALL=(root) NOPASSWD: /usr/bin/systemctl stop dmoj-bridged dmoj-site dmoj-judge
www-data ALL=(root) NOPASSWD: /usr/bin/systemctl stop dmoj-judge dmoj-site dmoj-bridged
www-data ALL=(root) NOPASSWD: /usr/bin/systemctl is-active *
www-data ALL=(root) NOPASSWD: /var/www/root/bin/dmoj-start.sh
EOF
sudo chmod 440 /etc/sudoers.d/hub-dmoj
sudo visudo -c
```

> Lệnh `systemctl` phải khớp **đúng thứ tự tham số** đã khai báo, nếu không sudo sẽ từ chối.
> Đây là lý do có 3 dòng start/stop với thứ tự khác nhau (tắt judge trước, bật judge sau).

**Bước 7 — hub trỏ sang DMOJ** (`.env`)

```env
DMOJ_SITE_URL=http://127.0.0.1:8081
DMOJ_DB_HOST=127.0.0.1
DMOJ_DB_PORT=5432
DMOJ_DB_NAME=dmoj
DMOJ_DB_USER=dmoj
DMOJ_DB_PASSWORD=dmoj_secure_2026
```

> Hub chỉ **SELECT** trên DB `dmoj`. Việc ghi (tạo tài khoản) đi qua Django ORM
> trong `DmojSiteService::createOrUpdateUser()`.

**Bước 8 — kiểm tra end-to-end**

```bash
curl -s -o /dev/null -w 'DMOJ: %{http_code}\n' http://127.0.0.1:8081/
# Nộp thử 1 bài, xem điểm tại http://127.0.0.1:8081/submission/<id>
```

---

### 3.9.1 Realtime trạng thái chấm

DMOJ mặc định **tắt** đẩy sự kiện (`EVENT_DAEMON_USE = False`), nên trang
`/submission/<id>` chỉ hiện kết quả sau khi F5. Để học sinh thấy từng test
được chấm ngay lập tức cần bật **event daemon**.

**Kiến trúc:**

```
dmoj-bridged ──chấm từng test──► event.post('sub_<hash>', {type:'test-case'})
                                        │ ws://127.0.0.1:9997/
                                        ▼
                              dmoj-events (Node.js daemon)
                                        │ ws://127.0.0.1:9996/
                                        ▼
                              Trình duyệt (EventReceiver trong event.js)
                                        │ gọi AJAX
                                        ▼
                              GET /submission/<id>/testcases/  → cập nhật bảng test
```

**Cài đặt:**

```bash
cd dmoj/site/websocket
sudo -u dmoj-judge npm install ws simplesets qu
sudo -u dmoj-judge cp config.js.example config.js   # hoặc tạo mới
sudo -u dmoj-judge ../site-venv/bin/pip install websocket-client
```

`websocket/config.js`:

```js
module.exports = {
    get_host: '127.0.0.1',   get_port: 9996,   // trình duyệt kết nối
    post_host: '127.0.0.1',  post_port: 9997,  // Django post sự kiện
    http_host: '127.0.0.1',  http_port: 9995,  // long-poll dự phòng
    long_poll_timeout: 60000,
    max_queue: 50,
};
```

> **Port 9998/9999 đã bị `dmoj-bridged` dùng** (`BRIDGED_DJANGO_ADDRESS`,
> `BRIDGED_JUDGE_ADDRESS`) — đừng chọn trùng.

`dmoj/site/dmoj/local_settings.py`:

```python
EVENT_DAEMON_USE = True
EVENT_DAEMON_POST = 'ws://127.0.0.1:9997/'
EVENT_DAEMON_GET = os.environ.get('DMOJ_EVENT_WS_URL', 'ws://127.0.0.1:9996/')
EVENT_DAEMON_POLL = os.environ.get('DMOJ_EVENT_POLL_URL', 'http://127.0.0.1:9995/channels/')
EVENT_DAEMON_KEY = None
```

**Khi chạy HTTPS thật** (trình duyệt không cho `ws://` từ trang `https://`),
đặt biến môi trường cho `dmoj-site` và `dmoj-events`:

```env
DMOJ_EVENT_WS_URL=wss://code.maihuyhoat.io.vn/ws/
DMOJ_EVENT_POLL_URL=https://code.maihuyhoat.io.vn/channels/
```

**Kiểm chứng:**

```bash
# phải trả "realtime enabled: True"
cd dmoj/site
sudo -u dmoj-judge ../site-venv/bin/python manage.py shell -c \
  "from judge import event_poster as e; print('realtime enabled:', e.real)"
```

Sau đó nộp 1 bài và xem trang `/submission/<id>`: bảng test tự cập nhật
`processing → compile-message → grading-begin → test-case × N → grading-end`.

### 3.10 Dữ liệu mẫu (tuỳ chọn)

```bash
sudo -u www-data php bin/seed.php
```

Nạp thành tích theo CV, kho tài nguyên, 6 bài viết, kỳ thi mẫu và 5 bài tập chấm code.
Chạy lại nhiều lần an toàn (bỏ qua bản ghi đã có).

---

### 3.11 Cài đặt tên miền & tích hợp ngoài (`/admin/settings`)

Khi triển khai online, hub và DMOJ thường ở **hai tên miền khác nhau**:

| Hệ thống | Ví dụ |
|---|---|
| Hub | `https://maihuyhoat.io.vn` |
| DMOJ | `https://code.maihuyhoat.io.vn` |

Vào `/admin/settings` khai báo:

| Trường | Ý nghĩa | Ví dụ |
|---|---|---|
| Tên website | Hiển thị ở tiêu đề | `Mai Huy Hoạt` |
| Tên miền hub | URL công khai của hub | `https://maihuyhoat.io.vn` |
| Tên miền DMOJ | Nơi học sinh làm bài | `https://code.maihuyhoat.io.vn` |
| WebSocket realtime | Endpoint đẩy trạng thái chấm | `wss://code.maihuyhoat.io.vn/ws/` |
| Long-poll dự phòng | Khi trình duyệt chặn WS | `https://code.maihuyhoat.io.vn/channels/` |

Giá trị lưu vào bảng `settings` nên **đổi được ngay**, không cần sửa `.env` hay
restart Apache. `DmojSiteService::siteUrl()` đọc từ đây trước, rồi mới tới biến
môi trường `DMOJ_SITE_URL`.

> **Quan trọng:** health-check (`siteResponding()`) luôn ping
> `http://127.0.0.1:8081` qua `DMOJ_INTERNAL_URL`, **không** dùng tên miền công
> khai — nếu không, hub sẽ gọi vòng ra CDN/internet rồi báo "site đã dừng" sai.

#### Tích hợp website & tool bên ngoài

Cùng trang `/admin/settings`, mục **Tích hợp website & tool bên ngoài** cho phép
thêm link tới hệ thống khác mà không cần sửa code:

| Trường | Ghi chú |
|---|---|
| Tên hiển thị | `Luyện code DMOJ` |
| URL | Tự thêm `https://` nếu thiếu |
| Icon | Lớp Font Awesome, VD `fa-solid fa-code` |
| Vị trí menu | **Menu chính** (nav hub) / Chỉ admin / Ẩn |
| Thứ tự | Số nhỏ hiện trước |
| Đang bật | Tắt để ẩn mà không xoá |
| Mở tab mới | Khuyến nghị bật cho hệ thống ngoài |

Bảng `integrations` lưu cấu hình; nav của hub (`view/layout.php`) tự render các
link có `menu_group = 'main'` và `is_active = 1`, bỏ qua link trùng với menu mặc
định. Liên kết `is_builtin = 1` (DMOJ, GitHub) không xoá được — chỉ tắt.

#### Trình soạn thảo bài viết (TinyMCE)

`/admin/posts` dùng **TinyMCE 7** (self-hosted trong
`assets/js/vendor/tinymce/`, không phụ thuộc CDN) với gói tiếng Việt:

| Chức năng | Ghi chú |
|---|---|
| Định dạng | đậm, nghiêng, gạch chân, màu chữ, heading H1–H4 |
| Khối | danh sách, trích dẫn, đường kẻ, bảng |
| Chèn ảnh | kéo–thả hoặc chọn file → `POST /api/media/upload` → lưu `storage/images` |
| Code | `codesample` + `pre/code` giữ class để highlight |
| Khác | link, media, fullscreen, xem trước, chèn ký tự đặc biệt |

Ảnh tải lên được phục vụ qua `GET /media/{name}` (không trỏ thẳng vào
`storage/` vì thư mục này bị `.htaccess` chặn). Chỉ nhận
PNG/JPG/GIF/WEBP/SVG ≤ 8MB, chỉ giáo viên đã đăng nhập.

Nội dung lưu dạng **HTML đã qua TinyMCE**, render nguyên vẹn ở `/blog/{slug}`
với class `.prose` trong `assets/css/hub.css`.

#### Reverse proxy cho DMOJ

Để `code.maihuyhoat.io.vn` trỏ về DMOJ (port 8081) và WebSocket hoạt động:

```apache
<VirtualHost *:443>
    ServerName code.maihuyhoat.io.vn
    SSLEngine on
    SSLCertificateFile    /etc/letsencrypt/live/code.maihuyhoat.io.vn/fullchain.pem
    SSLCertificateKeyFile /etc/letsencrypt/live/code.maihuyhoat.io.vn/privkey.pem

    ProxyPreserveHost On

    # WebSocket của event daemon (realtime trạng thái chấm)
    RewriteEngine On
    RewriteCond %{HTTP:Upgrade} =websocket [NC]
    RewriteRule /ws/(.*)  ws://127.0.0.1:9996/$1 [P,L]

    # Long-poll dự phòng
    ProxyPass        /channels/  http://127.0.0.1:9995/channels/
    ProxyPassReverse /channels/  http://127.0.0.1:9995/channels/

    # Toàn bộ site
    ProxyPass        /  http://127.0.0.1:8081/
    ProxyPassReverse /  http://127.0.0.1:8081/
</VirtualHost>
```

Cần module `proxy`, `proxy_http`, `proxy_wstunnel`, `rewrite`, `ssl`.

Đặt biến trong unit `dmoj-site` / `dmoj-events`:

```ini
Environment=DMOJ_EVENT_WS_URL=wss://code.maihuyhoat.io.vn/ws/
Environment=DMOJ_EVENT_POLL_URL=https://code.maihuyhoat.io.vn/channels/
Environment=DMOJ_SITE_URL=https://code.maihuyhoat.io.vn
```

---

## 4. Docker

```bash
cp .env.example .env      # đổi mật khẩu
docker compose up -d --build
docker compose exec app php -r 'require "config/Database.php"; Database::bootstrap();'
```

Mở `http://localhost:8080`.

> Container không chạy Ollama. Đặt `OLLAMA_HOST=http://host.docker.internal:11434`
> để dùng Ollama của máy host.

## 5. Cấu trúc

```
index.php                  Front controller + bảng route (hub)
config/
  Database.php             PostgreSQL hub, prepared statement
  schema_pg.sql            Schema hub (31 bảng)
controller/                Controller hub (Auth, Student, Grade, Dmoj, AI…)
model/                     Repository — mọi SQL nằm ở đây
service/
  Ai/                      Trợ lý AI (2 phạm vi)
    AiManager.php          Chọn provider/model theo settings
    ChatProvider.php       Interface chung
    OllamaProvider.php     Ollama local/cloud + stream NDJSON
    DeepSeekProvider.php   API ngoài + stream SSE
    DocumentExtractor.php  PDF/DOCX/PPTX/XLSX → text
    DocumentGenerator.php  Yêu cầu → outline → tệp
    DocxBuilder.php        Sinh .docx (OOXML thuần)
    PptxBuilder.php        Sinh .pptx (6 layout, 4 theme)
    Theme.php              Bảng màu
    UrlImporter.php        Nạp tài liệu từ URL (chặn paywall)
  Task/                    Công việc & nhắc việc
    TaskParser.php         Câu nói → JSON công việc (rule + AI)
    ReminderDispatcher.php Quét & gửi nhắc
    Mailer.php             SMTP thuần socket
    TelegramClient.php     Bot API
  DmojSiteService.php      Đọc DB dmoj + systemctl start/stop + sync user
  ExcelImportService.php   Đọc Excel, tự map học sinh
  OllamaClient.php         Client Ollama API (/api/me, /api/balance…)
  RagService.php           Chunk/embed/retrieve/GraphRAG/thống kê
  LessonFileService.php    Lưu tài liệu + chuyển PDF
assets/js/
  ai-chat.js               Chat admin: SSE, tệp, giọng nói, tạo tài liệu
  ai-slides.js             Slide Studio: xem & sửa slide trong chat
  tasks.js                 Nhập công việc bằng giọng nói
  voice-input.js           Nhập giọng nói dùng chung (Web Speech) + test ở tests/
helpers/
  Env.php                  Nạp .env (ưu tiên env thật → settings → default)
  View.php                 + asset() versioning chống cache
  Security.php             CSRF, auth, chống traversal, safe filename
  Access.php               Phân quyền theo nhóm
  Str.php                  Bỏ dấu tiếng Việt + slug
  View.php                 Render view + escape HTML
view/
  layout.php               Layout công khai
  admin_layout.php         Layout quản trị
  partials/ai_widget.php   Widget trợ lý AI công khai
  hub/                     Trang công khai (kể cả dmoj.php)
  admin/                   Trang quản trị (kể cả dmoj.php)
bin/
  dmoj-setup.sh            Cài DMOJ lần đầu vào dmoj/
  dmoj-start.sh            start|stop|restart|status 4 service
  generate_dmoj_problems.py   Sinh 119 bài + test + zip
  convert-worker.sh        Worker LibreOffice → PDF
  reminder-worker.sh       Gửi nhắc việc (systemd timer mỗi phút)
dmoj/                      ← HỆ THỐNG RIÊNG (không commit, xem .gitignore)
  site/                    Django app (DMOJ/site)
  site-venv/               venv Python 3.11 của site
  judge-server/            DMOJ/judge-server + .venv riêng
  judge.yml                Cấu hình judge (runtime phẳng)
  media/ static/ logs/ run/
storage/                   Hub: uploads, bài nộp thi, PDF tài liệu
  dmoj/problems/<CODE>/    119 bài: init.yml + test/ + archive
  dmoj/manifest.json       Metadata 119 bài
docs/                      PROJECT.md · README.md
docker/                    Cấu hình image hub (KHÔNG chứa DMOJ)
```

---

## 6. Bảo mật

| Cơ chế | Áp dụng |
|---|---|
| Prepared statement | `config/Database.php` — không nối chuỗi SQL từ input |
| CSRF | Mọi form POST (`Security::csrfField()` + `verifyCsrf()`) |
| Chống path traversal | `Security::resolveInside()` cho tải file, tài liệu, ZIP |
| Tên file an toàn | `Security::safeSegment()` |
| Whitelist upload | Bài nộp, tài liệu buổi học |
| Sandbox chấm công khai (hub) | `bwrap` + `prlimit`: user/pid/net/ipc/uts namespace riêng, `/proc` ro, `/tmp` tmpfs, `/work` chỉ đọc, không mạng, 256MB/2MB fsize |
| Sandbox chấm thi (DMOJ) | seccomp + rlimit, user `dmoj-judge`, không mạng |
| Mật khẩu | bcrypt + `session_regenerate_id()` |
| Phân quyền | `helpers/Access.php` + `Security::requireTeacher()` |
| Tách database | Hub dùng `hub`, DMOJ dùng `dmoj` — hub chỉ SELECT trên `dmoj` |
| Bật/tắt service | `sudo` giới hạn đúng 4 lệnh `systemctl` trong `/etc/sudoers.d/hub-dmoj` |
| Ẩn lỗi production | `APP_DEBUG=0` → chỉ ghi log |

`.htaccess` cần chặn file nhạy cảm:

```apache
<FilesMatch "^\.(env|gitignore)|\.(sqlite|sql|bak)$">
    Require all denied
</FilesMatch>
RewriteRule ^(config|storage|data|bin|dmoj|docker)/ - [F,L]
DirectorySlash Off
RewriteRule ^dmoj$ index.php [L]
```

> `DirectorySlash Off` + rewrite là **bắt buộc**: có thư mục thật `dmoj/` nên Apache
> sẽ tự redirect `/dmoj` → `/dmoj/` (lộ danh sách file). Rewrite giữ URL `/dmoj`
> đi vào router của hub.

**Cấu hình Apache cho bubblewrap** (bắt buộc để `/judge` chấm được):

Apache bị systemd bọc với `RestrictNamespaces=yes` + `ProtectKernelTunables=yes`,
khiến `bwrap` không tạo được namespace và không mount `/proc`. Cần drop-in:

```bash
sudo mkdir -p /etc/systemd/system/apache2.service.d
sudo tee /etc/systemd/system/apache2.service.d/override.conf > /dev/null <<'EOF'
[Service]
ProcSubset=all
PrivateDevices=no
RestrictNamespaces=
RestrictNamespaces=~cgroup
EOF
sudo systemctl daemon-reload && sudo systemctl restart apache2
```

| Thiết lập | Lý do |
|---|---|
| `RestrictNamespaces=` (dòng trống) | systemd coi là **list** — phải reset rồi mới set lại được |
| `RestrictNamespaces=~cgroup` | Cho `user/pid/net/ipc/uts/mnt`, **vẫn chặn** `cgroup` |
| `ProcSubset=all` | `bwrap` cần đọc `/proc/sys/kernel/overflowuid` |
| `PrivateDevices=no` | `bwrap --dev /dev` cần tạo devtmpfs |

Và trong `JudgeService` phải dùng `--ro-bind /proc /proc` (không dùng `--proc /proc`)
vì `ProtectKernelTunables=yes` chặn mount proc mới. Bind read-only tương đương về
mặt an toàn (không ghi được) nhưng chạy được trong unit của Apache.

**Apache phải đọc được `/etc/sudoers.d`** để hub bật/tắt DMOJ từ web. Mặc định
Ubuntu ẩn thư mục này, khiến `sudo` trả "Sorry, user www-data may not run sudo".
Thêm vào cùng drop-in:

```ini
InaccessiblePaths=
InaccessiblePaths=/boot
InaccessiblePaths=/root
InaccessiblePaths=-/etc/ssh
InaccessiblePaths=-/etc/apt
InaccessiblePaths=-/etc/.git
InaccessiblePaths=-/etc/.svn
```

> Dòng `InaccessiblePaths=` trống là **bắt buộc**: systemd coi đây là list, phải
> reset rồi mới set lại được. Bỏ `/etc/sudoers*` khỏi danh sách chặn nhưng vẫn
> giữ chặn `/root`, `/boot`, `/etc/ssh`, `/etc/apt`.

---

## 7. Chấm code — 2 kênh song song

| Kênh | Ở đâu | Đăng nhập | Máy chấm | Dùng khi |
|---|---|---|---|---|
| **Công khai** | Hub `/judge` | **Không** | `JudgeService` + bwrap (nội bộ hub) | Khách/HS kiểm tra nhanh, không lưu điểm |
| **Có tài khoản** | DMOJ site `:8081` | **Có** (tài khoản hub cấp) | DMOJ judge-server | Luyện tập có lưu bài, xếp hạng, thi |

Hub chỉ hỗ trợ **bài code công khai** để học sinh biết viết code và tự kiểm tra kết quả;
mọi hoạt động có lưu vết, tính điểm, xếp hạng đều trên DMOJ.

### 7.1 Kênh công khai (hub, không cần đăng nhập)

```
Học sinh → /judge → chọn bài → dán code → Chạy
        ▼
POST /api/judge/run  { problem_id, source, student }
        ▼
JudgeService::judge()
  → lấy test case từ PostgreSQL hub (bảng problem_tests)
  → mỗi test: prlimit + bwrap (user/pid/net/ipc/uts ns, /proc ro, /work ro, /tmp tmpfs)
  → so output → AC / WA / TLE / RTE / OLE
        ▼
JSON trả về ngay (không lưu DB)
```

An toàn: không mạng, chỉ thấy `/bin /lib /usr /proc /tmp /work`, giới hạn
256MB RAM, 2MB file, CPU theo `time_limit`.

### 7.2 Kênh có tài khoản (DMOJ)

Toàn bộ việc chấm có lưu vết nằm ở DMOJ site + judge.

**Luồng đầy đủ:**

```
Học sinh bấm "Vào luyện code ngay" (/dmoj)
        │
        ▼ 302
http://127.0.0.1:8081  (DMOJ site)
        │ đăng nhập bằng tài khoản hub đã cấp
        ▼
Chọn bài → viết code → Submit
        │ INSERT judge_submission (status=QU)
        ▼
Celery worker (dmoj-celery, Redis queue)
        │ push sang bridged
        ▼
dmoj-bridged (:9998/:9999)
        │
        ▼
dmoj-judge  → tạo sandbox seccomp → chạy test → so output
        │ POST kết quả
        ▼
judge_submission (status=D, points, time, memory)
        │
        ▼
Hub đọc lại (SELECT only) để hiện ở /dmoj/leaderboard, /dmoj/submissions
```

**Vì sao không tự viết máy chấm:** DMOJ đã có sandbox seccomp, giới hạn
thời gian/bộ nhớ, interactive problem, subtask, partial scoring, nhiều ngôn ngữ,
hàng đợi, xếp hạng — tự viết lại sẽ thiếu và không an toàn.

**API của hub (giữ để tương thích, chỉ trả link):**

```
POST /api/dmoj/{code}/submit  → 409 { "redirect": "http://127.0.0.1:8081/problem/{code}" }
```

**Ngôn ngữ bật:** `PY3`, `CPP17`, `C11`.

**Thêm bài mới:**

```bash
# 1. Tạo storage/dmoj/problems/<CODE>/{init.yml,test/*.in,*.out,data.zip}
python3 bin/generate_dmoj_problems.py
# 2. Nạp vào DMOJ
cd dmoj/site
sudo -u dmoj-judge ../site-venv/bin/python manage.py import_hub_problems
sudo -u dmoj-judge ../site-venv/bin/python manage.py attach_hub_data
# 3. Hub đọc lại
#    /admin/dmoj → "Đồng bộ bài"
```

---

## 8. Hai trợ lý AI tách biệt

Hệ thống có **hai trợ lý hoàn toàn khác nhau**, khác quyền, khác khả năng, khác nơi lưu dữ liệu.

| | **Trợ lý học tập** (công khai) | **Trợ lý công việc** (admin) |
|---|---|---|
| Ai dùng | Học sinh, phụ huynh | Giáo viên đã đăng nhập |
| Vào ở đâu | Nút nổi góc dưới phải mọi trang công khai | `/admin/ai/chat` |
| Đăng nhập | **Không cần** | Bắt buộc |
| Cách trả lời | **Chỉ RAG** trên kho tài liệu | RAG + kiến thức chung + tệp đính kèm |
| Gọi API ngoài | Không | Có (DeepSeek nếu cấu hình) |
| Tạo tệp | Không | Word, PowerPoint |
| Lưu lịch sử | Chỉ trong session, không vào DB | Lưu DB, xem lại được |
| Giới hạn | 20 câu/giờ (đổi được) | Không giới hạn |

### 8.1 Trợ lý học tập (widget công khai)

`view/partials/ai_widget.php` — chèn tự động vào layout công khai.

```
Học sinh bấm nút nổi
   ▼
POST /api/ai/widget/ask  { message }
   ▼
RagService::buildPrompt()  → lấy 5 chunk gần nhất (pgvector cosine)
   ▼
Provider công khai (ai_public_provider) trả lời chỉ từ ngữ cảnh đó
   ▼
JSON { content, sources[], remaining }  → render bong bóng + nguồn
```

Điểm quan trọng:
- **Không có model fallback ra ngoài**: không cấu hình được DeepSeek cho phạm vi này nếu bật `ai_public_rag_only`.
- Ngữ cảnh hội thoại giữ trong `$_SESSION['ai_public_history']` (tối đa 8 lượt), tự mất khi đóng trình duyệt.
- Rate limit theo session: `ai_public_rate` (mặc định 20 câu/giờ).
- Tắt hoàn toàn bằng `ai_public_enabled = 0` → nút biến mất khỏi mọi trang.

### 8.2 Trợ lý công việc (admin)

`view/admin/ai_chat.php` + `assets/js/ai-chat.js` + `assets/js/ai-slides.js`

```
POST /api/ai/admin/stream  (SSE)
   │  meta   → conversation_id, nguồn RAG, danh sách tệp
   │  delta  → từng đoạn văn bản (hiện dần như Gemini/Claude)
   │  done   → token, thời gian, chi phí
   ▼
Provider::stream()  → OllamaProvider (NDJSON) hoặc DeepSeekProvider (SSE)
```

**Chọn nhà cung cấp:**

| Provider | Class | Cấu hình | Ghi chú |
|---|---|---|---|
| `ollama` | `OllamaProvider` | `OLLAMA_HOST` | Model local/cloud, dữ liệu không rời máy chủ |
| `deepseek` | `DeepSeekProvider` | `deepseek_api_key` | API ngoài, mạnh hơn cho văn bản dài |

Chọn trong `/admin/settings`: `ai_admin_provider` + `ai_admin_model`. Nếu provider đã chọn không sẵn sàng, `AiManager` tự lùi về Ollama.

**Tệp đính kèm:** `POST /api/ai/admin/upload` → `DocumentExtractor` trích chữ ngay khi nhận:

| Định dạng | Cách trích | Giới hạn |
|---|---|---|
| PDF | `pdftotext -layout` (fallback LibreOffice) | PDF scan không trích được |
| DOCX / PPTX | giải nén OOXML, bóc `w:t` / `a:t` | giữ xuống dòng, đánh số slide |
| XLSX | PhpSpreadsheet, tối đa 500 dòng/trang tính | |
| DOC / PPT / XLS | LibreOffice → txt | |
| TXT/MD/CSV/code | đọc trực tiếp | tự nhận encoding |
| Ảnh | không trích (báo rõ) | |

Nội dung trích được nhét vào system prompt với nhãn `=== TỆP: <tên> ===`.

### 8.3 Slide Studio — xem và sửa trực tiếp

Thay vì chờ rồi mở trang preview riêng, slide **hiện dần ngay trong khung chat**:

```
POST /api/ai/admin/generate-stream  (SSE)
   │  stage  → "Đang đọc 2 tệp…", "AI đang soạn dàn ý…"
   │  slide  → từng slide, render ngay thành ô 16:9
   │  done   → file đã dựng + link tải
   ▼
SlideStudio.createEditor()  → lưới slide + nút Sửa
   ▼ (người dùng sửa tiêu đề / bullet)
POST /api/ai/admin/generate-save  → dựng lại tệp từ outline đã sửa
```

Bố cục slide do `PptxBuilder` sinh, khớp 1:1 với bản xem trước
(`assets/js/ai-slides.js` mô phỏng đúng màu, tỉ lệ, vị trí):

| Layout | Dùng khi | Thành phần |
|---|---|---|
| `cover` | Slide đầu | Chip thương hiệu, tiêu đề lớn, dải nhấn |
| `section` | Chuyển chương | Số thứ tự lớn mờ, tiêu đề, phụ đề |
| `content` | Nội dung thường | Tiêu đề + bullet trong card nền (tự co chữ) |
| `quote` | Phát biểu | Thanh nhấn dọc, câu in nghiêng |
| `stats` | Số liệu | Tối đa 3 card, số lớn màu accent |
| `image` | Sơ đồ | Khung mô tả hình |

**4 bộ màu** (`service/Ai/Theme.php`): `aurora` (tím-xanh), `sunrise` (cam-vàng),
`forest` (xanh lá), `paper` (trắng in ấn).

---

## 9. Nhắc việc tự động

`/admin/tasks` — nhập bằng câu nói, AI hiểu rồi tạo bản ghi trong DB.

```
"nhắc tôi nộp báo cáo tháng 11 trước 5h chiều mai, quan trọng"
   │
   ▼ POST /api/tasks/parse
TaskParser
   ├── fromRules()   luôn chạy: regex ngày/giờ tiếng Việt
   └── fromAi()      nếu bật: LLM trả JSON {title,due_at,priority,category}
   ▼
Bản nháp hiện ra → người dùng sửa → POST /api/tasks/save
   ▼
tasks (due_at, remind_at = due_at − remind_lead phút)
   ▼ hub-reminder.timer (mỗi phút)
ReminderDispatcher::run()
   ├── dueReminders()  → việc tới giờ nhắc
   └── overdueTasks()  → việc đã quá hạn
   ▼
Mailer (SMTP thuần) + TelegramClient
   ▼
task_notifications (log, chống gửi trùng)
```

**Hiểu ngôn ngữ tự nhiên** — ví dụ đã kiểm chứng:

| Câu nói | Kết quả |
|---|---|
| "nộp báo cáo tháng 11 trước 5h chiều mai, quan trọng" | 03/12 17:00 · high · Hành chính |
| "thứ 2 tuần sau họp tổ chuyên môn lúc 8h sáng" | 07/12 08:00 · Họp |
| "chấm bài kiểm tra 15 phút trong 3 ngày" | +3 ngày · Chấm bài |

Hỗ trợ: `ngày mai`, `ngày kia`, `tối nay`, `thứ 2…chủ nhật`, `tuần sau`,
`trong N ngày/giờ/tuần`, `20/12`, `8h`, `8h30`, `15:30`, `5h chiều`.

**Chống gửi trùng & thử lại:** chỉ bỏ qua khi có bản ghi `status='sent'`.
Lần gửi lỗi (mất mạng, DNS timeout) sẽ thử lại ở lần quét sau, tối đa 5 lần.

**Cấu hình kênh** — điền trong `.env` (hoặc `/admin/tasks#kenh`):

```env
# Email
SMTP_HOST=smtp.gmail.com
SMTP_PORT=587
SMTP_USER=you@gmail.com
SMTP_PASS=<app password>
MAIL_FROM=you@gmail.com
MAIL_FROM_NAME=Hub Mai Huy Hoạt
TASK_DEFAULT_EMAIL=you@gmail.com

# Telegram — chat @BotFather → /newbot lấy token,
# rồi chat với bot 1 lần và bấm nút "Tải lại" cạnh ô chat ID để tự lấy
TELEGRAM_BOT_TOKEN=123456:ABC...
TELEGRAM_CHAT_ID=9285412305
```

Kênh riêng của từng người lưu ở bảng `task_channels`; chưa khai báo thì
dùng `TASK_DEFAULT_EMAIL` + `TELEGRAM_CHAT_ID`.

**systemd:**

```bash
systemctl status hub-reminder.timer   # chạy mỗi phút
journalctl -u hub-reminder.service    # xem lần gửi
tail -f storage/logs/reminder.log     # chi tiết từng kênh
```

---

## 10. Nạp tài liệu từ URL

`service/Ai/UrlImporter.php` — dán link để lấy nội dung vào kho RAG.

| Nguồn | Hỗ trợ |
|---|---|
| PDF công khai | ✅ nhận dạng bằng **magic bytes** (URL `arxiv.org/pdf/1706.03762v1` không có đuôi tệp) |
| DOCX / PPTX / XLSX | ✅ |
| Trang HTML | ✅ bóc `<article>`/`<main>`, bỏ menu/quảng cáo/footer |
| Wikipedia | ✅ đã test 47.780 ký tự |
| Scribd, Studocu, 123doc, CourseHero… | ⛔ **chặn** |

**Vì sao chặn:** các trang đó chứa tài liệu có bản quyền và yêu cầu vượt
paywall. Công cụ tự động bẻ khoá để tải về là xâm phạm quyền của tác giả, nên
`UrlImporter::BLOCKED_HOSTS` chặn 26 tên miền và trả về hướng dẫn thay thế
(tải tệp từ tài khoản của chính mình rồi gửi kèm, hoặc dùng nguồn mở).

---

## 11. RAG & GraphRAG

**Nạp tài liệu** (`/admin/ai`):

```
Tài liệu → chunk (~1100 ký tự, overlap 180) → embed nomic-embed-text → ai_chunks
         → (tuỳ chọn) LLM trích {entities, relations} → ai_entities / ai_relations
```

**Truy vấn:**

```
Câu hỏi → embed → cosine similarity top 6 (ngưỡng 0.25)
        → nếu bật GraphRAG: tìm thực thể gần → quan hệ 1 bước
        → ghép ngữ cảnh → model trả lời + [Nguồn N]
```

Tinh chỉnh: `RagService::CHUNK_CHARS`, `minSimilarity`, `$chunkLimit`.

---

## 12. Thống kê token & chi phí

- Mỗi lượt ghi `ai_messages` (token, thời gian, `cost_usd`) và cộng dồn `ai_usage_daily`.
- Giá nhập tại `/admin/ai` theo **USD / 1.000 token** (model local = 0).

---

## 13. Phân quyền mặc định

| Nhóm | Mặc định | Lý do |
|---|---|---|
| Trợ lý AI | Chỉ giáo viên | Dữ liệu nội bộ, tốn tài nguyên |
| Bảng vàng thành tích | Chỉ giáo viên | Dữ liệu học sinh |
| Công cụ nội bộ | Chỉ giáo viên | Xử lý dữ liệu riêng |
| Nộp bài | Công khai | Học sinh nộp |
| Danh sách bài + thống kê (`/dmoj`) | Công khai | Học sinh xem trước |
| **Widget trợ lý học tập** (`/api/ai/widget`) | Công khai | Học sinh hỏi bài, chỉ RAG |
| **Trợ lý công việc** (`/admin/ai/chat`, `/api/ai/admin`) | Chỉ giáo viên | Tạo tài liệu, đọc tệp |
| **Công việc & nhắc việc** (`/admin/tasks`) | Chỉ giáo viên | Dữ liệu công việc riêng |
| **Làm bài & chấm code** | **DMOJ site** | Học sinh đăng nhập tài khoản hub đã cấp |
| Tài liệu buổi học | Công khai | Học sinh xem lại |
| Kho tài nguyên, Blog, CV | Công khai | Giới thiệu ra ngoài |

Khách chưa đăng nhập bị chuyển `/admin/login`; API trả JSON `401`.

---

## 14. Xử lý sự cố

### Hub

| Triệu chứng | Cách xử lý |
|---|---|
| `Class "XController" not found` | `composer dump-autoload -o` (autoload dùng classmap) |
| Upload Word không xem online được | `systemctl status hub-convert`, xem `storage/convert/worker.log` |
| AI báo "Ollama chưa chạy" | `/admin/ai` → Bật service hoặc `ollama serve` |
| RAG không tìm thấy | `ollama pull nomic-embed-text` rồi nạp lại tài liệu |
| Chữ trong nút mất màu | CSS specificity — cần `.hub a.btn-primary { color:#fff }` |
| `/dmoj` bị redirect sang `/dmoj/` | Thiếu `DirectorySlash Off` + `RewriteRule ^dmoj$ index.php [L]` |


---

### DMOJ

| Triệu chứng | Nguyên nhân & cách xử lý |
|---|---|
| `No judge is available for this problem` | `judge_problemdata` rỗng → chạy `manage.py attach_hub_data` |
| Judge không online | `systemctl status dmoj-judge dmoj-bridged`; judge phải chạy **không** `--no-watchdog` để watch thư mục problem |
| `TypeError: ConfigNode` khi khởi động judge | `runtime:` trong `judge.yml` phải **phẳng** (`python3: /usr/bin/python3`), không lồng dict |
| `bad marshal data` | Xoá toàn bộ `__pycache__` trong `judge-server` sau khi di chuyển |
| Venv hỏng sau khi move thư mục | Shebang trong `bin/*` ghi đường dẫn cũ → `sed -i 's|/cũ|/mới|g'` mọi file trong venv |
| Migration lỗi MySQL syntax | Vá `0085`, `0089`, `0090`, `0123`, `0142`, `0146` (backtick, `UPDATE ... INNER JOIN`) |
| `jsi18n` lỗi locale | DMOJ không có `vi` → `LANGUAGE_CODE='en'` |
| Style/asset 404 | Chạy `make_style.sh`, `compilejsi18n`, `collectstatic`; cần `sass` + `postcss-cli` global |
| `compressor` lỗi offline | `COMPRESS_ENABLED=False` + thêm `compressor.finders.CompressorFinder` |
| Service chết ngay khi start | Apache/DMOJ bị `ProtectSystem=full` → tạo `override.conf` với `ProtectSystem=false` |
| Celery không nhận bài | Thiếu `Environment=DJANGO_SETTINGS_MODULE=dmoj.settings`; kiểm tra `redis-cli ping` |
| Nộp bài treo ở `QU` | `systemctl status dmoj-celery dmoj-bridged dmoj-judge` |
| `objc_flags is None` (log rác) | Executor OBJC crash không ảnh hưởng; lọc `-e PY3,CPP17,C11` nếu cần im |
| Nút bật/tắt trên `/admin/dmoj` không tác dụng | 2 nguyên nhân: (1) `/etc/sudoers.d/hub-dmoj` phải khớp **đúng chuỗi lệnh + thứ tự tham số**; (2) Apache bị `InaccessiblePaths=-/etc/sudoers.d` → sudo không đọc được policy (xem dưới) |
| `sudo: Sorry, user www-data may not run sudo` | Apache systemd ẩn `/etc/sudoers.d`; phải bỏ khỏi `InaccessiblePaths` |
| Tải slide báo 404 dù tệp có thật | Apache `ProtectSystem=full`: `realpath()` không đi qua `..` → dùng đường dẫn **tuyệt đối** tới storage, không dùng `__DIR__.'/../../'` |
| Tải tệp tên tiếng Việt bị 500 | Header `Content-Disposition` chỉ nhận ASCII → thêm `filename*=UTF-8''<urlencode>` |
| Sửa JS/CSS mà trình duyệt chạy bản cũ | Thiếu `Cache-Control`; dùng `asset('/path')` để thêm `?v=<mtime>` |
| Nút đính kèm trong modal không mở hộp chọn tệp | Kiểm tra `?v=` của `ai-chat.js` — thường do cache bản cũ |
| Realtime không chạy | `EVENT_DAEMON_USE=False` mặc định; thiếu `websocket-client` trong venv; `dmoj-events` chưa bật; **phải restart `dmoj-bridged` + `dmoj-celery`** sau khi sửa `local_settings.py` |
| `ImportError: cannot import name 'WebSocketException'` | Thiếu `websocket-client`; nếu vẫn lỗi thì thư mục `dmoj/site/websocket/` local đang che package → cài vào venv và chạy từ `dmoj/site` |
| `EADDRINUSE 127.0.0.1:9998` | Daemon chọn trùng port của bridged; đổi `http_port` sang 9995 |
| Nút bật/tắt báo "Đã dừng" nhưng site vẫn chạy | `siteResponding()` phải ping `http://127.0.0.1:8081`, **không** ping tên miền công khai (đi vòng qua CDN rồi fail) |
| Hub hiện sai giờ nộp bài | `judge_submission.time` là **float giây** (runtime), `date` mới là timestamp |

---

## 15. Kiểm thử nhanh

```bash
# Hub: route công khai
for p in / /cv /dmoj /dmoj/leaderboard /dmoj/submissions \
         /bai-giang /on-tap /blog /ky-thi /thoi-khoa-bieu /lich-thi /chung-nhan; do
  printf '%s %s | ' "$(curl -s -o /dev/null -w '%{http_code}' http://localhost:81$p)" "$p"
done

# /dmoj/{code} phải 302 sang DMOJ
curl -s -o /dev/null -w '%{http_code} -> %{redirect_url}\n' http://localhost:81/dmoj/TONG2SO

# Hub KHÔNG chấm code: endpoint submit trả 409
curl -s -o /dev/null -w '%{http_code}\n' -X POST http://localhost:81/api/dmoj/TONG2SO/submit

# DMOJ site + 4 service
curl -s -o /dev/null -w 'DMOJ site: %{http_code}\n' http://127.0.0.1:8081/
bin/dmoj-start.sh status

# Widget AI công khai (KHÔNG cần đăng nhập) — phải trả enabled:true
curl -s http://localhost:81/api/ai/widget/config

# Trợ lý AI admin — chat stream (SSE): phải có meta / delta / done
curl -s -N -b /tmp/c.txt -X POST http://localhost:81/api/ai/admin/stream \
  -H 'Content-Type: application/json' \
  -d '{"_csrf":"<token>","message":"Say OK","provider":"ollama","model":"qwen2.5-coder:1.5b"}'

# Tạo slide có tiến trình: stage → slide×N → done
curl -s -N -b /tmp/c.txt -X POST http://localhost:81/api/ai/admin/generate-stream \
  -H 'Content-Type: application/json' \
  -d '{"_csrf":"<token>","kind":"pptx","prompt":"3 slide về Python","theme":"aurora"}'

# Tải tệp đã tạo (phải 200 + Content-Disposition có filename*=UTF-8)
curl -s -b /tmp/c.txt -D - -o /tmp/deck.pptx http://localhost:81/admin/ai/file/1

# Nhắc việc: AI hiểu câu nói
curl -s -b /tmp/c.txt -X POST http://localhost:81/api/tasks/parse \
  -H 'Content-Type: application/json' -d '{"text":"nộp báo cáo trước 5h chiều mai"}'

# Nhắc việc: chạy worker ngay + xem timer
sudo -u www-data bin/reminder-worker.sh
systemctl list-timers hub-reminder.timer

# AI (sau khi đăng nhập)
curl -s -c /tmp/c.txt http://localhost:81/admin/login | grep -oP 'name="_csrf" value="\K[^"]+'
curl -s -b /tmp/c.txt -X POST http://localhost:81/api/ai/chat \
  -H "Content-Type: application/json" \
  -d '{"message":"2+2?","model":"qwen2.5-coder:1.5b","use_rag":0}'
```

---

## 16. Giấy phép

- **DMOJ site + judge-server** — AGPL-3.0, © DMOJ contributors. Clone vào `dmoj/`,
  **không commit** (xem `.gitignore`).
- **PhpSpreadsheet** — MIT · **pgvector** — PostgreSQL License · **Ollama** — MIT
- Font Awesome Pro 6 (giấy phép của chủ site).
- FPDF, php-jwt trong `vendor/`.
