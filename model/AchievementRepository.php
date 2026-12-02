<?php
require_once __DIR__ . '/Repository.php';

class AchievementRepository extends Repository
{
    protected string $table = 'achievements';
    protected string $orderBy = 'sort_order ASC, id DESC';
    protected array $fillable = [
        'student', 'class_name', 'award', 'contest', 'round_name',
        'subject', 'level', 'year', 'image', 'quantity', 'sort_order',
    ];
    protected array $searchable = ['student', 'class_name', 'award', 'contest', 'subject'];

    /** Gom theo học sinh giống "bảng vàng" cũ: mỗi người một nhóm giải. */
    public function groupedByStudent(?string $class = null): array
    {
        $sql    = 'SELECT * FROM achievements';
        $params = [];
        if ($class) {
            $sql .= ' WHERE class_name = ?';
            $params[] = $class;
        }
        $sql .= ' ORDER BY sort_order ASC, id DESC';

        $grouped = [];
        foreach (Database::all($sql, $params) as $row) {
            $key = trim($row['student'] . ($row['class_name'] !== '' ? ' - ' . $row['class_name'] : ''));
            if ($key === '') {
                $key = 'Khác';
            }
            $grouped[$key][] = $row;
        }
        return $grouped;
    }

    /** Tổng số giải thưởng (tính cả số lượng mỗi dòng). */
    public function totalAwards(): int
    {
        return (int) Database::scalar('SELECT COALESCE(SUM(quantity), 0) FROM achievements', [], 0);
    }

    public function classes(): array
    {
        return array_column(
            Database::all("SELECT DISTINCT class_name FROM achievements WHERE class_name <> '' ORDER BY class_name"),
            'class_name'
        );
    }
}
