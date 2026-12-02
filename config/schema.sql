-- Schema cho hub trung tâm (SQLite)
PRAGMA journal_mode = WAL;
PRAGMA foreign_keys = ON;

CREATE TABLE IF NOT EXISTS users (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    username   TEXT NOT NULL UNIQUE,
    password   TEXT NOT NULL,
    full_name  TEXT NOT NULL DEFAULT '',
    role       TEXT NOT NULL DEFAULT 'teacher',
    created_at TEXT NOT NULL DEFAULT (datetime('now'))
);

-- Kho tài nguyên: web, tool, tài liệu, khóa học, kênh...
CREATE TABLE IF NOT EXISTS resources (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    title       TEXT NOT NULL,
    url         TEXT NOT NULL DEFAULT '',
    category    TEXT NOT NULL DEFAULT 'tool',
    audience    TEXT NOT NULL DEFAULT 'all',
    description TEXT NOT NULL DEFAULT '',
    icon        TEXT NOT NULL DEFAULT 'fa-solid fa-link',
    is_public   INTEGER NOT NULL DEFAULT 1,
    sort_order  INTEGER NOT NULL DEFAULT 0,
    click_count INTEGER NOT NULL DEFAULT 0,
    created_at  TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS achievements (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    student     TEXT NOT NULL DEFAULT '',
    class_name  TEXT NOT NULL DEFAULT '',
    award       TEXT NOT NULL DEFAULT '',
    contest     TEXT NOT NULL DEFAULT '',
    round_name  TEXT NOT NULL DEFAULT '',
    subject     TEXT NOT NULL DEFAULT '',
    level       TEXT NOT NULL DEFAULT 'school',
    year        TEXT NOT NULL DEFAULT '',
    image       TEXT NOT NULL DEFAULT '',
    sort_order  INTEGER NOT NULL DEFAULT 0,
    created_at  TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS contests (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    title       TEXT NOT NULL,
    class_name  TEXT NOT NULL DEFAULT '',
    description TEXT NOT NULL DEFAULT '',
    opens_at    TEXT,
    due_at      TEXT,
    is_open     INTEGER NOT NULL DEFAULT 1,
    created_at  TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS submissions (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    contest_id   INTEGER NOT NULL REFERENCES contests(id) ON DELETE CASCADE,
    student_name TEXT NOT NULL,
    class_name   TEXT NOT NULL DEFAULT '',
    files        TEXT NOT NULL DEFAULT '[]',
    note         TEXT NOT NULL DEFAULT '',
    score        REAL,
    teacher_note TEXT NOT NULL DEFAULT '',
    status       TEXT NOT NULL DEFAULT 'submitted',
    ip           TEXT NOT NULL DEFAULT '',
    created_at   TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS idx_submissions_contest ON submissions(contest_id);
CREATE INDEX IF NOT EXISTS idx_submissions_student ON submissions(student_name);

CREATE TABLE IF NOT EXISTS lessons (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    title      TEXT NOT NULL,
    level      TEXT NOT NULL DEFAULT 'thcs',
    summary    TEXT NOT NULL DEFAULT '',
    file_path  TEXT NOT NULL DEFAULT '',
    external_url TEXT NOT NULL DEFAULT '',
    sort_order INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS posts (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    title      TEXT NOT NULL,
    slug       TEXT NOT NULL UNIQUE,
    excerpt    TEXT NOT NULL DEFAULT '',
    content    TEXT NOT NULL DEFAULT '',
    tag        TEXT NOT NULL DEFAULT '',
    is_public  INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS problems (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    code         TEXT NOT NULL UNIQUE,
    title        TEXT NOT NULL,
    statement    TEXT NOT NULL DEFAULT '',
    input_spec   TEXT NOT NULL DEFAULT '',
    output_spec  TEXT NOT NULL DEFAULT '',
    time_limit   REAL NOT NULL DEFAULT 2.0,
    memory_limit INTEGER NOT NULL DEFAULT 262144,
    difficulty   TEXT NOT NULL DEFAULT 'easy',
    topic        TEXT NOT NULL DEFAULT '',
    is_public    INTEGER NOT NULL DEFAULT 1,
    created_at   TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS testcases (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    problem_id INTEGER NOT NULL REFERENCES problems(id) ON DELETE CASCADE,
    ordinal    INTEGER NOT NULL DEFAULT 1,
    input      TEXT NOT NULL DEFAULT '',
    expected   TEXT NOT NULL DEFAULT '',
    is_sample  INTEGER NOT NULL DEFAULT 0
);
CREATE INDEX IF NOT EXISTS idx_testcases_problem ON testcases(problem_id);

CREATE TABLE IF NOT EXISTS judge_runs (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    problem_id INTEGER NOT NULL REFERENCES problems(id) ON DELETE CASCADE,
    student    TEXT NOT NULL DEFAULT '',
    language   TEXT NOT NULL DEFAULT 'python',
    source     TEXT NOT NULL DEFAULT '',
    verdict    TEXT NOT NULL DEFAULT '',
    passed     INTEGER NOT NULL DEFAULT 0,
    total      INTEGER NOT NULL DEFAULT 0,
    time_ms    INTEGER NOT NULL DEFAULT 0,
    detail     TEXT NOT NULL DEFAULT '[]',
    created_at TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS settings (
    key   TEXT PRIMARY KEY,
    value TEXT NOT NULL DEFAULT ''
);
