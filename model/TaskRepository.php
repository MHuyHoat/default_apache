<?php

require_once __DIR__ . '/Repository.php';

/**
 * Truy vấn công việc & nhắc việc. Mọi SQL dùng prepared statement.
 */
class TaskRepository extends Repository
{
    protected string $table = 'tasks';
    protected string $orderBy = 'due_at IS NULL, due_at ASC, id DESC';

    private const FILLABLE = [
        'title', 'detail', 'category', 'priority', 'status',
        'due_at', 'remind_at', 'remind_lead', 'recurrence', 'source',
        'raw_input', 'ai_model', 'ai_confidence', 'completed_at',
    ];

    public function create(array $data): int
    {
        $row = $this->only($data);
        $row['user_id'] = $data['user_id'] ?? null;
        return Database::insert('tasks', $row);
    }

    public function update0(int $id, array $data): void
    {
        Database::update('tasks', $id, $this->only($data));
    }

    /** Việc cần hiển thị theo bộ lọc. */
    public function filtered(string $status = '', string $category = '', string $q = '', int $limit = 200): array
    {
        $where = [];
        $params = [];

        if ($status !== '' && $status !== 'all') {
            if ($status === 'overdue') {
                $where[] = "status = 'pending' AND due_at IS NOT NULL AND due_at < now()";
            } else {
                $where[] = 'status = ?';
                $params[] = $status;
            }
        }
        if ($category !== '' && $category !== 'all') {
            $where[] = 'category = ?';
            $params[] = $category;
        }
        if ($q !== '') {
            $where[] = '(title ILIKE ? OR detail ILIKE ?)';
            $params[] = '%' . $q . '%';
            $params[] = '%' . $q . '%';
        }

        $sql = 'SELECT * FROM tasks'
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
            . " ORDER BY (status = 'pending') DESC, due_at IS NULL, due_at ASC, id DESC LIMIT ?";
        $params[] = $limit;

        return Database::all($sql, $params);
    }

    /** Số liệu cho dashboard. */
    public function stats(): array
    {
        return [
            'pending'   => (int) Database::scalar("SELECT COUNT(*) FROM tasks WHERE status = 'pending'", [], 0),
            'today'     => (int) Database::scalar(
                "SELECT COUNT(*) FROM tasks WHERE status = 'pending' AND due_at::date = current_date", [], 0),
            'overdue'   => (int) Database::scalar(
                "SELECT COUNT(*) FROM tasks WHERE status = 'pending' AND due_at IS NOT NULL AND due_at < now()", [], 0),
            'done_week' => (int) Database::scalar(
                "SELECT COUNT(*) FROM tasks WHERE status = 'done' AND completed_at > now() - interval '7 days'", [], 0),
        ];
    }

    /**
     * Việc đã tới giờ nhắc mà chưa gửi THÀNH CÔNG.
     *
     * Chỉ bỏ qua khi có lần gửi status='sent'. Lần gửi lỗi (mất mạng, DNS…)
     * vẫn được thử lại ở lần quét sau, tối đa 5 lần để tránh spam vô hạn.
     */
    public function dueReminders(int $limit = 50): array
    {
        return Database::all(
            "SELECT * FROM tasks
             WHERE status = 'pending'
               AND remind_at IS NOT NULL
               AND remind_at <= now()
               AND NOT EXISTS (
                   SELECT 1 FROM task_notifications n
                   WHERE n.task_id = tasks.id
                     AND n.status = 'sent'
                     AND n.channel NOT LIKE 'overdue%'
                     AND n.created_at > tasks.remind_at - interval '1 minute'
               )
               AND (
                   SELECT COUNT(*) FROM task_notifications n2
                   WHERE n2.task_id = tasks.id
                     AND n2.status = 'failed'
                     AND n2.channel NOT LIKE 'overdue%'
               ) < 5
             ORDER BY remind_at ASC LIMIT ?",
            [$limit]
        );
    }

    /** Việc quá hạn mà chưa báo quá hạn thành công. */
    public function overdueTasks(int $limit = 50): array
    {
        return Database::all(
            "SELECT * FROM tasks
             WHERE status = 'pending' AND due_at IS NOT NULL AND due_at < now()
               AND NOT EXISTS (
                   SELECT 1 FROM task_notifications n
                   WHERE n.task_id = tasks.id
                     AND n.channel LIKE 'overdue%'
                     AND n.status = 'sent'
               )
               AND (
                   SELECT COUNT(*) FROM task_notifications n2
                   WHERE n2.task_id = tasks.id
                     AND n2.channel LIKE 'overdue%'
                     AND n2.status = 'failed'
               ) < 5
             ORDER BY due_at ASC LIMIT ?",
            [$limit]
        );
    }

    public function markDone(int $id): void
    {
        Database::query(
            "UPDATE tasks SET status = 'done', completed_at = now(), updated_at = now() WHERE id = ?",
            [$id]
        );
    }

    public function reopen(int $id): void
    {
        Database::query(
            "UPDATE tasks SET status = 'pending', completed_at = NULL, updated_at = now() WHERE id = ?",
            [$id]
        );
    }

    /** Kênh nhận nhắc của một người. */
    public function channels(?int $userId = null): array
    {
        if ($userId !== null && $userId > 0) {
            return Database::all(
                'SELECT * FROM task_channels WHERE user_id = ? AND is_active = 1 ORDER BY id',
                [$userId]
            );
        }
        return Database::all('SELECT * FROM task_channels WHERE is_active = 1 ORDER BY id');
    }

    public function saveChannel(array $data): int
    {
        $fields = [
            'user_id'   => (int) ($data['user_id'] ?? 0) ?: null,
            'kind'      => in_array($data['kind'] ?? '', ['email', 'telegram'], true) ? $data['kind'] : 'email',
            'address'   => mb_substr((string) ($data['address'] ?? ''), 0, 200),
            'label'     => mb_substr((string) ($data['label'] ?? ''), 0, 100),
            'is_active' => (int) ($data['is_active'] ?? 1),
        ];

        if ((int) ($data['id'] ?? 0) > 0) {
            Database::update('task_channels', (int) $data['id'], $fields);
            return (int) $data['id'];
        }
        return Database::insert('task_channels', $fields);
    }

    public function deleteChannel(int $id): void
    {
        Database::query('DELETE FROM task_channels WHERE id = ?', [$id]);
    }

    public function logNotification(int $taskId, string $channel, string $target, bool $ok, string $detail = ''): void
    {
        Database::insert('task_notifications', [
            'task_id' => $taskId,
            'channel' => mb_substr($channel, 0, 40),
            'target'  => mb_substr($target, 0, 200),
            'status'  => $ok ? 'sent' : 'failed',
            'detail'  => mb_substr($detail, 0, 1000),
            'sent_at' => $ok ? date('Y-m-d H:i:s') : null,
        ]);
    }

    public function notifications(int $limit = 100): array
    {
        return Database::all(
            'SELECT n.*, t.title FROM task_notifications n
             LEFT JOIN tasks t ON t.id = n.task_id
             ORDER BY n.id DESC LIMIT ?',
            [$limit]
        );
    }

    private function only(array $data): array
    {
        $out = [];
        foreach (self::FILLABLE as $key) {
            if (array_key_exists($key, $data)) {
                $out[$key] = $data[$key];
            }
        }
        return $out;
    }
}
