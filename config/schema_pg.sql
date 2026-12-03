-- Schema hub trên PostgreSQL 18+
-- Chạy: psql -U hub_app -d hub -f config/schema_pg.sql

CREATE TABLE IF NOT EXISTS users (
    id            BIGSERIAL PRIMARY KEY,
    username      TEXT NOT NULL UNIQUE,
    password      TEXT NOT NULL,
    full_name     TEXT NOT NULL DEFAULT '',
    role          TEXT NOT NULL DEFAULT 'teacher',
    student_code  TEXT,
    class_name    TEXT NOT NULL DEFAULT '',
    email         TEXT NOT NULL DEFAULT '',
    is_active     SMALLINT NOT NULL DEFAULT 1,
    dmoj_username TEXT,
    last_login    TIMESTAMPTZ,
    created_at    TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE UNIQUE INDEX IF NOT EXISTS idx_users_student_code ON users(student_code) WHERE student_code IS NOT NULL;
CREATE UNIQUE INDEX IF NOT EXISTS idx_users_dmoj ON users(dmoj_username) WHERE dmoj_username IS NOT NULL;

CREATE TABLE IF NOT EXISTS resources (
    id          BIGSERIAL PRIMARY KEY,
    title       TEXT NOT NULL,
    url         TEXT NOT NULL DEFAULT '',
    category    TEXT NOT NULL DEFAULT 'tool',
    audience    TEXT NOT NULL DEFAULT 'all',
    description TEXT NOT NULL DEFAULT '',
    icon        TEXT NOT NULL DEFAULT 'fa-solid fa-link',
    is_public   SMALLINT NOT NULL DEFAULT 1,
    sort_order  INTEGER NOT NULL DEFAULT 0,
    click_count INTEGER NOT NULL DEFAULT 0,
    created_at  TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE IF NOT EXISTS achievements (
    id          BIGSERIAL PRIMARY KEY,
    student     TEXT NOT NULL DEFAULT '',
    class_name  TEXT NOT NULL DEFAULT '',
    award       TEXT NOT NULL DEFAULT '',
    contest     TEXT NOT NULL DEFAULT '',
    round_name  TEXT NOT NULL DEFAULT '',
    subject     TEXT NOT NULL DEFAULT '',
    level       TEXT NOT NULL DEFAULT 'school',
    year        TEXT NOT NULL DEFAULT '',
    image       TEXT NOT NULL DEFAULT '',
    quantity    INTEGER NOT NULL DEFAULT 1,
    sort_order  INTEGER NOT NULL DEFAULT 0,
    created_at  TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE IF NOT EXISTS contests (
    id          BIGSERIAL PRIMARY KEY,
    title       TEXT NOT NULL,
    class_name  TEXT NOT NULL DEFAULT '',
    description TEXT NOT NULL DEFAULT '',
    opens_at    TIMESTAMPTZ,
    due_at      TIMESTAMPTZ,
    is_open     SMALLINT NOT NULL DEFAULT 1,
    created_at  TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE IF NOT EXISTS submissions (
    id           BIGSERIAL PRIMARY KEY,
    contest_id   BIGINT NOT NULL REFERENCES contests(id) ON DELETE CASCADE,
    student_name TEXT NOT NULL,
    class_name   TEXT NOT NULL DEFAULT '',
    files        TEXT NOT NULL DEFAULT '[]',
    note         TEXT NOT NULL DEFAULT '',
    score        NUMERIC(4,2),
    teacher_note TEXT NOT NULL DEFAULT '',
    status       TEXT NOT NULL DEFAULT 'submitted',
    ip           TEXT NOT NULL DEFAULT '',
    created_at   TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS idx_submissions_contest ON submissions(contest_id);
CREATE INDEX IF NOT EXISTS idx_submissions_student ON submissions(student_name);

CREATE TABLE IF NOT EXISTS lessons (
    id           BIGSERIAL PRIMARY KEY,
    title        TEXT NOT NULL,
    level        TEXT NOT NULL DEFAULT 'thcs',
    class_name   TEXT NOT NULL DEFAULT '',
    session_no   INTEGER NOT NULL DEFAULT 0,
    summary      TEXT NOT NULL DEFAULT '',
    file_path    TEXT NOT NULL DEFAULT '',
    view_file    TEXT NOT NULL DEFAULT '',
    file_size    BIGINT NOT NULL DEFAULT 0,
    external_url TEXT NOT NULL DEFAULT '',
    sort_order   INTEGER NOT NULL DEFAULT 0,
    is_public    SMALLINT NOT NULL DEFAULT 1,
    created_at   TIMESTAMPTZ NOT NULL DEFAULT now()
);

-- Mỗi buổi học có thể có nhiều tài liệu đính kèm
CREATE TABLE IF NOT EXISTS lesson_files (
    id         BIGSERIAL PRIMARY KEY,
    lesson_id  BIGINT NOT NULL REFERENCES lessons(id) ON DELETE CASCADE,
    title      TEXT NOT NULL DEFAULT '',
    file_path  TEXT NOT NULL DEFAULT '',
    view_path  TEXT NOT NULL DEFAULT '',
    file_type  TEXT NOT NULL DEFAULT '',
    file_size  BIGINT NOT NULL DEFAULT 0,
    sort_order INTEGER NOT NULL DEFAULT 0,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS idx_lesson_files_lesson ON lesson_files(lesson_id);

CREATE TABLE IF NOT EXISTS posts (
    id         BIGSERIAL PRIMARY KEY,
    title      TEXT NOT NULL,
    slug       TEXT NOT NULL UNIQUE,
    excerpt    TEXT NOT NULL DEFAULT '',
    content    TEXT NOT NULL DEFAULT '',
    tag        TEXT NOT NULL DEFAULT '',
    is_public  SMALLINT NOT NULL DEFAULT 1,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE IF NOT EXISTS problems (
    id           BIGSERIAL PRIMARY KEY,
    code         TEXT NOT NULL UNIQUE,
    title        TEXT NOT NULL,
    statement    TEXT NOT NULL DEFAULT '',
    input_spec   TEXT NOT NULL DEFAULT '',
    output_spec  TEXT NOT NULL DEFAULT '',
    time_limit   NUMERIC(4,2) NOT NULL DEFAULT 2.0,
    memory_limit INTEGER NOT NULL DEFAULT 262144,
    difficulty   TEXT NOT NULL DEFAULT 'easy',
    topic        TEXT NOT NULL DEFAULT '',
    is_public    SMALLINT NOT NULL DEFAULT 1,
    created_at   TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE IF NOT EXISTS testcases (
    id         BIGSERIAL PRIMARY KEY,
    problem_id BIGINT NOT NULL REFERENCES problems(id) ON DELETE CASCADE,
    ordinal    INTEGER NOT NULL DEFAULT 1,
    input      TEXT NOT NULL DEFAULT '',
    expected   TEXT NOT NULL DEFAULT '',
    is_sample  SMALLINT NOT NULL DEFAULT 0
);
CREATE INDEX IF NOT EXISTS idx_testcases_problem ON testcases(problem_id);

CREATE TABLE IF NOT EXISTS judge_runs (
    id         BIGSERIAL PRIMARY KEY,
    problem_id BIGINT NOT NULL REFERENCES problems(id) ON DELETE CASCADE,
    student    TEXT NOT NULL DEFAULT '',
    language   TEXT NOT NULL DEFAULT 'python',
    source     TEXT NOT NULL DEFAULT '',
    verdict    TEXT NOT NULL DEFAULT '',
    passed     INTEGER NOT NULL DEFAULT 0,
    total      INTEGER NOT NULL DEFAULT 0,
    time_ms    INTEGER NOT NULL DEFAULT 0,
    detail     TEXT NOT NULL DEFAULT '[]',
    created_at TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE IF NOT EXISTS settings (
    key   TEXT PRIMARY KEY,
    value TEXT NOT NULL DEFAULT ''
);

-- ============ Tích hợp website / tool bên ngoài ============
-- Cho phép thêm link sang hệ thống khác (DMOJ, tool riêng, trang ngoài…)
-- và chọn hiện ở menu chính của hub.
CREATE TABLE IF NOT EXISTS integrations (
    id         BIGSERIAL PRIMARY KEY,
    slug       TEXT NOT NULL UNIQUE,
    name       TEXT NOT NULL DEFAULT '',
    url        TEXT NOT NULL DEFAULT '',
    icon       TEXT NOT NULL DEFAULT 'fa-solid fa-link',
    menu_group TEXT NOT NULL DEFAULT 'main',
    sort_order INTEGER NOT NULL DEFAULT 0,
    is_active  SMALLINT NOT NULL DEFAULT 1,
    is_builtin SMALLINT NOT NULL DEFAULT 0,
    open_new   SMALLINT NOT NULL DEFAULT 1,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS idx_integrations_menu ON integrations (menu_group, is_active, sort_order);
GRANT ALL ON TABLE integrations TO hub_app;
GRANT USAGE, SELECT ON SEQUENCE integrations_id_seq TO hub_app;

-- ============ Quản lý lớp học ============

CREATE TABLE IF NOT EXISTS classes (
    id            BIGSERIAL PRIMARY KEY,
    name          TEXT NOT NULL DEFAULT '',
    level         TEXT NOT NULL DEFAULT 'thcs',
    room          TEXT NOT NULL DEFAULT '',
    teacher       TEXT NOT NULL DEFAULT '',
    student_count INTEGER NOT NULL DEFAULT 0,
    note          TEXT NOT NULL DEFAULT '',
    is_active     SMALLINT NOT NULL DEFAULT 1,
    created_at    TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE IF NOT EXISTS timetable (
    id         BIGSERIAL PRIMARY KEY,
    class_id   BIGINT REFERENCES classes(id) ON DELETE CASCADE,
    weekday    SMALLINT NOT NULL DEFAULT 2,
    start_time TIME NOT NULL DEFAULT '08:00',
    end_time   TIME NOT NULL DEFAULT '09:30',
    room       TEXT NOT NULL DEFAULT '',
    topic      TEXT NOT NULL DEFAULT '',
    created_at TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS idx_timetable_class ON timetable(class_id);

CREATE TABLE IF NOT EXISTS attendance (
    id           BIGSERIAL PRIMARY KEY,
    class_id     BIGINT REFERENCES classes(id) ON DELETE CASCADE,
    session_date DATE NOT NULL DEFAULT CURRENT_DATE,
    student_name TEXT NOT NULL DEFAULT '',
    status       TEXT NOT NULL DEFAULT 'present',
    note         TEXT NOT NULL DEFAULT '',
    created_at   TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS idx_attendance_class_date ON attendance(class_id, session_date);

CREATE TABLE IF NOT EXISTS exam_schedule (
    id           BIGSERIAL PRIMARY KEY,
    title        TEXT NOT NULL DEFAULT '',
    class_name   TEXT NOT NULL DEFAULT '',
    exam_date    TIMESTAMPTZ NOT NULL,
    duration_min INTEGER NOT NULL DEFAULT 90,
    room         TEXT NOT NULL DEFAULT '',
    note         TEXT NOT NULL DEFAULT '',
    created_at   TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE IF NOT EXISTS questions (
    id          BIGSERIAL PRIMARY KEY,
    topic       TEXT NOT NULL DEFAULT '',
    level       TEXT NOT NULL DEFAULT 'thcs',
    difficulty  TEXT NOT NULL DEFAULT 'easy',
    content     TEXT NOT NULL DEFAULT '',
    option_a    TEXT NOT NULL DEFAULT '',
    option_b    TEXT NOT NULL DEFAULT '',
    option_c    TEXT NOT NULL DEFAULT '',
    option_d    TEXT NOT NULL DEFAULT '',
    answer      CHAR(1) NOT NULL DEFAULT 'A',
    explanation TEXT NOT NULL DEFAULT '',
    is_public   SMALLINT NOT NULL DEFAULT 0,
    created_at  TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE IF NOT EXISTS certificates (
    id           BIGSERIAL PRIMARY KEY,
    code         TEXT NOT NULL UNIQUE,
    student_name TEXT NOT NULL DEFAULT '',
    title        TEXT NOT NULL DEFAULT '',
    issuer       TEXT NOT NULL DEFAULT '',
    issued_on    DATE NOT NULL DEFAULT CURRENT_DATE,
    score        TEXT NOT NULL DEFAULT '',
    note         TEXT NOT NULL DEFAULT '',
    is_public    SMALLINT NOT NULL DEFAULT 1,
    created_at   TIMESTAMPTZ NOT NULL DEFAULT now()
);

-- ============ DMOJ ============

CREATE TABLE IF NOT EXISTS dmoj_problems (
    id           BIGSERIAL PRIMARY KEY,
    code         TEXT NOT NULL UNIQUE,
    title        TEXT NOT NULL DEFAULT '',
    topic        TEXT NOT NULL DEFAULT '',
    difficulty   TEXT NOT NULL DEFAULT 'easy',
    points       INTEGER NOT NULL DEFAULT 100,
    tests        INTEGER NOT NULL DEFAULT 0,
    statement    TEXT NOT NULL DEFAULT '',
    input_spec   TEXT NOT NULL DEFAULT '',
    output_spec  TEXT NOT NULL DEFAULT '',
    sample_io    TEXT NOT NULL DEFAULT '[]',
    is_published SMALLINT NOT NULL DEFAULT 1,
    is_featured  SMALLINT NOT NULL DEFAULT 0,
    sort_order   INTEGER NOT NULL DEFAULT 0,
    created_at   TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE IF NOT EXISTS dmoj_submissions (
    id           BIGSERIAL PRIMARY KEY,
    problem_code TEXT NOT NULL DEFAULT '',
    user_id      BIGINT REFERENCES users(id) ON DELETE SET NULL,
    student_name TEXT NOT NULL DEFAULT '',
    language     TEXT NOT NULL DEFAULT 'PY3',
    source       TEXT NOT NULL DEFAULT '',
    verdict      TEXT NOT NULL DEFAULT 'IE',
    points       NUMERIC(6,2) NOT NULL DEFAULT 0,
    time_ms      INTEGER NOT NULL DEFAULT 0,
    memory_kb    INTEGER NOT NULL DEFAULT 0,
    detail       TEXT NOT NULL DEFAULT '[]',
    created_at   TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS idx_dmoj_subs_user ON dmoj_submissions(user_id);
CREATE INDEX IF NOT EXISTS idx_dmoj_subs_problem ON dmoj_submissions(problem_code);

-- ============ Điểm số ============

CREATE TABLE IF NOT EXISTS grade_items (
    id         BIGSERIAL PRIMARY KEY,
    title      TEXT NOT NULL,
    class_name TEXT NOT NULL DEFAULT '',
    kind       TEXT NOT NULL DEFAULT 'tx',
    max_score  NUMERIC(5,2) NOT NULL DEFAULT 10,
    weight     NUMERIC(5,2) NOT NULL DEFAULT 1,
    exam_date  DATE,
    note       TEXT NOT NULL DEFAULT '',
    created_at TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE IF NOT EXISTS grades (
    id            BIGSERIAL PRIMARY KEY,
    grade_item_id BIGINT NOT NULL REFERENCES grade_items(id) ON DELETE CASCADE,
    student_id    BIGINT REFERENCES users(id) ON DELETE CASCADE,
    student_name  TEXT NOT NULL DEFAULT '',
    student_code  TEXT NOT NULL DEFAULT '',
    score         NUMERIC(5,2),
    comment       TEXT NOT NULL DEFAULT '',
    updated_at    TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (grade_item_id, student_id)
);
CREATE INDEX IF NOT EXISTS idx_grades_item ON grades(grade_item_id);
CREATE INDEX IF NOT EXISTS idx_grades_student ON grades(student_id);

CREATE TABLE IF NOT EXISTS import_logs (
    id         BIGSERIAL PRIMARY KEY,
    kind       TEXT NOT NULL DEFAULT 'score',
    filename   TEXT NOT NULL DEFAULT '',
    total_rows INTEGER NOT NULL DEFAULT 0,
    matched    INTEGER NOT NULL DEFAULT 0,
    unmatched  TEXT NOT NULL DEFAULT '[]',
    created_at TIMESTAMPTZ NOT NULL DEFAULT now()
);

-- ============ AI / RAG / GraphRAG ============
CREATE EXTENSION IF NOT EXISTS vector;

CREATE TABLE IF NOT EXISTS ai_documents (
    id          BIGSERIAL PRIMARY KEY,
    title       TEXT NOT NULL,
    source_type TEXT NOT NULL DEFAULT 'note',
    source_url  TEXT NOT NULL DEFAULT '',
    content     TEXT NOT NULL DEFAULT '',
    tags        TEXT NOT NULL DEFAULT '',
    is_public   SMALLINT NOT NULL DEFAULT 1,
    created_at  TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE IF NOT EXISTS ai_chunks (
    id          BIGSERIAL PRIMARY KEY,
    document_id BIGINT NOT NULL REFERENCES ai_documents(id) ON DELETE CASCADE,
    ordinal     INTEGER NOT NULL DEFAULT 0,
    content     TEXT NOT NULL,
    tokens      INTEGER NOT NULL DEFAULT 0,
    embedding   vector(768),
    created_at  TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS idx_ai_chunks_document ON ai_chunks(document_id);
CREATE INDEX IF NOT EXISTS idx_ai_chunks_embedding ON ai_chunks
    USING ivfflat (embedding vector_cosine_ops) WITH (lists = 100);

-- GraphRAG: thực thể và quan hệ trích từ tài liệu
CREATE TABLE IF NOT EXISTS ai_entities (
    id          BIGSERIAL PRIMARY KEY,
    name        TEXT NOT NULL,
    type        TEXT NOT NULL DEFAULT 'concept',
    description TEXT NOT NULL DEFAULT '',
    document_id BIGINT REFERENCES ai_documents(id) ON DELETE SET NULL,
    embedding   vector(768),
    created_at  TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (name, type)
);
CREATE INDEX IF NOT EXISTS idx_ai_entities_embedding ON ai_entities
    USING ivfflat (embedding vector_cosine_ops) WITH (lists = 100);

CREATE TABLE IF NOT EXISTS ai_relations (
    id          BIGSERIAL PRIMARY KEY,
    source_id   BIGINT NOT NULL REFERENCES ai_entities(id) ON DELETE CASCADE,
    target_id   BIGINT NOT NULL REFERENCES ai_entities(id) ON DELETE CASCADE,
    relation    TEXT NOT NULL DEFAULT 'related_to',
    weight      NUMERIC(4,2) NOT NULL DEFAULT 1.0,
    document_id BIGINT REFERENCES ai_documents(id) ON DELETE SET NULL,
    created_at  TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (source_id, target_id, relation)
);
CREATE INDEX IF NOT EXISTS idx_ai_relations_source ON ai_relations(source_id);
CREATE INDEX IF NOT EXISTS idx_ai_relations_target ON ai_relations(target_id);

CREATE TABLE IF NOT EXISTS ai_conversations (
    id         BIGSERIAL PRIMARY KEY,
    title      TEXT NOT NULL DEFAULT 'Cuộc trò chuyện mới',
    model      TEXT NOT NULL DEFAULT '',
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE IF NOT EXISTS ai_messages (
    id              BIGSERIAL PRIMARY KEY,
    conversation_id BIGINT NOT NULL REFERENCES ai_conversations(id) ON DELETE CASCADE,
    role            TEXT NOT NULL,
    content         TEXT NOT NULL DEFAULT '',
    model           TEXT NOT NULL DEFAULT '',
    prompt_tokens   INTEGER NOT NULL DEFAULT 0,
    output_tokens   INTEGER NOT NULL DEFAULT 0,
    total_tokens    INTEGER NOT NULL DEFAULT 0,
    duration_ms     INTEGER NOT NULL DEFAULT 0,
    cost_usd        NUMERIC(12,6) NOT NULL DEFAULT 0,
    sources         TEXT NOT NULL DEFAULT '[]',
    created_at      TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS idx_ai_messages_conv ON ai_messages(conversation_id);

CREATE TABLE IF NOT EXISTS ai_usage_daily (
    day             DATE PRIMARY KEY,
    requests        INTEGER NOT NULL DEFAULT 0,
    prompt_tokens   BIGINT NOT NULL DEFAULT 0,
    output_tokens   BIGINT NOT NULL DEFAULT 0,
    total_tokens    BIGINT NOT NULL DEFAULT 0,
    cost_usd        NUMERIC(12,6) NOT NULL DEFAULT 0
);

-- Mỗi model có bảng giá riêng để tính tiền
CREATE TABLE IF NOT EXISTS ai_models (
    name             TEXT PRIMARY KEY,
    label            TEXT NOT NULL DEFAULT '',
    kind             TEXT NOT NULL DEFAULT 'local',
    context_window   INTEGER NOT NULL DEFAULT 8192,
    price_in_per_1k  NUMERIC(12,8) NOT NULL DEFAULT 0,
    price_out_per_1k NUMERIC(12,8) NOT NULL DEFAULT 0,
    is_enabled       SMALLINT NOT NULL DEFAULT 1,
    updated_at       TIMESTAMPTZ NOT NULL DEFAULT now()
);

INSERT INTO ai_models (name, label, kind, context_window)
VALUES
    ('qwen2.5-coder:1.5b', 'Qwen2.5 Coder 1.5B', 'local', 32768),
    ('qwen2.5-coder:7b',   'Qwen2.5 Coder 7B',   'local', 32768),
    ('deepseek-v4.1-flash:cloud', 'DeepSeek V4.1 Flash (cloud)', 'cloud', 65536)
ON CONFLICT (name) DO NOTHING;

INSERT INTO users (username, password, full_name, role)
VALUES ('teacher', '$2y$12$Q0vT0n7yQm1zXbV9pKQ0XeGZ4gJq0hRk1zLzFvS8YyH3lLm0kXrG6', 'Mai Huy Hoạt', 'teacher')
ON CONFLICT (username) DO NOTHING;
-- ============ AI: đa nhà cung cấp + tệp đính kèm + tài liệu tạo ra ============

-- Provider: 'ollama' (local/cloud qua Ollama) hoặc 'deepseek' (API ngoài)
ALTER TABLE ai_models ADD COLUMN IF NOT EXISTS provider TEXT NOT NULL DEFAULT 'ollama';
ALTER TABLE ai_models ADD COLUMN IF NOT EXISTS api_model TEXT NOT NULL DEFAULT '';
ALTER TABLE ai_models ADD COLUMN IF NOT EXISTS supports_vision SMALLINT NOT NULL DEFAULT 0;
ALTER TABLE ai_models ADD COLUMN IF NOT EXISTS supports_tools SMALLINT NOT NULL DEFAULT 0;
UPDATE ai_models SET api_model = name WHERE api_model = '';

-- Phạm vi hội thoại: public = widget học sinh (chỉ RAG), admin = trợ lý công việc
ALTER TABLE ai_conversations ADD COLUMN IF NOT EXISTS scope TEXT NOT NULL DEFAULT 'admin';
ALTER TABLE ai_conversations ADD COLUMN IF NOT EXISTS user_id BIGINT;
ALTER TABLE ai_conversations ADD COLUMN IF NOT EXISTS provider TEXT NOT NULL DEFAULT 'ollama';
CREATE INDEX IF NOT EXISTS idx_ai_conversations_scope ON ai_conversations (scope, updated_at DESC);

-- Tệp người dùng gửi kèm trong chat (pdf/docx/xlsx/pptx/ảnh…)
CREATE TABLE IF NOT EXISTS ai_attachments (
    id              BIGSERIAL PRIMARY KEY,
    conversation_id BIGINT REFERENCES ai_conversations(id) ON DELETE CASCADE,
    message_id      BIGINT,
    file_name       TEXT NOT NULL DEFAULT '',
    stored_name     TEXT NOT NULL DEFAULT '',
    ext             TEXT NOT NULL DEFAULT '',
    mime            TEXT NOT NULL DEFAULT '',
    size_bytes      BIGINT NOT NULL DEFAULT 0,
    extracted_text  TEXT NOT NULL DEFAULT '',
    page_count      INTEGER NOT NULL DEFAULT 0,
    status          TEXT NOT NULL DEFAULT 'pending',
    error           TEXT NOT NULL DEFAULT '',
    created_at      TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS idx_ai_attachments_conv ON ai_attachments (conversation_id);

-- Tài liệu do AI soạn ra (docx, pptx, pdf, txt) — tải về hoặc xem trước
CREATE TABLE IF NOT EXISTS ai_generated (
    id              BIGSERIAL PRIMARY KEY,
    conversation_id BIGINT REFERENCES ai_conversations(id) ON DELETE SET NULL,
    kind            TEXT NOT NULL DEFAULT 'docx',
    title           TEXT NOT NULL DEFAULT '',
    theme           TEXT NOT NULL DEFAULT 'aurora',
    file_name       TEXT NOT NULL DEFAULT '',
    size_bytes      BIGINT NOT NULL DEFAULT 0,
    outline_json    TEXT NOT NULL DEFAULT '',
    created_at      TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS idx_ai_generated_conv ON ai_generated (conversation_id);

-- Cài đặt mới (khoá/giá trị dùng chung bảng settings)
INSERT INTO settings (key, value) VALUES
    ('ai_public_enabled',   '1'),
    ('ai_public_provider',  'ollama'),
    ('ai_public_model',     ''),
    ('ai_public_rag_only',  '1'),
    ('ai_public_rate',      '20'),
    ('ai_admin_provider',   'ollama'),
    ('ai_admin_model',      ''),
    ('ai_rag_enabled',      '1'),
    ('ai_graphrag_enabled', '0'),
    ('deepseek_base_url',   'https://api.deepseek.com'),
    ('deepseek_model',      'deepseek-chat'),
    ('deepseek_api_key',    ''),
    ('ai_slide_theme',      'midnight'),
    ('ai_slide_image_ai',   '1'),
    ('ai_slide_image_key',  ''),
    ('ai_slide_image_model',''),
    ('ai_slide_image_style',''),
    ('ai_slide_image_timeout', '35')
ON CONFLICT (key) DO NOTHING;

GRANT ALL ON TABLE ai_attachments, ai_generated TO hub_app;
GRANT USAGE, SELECT ON SEQUENCE ai_attachments_id_seq, ai_generated_id_seq TO hub_app;
-- ============ Công việc & nhắc việc ============

CREATE TABLE IF NOT EXISTS tasks (
    id            BIGSERIAL PRIMARY KEY,
    user_id       BIGINT REFERENCES users(id) ON DELETE SET NULL,
    title         TEXT NOT NULL,
    detail        TEXT NOT NULL DEFAULT '',
    category      TEXT NOT NULL DEFAULT 'khac',
    priority      TEXT NOT NULL DEFAULT 'normal',
    status        TEXT NOT NULL DEFAULT 'pending',
    due_at        TIMESTAMPTZ,
    remind_at     TIMESTAMPTZ,
    remind_lead   INTEGER NOT NULL DEFAULT 30,
    recurrence    TEXT NOT NULL DEFAULT 'none',
    source        TEXT NOT NULL DEFAULT 'manual',
    raw_input     TEXT NOT NULL DEFAULT '',
    ai_model      TEXT NOT NULL DEFAULT '',
    ai_confidence NUMERIC(4,3) NOT NULL DEFAULT 0,
    completed_at  TIMESTAMPTZ,
    created_at    TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at    TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS idx_tasks_due ON tasks (status, due_at);
CREATE INDEX IF NOT EXISTS idx_tasks_remind ON tasks (status, remind_at);
CREATE INDEX IF NOT EXISTS idx_tasks_user ON tasks (user_id, status);

-- Nhật ký gửi nhắc: mỗi lần gửi là 1 dòng, tránh gửi trùng
CREATE TABLE IF NOT EXISTS task_notifications (
    id         BIGSERIAL PRIMARY KEY,
    task_id    BIGINT NOT NULL REFERENCES tasks(id) ON DELETE CASCADE,
    channel    TEXT NOT NULL DEFAULT 'email',
    target     TEXT NOT NULL DEFAULT '',
    status     TEXT NOT NULL DEFAULT 'pending',
    detail     TEXT NOT NULL DEFAULT '',
    sent_at    TIMESTAMPTZ,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS idx_task_notif_task ON task_notifications (task_id);

-- Kênh nhận nhắc của từng người
CREATE TABLE IF NOT EXISTS task_channels (
    id         BIGSERIAL PRIMARY KEY,
    user_id    BIGINT REFERENCES users(id) ON DELETE CASCADE,
    kind       TEXT NOT NULL DEFAULT 'email',
    address    TEXT NOT NULL DEFAULT '',
    label      TEXT NOT NULL DEFAULT '',
    is_active  SMALLINT NOT NULL DEFAULT 1,
    verified_at TIMESTAMPTZ,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS idx_task_channels_user ON task_channels (user_id, is_active);

GRANT ALL ON TABLE tasks, task_notifications, task_channels TO hub_app;
GRANT USAGE, SELECT ON SEQUENCE tasks_id_seq, task_notifications_id_seq, task_channels_id_seq TO hub_app;

INSERT INTO settings (key, value) VALUES
    ('mail_from',        ''),
    ('mail_from_name',   'Hub Mai Huy Hoạt'),
    ('smtp_host',        ''),
    ('smtp_port',        '587'),
    ('smtp_user',        ''),
    ('smtp_pass',        ''),
    ('smtp_secure',      'tls'),
    ('task_default_email',''),
    ('task_remind_lead', '30'),
    ('telegram_bot_token',''),
    ('telegram_chat_id', ''),
    ('task_ai_enabled',  '1')
ON CONFLICT (key) DO NOTHING;
