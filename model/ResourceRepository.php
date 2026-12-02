<?php
require_once __DIR__ . '/Repository.php';

class ResourceRepository extends Repository
{
    protected string $table = 'resources';
    protected string $orderBy = 'sort_order ASC, id DESC';
    protected array $fillable = [
        'title', 'url', 'category', 'audience', 'description',
        'icon', 'is_public', 'sort_order', 'click_count',
    ];
    protected array $searchable = ['title', 'description', 'category'];

    public function publicList(?string $category = null): array
    {
        $sql = 'SELECT * FROM resources WHERE is_public = 1';
        $params = [];
        if ($category) {
            $sql .= ' AND category = ?';
            $params[] = $category;
        }
        $sql .= ' ORDER BY sort_order ASC, id DESC';
        return Database::all($sql, $params);
    }

    public function trackClick(int $id): void
    {
        Database::query('UPDATE resources SET click_count = click_count + 1 WHERE id = ?', [$id]);
    }
}
