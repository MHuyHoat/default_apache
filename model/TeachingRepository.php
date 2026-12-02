<?php
require_once __DIR__ . '/Repository.php';

/** Lớp học (dùng cho thời khoá biểu và điểm danh). */
class ClassRepository extends Repository
{
    protected string $table = 'classes';
    protected string $orderBy = 'is_active DESC, name ASC';
    protected array $fillable = ['name', 'level', 'room', 'teacher', 'student_count', 'note', 'is_active'];
    protected array $searchable = ['name', 'teacher', 'room'];

    public function active(): array
    {
        return Database::all('SELECT * FROM classes WHERE is_active = 1 ORDER BY name ASC');
    }
}

/** Tiết học trong thời khoá biểu. */
class TimetableRepository extends Repository
{
    protected string $table = 'timetable';
    protected string $orderBy = 'weekday ASC, start_time ASC';
    protected array $fillable = ['class_id', 'weekday', 'start_time', 'end_time', 'room', 'topic'];

    public static function weekdays(): array
    {
        return [1 => 'Thứ 2', 2 => 'Thứ 3', 3 => 'Thứ 4', 4 => 'Thứ 5', 5 => 'Thứ 6', 6 => 'Thứ 7', 7 => 'Chủ nhật'];
    }

    /** Thời khoá biểu dạng lưới: [thứ][giờ] => danh sách tiết. */
    public function grid(): array
    {
        $rows = Database::all(
            'SELECT t.*, c.name AS class_name
             FROM timetable t
             LEFT JOIN classes c ON c.id = t.class_id
             ORDER BY t.weekday ASC, t.start_time ASC'
        );

        $grid = [];
        foreach ($rows as $row) {
            $grid[(int) $row['weekday']][] = $row;
        }
        return $grid;
    }
}

/** Điểm danh theo lớp và buổi. */
class AttendanceRepository extends Repository
{
    protected string $table = 'attendance';
    protected string $orderBy = 'session_date DESC, student_name ASC';
    protected array $fillable = ['class_id', 'session_date', 'student_name', 'status', 'note'];
    protected array $searchable = ['student_name', 'note'];

    public static function statuses(): array
    {
        return [
            'present' => ['Có mặt', 'tag-green'],
            'absent'  => ['Vắng', 'tag-red'],
            'late'    => ['Đi muộn', 'tag-amber'],
            'excused' => ['Có phép', 'tag'],
        ];
    }

    /** Tổng hợp theo lớp: số buổi, số học sinh, tỉ lệ có mặt. */
    public function summary(?int $classId = null): array
    {
        $where  = $classId ? 'WHERE a.class_id = ?' : '';
        $params = $classId ? [$classId] : [];

        return Database::all(
            "SELECT c.name AS class_name,
                    COUNT(DISTINCT a.session_date) AS sessions,
                    COUNT(DISTINCT a.student_name) AS students,
                    COUNT(*) FILTER (WHERE a.status = 'present') AS present,
                    COUNT(*) FILTER (WHERE a.status = 'absent')  AS absent,
                    COUNT(*) FILTER (WHERE a.status = 'late')    AS late,
                    COUNT(*) FILTER (WHERE a.status = 'excused') AS excused
             FROM attendance a
             LEFT JOIN classes c ON c.id = a.class_id
             {$where}
             GROUP BY c.name ORDER BY c.name",
            $params
        );
    }

    public function forSession(int $classId, string $date): array
    {
        return Database::all(
            'SELECT * FROM attendance WHERE class_id = ? AND session_date = ? ORDER BY student_name ASC',
            [$classId, $date]
        );
    }
}

/** Lịch thi công bố cho học sinh. */
class ExamScheduleRepository extends Repository
{
    protected string $table = 'exam_schedule';
    protected string $orderBy = 'exam_date ASC';
    protected array $fillable = ['title', 'class_name', 'exam_date', 'duration_min', 'room', 'note'];
    protected array $searchable = ['title', 'class_name', 'room'];

    public function upcoming(): array
    {
        return Database::all(
            "SELECT * FROM exam_schedule WHERE exam_date >= now() ORDER BY exam_date ASC"
        );
    }

    public function past(): array
    {
        return Database::all(
            "SELECT * FROM exam_schedule WHERE exam_date < now() ORDER BY exam_date DESC LIMIT 20"
        );
    }
}

/** Ngân hàng câu hỏi trắc nghiệm. */
class QuestionRepository extends Repository
{
    protected string $table = 'questions';
    protected string $orderBy = 'topic ASC, difficulty ASC, id DESC';
    protected array $fillable = [
        'topic', 'level', 'difficulty', 'content',
        'option_a', 'option_b', 'option_c', 'option_d',
        'answer', 'explanation', 'is_public',
    ];
    protected array $searchable = ['content', 'topic'];

    public function topics(): array
    {
        return array_column(
            Database::all("SELECT DISTINCT topic FROM questions WHERE topic <> '' ORDER BY topic"),
            'topic'
        );
    }

    /** Đếm theo chủ đề + độ khó để biết ngân hàng còn thiếu gì. */
    public function matrix(): array
    {
        return Database::all(
            "SELECT topic,
                    COUNT(*) FILTER (WHERE difficulty = 'easy')   AS easy,
                    COUNT(*) FILTER (WHERE difficulty = 'medium') AS medium,
                    COUNT(*) FILTER (WHERE difficulty = 'hard')   AS hard,
                    COUNT(*) AS total
             FROM questions GROUP BY topic ORDER BY topic"
        );
    }
}

/** Văn bằng / chứng nhận số (tra cứu công khai bằng mã). */
class CertificateRepository extends Repository
{
    protected string $table = 'certificates';
    protected string $orderBy = 'issued_on DESC, id DESC';
    protected array $fillable = [
        'code', 'student_name', 'title', 'issuer', 'issued_on', 'score', 'note', 'is_public',
    ];
    protected array $searchable = ['code', 'student_name', 'title', 'issuer'];

    public function byCode(string $code): ?array
    {
        return Database::one('SELECT * FROM certificates WHERE code = ?', [strtoupper(trim($code))]);
    }

    public static function generateCode(): string
    {
        do {
            $code = 'MHH-' . date('y') . '-' . strtoupper(bin2hex(random_bytes(3)));
        } while (Database::scalar('SELECT COUNT(*) FROM certificates WHERE code = ?', [$code], 0) > 0);
        return $code;
    }
}
