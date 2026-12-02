<?php
require_once __DIR__ . '/Repository.php';
require_once __DIR__ . '/../helpers/Str.php';

/**
 * Tài khoản học sinh (do giáo viên cấp).
 * Học sinh đăng nhập bằng username/password → vào được thi, chấm code.
 */
class StudentRepository extends Repository
{
    protected string $table = 'users';
    protected string $orderBy = 'class_name ASC, full_name ASC';
    protected array $fillable = [
        'username', 'password', 'full_name', 'role', 'student_code',
        'class_name', 'email', 'is_active', 'dmoj_username', 'last_login',
    ];
    protected array $searchable = ['username', 'full_name', 'student_code', 'class_name', 'email'];

    public function students(): array
    {
        return Database::all(
            "SELECT * FROM users WHERE role = 'student' ORDER BY class_name ASC, full_name ASC"
        );
    }

    public function teachers(): array
    {
        return Database::all(
            "SELECT * FROM users WHERE role <> 'student' ORDER BY id ASC"
        );
    }

    public function byUsername(string $username): ?array
    {
        return Database::one('SELECT * FROM users WHERE username = ?', [$username]);
    }

    public function byStudentCode(string $code): ?array
    {
        return Database::one('SELECT * FROM users WHERE student_code = ?', [strtoupper(trim($code))]);
    }

    public function classes(): array
    {
        return array_column(
            Database::all(
                "SELECT DISTINCT class_name FROM users WHERE role = 'student' AND class_name <> '' ORDER BY class_name"
            ),
            'class_name'
        );
    }

    /** Sinh mã học sinh: MHH<2 số năm><4 số ngẫu nhiên>. */
    public static function generateCode(): string
    {
        do {
            $code = 'MHH' . date('y') . strtoupper(bin2hex(random_bytes(2)));
        } while (Database::scalar('SELECT COUNT(*) FROM users WHERE student_code = ?', [$code], 0) > 0);
        return $code;
    }

    /** Sinh tên đăng nhập & mật khẩu dễ đọc cho học sinh. */
    public static function generateCredentials(string $fullName): array
    {
        $slug = preg_replace('/[^a-z0-9]/', '', Str::slug($fullName)) ?: 'hocsinh';
        $base = mb_substr($slug, 0, 14);
        $username = $base;
        $i = 1;
        while (Database::scalar('SELECT COUNT(*) FROM users WHERE username = ?', [$username], 0) > 0) {
            $username = $base . $i++;
        }
        // Mật khẩu dễ đọc: 3 cặp chữ-số
        $password = strtolower(bin2hex(random_bytes(3)));
        return ['username' => $username, 'password' => $password];
    }

    public function stats(): array
    {
        $row = Database::one(
            "SELECT COUNT(*) AS total,
                    COUNT(*) FILTER (WHERE is_active = 1) AS active,
                    COUNT(DISTINCT class_name) AS classes
             FROM users WHERE role = 'student'"
        );
        return [
            'total'   => (int) ($row['total'] ?? 0),
            'active'  => (int) ($row['active'] ?? 0),
            'classes' => (int) ($row['classes'] ?? 0),
        ];
    }
}

/** Bài tập DMOJ đồng bộ từ manifest. */
class DmojProblemRepository extends Repository
{
    protected string $table = 'dmoj_problems';
    protected string $orderBy = 'sort_order ASC, code ASC';
    protected array $fillable = [
        'code', 'title', 'topic', 'difficulty', 'points', 'tests',
        'statement', 'input_spec', 'output_spec', 'sample_io',
        'is_published', 'is_featured', 'sort_order',
    ];
    protected array $searchable = ['code', 'title', 'topic'];

    public function published(): array
    {
        return Database::all(
            'SELECT * FROM dmoj_problems WHERE is_published = 1 ORDER BY sort_order ASC, code ASC'
        );
    }

    public function byCode(string $code): ?array
    {
        return Database::one('SELECT * FROM dmoj_problems WHERE code = ?', [$code]);
    }

    public function topics(): array
    {
        return array_column(
            Database::all(
                "SELECT DISTINCT topic FROM dmoj_problems WHERE is_published = 1 AND topic <> '' ORDER BY topic"
            ),
            'topic'
        );
    }

    /** Đếm số bài theo chủ đề + độ khó. */
    public function matrix(): array
    {
        return Database::all(
            "SELECT topic,
                    COUNT(*) AS total,
                    COUNT(*) FILTER (WHERE difficulty = 'easy')   AS easy,
                    COUNT(*) FILTER (WHERE difficulty = 'medium') AS medium,
                    COUNT(*) FILTER (WHERE difficulty = 'hard')   AS hard
             FROM dmoj_problems WHERE is_published = 1
             GROUP BY topic ORDER BY total DESC"
        );
    }
}

/** Lượt nộp bài lên DMOJ. */
class DmojSubmissionRepository extends Repository
{
    protected string $table = 'dmoj_submissions';
    protected string $orderBy = 'id DESC';
    protected array $fillable = [
        'problem_code', 'user_id', 'student_name', 'language',
        'source', 'verdict', 'points', 'time_ms', 'memory_kb', 'detail',
    ];
    protected array $searchable = ['problem_code', 'student_name', 'verdict'];

    /** Bảng xếp hạng: điểm cao nhất của mỗi học sinh trên mỗi bài. */
    public function leaderboard(?string $problemCode = null, int $limit = 50): array
    {
        $where  = $problemCode ? 'WHERE problem_code = ?' : '';
        $params = $problemCode ? [$problemCode] : [];
        return Database::all(
            "SELECT student_name,
                    COUNT(DISTINCT problem_code) AS solved,
                    SUM(best_points) AS total_points,
                    MAX(created_at) AS last_submit
             FROM (
                 SELECT student_name, problem_code, MAX(points) AS best_points,
                        MAX(created_at) AS created_at
                 FROM dmoj_submissions
                 {$where}
                 GROUP BY student_name, problem_code
             ) best
             GROUP BY student_name
             ORDER BY total_points DESC, solved DESC
             LIMIT ?",
            array_merge($params, [$limit])
        );
    }

    public function stats(?int $userId = null): array
    {
        $where  = $userId ? 'WHERE user_id = ?' : '';
        $params = $userId ? [$userId] : [];
        $row = Database::one(
            "SELECT COUNT(*) AS attempts,
                    COUNT(*) FILTER (WHERE verdict = 'AC') AS accepted,
                    COUNT(DISTINCT problem_code) FILTER (WHERE verdict = 'AC') AS solved,
                    COALESCE(MAX(points), 0) AS best
             FROM dmoj_submissions {$where}",
            $params
        );
        return [
            'attempts' => (int) ($row['attempts'] ?? 0),
            'accepted' => (int) ($row['accepted'] ?? 0),
            'solved'   => (int) ($row['solved'] ?? 0),
            'best'     => (float) ($row['best'] ?? 0),
        ];
    }
}
