<?php
require_once __DIR__ . '/Repository.php';
require_once __DIR__ . '/../helpers/Str.php';

class LessonRepository extends Repository
{
    protected string $table = 'lessons';
    protected string $orderBy = 'session_no ASC, sort_order ASC, id ASC';
    protected array $fillable = [
        'title', 'level', 'class_name', 'session_no', 'summary',
        'file_path', 'view_file', 'file_size', 'external_url', 'sort_order', 'is_public',
    ];
    protected array $searchable = ['title', 'summary', 'level', 'class_name'];

    /** Buổi học kèm danh sách tài liệu đính kèm. */
    public function withFiles(?string $level = null, ?string $class = null): array
    {
        $where  = ['l.is_public = 1'];
        $params = [];
        if ($level !== null && $level !== '') {
            $where[]  = 'l.level = ?';
            $params[] = $level;
        }
        if ($class !== null && $class !== '') {
            $where[]  = 'l.class_name = ?';
            $params[] = $class;
        }

        $sql = 'SELECT l.* FROM lessons l WHERE ' . implode(' AND ', $where)
             . ' ORDER BY l.session_no ASC, l.sort_order ASC, l.id ASC';

        $lessons = Database::all($sql, $params);
        if (!$lessons) {
            return [];
        }

        $ids = array_column($lessons, 'id');
        $files = $this->filesFor($ids);

        foreach ($lessons as &$lesson) {
            $lesson['files'] = $files[$lesson['id']] ?? [];
        }
        return $lessons;
    }

    public function filesFor(array $lessonIds): array
    {
        if (!$lessonIds) {
            return [];
        }
        $placeholders = implode(', ', array_fill(0, count($lessonIds), '?'));
        $rows = Database::all(
            "SELECT * FROM lesson_files WHERE lesson_id IN ($placeholders) ORDER BY sort_order ASC, id ASC",
            array_values($lessonIds)
        );

        $grouped = [];
        foreach ($rows as $row) {
            $grouped[$row['lesson_id']][] = $row;
        }
        return $grouped;
    }

    public function filesOf(int $lessonId): array
    {
        return Database::all(
            'SELECT * FROM lesson_files WHERE lesson_id = ? ORDER BY sort_order ASC, id ASC',
            [$lessonId]
        );
    }

    public function classes(): array
    {
        return array_column(
            Database::all("SELECT DISTINCT class_name FROM lessons WHERE class_name <> '' ORDER BY class_name"),
            'class_name'
        );
    }
}

class LessonFileRepository extends Repository
{
    protected string $table = 'lesson_files';
    protected string $orderBy = 'sort_order ASC, id ASC';
    protected array $fillable = [
        'lesson_id', 'title', 'file_path', 'view_path', 'file_type', 'file_size', 'sort_order',
    ];
}

class PostRepository extends Repository
{
    protected string $table = 'posts';
    protected string $orderBy = 'created_at DESC, id DESC';
    protected array $fillable = ['title', 'slug', 'excerpt', 'content', 'tag', 'is_public'];
    protected array $searchable = ['title', 'excerpt', 'content', 'tag'];

    public function bySlug(string $slug): ?array
    {
        return Database::one('SELECT * FROM posts WHERE slug = ?', [$slug]);
    }

    public function publicList(int $limit = 20): array
    {
        return Database::all(
            'SELECT * FROM posts WHERE is_public = 1 ORDER BY created_at DESC, id DESC LIMIT ?',
            [$limit]
        );
    }

    public static function makeSlug(string $title): string
    {
        $base = Str::slug($title);
        $slug = $base;
        $i    = 2;
        while (Database::scalar('SELECT COUNT(*) FROM posts WHERE slug = ?', [$slug], 0) > 0) {
            $slug = $base . '-' . $i++;
        }
        return $slug;
    }
}
