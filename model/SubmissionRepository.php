<?php
require_once __DIR__ . '/Repository.php';

class SubmissionRepository extends Repository
{
    protected string $table = 'submissions';
    protected string $orderBy = 'created_at DESC, id DESC';
    protected array $fillable = [
        'contest_id', 'student_name', 'class_name', 'files',
        'note', 'score', 'teacher_note', 'status', 'ip',
    ];
    protected array $searchable = ['student_name', 'class_name', 'note'];

    public function decode(array $row): array
    {
        $files = json_decode($row['files'] ?? '[]', true);
        $row['files'] = is_array($files) ? $files : [];
        return $row;
    }

    public function withContest(array $filters = []): array
    {
        [$where, $params] = $this->buildWhere($filters);
        $sql = "SELECT s.*, c.title AS contest_title, c.due_at AS contest_due_at
                FROM submissions s
                LEFT JOIN contests c ON c.id = s.contest_id
                {$where}
                ORDER BY s.created_at DESC, s.id DESC";
        return array_map([$this, 'decode'], Database::all($sql, $params));
    }

    public function statsForContest(int $contestId): array
    {
        $row = Database::one(
            'SELECT COUNT(*) AS total,
                    COUNT(DISTINCT student_name) AS students,
                    SUM(CASE WHEN score IS NOT NULL THEN 1 ELSE 0 END) AS graded,
                    AVG(score) AS avg_score
             FROM submissions WHERE contest_id = ?',
            [$contestId]
        );
        return [
            'total'      => (int) ($row['total'] ?? 0),
            'students'   => (int) ($row['students'] ?? 0),
            'graded'     => (int) ($row['graded'] ?? 0),
            'avg_score'  => $row['avg_score'] === null ? null : round((float) $row['avg_score'], 2),
        ];
    }

    /** Chặn nộp trùng: cùng học sinh + cùng kỳ thi trong 2 phút. */
    public function recentDuplicate(int $contestId, string $student): bool
    {
        return (bool) Database::scalar(
            "SELECT COUNT(*) FROM submissions
             WHERE contest_id = ? AND student_name = ?
               AND created_at > now() - interval '2 minutes'",
            [$contestId, $student],
            0
        );
    }
}
