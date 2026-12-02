<?php
require_once __DIR__ . '/Repository.php';
require_once __DIR__ . '/../helpers/Str.php';

/** Bài kiểm tra / đợt đánh giá. */
class GradeItemRepository extends Repository
{
    protected string $table = 'grade_items';
    protected string $orderBy = 'exam_date DESC NULLS LAST, id DESC';
    protected array $fillable = ['title', 'class_name', 'kind', 'max_score', 'weight', 'exam_date', 'note'];
    protected array $searchable = ['title', 'class_name', 'note'];

    public static function kinds(): array
    {
        return [
            'tx'  => 'Thường xuyên (miệng, 15 phút)',
            'gk'  => 'Giữa kỳ',
            'ck'  => 'Cuối kỳ',
            'khac'=> 'Khác',
        ];
    }

    public function withStats(?string $class = null): array
    {
        $params = [];
        $where  = '';
        if ($class !== null && $class !== '') {
            $where  = 'WHERE g.class_name = ?';
            $params = [$class];
        }

        return Database::all(
            "SELECT g.*,
                    COUNT(gr.id) AS graded,
                    COUNT(gr.score) AS scored,
                    ROUND(AVG(gr.score)::numeric, 2) AS avg_score
             FROM grade_items g
             LEFT JOIN grades gr ON gr.grade_item_id = g.id
             {$where}
             GROUP BY g.id
             ORDER BY g.exam_date DESC NULLS LAST, g.id DESC",
            $params
        );
    }

    public function classes(): array
    {
        return array_column(
            Database::all(
                "SELECT DISTINCT class_name FROM grade_items WHERE class_name <> '' ORDER BY class_name"
            ),
            'class_name'
        );
    }
}

/** Điểm từng học sinh. */
class GradeRepository extends Repository
{
    protected string $table = 'grades';
    protected string $orderBy = 'student_name ASC';
    protected array $fillable = [
        'grade_item_id', 'student_id', 'student_name', 'student_code', 'score', 'comment',
    ];

    public function forItem(int $itemId): array
    {
        return Database::all(
            'SELECT * FROM grades WHERE grade_item_id = ? ORDER BY student_name ASC',
            [$itemId]
        );
    }

    /** Lưu điểm (upsert theo cặp bài + học sinh). */
    public function upsert(int $itemId, int $studentId, ?float $score, string $studentName = '', string $studentCode = '', string $comment = ''): void
    {
        Database::query(
            "INSERT INTO grades (grade_item_id, student_id, student_name, student_code, score, comment, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, now())
             ON CONFLICT (grade_item_id, student_id)
             DO UPDATE SET score = EXCLUDED.score,
                           comment = EXCLUDED.comment,
                           student_name = EXCLUDED.student_name,
                           student_code = EXCLUDED.student_code,
                           updated_at = now()",
            [$itemId, $studentId, $studentName, $studentCode, $score, $comment]
        );
    }

    /**
     * Bảng điểm tổng hợp theo lớp: mỗi học sinh 1 dòng, mỗi bài 1 cột.
     * @return array{items:array, students:array, matrix:array}
     */
    public function classMatrix(string $className): array
    {
        $items = Database::all(
            'SELECT * FROM grade_items WHERE class_name = ? ORDER BY exam_date ASC NULLS LAST, id ASC',
            [$className]
        );

        $students = Database::all(
            "SELECT id, full_name, student_code, username FROM users
             WHERE role = 'student' AND class_name = ? ORDER BY full_name ASC",
            [$className]
        );

        $matrix = [];
        foreach (Database::all(
            'SELECT gr.* FROM grades gr
             JOIN grade_items gi ON gi.id = gr.grade_item_id
             WHERE gi.class_name = ?',
            [$className]
        ) as $row) {
            $matrix[$row['student_id']][$row['grade_item_id']] = $row;
        }

        return ['items' => $items, 'students' => $students, 'matrix' => $matrix];
    }

    /**
     * Tính điểm trung bình có trọng số cho từng học sinh.
     * @return array<int, array{student:string, code:string, avg:?float, detail:array}>
     */
    public function averages(string $className): array
    {
        $data = $this->classMatrix($className);
        $out  = [];

        foreach ($data['students'] as $student) {
            $weightedSum = 0.0;
            $weightTotal = 0.0;
            $detail = [];

            foreach ($data['items'] as $item) {
                $row   = $data['matrix'][$student['id']][$item['id']] ?? null;
                $score = $row['score'] ?? null;
                $detail[] = [
                    'item_id' => $item['id'],
                    'title'   => $item['title'],
                    'score'   => $score === null ? null : (float) $score,
                ];
                if ($score !== null) {
                    $weightedSum += (float) $score * (float) $item['weight'];
                    $weightTotal += (float) $item['weight'];
                }
            }

            $out[] = [
                'student'   => $student['full_name'],
                'code'      => $student['student_code'] ?? '',
                'avg'       => $weightTotal > 0 ? round($weightedSum / $weightTotal, 2) : null,
                'detail'    => $detail,
            ];
        }

        return $out;
    }
}
