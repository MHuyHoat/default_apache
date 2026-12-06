<div align="center">

# Hub Giáo viên Tin học

**Hệ thống quản lý dạy học cá nhân — quản lý lớp, điểm số, nộp bài và chấm code DMOJ**

![PHP](https://img.shields.io/badge/PHP-8.5-777BB4?logo=php&logoColor=white)
![PostgreSQL](https://img.shields.io/badge/PostgreSQL-18-336791?logo=postgresql&logoColor=white)
![pgvector](https://img.shields.io/badge/pgvector-0.8-4169E1)
![DMOJ](https://img.shields.io/badge/DMOJ-site%20%2B%20judge-blueviolet)
![Ollama](https://img.shields.io/badge/Ollama-RAG%20%2B%20GraphRAG-black)
![Docker](https://img.shields.io/badge/Docker-ready-2496ED?logo=docker&logoColor=white)

[Tổng quan](#-tổng-quan) · [Tính năng](#-tính-năng) · [Cài đặt nhanh](#-cài-đặt-nhanh) · [Kiến trúc](#-kiến-trúc) · [Tài liệu chi tiết](docs/PROJECT.md)

</div>

---

## 📖 Tổng quan

Đây là hệ thống quản lý dạy học do **một giáo viên Tin học tự vận hành**, gộp những việc
thường phải làm bằng nhiều công cụ rời rạc:

| Trước đây | Trong hệ thống này |
|---|---|
| Excel điểm rời từng lớp | Nhập điểm tay hoặc **import Excel tự động map học sinh** |
| Google Form nhận bài | **Kỳ thi có hạn nộp**, lưu file, chấm điểm, phản hồi |
| Chấm code bằng mắt | **DMOJ judge-server** — máy chấm chính thức của dmoj.ca |
| Zalo gửi tài liệu | **Tài liệu buổi học** xem PDF online, Word tự chuyển PDF |
| Chat AI công cộng | **Trợ lý AI nội bộ** trên Ollama + RAG + GraphRAG |
| CV gửi email | **Trang CV** in được, tải PDF |

**Đối tượng:**
- 🎓 **Giáo viên** — toàn bộ `/admin`: học sinh, điểm, kỳ thi, DMOJ, tài liệu, AI
- 🧑‍💻 **Học sinh** — xem tài liệu/blog không cần đăng nhập; **đăng nhập để nộp bài và chấm code**
- 👀 **Khách** — trang chủ, CV, tài liệu, đề bài DMOJ, bảng xếp hạng

---

## ✨ Tính năng

### Dành cho giáo viên

| Chức năng | Đường dẫn | Mô tả |
|---|---|---|
| 📊 Tổng quan | `/admin` | Dashboard: bài chờ chấm, lượt chấm code, thống kê |
| 🏠 Trang chủ | `/admin/homepage` | Đổi tiêu đề, bật/tắt khối, **ghim kỳ thi HSG** |
| 👥 Học sinh | `/admin/students` | Cấp tài khoản (lẻ/hàng loạt), import Excel, reset mật khẩu, xuất CSV |
| ✍️ Điểm số | `/admin/grades` | Tạo bài kiểm tra, nhập tay, **import Excel auto-map**, bảng tổng hợp có trọng số |
| 🏫 Lớp học | `/admin/classes` | Danh sách lớp, sĩ số, phòng |
| 📅 Thời khoá biểu | `/admin/timetable` | Xếp tiết theo tuần (7 ngày) |
| ✅ Điểm danh | `/admin/attendance` | Điểm danh theo buổi + tổng hợp tỉ lệ có mặt |
| 📝 Kỳ thi | `/admin/contests` | Kỳ thi nộp bài có hạn, theo lớp |
| 📥 Bài nộp | `/admin/submissions` | Chấm điểm, nhận xét, tải ZIP |
| 🗓️ Lịch thi | `/admin/exams` | Công bố lịch thi cho học sinh |
| 🖥️ Máy chủ DMOJ | `/admin/dmoj` | Bật/tắt **5 service**, xem judge, thống kê, đồng bộ tài khoản |
| ⚙️ Cài đặt | `/admin/settings` | Tên miền hub/DMOJ, WebSocket realtime, liên kết tool ngoài |
| ❓ Ngân hàng câu hỏi | `/admin/questions` | Câu hỏi trắc nghiệm theo chủ đề/độ khó |
| 📚 Tài liệu buổi học | `/admin/lessons` | Upload nhiều tệp, Word/PPT → PDF tự động |
| 📰 Bài viết | `/admin/posts` | **TinyMCE 7** như WordPress: chèn ảnh, bảng, code, heading… |
| 🤖 **Trợ lý AI** | `/admin/ai/chat` | Chat streaming, đọc tệp, **tạo slide có xem trực tiếp + sửa tại chỗ** |
| ✅ **Công việc** | `/admin/tasks` | Nhập bằng giọng nói/câu nói, AI tạo việc, **nhắc qua email & Telegram** |
| 🎖️ Chứng nhận số | `/admin/certificates` | Cấp mã để phụ huynh tra cứu |
| 🤖 Trợ lý AI | `/admin/ai` | Bật/tắt Ollama, model thật từ Ollama, **số dư & usage thật** |
| 📈 Thống kê AI | `/admin/ai/stats` | Chi phí, token, theo model, theo ngày |
| 🔐 Phân quyền | `/admin/access` | Chọn nhóm chức năng công khai / chỉ giáo viên |

### Dành cho học sinh

| Chức năng | Đường dẫn | Đăng nhập? |
|---|---|---|
| Xem tài liệu buổi học (PDF online) | `/bai-giang` | Không |
| Đọc blog, xem CV | `/blog`, `/cv` | Không |
| Xem thời khoá biểu, lịch thi | `/thoi-khoa-bieu`, `/lich-thi` | Không |
| Ôn tập trắc nghiệm (tự chấm) | `/on-tap` | Không |
| Xem thống kê luyện code | `/dmoj` | Không |
| **Chấm code công khai** | `/judge`, `/judge/{code}` | **Không** |
| **Làm bài & chấm có lưu** | **DMOJ site** (nút trên `/dmoj`) | **Có** (trên DMOJ) |
| **Nộp bài thi trên lớp** | `/ky-thi` | **Có** |
| Tra cứu chứng nhận | `/chung-nhan` | Không |
| **Hỏi trợ lý học tập** | Widget nổi góc dưới phải | Không |

---

## 🚀 Cài đặt nhanh

### Cách 1 — Docker (nhanh nhất)

```bash
cp .env.example .env
# Sửa DB_PASSWORD và ADMIN_PASSWORD trong .env

docker compose up -d --build
docker compose exec app php -r 'require "config/Database.php"; Database::bootstrap();'

# Tạo bộ 119 bài DMOJ (tự động trong entrypoint, hoặc chạy tay)
docker compose exec app python3 bin/generate_dmoj_problems.py
```

Mở **http://localhost:8080** — đăng nhập bằng `ADMIN_USER` / `ADMIN_PASSWORD`.

### Cách 2 — Ubuntu/Debian (máy chủ thật)

```bash
# 1. Gói hệ thống
sudo apt install -y php8.5 php8.5-pgsql php8.5-gd php8.5-zip php8.5-mbstring \
    apache2 libapache2-mod-php8.5 postgresql postgresql-18-pgvector \
    libreoffice-writer libreoffice-calc libreoffice-impress \
    python3.11 python3.11-venv python3.11-dev build-essential libseccomp-dev

# 2. Database
sudo -u postgres psql -c "CREATE ROLE hub_app LOGIN PASSWORD 'mat_khau';"
sudo -u postgres createdb -O hub_app hub
sudo -u postgres psql -d hub -c "CREATE EXTENSION IF NOT EXISTS vector;"

# 3. Thư viện PHP
cd /var/www/root
composer install && composer dump-autoload -o

# 4. DMOJ judge-server
sudo useradd -r -m -d /home/dmoj-judge -s /bin/bash dmoj-judge
sudo -u dmoj-judge git clone --depth 1 https://github.com/DMOJ/judge-server.git /srv/dmoj/judge-server
sudo -u dmoj-judge python3.11 -m venv /srv/dmoj/judge-server/venv
sudo -u dmoj-judge /srv/dmoj/judge-server/venv/bin/pip install -e /srv/dmoj/judge-server
sudo tee /srv/dmoj/judge.yml > /dev/null <<'YML'
id: hub
key: hub-local-key-2026
problem_storage_globs:
  - /var/www/root/storage/dmoj/problems/*
runtime:
  python3: /usr/bin/python3
  g++: /usr/bin/g++
  gcc: /usr/bin/gcc
YML

# 5. Sinh 119 bài tập
sudo mkdir -p storage/dmoj && sudo chown www-data:www-data storage/dmoj
sudo -u www-data python3 bin/generate_dmoj_problems.py

# 6. Quyền & khởi động
sudo chown -R www-data:www-data storage data vendor
sudo chmod -R 775 storage data
sudo systemctl enable --now hub-convert    # worker Word → PDF

# 7. Tài khoản giáo viên
php -r 'require "config/Database.php"; Database::bootstrap();
Database::insert("users", ["username"=>"admin","password"=>password_hash("123",PASSWORD_BCRYPT),
"full_name"=>"Mai Huy Hoạt","role"=>"teacher"]);'
```

Mở **http://localhost:81** (theo VirtualHost của bạn).

### Cấu hình Apache cho sandbox công khai

`/judge` dùng `bubblewrap` chấm Python ngay trong request. Apache bị systemd bọc
`RestrictNamespaces=yes` + `ProtectKernelTunables=yes` nên cần drop-in:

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

### Cài DMOJ site + Judge (hệ thống chấm code có tài khoản, chạy riêng)

```bash
# 1. Cài tự động (clone site + judge vào dmoj/, tạo venv)
sudo bin/dmoj-setup.sh

# 2. Tạo database riêng cho DMOJ
sudo -u postgres psql -c "CREATE ROLE dmoj LOGIN PASSWORD 'dmoj_secure_2026';"
sudo -u postgres createdb -O dmoj dmoj
sudo -u postgres psql -d dmoj -c "CREATE EXTENSION IF NOT EXISTS vector;" 2>/dev/null || true

# 3. Migrate + style + nạp 119 bài + gắn test + tạo judge
cd dmoj/site
sudo -u dmoj-judge ../site-venv/bin/python manage.py migrate
sudo -u dmoj-judge ./make_style.sh
sudo -u dmoj-judge ../site-venv/bin/python manage.py collectstatic --noinput
sudo -u dmoj-judge ../site-venv/bin/python manage.py compilejsi18n
sudo -u dmoj-judge ../site-venv/bin/python manage.py import_hub_problems
sudo -u dmoj-judge ../site-venv/bin/python manage.py attach_hub_data
sudo -u dmoj-judge ../site-venv/bin/python manage.py addjudge hub hub-local-key-2026
sudo -u dmoj-judge ../site-venv/bin/python manage.py createsuperuser

# 4. Tạo 4 systemd service (xem docs/README.md §3.9 để có nội dung unit)
sudo systemctl daemon-reload
sudo bin/dmoj-start.sh

# 5. Cho phép hub bật/tắt DMOJ từ web
sudo tee /etc/sudoers.d/hub-dmoj > /dev/null <<'EOF'
www-data ALL=(root) NOPASSWD: /usr/bin/systemctl start dmoj-bridged dmoj-site dmoj-judge
www-data ALL=(root) NOPASSWD: /usr/bin/systemctl stop dmoj-bridged dmoj-site dmoj-judge
www-data ALL=(root) NOPASSWD: /usr/bin/systemctl stop dmoj-judge dmoj-site dmoj-bridged
www-data ALL=(root) NOPASSWD: /usr/bin/systemctl is-active *
EOF
```

DMOJ chạy tại **http://127.0.0.1:8081**. Hub đọc dữ liệu qua biến `DMOJ_SITE_URL`, `DMOJ_DB_*`.

### Cài đặt realtime cho DMOJ (tuỳ chọn, khuyến nghị)

Để học sinh thấy từng test được chấm **ngay lập tức** thay vì F5:

```bash
cd dmoj/site/websocket
sudo -u dmoj-judge npm install ws simplesets qu
sudo -u dmoj-judge ../site-venv/bin/pip install websocket-client

# Bật trong local_settings.py
#   EVENT_DAEMON_USE = True
#   EVENT_DAEMON_POST = 'ws://127.0.0.1:9997/'
#   EVENT_DAEMON_GET  = 'ws://127.0.0.1:9996/'
#   EVENT_DAEMON_POLL = 'http://127.0.0.1:9995/channels/'

sudo systemctl enable --now dmoj-events
sudo bin/dmoj-start.sh restart     # bridged + celery phải load lại settings
```

Kiểm chứng:

```bash
cd dmoj/site
sudo -u dmoj-judge ../site-venv/bin/python manage.py shell -c \
  "from judge import event_poster as e; print('realtime:', e.real)"
# -> realtime: True
```

> Chi tiết + reverse proxy WebSocket: [docs/README.md §3.9.1](docs/README.md)

### Cài đặt tên miền khi triển khai online

Hub và DMOJ chạy **hai tên miền riêng** (`maihuyhoat.io.vn` và
`code.maihuyhoat.io.vn`). Đăng nhập `/admin`, vào **Cài đặt** (`/admin/settings`):

| Trường | Ví dụ |
|---|---|
| Tên miền hub | `https://maihuyhoat.io.vn` |
| Tên miền DMOJ | `https://code.maihuyhoat.io.vn` |
| WebSocket realtime | `wss://code.maihuyhoat.io.vn/ws/` |
| Long-poll dự phòng | `https://code.maihuyhoat.io.vn/channels/` |

Lưu vào DB nên **áp dụng ngay**, không cần sửa `.env` hay restart.
Cùng trang đó còn quản lý **liên kết website/tool bên ngoài** hiện trên nav hub.

### Dữ liệu mẫu (tuỳ chọn)

```bash
sudo -u www-data php bin/seed.php
```

Nạp thành tích từ CV, 6 bài viết, kỳ thi mẫu, tài nguyên.

---

## 🏗️ Kiến trúc

```
┌───────────── HUB (repo này) ──────────────┐
│  Apache + PHP 8.5                        │
│  index.php → Controller → Service → Repo │
│                     │                    │
│         ┌───────────┼───────────┐        │
│         ▼           ▼           ▼        │
│   PostgreSQL    Ollama     LibreOffice   │
│   (+pgvector)   (RAG)      (Word→PDF)    │
│        │          │                      │
│    DeepSeek   Telegram/SMTP              │
│    (tuỳ chọn)  (nhắc việc)               │
└──────────────┬───────────────────────────┘
               │ 1. Link sang DMOJ
               │ 2. Đọc DB dmoj (thống kê)
               │ 3. systemctl bật/tắt
               ▼
┌────────── DMOJ (thư mục dmoj/) ──────────┐
│  dmoj-site (Django, :8081)               │
│       ↕ dmoj-bridged (:9998/:9999)       │
│  dmoj-judge (sandbox, chấm code)         │
│       ↑ dmoj-celery (Redis queue)        │
│  dmoj-events (Node.js, realtime :9995-7) │
│  PostgreSQL DB "dmoj"                    │
└──────────────────────────────────────────┘
```

**Nguyên tắc tách biệt:**

| Thành phần | Trách nhiệm |
|---|---|
| **Hub** | Quản lý lớp, học sinh, điểm, tài liệu, AI. **Không chấm code.** |
| **DMOJ site** | Làm bài, nộp bài, chấm, xếp hạng, cuộc thi |
| **DMOJ judge** | Chạy code trong sandbox, so test |

Hub giao tiếp với DMOJ qua 3 cách:
1. **Link** — học sinh bấm nút sang DMOJ làm bài
2. **Đọc DB** — hub query database `dmoj` để hiện thống kê (chỉ SELECT)
3. **systemctl** — hub bật/tắt 5 service DMOJ qua sudo có giới hạn

**Hai kênh chấm code:**

| Kênh | Ở đâu | Đăng nhập | Máy chấm | Lưu điểm |
|---|---|---|---|---|
| Công khai | Hub `/judge` | Không | `bwrap` + `prlimit` (trong hub) | Không |
| Có tài khoản | DMOJ `:8081` | Có | DMOJ judge-server | Có |

**Điểm thiết kế:**

- **MVC tự viết, không framework** — router regex, repository, service layer
- **Prepared statement 100%** — mọi SQL qua `Database`
- **Không tự viết máy chấm** — dùng DMOJ site + judge chính thức (AGPL-3.0)
- **AI chạy nội bộ** — dữ liệu học sinh không rời máy chủ

---

## 📁 Cấu trúc rút gọn

```
controller/   17 controller (Auth, Homepage, Student, Grade, Dmoj, Admin, Teaching…)
model/        10 repository (mọi SQL nằm ở đây)
service/      6 service (DmojService, ExcelImportService, RagService, OllamaClient…)
helpers/      Security, Access, View, Str
view/hub/     15 trang công khai
view/admin/   24 trang quản trị
bin/          dmoj-setup.sh · dmoj-start.sh · generate_dmoj_problems.py
              seed.php · convert-worker.sh
dmoj/         DMOJ site + judge (clone riêng, không commit)
storage/      dmoj/problems (119 bài) · lessons · uploads · convert queue
docs/         PROJECT.md (tài liệu đầy đủ)
```

Chi tiết đầy đủ: **[docs/PROJECT.md](docs/PROJECT.md)** — kiến trúc, luồng, use case, mô hình dữ liệu.

---

## 🎯 Bộ 119 bài tập DMOJ

| Chủ đề | Số bài | | Độ khó | Số bài |
|---|---|---|---|---|
| Mảng | 24 | | Dễ | 55 |
| Xâu | 20 | | Trung bình | 46 |
| Vòng lặp | 16 | | Khó | 18 |
| Rẽ nhánh | 13 | | | |
| Nhập xuất | 12 | | | |
| Số học | 11 | | | |
| Quy hoạch động | 8 | | | |
| Sắp xếp | 7 | | | |
| Ngăn xếp, Đồ thị | 6 | | | |
| Tìm kiếm, Hàng đợi | 2 | | | |

**Đảm bảo đáp án đúng:** mỗi bài khai báo lời giải chuẩn trong
`bin/generate_dmoj_problems.py`, output tính từ lời giải → **1906 test / 119 bài, 100% khớp**.

```bash
python3 bin/generate_dmoj_problems.py           # sinh lại toàn bộ
cd dmoj/site
sudo -u dmoj-judge ../site-venv/bin/python manage.py import_hub_problems
sudo -u dmoj-judge ../site-venv/bin/python manage.py attach_hub_data
```

Sau đó tại `/admin/dmoj` bấm **Đồng bộ bài** để hub đọc lại danh sách từ DB DMOJ.

---

## 🤖 Trợ lý AI & Nhắc việc

### Hai trợ lý tách biệt

| | Trợ lý học tập (công khai) | Trợ lý công việc (admin) |
|---|---|---|
| Ai dùng | Học sinh | Giáo viên |
| Đăng nhập | Không | Có |
| Trả lời | **Chỉ RAG** trên tài liệu | RAG + kiến thức chung + tệp |
| Tạo tệp | Không | Word, PowerPoint |
| Gọi API ngoài | Không | DeepSeek (nếu cấu hình) |

### Tạo slide có xem trực tiếp

1. Bấm **Tạo slide** (hoặc chọn bộ màu trong modal)
2. Đính kèm PDF/Word/Excel để AI đọc nội dung
3. Slide **hiện dần ngay trong chat** khi AI dựng
4. Bấm **Sửa** → chỉnh tiêu đề/bullet từng slide → **Xuất lại** → tải bản mới

4 bộ màu: `aurora`, `sunrise`, `forest`, `paper` · 6 layout: cover, section, content, quote, stats, image

### Nhắc việc tự động

```
"nhắc tôi nộp báo cáo tháng 11 trước 5h chiều mai, quan trọng"
   → 03/12 17:00 · ưu tiên Cao · Hành chính (AI hiểu, conf 0.95)
```

Nhập bằng **gõ hoặc micro** (Web Speech API). Hệ thống tự nhắc trước N phút
qua **email (SMTP)** và **Telegram**, chống gửi trùng và tự thử lại khi lỗi.

```bash
# Cấu hình trong .env
SMTP_HOST / SMTP_USER / SMTP_PASS / MAIL_FROM     # email
TELEGRAM_BOT_TOKEN / TELEGRAM_CHAT_ID             # telegram
```

Worker chạy mỗi phút: `systemctl status hub-reminder.timer`

#### Chạy nhắc việc trên điện thoại (phone-site)

Muốn nhắc việc chạy 24/7 kể cả khi PC tắt, dùng site riêng trong
**[`phone-site/`](phone-site/README.md)** — Go + SQLite, chạy trong chroot trên
điện thoại Android đã root, công khai qua Cloudflare Tunnel.

```bash
# PC: đẩy tasks sang điện thoại mỗi 2 phút (chỉ đọc PostgreSQL, không sửa logic cũ)
PHONE_SYNC_URL=http://127.0.0.1:8080
PHONE_SYNC_SECRET=<trùng SYNC_SECRET trên điện thoại>
```

```bash
# ⚠️ Khi điện thoại đã gửi nhắc, PHẢI tắt timer trên PC để tránh gửi 2 lần
sudo systemctl disable --now hub-reminder.timer
```

Cài đặt, rollback, giới hạn và checklist bảo mật: xem
[phone-site/docs/DEPLOY.md](phone-site/docs/DEPLOY.md) ·
[phone-site/docs/SECURITY.md](phone-site/docs/SECURITY.md).

Phía hub chỉ có thêm 3 file độc lập, **không sửa** `ReminderDispatcher` /
`TaskRepository` / router: `service/Task/PhoneSyncClient.php`,
`bin/phone-sync.php`, `bin/phone-sync.sh`.

---

## 🔐 Bảo mật

| Cơ chế | Áp dụng |
|---|---|
| Prepared statement | Toàn bộ SQL |
| CSRF token | Mọi form POST |
| Chống path traversal | `Security::resolveInside()` cho tải file/ZIP/tài liệu |
| Whitelist upload | Bài nộp, tài liệu học |
| Sandbox công khai | `bwrap`+`prlimit`: net/pid/user ns riêng, `/proc` ro, không mạng, 256MB |
| Sandbox DMOJ | seccomp + rlimit, user `dmoj-judge`, không mạng |
| bcrypt + session regenerate | Đăng nhập |
| `.htaccess` chặn | `.env`, `config/`, `data/`, `bin/`, `docker/` |
| `requireTeacher()` | Học sinh không vào được `/admin` |

---

## 🔑 Tài khoản sau khi cài

| Hệ thống | Vai trò | Tài khoản | Mật khẩu |
|---|---|---|---|
| Hub | Giáo viên / admin | `admin` | `123` *(đổi ngay!)* |
| Hub | Học sinh demo | `nguyendanchi` | `test123` |
| DMOJ site | Superuser | `admin` | `admin12345` |
| DMOJ site | Học sinh test | `teststudent` | `Student@2026Strong` |

> Tài khoản DMOJ của học sinh được hub cấp tự động tại `/admin/students`
> (nút **Đồng bộ tài khoản DMOJ**), mật khẩu mặc định dạng `Hub@<mã_học_sinh>`.
> Hub ghi mật khẩu bằng **PBKDF2 đúng định dạng Django** (`pbkdf2_sha256$...`),
> không dùng bcrypt của PHP — DMOJ sẽ từ chối bcrypt thô `$2y$...`.

---

## 🧪 Kiểm thử nhanh

```bash
# 1. Route công khai phải trả 200 (trừ /dmoj/{code} trả 302 sang DMOJ)
for p in / /cv /dmoj /dmoj/leaderboard /dmoj/submissions \
         /bai-giang /on-tap /blog /ky-thi /thoi-khoa-bieu /lich-thi /chung-nhan; do
  printf '%s %s | ' "$(curl -s -o /dev/null -w '%{http_code}' http://localhost:81$p)" "$p"
done

# 2. /dmoj/{code} phải redirect 302 sang DMOJ site
curl -s -o /dev/null -w '%{http_code} -> %{redirect_url}\n' http://localhost:81/dmoj/TONG2SO

# 3. DMOJ site phải trả 200
curl -s -o /dev/null -w 'DMOJ: %{http_code}\n' http://127.0.0.1:8081/

# 4. Trạng thái 5 service DMOJ
bin/dmoj-start.sh status

# 5. Hub không còn chấm code — endpoint submit trả 409 + link sang DMOJ
curl -s -o /dev/null -w '%{http_code}\n' -X POST http://localhost:81/api/dmoj/TONG2SO/submit
```

**Chấm code end-to-end (trên DMOJ, không phải hub):**

```bash
cd dmoj/site
sudo -u dmoj-judge ../site-venv/bin/python manage.py shell -c "
from judge.models import Problem, Submission, SubmissionSource, Language, Profile
from judge.judgeapi import judge_submission
p = Problem.objects.get(code='TONG2SO')
s = Submission.objects.create(problem=p, language=Language.objects.get(key='PY3'),
      user=Profile.objects.first(), status='QU')
SubmissionSource.objects.create(submission=s, source='a,b=map(int,input().split())\nprint(a+b)')
judge_submission(s)   # BẮT BUỘC — nếu không bài sẽ treo ở trạng thái QU
print(s.id)
"
# chờ ~10s rồi xem status/points: http://127.0.0.1:8081/submission/<id>
```

---

## 📄 Giấy phép & ghi công

- **DMOJ judge-server** — AGPL-3.0, © DMOJ contributors
- **PhpSpreadsheet** — MIT · **pgvector** — PostgreSQL License · **Ollama** — MIT
- Font Awesome Pro 6 (giấy phép của chủ site)

---

<div align="center">

**Mai Huy Hoạt** — Giáo viên Tin học & Backend Developer

[docs/PROJECT.md](docs/PROJECT.md) · [CV](/cv)

</div>
