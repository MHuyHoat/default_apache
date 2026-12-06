# Hệ thống Hub Giáo viên Tin học — Tài liệu kỹ thuật

> **Tác giả:** Mai Huy Hoạt — Giáo viên Tin học & Backend Developer
> **Phiên bản:** 2.0 (12/2026)
> **Stack:** PHP 8.5 (MVC tự viết) · PostgreSQL 18 + pgvector · DMOJ judge-server · Ollama (RAG/GraphRAG)

---

## Mục lục

1. [Tổng quan](#1-tổng-quan)
2. [Kiến trúc hệ thống](#2-kiến-trúc-hệ-thống)
3. [Cấu trúc thư mục](#3-cấu-trúc-thư-mục)
4. [Luồng hoạt động](#4-luồng-hoạt-động)
5. [Use case chi tiết](#5-use-case-chi-tiết)
6. [Mô hình dữ liệu](#6-mô-hình-dữ-liệu)
7. [Phân quyền](#7-phân-quyền)
8. [Tích hợp dịch vụ ngoài](#8-tích-hợp-dịch-vụ-ngoài)
9. [Bộ 119 bài tập DMOJ](#9-bộ-119-bài-tập-dmoj)
10. [Quy trình cài đặt](#10-quy-trình-cài-đặt)
11. [Triển khai Docker](#11-triển-khai-docker)
11A. [Trợ lý AI & nhắc việc](#11a-trợ-lý-ai-2-phạm-vi--nhắc-việc)
11B. [Giao diện di động](#11b-giao-diện-di-động)
12. [Kiểm thử nhanh](#12-kiểm-thử-nhanh)
13. [Ghi chú triển khai thực tế](#13-ghi-chú-triển-khai-thực-tế)
13A. [Nhập bằng giọng nói trên điện thoại](#13a-nhập-bằng-giọng-nói-trên-điện-thoại)

---

## 1. Tổng quan

### 1.1 Mục tiêu

Hub là **hệ thống quản lý dạy học cá nhân** dành cho giáo viên Tin học, gộp bốn nhóm việc vốn rời rạc:

| Nhóm việc | Trước đây | Trong hub |
|---|---|---|
| Quản lý lớp & học sinh | Excel rời, Zalo | Tài khoản học sinh, lớp, thời khoá biểu, điểm danh |
| Điểm số | Excel thủ công | Nhập tay hoặc import Excel có auto-map |
| Nộp bài thi | Google Form | Kỳ thi có hạn nộp, lưu file, chấm điểm |
| Chấm code | Chấm tay | **DMOJ judge-server** tích hợp sẵn |

Cộng thêm: trang công khai cho học sinh (tài liệu, blog, ôn tập), và trợ lý AI chạy nội bộ.

### 1.2 Đối tượng sử dụng

| Vai trò | Quyền chính |
|---|---|
| **Giáo viên** | Toàn bộ khu `/admin`: học sinh, điểm, kỳ thi, DMOJ, tài liệu, AI |
| **Học sinh** | Xem tài liệu/blog (không cần đăng nhập); đăng nhập để **nộp bài thi** và **chấm code DMOJ** |
| **Khách** | Xem trang chủ, CV, tài liệu, blog, đề bài DMOJ, bảng xếp hạng |

---

## 2. Kiến trúc hệ thống

### 2.1 Sơ đồ tổng thể

```
                        ┌─────────────────────────────┐
        Trình duyệt ───►│  Apache + PHP 8.5           │
                        │  index.php (Front Controller)│
                        └──────────────┬──────────────┘
                                       │
                    ┌──────────────────┼──────────────────┐
                    ▼                  ▼                  ▼
            ┌───────────────┐  ┌──────────────┐  ┌──────────────┐
            │  Controller   │  │   Service    │  │   Repository │
            │  (điều phối)  │─►│ (nghiệp vụ)  │─►│  (SQL an toàn)│
            └───────────────┘  └──────┬───────┘  └──────┬───────┘
                                        │                 │
                    ┌───────────────────┼─────────────────┐
                    ▼                   ▼
          ┌─────────────────────┐  ┌──────────────────────┐
          │  PostgreSQL 18      │  │ Ollama (AI nội bộ)   │
          │  + pgvector (RAG)   │  │ chat + embeddings    │
          └─────────────────────┘  └──────────────────────┘
                    │
                    ▼
          ┌──────────────────┐
          │ LibreOffice      │
          │ (Word → PDF)     │
          │ worker systemd   │
          └──────────────────┘

  ┌──────────────────────────────────────────────────────┐
  │  HỆ THỐNG DMOJ — chạy riêng, ngoài hub (thư mục dmoj/)│
  │                                                      │
  │   DMOJ site (Django) ──── PostgreSQL DB "dmoj"       │
  │        ↕ bridged                                     │
  │   DMOJ judge-server (sandbox, chấm code)             │
  │        ↑ Celery worker (Redis)                       │
  │                                                      │
  │   Hub CHỈ: đọc DB dmoj để thống kê + bật/tắt service  │
  └──────────────────────────────────────────────────────┘
```

**Nguyên tắc tách biệt:**

| Thành phần | Trách nhiệm |
|---|---|
| **Hub** (repo này) | Quản lý lớp, học sinh, điểm, tài liệu, AI. **Không chấm code.** |
| **DMOJ site** (`dmoj/site`) | Làm bài, nộp bài, chấm điểm, xếp hạng, cuộc thi |
| **DMOJ judge** (`dmoj/judge-server`) | Chạy code trong sandbox, so test |

Hub và DMOJ giao tiếp qua:
1. **Link** — học sinh bấm nút sang DMOJ để làm bài
2. **Đọc DB** — hub query `dmoj` database để hiện thống kê (chỉ đọc)
3. **systemctl** — hub bật/tắt 4 service DMOJ qua sudo có giới hạn

### 2.2 Mô hình MVC tự viết

Không dùng framework. Luồng một request:

```
Request → index.php (route table, regex)
        → Access::guard($path)         # phân quyền theo nhóm
        → new XxxController()
        → Controller::view($template, $data, $layout)
        → View::render() → view/<template>.php
```

**Đặc điểm thiết kế:**

- **Router** khai báo dạng mảng `[METHOD, '/path/{param}', 'Controller', 'action']`, so khớp regex có tham số tên.
- **Repository pattern** — mọi SQL nằm trong `model/`, dùng prepared statement qua `Database`.
- **Service layer** — nghiệp vụ phức tạp (chấm code, import Excel, RAG) tách khỏi controller.
- **View** — PHP thuần + layout, escape toàn bộ output qua `e()`.

---

## 3. Cấu trúc thư mục

```
/var/www/root/
├── index.php                    # Front controller: bảng route + dispatch
├── composer.json                # PSR classmap: controller/, model/
├── .htaccess                    # Chặn file nhạy cảm, đưa mọi request vào index.php
├── .env.example                 # Mẫu biến môi trường
├── Dockerfile                   # Image PHP 8.5 + Apache + LibreOffice + DMOJ deps
├── docker-compose.yml           # app + pgvector
├── docker/
│   ├── entrypoint.sh            # Chờ DB, tạo schema, tạo admin, chạy worker
│   └── php-custom.ini           # memory_limit 512M, upload 40M
│
├── config/
│   ├── Database.php             # PDO PostgreSQL + helper prepared statement
│   └── schema_pg.sql            # Toàn bộ schema 31 bảng
│
├── controller/                  # 17 controller
│   ├── Controller.php           # Base: json(), redirect(), view(), flash(), requireTeacher()
│   ├── AuthController.php       # Đăng nhập/xuất (giáo viên + học sinh)
│   ├── HomepageController.php   # Trang chủ + cấu hình trang chủ
│   ├── HubController.php        # CV
│   ├── StudentController.php    # Cấp tài khoản, import Excel, reset mật khẩu
│   ├── GradeController.php      # Bài kiểm tra, nhập điểm, import Excel
│   ├── DmojController.php       # Luyện code, nộp bài, bảng xếp hạng
│   ├── ContestController.php    # Kỳ thi nộp bài (public)
│   ├── AdminController.php      # Dashboard, kỳ thi, bài nộp, tài liệu, blog
│   ├── TeachingController.php   # Lớp, thời khoá biểu, điểm danh, lịch thi, câu hỏi, chứng nhận
│   ├── LessonController.php     # Tài liệu buổi học + xem PDF online
│   ├── BlogController.php       # Blog
│   ├── AIController.php         # Chat AI, RAG, cấu hình model
│   ├── AchievementController.php
│   ├── ResourceController.php
│   ├── JudgeController.php      # Judge tự viết (giữ tương thích, không còn trên menu)
│   └── ExamController.php       # Form nộp bài cũ (tương thích)
│
├── model/                       # 10 repository
│   ├── Repository.php           # Base CRUD + buildWhere an toàn
│   ├── DmojRepository.php       # StudentRepository, DmojProblemRepository, DmojSubmissionRepository
│   ├── GradeRepository.php      # GradeItemRepository, GradeRepository
│   ├── TeachingRepository.php   # Class, Timetable, Attendance, ExamSchedule, Question, Certificate
│   ├── ContestRepository.php
│   ├── SubmissionRepository.php
│   ├── ContentRepository.php    # Lesson, Post
│   ├── AchievementRepository.php
│   ├── ResourceRepository.php
│   └── ProblemRepository.php
│
├── service/
│   ├── DmojSiteService.php      # Cổng vào DMOJ: SELECT DB + systemctl bật/tắt
│   ├── ExcelImportService.php   # Đọc Excel/CSV, auto-detect cột
│   ├── LessonFileService.php    # Lưu tài liệu, convert Office → PDF
│   ├── OllamaClient.php         # Chat, embedding, account, balance, usage
│   ├── RagService.php           # Chunk, embed, vector search, GraphRAG
│   ├── JudgeService.php         # Chấm công khai tại /judge (bwrap, không cần login)
│   └── DmojService.php          # Client HTTP sang DMOJ site
│
├── helpers/
│   ├── Security.php             # CSRF, auth, phân quyền, chống path traversal
│   ├── Access.php               # Phân quyền theo nhóm chức năng
│   ├── View.php                 # Render + escape HTML
│   ├── Str.php                  # Bỏ dấu tiếng Việt, tạo slug
│   └── Helpers.php              # Tiện ích JWT, base64 ảnh (còn dùng)
│
├── view/
│   ├── layout.php               # Layout công khai
│   ├── admin_layout.php         # Layout quản trị (sidebar nhóm)
│   ├── 403.php, 404.php
│   ├── auth/login.php           # Đăng nhập chung
│   ├── hub/                     # 15 trang công khai
│   │   ├── home.php, cv.php, dmoj.php, dmoj_problem.php,
│   │   ├── dmoj_submissions.php, dmoj_leaderboard.php
│   │   ├── lessons.php, lesson_view.php, blog.php, post.php
│   │   ├── contests.php, contest_detail.php, quiz.php
│   │   ├── timetable.php, exams.php, certificates.php
│   │   ├── judge_list.php, judge_problem.php (judge cũ)
│   │   └── achievements.php, resources.php, resource_card.php, ai_chat.php
│   └── admin/                   # 22 trang quản trị
│       ├── dashboard.php, homepage.php
│       ├── students.php, grades.php, grade_detail.php, grade_report.php
│       ├── dmoj.php, dmoj_judge.php
│       ├── contests.php, submissions.php, exams.php, questions.php
│       ├── classes.php, timetable.php, attendance.php
│       ├── lessons.php, posts.php, certificates.php
│       ├── achievements.php, resources.php
│       ├── ai.php, ai_model.php, ai_stats.php, access.php
│
├── assets/css/hub.css           # Toàn bộ style (design system)
├── bin/
│   ├── generate_dmoj_problems.py  # Sinh 119 bài DMOJ + test
│   ├── seed.php                   # Nạp dữ liệu mẫu từ CV
│   └── convert-worker.sh          # Worker LibreOffice → PDF (systemd)
│
├── storage/                     # (www-data ghi)
│   ├── dmoj/problems/<CODE>/    # init.yml + test/ + archive zip
│   ├── dmoj/manifest.json       # Hub đọc để sync vào DB
│   ├── lessons/                 # Tài liệu buổi học + view/ (PDF)
│   ├── uploads/contest_N/       # Bài nộp theo kỳ thi/học sinh
│   ├── cv/                      # CV PDF/Word
│   └── convert/                 # Hàng đợi convert Office→PDF
│
└── docs/README.md               # Hướng dẫn cài đặt (bản ngắn)
```

---

## 4. Luồng hoạt động

### 4.1 Luồng đăng nhập & phân quyền

```
Người dùng mở /login
    │
    ├─ POST /login {username, password}
    │       │
    │       ▼
    │   Security::attempt()
    │       ├─ Kiểm tra password_hash (bcrypt)
    │       ├─ Kiểm tra is_active
    │       └─ session_regenerate_id() → $_SESSION['user']
    │
    ├─ Nếu role = teacher  →  redirect /admin
    └─ Nếu role = student  →  redirect /dmoj

Mỗi request sau đó:
    index.php → Access::guard($path)
        ├─ Nhóm 'public' → cho qua
        └─ Nhóm 'auth'   → chưa login thì 302 /login (API trả JSON 401)
```

### 4.2 Luồng cấp tài khoản học sinh

```
Giáo viên → /admin/students
    │
    ├─ Cấp lẻ: nhập họ tên + lớp
    │       → StudentRepository::generateCredentials()
    │           username = slug(họ tên), password = hex(3 bytes)
    │       → student_code = MHH<yy><4 hex>
    │       → Hiện bảng "Thông tin đăng nhập vừa cấp" (một lần, có nút copy)
    │
    └─ Import Excel:
            → ExcelImportService::readStudentList()
                ├─ Tự dò dòng header (20 dòng đầu)
                ├─ Nhận diện cột bằng nhiều từ khoá đồng nghĩa
                └─ Map: Họ và tên | Lớp | Email | Mã HS
            → Bỏ qua học sinh đã tồn tại (cùng tên + lớp)
            → Cấp tài khoản cho phần còn lại
            → Hiện bảng thông tin đăng nhập
```

### 4.3 Luồng nhập điểm từ Excel (auto-map)

```
Giáo viên → /admin/grades → tạo bài → /admin/grades/{id}
    │
    ├─ Nhập tay: bảng học sinh của lớp, điền điểm + nhận xét
    │       → POST /admin/grades/{id}/save
    │       → GradeRepository::upsert() (ON CONFLICT cập nhật)
    │
    └─ Import Excel:
            POST /admin/grades/{id}/import
                │
                ▼
            ExcelImportService::readScoreSheet()
                ├─ Dò header, nhận diện cột Họ tên / Mã HS / Lớp
                ├─ Nhận diện cột điểm theo từ khoá:
                │   "điểm", "score", "KT", "15p", "GK", "CK", số thứ tự...
                └─ Parse điểm: "8,5" | "8.5 (Tốt)" | "" → float|null
                │
                ▼
            Map học sinh (3 tầng ưu tiên):
                1. Theo mã học sinh (chính xác nhất)
                2. Theo họ tên đã bỏ dấu + lowercase
                3. Khớp mờ: tên trong file ⊂ họ tên đầy đủ
                │
                ▼
            GradeRepository::upsert() cho từng học sinh khớp
            Ghi import_logs (tổng dòng, số khớp, danh sách không khớp)
            Hiển thị cảnh báo các dòng không khớp
```

### 4.4 Luồng luyện code (hub ↔ DMOJ)

```
Học sinh vào hub /dmoj
    │
    ├─ Hub hiển thị: thống kê (đọc DB dmoj), phân loại chủ đề,
    │  bài nộp gần đây, bảng xếp hạng
    │
    └─ Bấm "Vào luyện code ngay" ──────────► DMOJ site (port 8081)

Trên DMOJ site (hệ thống riêng):
    │
    ├─ Học sinh đăng nhập (tài khoản giáo viên cấp)
    ├─ Chọn bài → viết code → Submit
    │
    ▼
    Django site tạo Submission (status QU)
    │
    ▼
    Celery worker (Redis queue) nhận task
    │
    ▼
    Bridged chuyển submission sang judge (port 9998 → 9999)
    │
    ▼
    DMOJ judge-server:
        ├─ Nạp init.yml + archive zip từ ProblemData
        ├─ Chạy từng test trong sandbox (seccomp + rlimit)
        └─ Trả kết quả: "Test case N AC [0.019s | 10432kb]"
    │
    ▼
    Django site cập nhật judge_submission:
        status = 'D', result = 'AC', points = 100
    │
    ▼
    Hub đọc lại DB dmoj → hiển thị thống kê mới nhất
```

**Tại sao hub không tự chấm?** Judge cần sandbox cấp OS (seccomp, namespaces),
rlimit CPU/RAM, và hàng chục executor đa ngôn ngữ — tất cả đã có sẵn trong DMOJ.
Hub chỉ cần đọc kết quả.

### 4.5 Luồng tài liệu buổi học (Office → PDF)

```
Giáo viên → /admin/lessons → upload nhiều tệp
    │
    ▼
LessonFileService::store()
    ├─ Lưu file gốc vào storage/lessons/
    ├─ PDF/ảnh  → xem trực tiếp
    ├─ TXT      → bọc thành HTML
    └─ Office   → đẩy job vào storage/convert/queue/
                        │
                        ▼
            bin/convert-worker.sh (systemd hub-convert, chạy NGOÀI Apache)
                ├─ LibreOffice headless --convert-to pdf
                └─ Ghi PDF vào storage/lessons/view/
                        │
                        ▼
            LessonController::index() gọi syncViewPaths()
                → cập nhật lesson_files.view_path
                → hiện nút "Xem" trên web
```

> **Lý do cần worker ngoài:** Apache trên Ubuntu bị systemd chặn `/proc`
> (`PrivateTmp`, không thấy `/proc`), LibreOffice không chạy được trong request.

### 4.6 Luồng AI (RAG + GraphRAG)

```
Giáo viên nạp tài liệu → /admin/ai
    │
    ▼
RagService::ingest(title, content, ...)
    ├─ Chia chunk (~1100 ký tự, overlap 180)
    ├─ OllamaClient::embed("nomic-embed-text", chunk)  → vector 768 chiều
    ├─ Lưu ai_chunks.embedding (pgvector)
    └─ (tuỳ chọn) buildGraph()
            ├─ Prompt LLM: trích JSON {entities, relations}
            ├─ Lưu ai_entities + ai_relations (kèm embedding)
            └─ Tạo đồ thị tri thức

Khi hỏi → /ai → POST /api/ai/chat
    ├─ RagService::buildPrompt()
    │       ├─ retrieve(): cosine similarity trên ai_chunks (top 6, ngưỡng 0.25)
    │       ├─ graphContext(): tìm thực thể gần → mở rộng quan hệ 1 bước
    │       └─ Ghép ngữ cảnh + hướng dẫn trích [Nguồn N]
    ├─ OllamaClient::chat(model, messages)
    └─ recordUsage(): ghi token, thời gian, chi phí vào ai_messages + ai_usage_daily
```

---

## 5. Use case chi tiết

### 5.1 Giáo viên

#### UC-01: Cấp tài khoản cho cả lớp từ Excel

| Bước | Hành động |
|---|---|
| 1 | Vào `/admin/students` |
| 2 | Chuẩn bị Excel có cột "Họ và tên", "Lớp", "Email" (thứ tự tuỳ ý) |
| 3 | Chọn tệp, nhấn **Import & cấp tài khoản** |
| 4 | Hệ thống tự dò cột, cấp tài khoản, sinh username/mật khẩu/mã HS |
| 5 | Bảng thông tin hiện ra → nhấn **Sao chép tất cả** → gửi học sinh |

**Ngoại lệ:** học sinh đã tồn tại (cùng tên + lớp) bị bỏ qua, có thông báo số lượng.

#### UC-02: Nhập điểm một bài kiểm tra từ file Excel của tổ bộ môn

| Bước | Hành động |
|---|---|
| 1 | `/admin/grades` → tạo bài "Kiểm tra 15 phút", chọn lớp, hệ số |
| 2 | Vào bài, chọn tệp Excel điểm |
| 3 | Hệ thống tự nhận diện cột điểm, map học sinh theo mã/tên |
| 4 | Xem bảng điểm; dòng nào không khớp hiện cảnh báo để sửa |

**Ngoại lệ:** nếu file có nhiều cột điểm, hệ thống lấy cột đầu tiên và ghi chú.

#### UC-03: Ghim kỳ thi HSG lên trang chủ

| Bước | Hành động |
|---|---|
| 1 | Tạo kỳ thi ở `/admin/contests`, đặt hạn nộp |
| 2 | Vào `/admin/homepage` → chọn kỳ thi ở **Kỳ thi nổi bật** |
| 3 | Nhập **Thông báo trên cùng**: "Nộp bài trước 20/12" |
| 4 | Lưu → trang chủ hiện khối nổi bật màu vàng + banner thông báo |

#### UC-04: Kiểm soát máy chủ DMOJ & giao bài cho đội tuyển

| Bước | Hành động |
|---|---|
| 1 | `/admin/dmoj` xem trạng thái 4 service, judge online/offline |
| 2 | Bật máy chủ bằng nút **Bật máy chủ** (hub gọi systemctl) |
| 3 | **Đồng bộ bài** — đọc danh sách bài từ DB dmoj sang hub |
| 4 | **Đồng bộ tài khoản** — tạo tài khoản DMOJ cho học sinh (mật khẩu tạm `Hub@<mã HS>`) |
| 5 | Học sinh sang DMOJ làm bài; giáo viên xem thống kê tại `/admin/dmoj` |

> Hub **không tạo bài** — bài được tạo trên DMOJ site hoặc qua `bin/generate_dmoj_problems.py`. 

#### UC-05: Kiểm tra kết quả học tập cả lớp

| Bước | Hành động |
|---|---|
| 1 | `/admin/grades/report` |
| 2 | Chọn lớp |
| 3 | Xem bảng: mỗi học sinh 1 dòng, mỗi bài 1 cột, cột **TB** tính theo hệ số |
| 4 | Điểm < 5 tô đỏ, ≥ 8 tô xanh để dễ nhận biết |

#### UC-06: Upload tài liệu buổi học cho học sinh xem online

| Bước | Hành động |
|---|---|
| 1 | `/admin/lessons` → tạo buổi, nhập số buổi + lớp |
| 2 | Chọn nhiều tệp (PDF, Word, Excel, PPT, ảnh) |
| 3 | Lưu → Word/Excel/PPT tự chuyển PDF sau ~15 giây |
| 4 | Học sinh vào `/bai-giang` bấm **Xem** để đọc trực tiếp |

#### UC-07: Nhờ AI soạn đề / tóm tắt tài liệu

| Bước | Hành động |
|---|---|
| 1 | `/admin/ai` → thêm tài liệu (giáo trình, quy định) vào kho tri thức |
| 2 | Chọn **Dựng đồ thị tri thức** để AI hiểu quan hệ khái niệm |
| 3 | Vào `/ai`, bật RAG + GraphRAG, đặt câu hỏi |
| 4 | AI trả lời kèm trích nguồn `[Nguồn 1]` để kiểm chứng |

### 5.2 Học sinh

#### UC-08: Xem tài liệu bài giảng (không cần đăng nhập)

| Bước | Hành động |
|---|---|
| 1 | Vào `/bai-giang` |
| 2 | Lọc theo lớp hoặc buổi |
| 3 | Bấm **Xem** → PDF hiện trong khung, hoặc **Tải** bản gốc |

#### UC-09: Nộp bài thi

| Bước | Hành động |
|---|---|
| 1 | Vào `/ky-thi` (hoặc bấm banner trên trang chủ) |
| 2 | Chọn kỳ thi đang mở |
| 3 | Nhập họ tên, chọn tệp (nhiều tệp được), ghi chú |
| 4 | Nhấn **Gửi bài** → nhận thông báo thành công |
| 5 | Giáo viên chấm điểm → học sinh xem lại trạng thái ở cùng trang |

**Ràng buộc:** chặn nộp trùng trong 2 phút; không nộp được sau hạn.

#### UC-10: Làm bài luyện code (trên DMOJ site)

| Bước | Hành động |
|---|---|
| 1 | Vào hub `/dmoj` — xem giới thiệu, chủ đề, thống kê |
| 2 | Bấm **Vào luyện code ngay** → chuyển sang DMOJ (cổng 8081) |
| 3 | Đăng nhập DMOJ bằng tài khoản giáo viên cấp |
| 4 | Chọn bài → chọn ngôn ngữ (Python/C++/C) → viết code |
| 5 | Bấm **Submit!** → DMOJ chấm, hiện AC/WA/TLE từng test |
| 6 | Xem lại tại hub: `/dmoj/submissions`, `/dmoj/leaderboard` (đọc từ DB) |

> **Hub không nhận code.** Nếu gọi API nộp qua hub, hub trả 409 kèm link sang DMOJ.

#### UC-11: Ôn tập trắc nghiệm

| Bước | Hành động |
|---|---|
| 1 | Vào `/on-tap` |
| 2 | Lọc theo chủ đề |
| 3 | Chọn đáp án → hiện ngay đúng/sai + giải thích |
| 4 | Theo dõi tiến độ và điểm ở đầu trang |

#### UC-12: Tra cứu chứng nhận

| Bước | Hành động |
|---|---|
| 1 | Vào `/chung-nhan` |
| 2 | Nhập mã (VD `MHH-26-05DD24`) |
| 3 | Xem thẻ chứng nhận: tên, chức danh, đơn vị cấp, ngày, kết quả |

### 5.3 Khách (nhà tuyển dụng, phụ huynh)

| Use case | Đường dẫn |
|---|---|
| Xem CV in được / tải PDF | `/cv` |
| Xem trang chủ giới thiệu | `/` |
| Xem bảng thành tích | `/thanh-tich` (nếu bật public) |
| Xem blog kỹ thuật | `/blog` |
| Xem thời khoá biểu | `/thoi-khoa-bieu` |
| Xem lịch thi | `/lich-thi` |
| Xem đề bài & bảng xếp hạng | `/dmoj`, `/dmoj/leaderboard` |

---

## 6. Mô hình dữ liệu

### 6.1 Nhóm bảng

| Nhóm | Bảng | Mục đích |
|---|---|---|
| **Người dùng** | `users` | Giáo viên + học sinh (role), mã HS, lớp, tài khoản DMOJ |
| **Lớp & lịch** | `classes`, `timetable`, `attendance`, `exam_schedule` | Lớp, tiết học tuần, điểm danh, lịch thi công bố |
| **Điểm số** | `grade_items`, `grades`, `import_logs` | Bài kiểm tra, điểm từng HS, nhật ký import |
| **Kỳ thi nộp bài** | `contests`, `submissions` | Kỳ thi có hạn nộp, bài nộp kèm file |
| **DMOJ** | `dmoj_problems`, `dmoj_submissions` | 119 bài + lịch sử nộp/chấm |
| **Tài liệu** | `lessons`, `lesson_files`, `posts` | Buổi học + tệp, blog |
| **Câu hỏi & chứng nhận** | `questions`, `certificates` | Ngân hàng trắc nghiệm, chứng nhận số |
| **Thành tích & tài nguyên** | `achievements`, `resources` | Bảng vàng, kho link |
| **AI / RAG** | `ai_documents`, `ai_chunks`, `ai_entities`, `ai_relations`, `ai_conversations`, `ai_messages`, `ai_usage_daily`, `ai_models` | Kho tri thức + vector + đồ thị + thống kê |
| **Hệ thống** | `settings` | Cấu hình (trang chủ, model mặc định, phân quyền) |

### 6.2 Quan hệ chính

```
users (role=teacher)  ──┐
                        ├──► classes (name)
users (role=student) ───┘         │
    │                             ├──► timetable
    ├──► grades ◄── grade_items   └──► attendance
    │
    ├──► dmoj_submissions ◄── dmoj_problems
    │
    └──► submissions ◄── contests

lessons ──► lesson_files ──► storage/lessons/view/*.pdf

ai_documents ──► ai_chunks (vector 768)
             └──► ai_entities ──► ai_relations
```

### 6.3 Điểm thiết kế đáng chú ý

- **`users` gộp cả giáo viên và học sinh** — phân biệt bằng `role`. Đơn giản hoá auth và cho phép một bảng điểm tham chiếu trực tiếp `student_id`.
- **`dmoj_problems` là bản sao nhẹ của manifest** — không lưu test case trong DB, test nằm ở `storage/dmoj/problems/<CODE>/`. DB chỉ cần metadata để hiển thị.
- **`grades` có `UNIQUE (grade_item_id, student_id)`** — cho phép `ON CONFLICT DO UPDATE`, import lại không tạo bản trùng.
- **`ai_chunks.embedding vector(768)`** — khớp chiều của `nomic-embed-text`, có index `ivfflat` cho tìm kiếm nhanh.

---

## 7. Phân quyền

### 7.1 Hai tầng

**Tầng 1 — theo nhóm chức năng** (`helpers/Access.php`), cấu hình được ở `/admin/access`:

| Nhóm | Mặc định | Đường dẫn |
|---|---|---|
| Trợ lý AI | Chỉ giáo viên | `/ai`, `/api/ai/*` |
| Bảng vàng thành tích | Chỉ giáo viên | `/thanh-tich` |
| Nộp bài theo kỳ thi | Công khai | `/ky-thi` |
| Chấm code DMOJ | Công khai | `/dmoj`, `/api/dmoj/*` |
| Tài liệu buổi học | Công khai | `/bai-giang` |
| Kho tài nguyên | Công khai | `/tai-nguyen` |
| Góc viết | Công khai | `/blog` |
| Trang CV | Công khai | `/cv` |

**Tầng 2 — theo vai trò** trong controller:

| Kiểm tra | Dùng ở | Hành vi |
|---|---|---|
| `Security::requireTeacher()` | Toàn bộ `/admin/*`, `/ai` | Học sinh nhận trang 403 |
| `Security::isStudent()` | Nộp DMOJ, nộp kỳ thi | Giáo viên không nộp được |
| `Security::requireLogin()` | Trang cần đăng nhập | Chuyển `/login` |

### 7.2 Nguyên tắc thiết kế

> **Học sinh chỉ xem tài liệu, bài giảng, blog... Muốn vào thi, chấm code, lập trình
> thì phải đăng nhập bằng tài khoản giáo viên cấp.**

Được hiện thực đúng như vậy:
- Trang `/bai-giang`, `/blog`, `/cv`, `/thoi-khoa-bieu`, `/lich-thi`, `/on-tap`, `/dmoj` (xem đề) — **không cần đăng nhập**
- Nộp bài (`/ky-thi/{id}` → submit) và chấm code (`POST /api/dmoj/*/submit`) — **bắt buộc đăng nhập với role student**

---

## 8. Tích hợp dịch vụ ngoài

### 8.1 DMOJ site + Judge (hệ thống riêng)

DMOJ chạy như **một hệ thống độc lập**, không nhúng vào hub.

#### Kiến trúc 4 tiến trình

| Service (systemd) | Vai trò | Cổng |
|---|---|---|
| `dmoj-celery` | Worker xử lý hàng đợi nộp bài (Redis) | — |
| `dmoj-bridged` | Cầu nối site ↔ judge | 9998 (django), 9999 (judge) |
| `dmoj-site` | Django web — giao diện làm bài | 8081 |
| `dmoj-judge` | Máy chấm, sandbox seccomp | 9999 |

#### Cài đặt

```bash
sudo bin/dmoj-setup.sh          # clone site + judge, tạo venv, cấu hình
cd dmoj/site
sudo -u dmoj-judge ../site-venv/bin/python manage.py migrate
sudo -u dmoj-judge ../site-venv/bin/python manage.py import_hub_problems
sudo -u dmoj-judge ../site-venv/bin/python manage.py attach_hub_data
sudo -u dmoj-judge ../site-venv/bin/python manage.py addjudge hub hub-local-key-2026
sudo -u dmoj-judge ../site-venv/bin/python manage.py createsuperuser
```

#### Bật / tắt

```bash
sudo bin/dmoj-start.sh start     # hoặc nút trên /admin/dmoj
sudo bin/dmoj-start.sh stop
sudo bin/dmoj-start.sh status
```

Hoặc qua systemd trực tiếp:

```bash
sudo systemctl {start,stop,status} dmoj-{celery,bridged,site,judge}
```

#### Cấu hình thư mục

```
dmoj/
├── site/              # Django site (github.com/DMOJ/site)
│   └── dmoj/local_settings.py    # DB, SECRET_KEY, SITE_NAME
├── site-venv/         # Python venv cho site
├── judge-server/      # Judge (github.com/DMOJ/judge-server)
│   └── venv/          # Python venv cho judge
├── judge.yml          # Cấu hình judge (runtime python3/g++/gcc)
├── media/ static/ logs/ run/
```

#### Database riêng

DMOJ dùng database `dmoj` (PostgreSQL) **tách biệt** với `hub`:

```sql
CREATE ROLE dmoj LOGIN PASSWORD '...';
CREATE DATABASE dmoj OWNER dmoj;
```

Hub đọc DB này (chỉ SELECT) để hiển thị thống kê — cấu hình `DMOJ_DB_*`.

#### Hub điều khiển DMOJ qua systemd

`/etc/sudoers.d/hub-dmoj`:

```sudoers
www-data ALL=(root) NOPASSWD: /usr/bin/systemctl start dmoj-bridged dmoj-site dmoj-judge
www-data ALL=(root) NOPASSWD: /usr/bin/systemctl stop dmoj-bridged dmoj-site dmoj-judge
www-data ALL=(root) NOPASSWD: /usr/bin/systemctl stop dmoj-judge dmoj-site dmoj-bridged
www-data ALL=(root) NOPASSWD: /usr/bin/systemctl is-active *
```

#### Vì sao tách riêng?

- DMOJ judge cần **sandbox seccomp** — Apache/PHP không chạy được bên trong
- DMOJ có **hàng chục ngàn dòng code** — không nên nhúng vào ứng dụng nhỏ
- Có thể cập nhật DMOJ độc lập mà không ảnh hưởng hub
- Có thể chạy DMOJ trên máy chủ khác (đặt `DMOJ_SITE_URL` + `DMOJ_DB_HOST`)

### 8.2 Ollama (AI nội bộ)

| Endpoint | Dùng cho |
|---|---|
| `POST /api/chat` | Chat + token count (`prompt_eval_count`, `eval_count`) |
| `POST /api/embeddings` | Vector hoá cho RAG (model `nomic-embed-text`, 768 chiều) |
| `GET /api/tags` | Danh sách model cài sẵn |
| `POST /api/show` | Chi tiết model (context, quantization, capabilities) |
| `POST /api/me` | Tài khoản Ollama Cloud (email, plan) |
| `GET /api/balance` | Số dư tín dụng thật (allowance, used, purchased, chu kỳ) |
| `GET /api/usage?range=7d` | Thống kê sử dụng thật (requests, USD, tokens, theo model) |

> Toàn bộ số liệu tài khoản trong `/admin/ai` và `/admin/ai/stats` là **số thật từ Ollama Cloud**,
> không phải ước tính của hub. Dữ liệu chat không rời máy chủ khi dùng model local.

### 8.3 LibreOffice (chuyển Office → PDF)

- Chạy trong **systemd service `hub-convert`** (hoặc trong container khi dùng Docker).
- Đọc job từ `storage/convert/queue/*.job`, ghi PDF vào `storage/lessons/view/`.
- Không chạy trong request Apache vì bị chặn `/proc`.

### 8.4 PhpSpreadsheet

- Đọc `.xlsx` / `.xls` cho import học sinh và import điểm.
- CSV đọc bằng `fgetcsv` (tự đoán dấu phân cách `,` `;` `\t`).

---

## 9. Bộ 119 bài tập DMOJ

### 9.1 Phân bố

| Chủ đề | Số bài |
|---|---|
| Mảng | 24 |
| Xâu | 20 |
| Vòng lặp | 16 |
| Rẽ nhánh | 13 |
| Nhập xuất | 12 |
| Số học | 11 |
| Quy hoạch động | 8 |
| Sắp xếp | 7 |
| Ngăn xếp | 3 |
| Đồ thị | 3 |
| Tìm kiếm | 1 |
| Hàng đợi | 1 |

| Độ khó | Số bài |
|---|---|
| Dễ | 55 |
| Trung bình | 46 |
| Khó | 18 |

### 9.2 Cách sinh test (đảm bảo đáp án đúng)

Script `bin/generate_dmoj_problems.py` khai báo mỗi bài gồm:

```python
add("TONG2SO", "Tổng hai số", "Nhập xuất", "easy",
    "Cho hai số nguyên a, b. Tính a + b.",
    "Một dòng gồm a, b.", "Một số nguyên là tổng a + b.",
    [("1 2", "3")],                                    # ví dụ công khai
    lambda r: f"{randint(-1e9,1e9)} {randint(-1e9,1e9)}",  # sinh input
    lambda s: str(sum(map(int, s.split()))))               # lời giải chuẩn
```

- Test mẫu lấy từ `samples`
- 15 test sinh ngẫu nhiên từ `gen()`
- Output **luôn** tính bằng `solve(input)` → không bao giờ lệch đáp án
- Đã kiểm chứng: **1906 test trên 119 bài, 100% output khớp lời giải chuẩn**

### 9.3 Đóng gói chuẩn DMOJ

```
storage/dmoj/problems/TONG2SO/
├── init.yml                 # archive + test_cases + limits
├── TONG2SO.dmoj.zip         # archive chứa test/1.in, test/1.out, ...
├── test/1.in 1.out 2.in ... # bản rời để dễ xem
└── statement/problem.md     # đề bài markdown
```

`init.yml`:

```yaml
archive: TONG2SO.dmoj.zip
test_cases:
- in: test/1.in
  out: test/1.out
  points: 0          # test mẫu, 0 điểm
- in: test/2.in
  out: test/2.out
  points: 1
...
limits:
  time: 1s
  memory: 256m
```

### 9.4 Vòng đời thêm bài mới

```
1. Sửa bin/generate_dmoj_problems.py — thêm add(...)
2. python3 bin/generate_dmoj_problems.py   # sinh lại tất cả
3. /admin/dmoj → Đồng bộ 119 bài           # sync manifest vào DB
4. Học sinh thấy bài mới ngay ở /dmoj
```

---

## 10. Quy trình cài đặt

### 10.1 Gói hệ thống

```bash
sudo apt update
sudo apt install -y \
    php8.5 php8.5-cli php8.5-pgsql php8.5-gd php8.5-zip php8.5-mbstring php8.5-curl \
    apache2 libapache2-mod-php8.5 \
    postgresql postgresql-18-pgvector \
    libreoffice-writer libreoffice-calc libreoffice-impress \
    python3.11 python3.11-venv python3.11-dev \
    redis-server build-essential libseccomp-dev \
    git curl unzip gcc g++ make

# Công cụ biên dịch style cho DMOJ site
sudo npm install -g sass postcss-cli autoprefixer
```

### 10.2 PostgreSQL

```bash
sudo -u postgres psql -c "CREATE ROLE hub_app LOGIN PASSWORD 'mat_khau_manh';"
sudo -u postgres createdb -O hub_app hub
sudo -u postgres psql -d hub -c "CREATE EXTENSION IF NOT EXISTS vector;"
```

### 10.3 PHP & Composer

```bash
cd /var/www/root
composer install --no-interaction        # cài PhpSpreadsheet
composer dump-autoload -o                # bắt buộc sau khi thêm controller
```

### 10.4 Cài DMOJ site + judge vào `dmoj/`

DMOJ là **hệ thống riêng** nằm trong thư mục dự án nhưng chạy độc lập
(database riêng, venv riêng, user hệ thống riêng, port riêng).

```bash
cd /var/www/root
sudo bin/dmoj-setup.sh            # clone site + judge, tạo venv, tạo user dmoj-judge
```

Script thực hiện:

| Bước | Kết quả |
|---|---|
| `useradd -r dmoj-judge` | User chạy judge, không phải root |
| Clone `DMOJ/site` → `dmoj/site` | Django app |
| `git submodule update --init --recursive` | `resources/libs` (frontend) |
| `python3.11 -m venv dmoj/site-venv` | Venv site |
| `pip install -r requirements.txt` | Django 4.2, Celery, psycopg2… |
| Clone `DMOJ/judge-server` → `dmoj/judge-server` | Bộ chấm |
| `pip install -e judge-server` vào `judge-server/venv` | Venv judge riêng |
| Tạo `dmoj/judge.yml` | Cấu hình judge |
| Tạo `dmoj/{media,static,logs,run}` | Thư mục ghi |

Database riêng:

```bash
sudo -u postgres psql -c "CREATE ROLE dmoj LOGIN PASSWORD 'dmoj_secure_2026';"
sudo -u postgres createdb -O dmoj dmoj
```

Cấu hình `dmoj/site/dmoj/local_settings.py` — xem đầy đủ ở
[docs/README.md §3.9](README.md). Điểm bắt buộc:

| Thiết lập | Giá trị | Lý do |
|---|---|---|
| `LANGUAGE_CODE` | `'en'` | DMOJ không có locale `vi` cho `jsi18n` |
| `COMPRESS_ENABLED` | `False` | Tránh lỗi offline compressor |
| `STATICFILES_FINDERS` | thêm `compressor.finders.CompressorFinder` | Bắt buộc khi `COMPRESS_ENABLED=False` |
| `ALLOWED_HOSTS` | `['*']` | Chạy sau Apache/reverse proxy |

Migrate + nạp bài:

```bash
cd dmoj/site
sudo -u dmoj-judge ../site-venv/bin/python manage.py migrate
sudo -u dmoj-judge ./make_style.sh
sudo -u dmoj-judge ../site-venv/bin/python manage.py collectstatic --noinput
sudo -u dmoj-judge ../site-venv/bin/python manage.py compilejsi18n
sudo -u dmoj-judge ../site-venv/bin/python manage.py import_hub_problems
sudo -u dmoj-judge ../site-venv/bin/python manage.py attach_hub_data
sudo -u dmoj-judge ../site-venv/bin/python manage.py addjudge hub hub-local-key-2026
sudo -u dmoj-judge ../site-venv/bin/python manage.py createsuperuser --username admin
```

### 10.5 Dịch vụ DMOJ (5 systemd unit)

| Service | Lệnh | Vai trò |
|---|---|---|
| `dmoj-events` | `node websocket/daemon.js` | **Event daemon — realtime trạng thái chấm** |
| `dmoj-bridged` | `manage.py runbridged` | Cầu nối site ↔ judge |
| `dmoj-site` | `manage.py runserver 127.0.0.1:8081` | Django site |
| `dmoj-celery` | `celery -A dmoj worker` | Hàng đợi nộp bài (Redis) |
| `dmoj-judge` | `judge-server/venv/bin/dmoj -c judge.yml` | Sandbox chấm code |

```bash
sudo systemctl daemon-reload
sudo bin/dmoj-start.sh            # bật cả 5
sudo bin/dmoj-start.sh status
```

**Bắt buộc** nới `ProtectSystem=false` + `PrivateTmp=false` cho cả 5 unit —
nếu không judge không tạo được sandbox và site không ghi được media.

**Realtime:** DMOJ mặc định tắt đẩy sự kiện. Để học sinh thấy từng test được
chấm ngay (không phải F5), bật trong `dmoj/site/dmoj/local_settings.py`:

```python
EVENT_DAEMON_USE = True
EVENT_DAEMON_POST = 'ws://127.0.0.1:9997/'
EVENT_DAEMON_GET  = os.environ.get('DMOJ_EVENT_WS_URL', 'ws://127.0.0.1:9996/')
EVENT_DAEMON_POLL = os.environ.get('DMOJ_EVENT_POLL_URL', 'http://127.0.0.1:9995/channels/')
```

Cần `pip install websocket-client` vào `site-venv` và
`npm install ws simplesets qu` trong `dmoj/site/websocket/`. Sau khi sửa
settings phải **restart `dmoj-bridged` + `dmoj-celery`** (chúng đọc config lúc
khởi động). Port 9998/9999 đã dùng cho bridged — daemon chọn 9995/9996/9997.

### 10.6 Sinh bộ 119 bài tập

```bash
sudo mkdir -p storage/dmoj && sudo chown www-data:www-data storage/dmoj
sudo -u www-data python3 bin/generate_dmoj_problems.py
```

Sau đó nạp vào DMOJ (bước 10.4 — `import_hub_problems` + `attach_hub_data`).

### 10.7 Ollama

```bash
curl -fsSL https://ollama.com/install.sh | sh
ollama pull qwen2.5-coder:7b
ollama pull qwen2.5-coder:1.5b
ollama pull nomic-embed-text      # bắt buộc cho RAG
```

### 10.8 Worker chuyển PDF

```bash
sudo systemctl enable --now hub-convert
sudo systemctl status hub-convert
# Log: storage/convert/worker.log
```

### 10.9 Quyền thư mục

```bash
sudo chown -R www-data:www-data storage data vendor
sudo chmod -R 775 storage data
```

### 10.10 Tạo giáo viên đầu tiên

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
    echo "Đã tạo admin\n";
}
'
```

### 10.11 Dữ liệu mẫu (tuỳ chọn)

```bash
sudo -u www-data php bin/seed.php
```

Nạp thành tích từ CV, bài viết, kỳ thi mẫu, 5 bài luyện code mẫu.

---

## 11. Triển khai Docker

```bash
cp .env.example .env      # đặt DB_PASSWORD, ADMIN_PASSWORD
docker compose up -d --build
docker compose exec app php -r 'require "config/Database.php"; Database::bootstrap();'
```

`docker-compose.yml` khởi tạo 2 service:

| Service | Image | Vai trò |
|---|---|---|
| `db` | `pgvector/pgvector:pg18` | PostgreSQL + pgvector |
| `app` | build từ `Dockerfile` | PHP 8.5 + Apache + LibreOffice + DMOJ deps |

**DMOJ nằm ngoài container.** Hub trong Docker kết nối tới DMOJ của máy host:

```env
DMOJ_SITE_URL=http://host.docker.internal:8081
DMOJ_DB_HOST=host.docker.internal
DMOJ_DB_NAME=dmoj
DMOJ_DB_USER=dmoj
DMOJ_DB_PASSWORD=dmoj_secure_2026
```

Lý do: judge-server cần tạo sandbox `seccomp`/`rlimit` và watch thư mục problem —
chạy trong container sẽ phải `seccomp=unconfined` và bind-mount `storage/dmoj`,
phức tạp hơn nhiều so với chạy trực tiếp trên host.

---

## 11A. Trợ lý AI (2 phạm vi) & Nhắc việc

### 11A.1 Kiến trúc AI

```
                    ┌──────────────────────────────┐
                    │        AiManager             │
                    │  forScope('public'|'admin')  │
                    └───────────┬──────────────────┘
                                │
              ┌─────────────────┴─────────────────┐
              ▼                                   ▼
     OllamaProvider                      DeepSeekProvider
   (local/cloud, NDJSON stream)      (API ngoài, SSE stream)
              │                                   │
              └───────────► ChatProvider ◄────────┘
                        {chat, stream, models}
```

| File | Trách nhiệm |
|---|---|
| `service/Ai/AiManager.php` | Đọc `ai_{scope}_provider` + `ai_{scope}_model`, tự lùi về Ollama nếu provider không sẵn sàng |
| `service/Ai/ChatProvider.php` | Interface: `chat()`, `stream()`, `models()`, `available()` |
| `service/Ai/OllamaProvider.php` | Đọc NDJSON từ `/api/chat`, bóc `message.content` từng dòng |
| `service/Ai/DeepSeekProvider.php` | Đọc SSE `data: {...}`, bóc `choices[0].delta.content` |
| `service/Ai/DocumentExtractor.php` | PDF (pdftotext), DOCX/PPTX (OOXML), XLSX (PhpSpreadsheet), Office cũ (LibreOffice) |
| `service/Ai/DocumentGenerator.php` | `outline()` → `revise()` → `buildFromOutline()`, chuẩn hoá schema + gắn ảnh |
| `service/Ai/PptxBuilder.php` | 14 layout slide kiểu tạp chí, nhúng ảnh, hỗ trợ `**nhấn màu**` |
| `service/Ai/DocxBuilder.php` | Sinh OOXML Word thuần, không cần thư viện ngoài |
| `service/Ai/SlideImageService.php` | Tìm/sinh ảnh cho slide (AI → Openverse → Wikimedia), cache + chuẩn hoá 16:9 |
| `service/Ai/Theme.php` | 10 bộ màu dùng chung cho PPTX, trang xem trước và canvas JS |
| `assets/js/ai-slides.js` | Canvas 16:9 vẽ đúng bố cục PPTX + khung duyệt kịch bản |
| `service/Ai/UrlImporter.php` | Nạp URL, chặn 26 domain paywall |

### 11A.2 Luồng chat admin (stream)

```
GET  /admin/ai/chat            → giao diện
POST /api/ai/admin/stream      → SSE
   ├─ meta  {conversation_id, sources[], attachments[]}
   ├─ delta {text}             → JS nối dần vào bong bóng
   └─ done  {content, tokens, cost_usd, duration_ms}
```

Lưu DB: `ai_messages` (role, content, tokens, cost, sources),
`ai_attachments` (file + text đã trích), `ai_conversations` (scope='admin').

### 11A.3 Luồng tạo slide 3 bước (duyệt kịch bản → tạo ảnh → dựng tệp)

Thiết kế theo cách Gamma/Canva làm: **chưa dựng tệp ngay**. AI đề xuất kịch bản
trước, người dùng đọc và yêu cầu sửa, khi đồng ý mới tìm ảnh và xuất `.pptx`.

```
Bước 1 — soạn kịch bản (chưa có tệp)
POST /api/ai/admin/slide/outline  {kind, prompt, attachment_ids[]}
  → {outline:{title, subtitle, image_query, slides[]}, layouts[]}

Bước 2 — sửa kịch bản (gửi lại toàn bộ outline + yêu cầu)
POST /api/ai/admin/slide/revise   {kind, outline, instruction}
  → {outline, changed}            ← model chỉ đổi phần được yêu cầu

Bước 3 — tìm ảnh cho từng slide rồi dựng tệp (SSE)
POST /api/ai/admin/slide/render   {kind, outline, theme, images:bool}
  ├─ stage {images|building, message}
  ├─ image {index, total, percent, message}   ← thanh tiến trình
  └─ done  {id, size, download, preview, outline}  ← outline kèm image_file
```

**Mỗi slide có một ảnh riêng:** trường `image_query` (tiếng Anh, 3–8 từ, mô tả
cảnh chụp được) do LLM đề xuất. `DocumentGenerator::attachImages()` gom
tất cả từ khoá rồi gọi `SlideImageService::findMany()` — tải **song song theo lô
2 ảnh** để không bị dịch vụ miễn phí trả 402.

| Nguồn ảnh (theo thứ tự) | Ghi chú |
|---|---|
| `image.pollinations.ai` | Sinh ảnh theo mô tả, khớp chủ đề nhất. Có API key thì nhanh/ổn định hơn |
| Openverse API | Ảnh thật giấy phép CC (Flickr…) |
| Wikimedia Commons | Ảnh thật giấy phép tự do, dự phòng cuối |

Ảnh được chuẩn hoá về JPEG 1600×900 (cắt giữa, lùi 4% mỗi cạnh để bỏ watermark),
cache theo `sha1(từ khoá|seed|style)` tại `storage/ai/images/` nên tạo lại cùng
chủ đề không phải gọi mạng. Không tìm được ảnh thì layout tự vẽ nền gradient.

**Chống ảnh sai nghĩa.** Kho ảnh thật không có gì đúng cho chủ đề lập trình, nên:

- `isAbstract()` chặn hẳn kho ảnh với từ khoá như `python`, `loop`, `range`,
  `algorithm`, `vòng lặp`, `thuật toán`, `cơ sở dữ liệu`…
- `relevant()` chỉ nhận ảnh khi tiêu đề/tag chứa ít nhất một từ khoá (≥ 4 ký tự).
- Slide có mã nguồn dùng layout `content` + trường `text`: `looksLikeCode()` nhận
  diện rồi `PptxBuilder::codeBlock()` / `codeHtml()` vẽ khối code nền tối, chữ
  đơn cách, ray nhấn — thay vì cố chèn ảnh.

**Cấu hình** (`/admin/settings#slide`): bộ màu mặc định, bật/tắt sinh ảnh AI,
API key, model, phong cách ảnh thêm vào prompt, thời gian chờ mỗi ảnh.

### 11A.4 Bộ layout slide

`PptxBuilder` và `assets/js/ai-slides.js` vẽ **cùng một bố cục** (cùng toạ độ
tỉ lệ) để khung xem trong chat đúng bằng tệp `.pptx` sẽ tải về.

| Layout | Dùng khi |
|---|---|
| `cover` | Bìa: ảnh phủ toàn slide + lớp phủ gradient + tiêu đề lớn |
| `image` | Ảnh lớn; vị trí do **AI tự chọn** qua `image_side` (xem dưới) |
| `portrait` | Giới thiệu một người: ảnh tròn viền nhấn + tên + mô tả |
| `photo-cards` | 3 thẻ, mỗi thẻ có ảnh riêng phía trên (ảnh lấy từ `cards[].image_query`) |
| `content` | Tiêu đề + bullets, ảnh bo góc bên phải nếu có |
| `split` | Ảnh trái 46%, panel chữ phải |
| `stats` | 2–4 thẻ số liệu lớn |
| `cards` | Đúng 3 thẻ nội dung có số thứ tự |
| `steps` | Quy trình tuần tự (tối đa 5 bước, có ray nối) |
| `gallery` | 3 ảnh + chú thích |
| `compare` | Hai cột đối chiếu (trước/sau, ưu/nhược) |
| `timeline` | Mốc thời gian ngang |
| `agenda` | Mục lục đánh số |
| `section` | Chuyển chương: số lớn + tiêu đề |
| `quote` | Trích dẫn (thanh nhấn dọc + nhãn, canh giữa theo chiều dọc) |
| `closing` | Kết: cảm ơn + liên hệ |

**AI tự thiết kế cách đặt ảnh.** Với layout `image`, LLM chọn trường `image_side`
thay vì luôn phủ ảnh làm nền — nhờ vậy bộ slide có nhịp điệu, không "slide nào
cũng ảnh nền":

| `image_side` | Bố cục |
|---|---|
| `right` | Ảnh panel 46% bên phải, chữ bên trái (mặc định, dùng nhiều nhất) |
| `left` | Ảnh panel bên trái, chữ bên phải — đổi khi slide trước đã `right` |
| `full` | Ảnh phủ toàn slide + lớp phủ, chữ đè — tối đa 2 slide mỗi bộ |
| `top` | Ảnh dải trên 46%, chữ chia 2 cột phía dưới |
| `bottom` | Ảnh dải dưới, chữ phía trên |
| `circle` | Ảnh tròn viền nhấn bên phải, chữ nửa trái |

Toạ độ từng vùng nằm ở `PptxBuilder::imageRegions()` và được `assets/css/ai-chat.css`
lặp lại bằng % (`.sl-place[data-place=…]`) nên khung chat trùng khít tệp `.pptx`.
Prompt cấm đặt `full` cho hai slide liền nhau.

Bộ màu (`Theme::all()`): `midnight`, `aurora`, `ocean`, `sunrise`, `forest`,
`rose`, `graphite` (tối) và `canvas`, `paper`, `sky` (sáng). Trong tiêu đề/bullet
có thể bọc `**từ khoá**` để tô màu nhấn — PPTX tách thành run riêng, JS tách
thành `<b>` cùng màu.

### 11A.5 Luồng nhắc việc

```
POST /api/tasks/parse  {text}
   ├─ TaskParser::fromRules()   regex tiếng Việt (luôn chạy)
   └─ TaskParser::fromAi()      LLM trả JSON (nếu task_ai_enabled=1)
   ▼
POST /api/tasks/save  → INSERT tasks (due_at, remind_at)

systemd hub-reminder.timer (mỗi phút)
   ▼
ReminderDispatcher::run()
   ├─ dueReminders()   remind_at <= now AND chưa gửi thành công
   └─ overdueTasks()   due_at < now AND chưa báo quá hạn
   ▼
Mailer (SMTP socket) + TelegramClient (Bot API)
   ▼
task_notifications  ← log + chống trùng (chỉ 'sent' mới tính là đã gửi)
```

**Bảng dữ liệu:**

| Bảng | Cột chính |
|---|---|
| `tasks` | title, detail, category, priority, status, due_at, remind_at, remind_lead, recurrence, source, ai_confidence |
| `task_notifications` | task_id, channel, target, status, detail, sent_at |
| `task_channels` | user_id, kind (email/telegram), address, is_active |

**Hiểu ngôn ngữ:** rule-based xử lý `ngày mai`, `ngày kia`, `tối nay`,
`thứ 2…chủ nhật`, `tuần sau`, `trong N ngày/giờ`, `20/12`, `8h`, `15:30`,
`5h chiều`. AI (nếu bật) hiểu ngữ nghĩa phức tạp hơn và trả `confidence`.

---

## 11B. Giao diện di động

Cả hai layout đều dùng **drawer** ở màn hình hẹp, không còn kiểu dồn toàn bộ
menu thành một hàng cuộn ngang (trước đây 21 link admin bị cắt chữ).

| Breakpoint | Hành vi |
|---|---|
| `≤ 860px` | Nav công khai thành drawer trượt từ phải (`min(320px, 86vw)`), có nút ☰, lớp phủ mờ, đóng bằng ✕ / chạm nền / `Esc` / chọn link |
| `≤ 900px` | Sidebar admin (`.admin-side`) thành drawer trượt từ trái (`min(290px, 84vw)`), nút ☰ nằm trong top bar, có thanh tiêu đề + nút đóng dính trên khi cuộn |
| `≤ 860px` | Mọi `.grid[style*="grid-template-columns"]` (ví dụ `1fr 380px`) tự xếp dọc — trước đây các trang Điểm số / Học sinh / Bài viết bị tràn ngang |
| `≤ 680px` | Lưới 2–4 cột về 1 cột, giảm padding |

Chi tiết kỹ thuật đáng chú ý:

- `.sl` / `.sl-in`: canvas slide dùng `aspect-ratio: 16/9` cho hộp ngoài và một
  lớp `position: absolute` cho nội dung, chữ co theo `calc(100cqw / 60)`
  (`container-type: inline-size`) nên tỉ lệ chữ/khung luôn bằng bản `.pptx`.
- Drawer đóng vẫn nằm ngoài khung phải → `html, body { overflow-x: clip }` để
  không sinh vùng cuộn ngang (khác `hidden`, `clip` không tạo scroll container
  nên header `sticky` vẫn hoạt động).
- Vùng chạm của link trong drawer tối thiểu 44px; có `aria-expanded`,
  `aria-controls`, đổi `aria-label` theo trạng thái, và tôn trọng
  `prefers-reduced-motion`.

Kiểm tra nhanh (không cần mở DevTools) — mở Console ở chế độ mobile:

```js
// Mọi trang phải trả về 0 (không có cuộn ngang ngoài ý muốn)
document.documentElement.scrollWidth - window.innerWidth
```

---

## 12. Kiểm thử nhanh

```bash
# 1. Route công khai của hub
for p in / /cv /dmoj /dmoj/leaderboard /dmoj/submissions /judge /judge/TONG2SO \
         /bai-giang /on-tap /blog /ky-thi /thoi-khoa-bieu /lich-thi /chung-nhan; do
  printf '%s %s | ' "$(curl -s -o /dev/null -w '%{http_code}' http://localhost:81$p)" "$p"
done

# 2. /dmoj/{code} trả 302 sang DMOJ site
curl -s -o /dev/null -w '%{http_code} -> %{redirect_url}\n' http://localhost:81/dmoj/TONG2SO

# 3. Hub KHÔNG chấm code -> 409 + link sang DMOJ
curl -s -X POST http://localhost:81/api/dmoj/TONG2SO/submit \
  -H 'Content-Type: application/json' -d '{"source":"print(1)","language":"PY3"}'

# 4. Chấm công khai trên hub (không cần đăng nhập) -> AC 3/3
curl -s -X POST http://localhost:81/api/judge/run \
  -H 'Content-Type: application/json' \
  -d '{"problem_id":1,"source":"a,b=map(int,input().split())\nprint(a+b)","student":"Khach"}'

# 5. DMOJ site sống
curl -s -o /dev/null -w 'DMOJ: %{http_code}\n' http://127.0.0.1:8081/

# 6. 4 service DMOJ
bin/dmoj-start.sh status

# 7. Chấm trực tiếp trên DMOJ (không qua web)
cd /var/www/root/dmoj/site
sudo -u dmoj-judge ../site-venv/bin/python manage.py shell -c "
from judge.models import Problem, Submission, SubmissionSource, Language, Profile
from judge.judgeapi import judge_submission
p = Problem.objects.get(code='TONG2SO')
s = Submission.objects.create(problem=p, language=Language.objects.get(key='PY3'),
      user=Profile.objects.first(), status='QU')
SubmissionSource.objects.create(submission=s, source='a,b=map(int,input().split())\nprint(a+b)')
judge_submission(s)   # BẮT BUỘC: nếu chỉ tạo record thì bài sẽ treo ở QU
print(s.id)
"
```

---

## 13. Ghi chú triển khai thực tế

### Vấn đề đã gặp và cách xử lý

| Vấn đề | Nguyên nhân | Giải pháp |
|---|---|---|
| LibreOffice không chạy trong PHP | Apache bị systemd chặn `/proc` | Worker riêng qua systemd `hub-convert` |
| `bwrap: No permissions to create a new namespace` | Apache `RestrictNamespaces=yes` | Drop-in `RestrictNamespaces=~cgroup` (phải để dòng `RestrictNamespaces=` trống trước vì systemd coi là list) |
| `bwrap: Can't mount proc` | Apache `ProtectKernelTunables=yes` | Dùng `--ro-bind /proc /proc` thay `--proc /proc` |
| `bwrap: Can't read /proc/sys/kernel/overflowuid` | Apache `ProcSubset=pid` | Drop-in `ProcSubset=all` |
| `bwrap` cần `--dev /dev` lỗi | Apache `PrivateDevices=yes` | Drop-in `PrivateDevices=no` |
| `sudo: Sorry, user www-data may not run sudo` | Apache `InaccessiblePaths=-/etc/sudoers.d` | Reset `InaccessiblePaths=` rồi liệt kê lại, **bỏ** `/etc/sudoers*` |
| Nút Bật/Tắt DMOJ không tác dụng | sudo so khớp **nguyên chuỗi lệnh** | Mỗi tổ hợp `systemctl start/stop <ds service>` cần dòng sudoers riêng, đúng thứ tự |
| Realtime không chạy dù đã bật | `dmoj-bridged`/`dmoj-celery` chưa restart | Restart 2 service này sau khi sửa `local_settings.py` |
| `ImportError: WebSocketException` | Thiếu `websocket-client` | `pip install websocket-client` vào `site-venv` |
| `EADDRINUSE :9998` | Daemon trùng port bridged | Đổi `http_port` sang 9995 |
| Bật/tắt báo sai trạng thái | Health-check gọi tên miền công khai | Dùng `DMOJ_INTERNAL_URL=http://127.0.0.1:8081` |
| DMOJ `TypeError: ConfigNode` | Cấu hình `runtime` dạng nested dict | Đổi sang dạng phẳng `python3: /usr/bin/python3` |
| DMOJ chạy như daemon, treo | `dmoj judge` là server, không phải CLI | Dùng `dmoj-cli submit` |
| `archive file does not exist` | Thiếu file zip trong thư mục bài | Generator copy zip vào `<CODE>/` |
| `No item named '1.in'` | Đường dẫn trong `init.yml` phải tính từ gốc zip | Đổi thành `test/1.in` |
| Composer quét `storage/` | PSR-0 `"" => "./"` | Đổi sang `classmap: [controller/, model/]` |
| Chữ trong nút mất màu | `.hub a` (specificity 0,1,1) đè `.btn-primary` (0,1,0) | Thêm `.hub a.btn-primary { color: #fff }` |
| `Class not found` sau khi thêm controller | Classmap cũ | `composer dump-autoload -o` |

### Bảo mật

| Cơ chế | Áp dụng |
|---|---|
| Prepared statement | 100% SQL qua `Database` |
| CSRF | Mọi form POST (`Security::csrfField()` + `verifyCsrf()`) |
| Chống path traversal | `Security::resolveInside()` cho tải file, ZIP, tài liệu |
| Tên file an toàn | `Security::safeSegment()` |
| Whitelist upload | Bài nộp, tài liệu học |
| Sandbox chấm code | DMOJ seccomp + rlimit (CPU/RAM/fsize), không mạng |
| Mật khẩu | bcrypt + `session_regenerate_id()` |
| Ẩn lỗi production | `APP_DEBUG=0` → chỉ ghi `error_log` |
| Chặn file nhạy cảm | `.htaccess`: `.env`, `config/`, `data/`, `bin/`, `docker/` |

---

## 13A. Nhập bằng giọng nói trên điện thoại

Trang **Công việc** (`/admin/tasks`) và **Trợ lý AI** (`/admin/ai/chat`) dùng chung
`assets/js/voice-input.js` (Web Speech API).

### Vì sao trước đây "không nghe được"

| Nguyên nhân | Biểu hiện | Đã sửa |
|---|---|---|
| Đọc `ev.resultIndex..results.length` rồi **gán đè** vào ô nhập | Nói cả câu chỉ còn nửa sau (vd. "nhắc tôi nộp báo cáo tháng 11" → "tháng 11") | Ghép lại toàn bộ `results` tích luỹ |
| Không có Web Speech API thì chỉ làm mờ nút | Bấm không có phản hồi, tưởng micro hỏng | Bấm vào hiện hướng dẫn (dùng Chrome / 🎤 Gboard) |
| `onerror` in mã thô `not-allowed`, `network`… | Không biết cách xử lý | Dịch sang tiếng Việt kèm cách khắc phục |
| Mở bằng HTTP (vd. `http://192.168.1.x`) | Chrome chặn micro, trả `not-allowed` | Cảnh báo rõ "cần HTTPS" trước khi gọi API |
| **`start()` gọi sau `getUserMedia()`** | **Bấm nút không phản hồi, micro "chết" dù đã cấp quyền** | **Gọi `start()` đồng bộ ngay trong cú chạm** (Chrome yêu cầu user activation) |

### Kiểm tra

```bash
node tests/voice-input.test.js     # 10 test, không cần trình duyệt
```

### Nếu vẫn "không nghe được" trên điện thoại

1. **Bắt buộc HTTPS** — mở `https://maihuyhoat.io.vn/admin/tasks`, không dùng
   `http://192.168.x.x:81`.
2. Dùng **Chrome** (không dùng trình duyệt trong Zalo/Facebook/Messenger —
   các WebView này thường không có Web Speech API).
3. Cấp quyền: 🔒 cạnh địa chỉ → Quyền → **Micro** → Cho phép.
4. Tắt VPN nếu báo lỗi `network` (dịch vụ nhận giọng nói của Google bị chặn).
5. Dự phòng luôn dùng được: bấm nút **🎤 trên bàn phím Gboard** — không phụ
   thuộc Web Speech API, hoạt động cả khi trang là HTTP.

### `not-allowed` dù đã cho phép Micro

Triệu chứng: Chrome đã hiện "Đã cho phép: Micrô" nhưng bấm micro vẫn báo lỗi.
Đây là lỗi đã được ghi nhận rộng rãi, **không phải** quyền micro.

| Thứ tự kiểm tra | Cách xử lý |
|---|---|
| 1. Đang mở trong **trình duyệt của app** (Zalo, Facebook, Messenger, Google)? | Web đã tự phát hiện và hiện nút **"Mở bằng Chrome"** (intent:// … package=com.android.chrome). Bấm vào đó. |
| 2. Ứng dụng **Google** bị tắt/vô hiệu hoá | Chrome Android mượn dịch vụ nhận dạng của Google app. Bật lại trong Cài đặt → Ứng dụng → Google. |
| 3. Google app thiếu quyền micro | Cài đặt → Ứng dụng → **Google** → Quyền → **Micro** → Cho phép (khác với quyền của Chrome!). |
| 4. Chrome bật **Tiết kiệm dữ liệu** | Cài đặt Chrome → Tiết kiệm dữ liệu → Tắt. |
| 5. VPN / DNS lọc chặn `google.com` | Tắt VPN, đổi DNS. |
| 6. Ngôn ngữ nhận dạng | Cài đặt → Hệ thống → Ngôn ngữ → Tải gói **Tiếng Việt**. |

**Dự phòng chắc chắn hoạt động:** bấm nút **🎤 trên bàn phím Gboard** — dùng
dịch vụ nhận dạng của bàn phím, không phụ thuộc Web Speech API của trang.

> **Bài học quan trọng:** không bao giờ `await`/`.then()` trước
> `SpeechRecognition.start()`. Chrome chỉ cấp quyền micro khi còn *user
> activation* từ cú chạm; chờ Promise (kể cả `getUserMedia()`) là mất activation
> và recognition im lặng không chạy. Test
> `tests/voice-input.test.js` khoá lại hành vi này.

---

## 14. Giấy phép & ghi công

- **DMOJ judge-server** — AGPL-3.0, © DMOJ contributors
- **PhpSpreadsheet** — MIT
- **pgvector** — PostgreSQL License
- **Ollama** — MIT
- Font Awesome Pro 6 (giấy phép của chủ site)
- FPDF, php-jwt trong `vendor/`
