<?php

require_once __DIR__ . '/../../config/Database.php';

/**
 * Đẩy danh sách công việc sang phone-site (Go service trên điện thoại).
 *
 * Tách biệt hoàn toàn khỏi ReminderDispatcher: lớp này CHỈ ĐỌC PostgreSQL và
 * POST JSON, không sửa logic nhắc việc hiện có. Bật bằng cách đặt trong .env:
 *
 *   PHONE_SYNC_URL=http://127.0.0.1:8080      # URL phone-site (LAN/Cloudflare)
 *   PHONE_SYNC_SECRET=<trùng SYNC_SECRET>     # bắt buộc
 *   PHONE_SYNC_SNAPSHOT=0                     # 1 = gửi toàn bộ & xoá phần còn lại
 *
 * Khi PHONE_SYNC_URL trống, mọi lệnh gọi là no-op để app chạy như cũ.
 */
final class PhoneSyncClient
{
    private string $url;
    private string $secret;
    private bool $snapshot;
    private int $timeout;

    public function __construct()
    {
        $this->url      = rtrim((string) (getenv('PHONE_SYNC_URL') ?: ''), '/');
        $this->secret   = (string) (getenv('PHONE_SYNC_SECRET') ?: '');
        $this->snapshot = (string) (getenv('PHONE_SYNC_SNAPSHOT') ?: '0') === '1';
        $this->timeout  = (int) (getenv('PHONE_SYNC_TIMEOUT') ?: 20);
    }

    public function configured(): bool
    {
        return $this->url !== '' && $this->secret !== '';
    }

    /**
     * Đẩy tasks + deleted_ids (idempotent; chạy lại không gây tác dụng phụ).
     *
     * @param array<int,array<string,mixed>> $deletedIds danh sách id đã xoá mềm ở PC
     * @return array{ok:bool,status:int,body:string,error:string}
     */
    public function push(array $deletedIds = [], ?bool $snapshot = null): array
    {
        if (!$this->configured()) {
            return ['ok' => false, 'status' => 0, 'body' => '', 'error' => 'PHONE_SYNC_URL/SECRET chưa cấu hình'];
        }

        try {
            [$tasks, $missing] = $this->collect();
        } catch (Throwable $e) {
            return ['ok' => false, 'status' => 0, 'body' => '', 'error' => 'đọc DB: ' . $e->getMessage()];
        }

        $payload = [
            'snapshot'    => $snapshot ?? $this->snapshot,
            'tasks'       => $tasks,
            'deleted_ids' => array_values(array_unique(array_merge($missing, $deletedIds))),
            'source'      => 'hub-php',
        ];

        return $this->post('/api/tasks/sync', $payload);
    }

    /**
     * Lấy log gửi từ điện thoại để đối chiếu (tuỳ chọn).
     * @return array{ok:bool,status:int,notifications:array,error:string}
     */
    public function pullNotifications(string $since = ''): array
    {
        if (!$this->configured()) {
            return ['ok' => false, 'status' => 0, 'notifications' => [], 'error' => 'chưa cấu hình'];
        }

        $path = '/api/notifications';
        if ($since !== '') {
            $path .= '?since=' . rawurlencode($since);
        }

        $ch = curl_init($this->url . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_HTTPHEADER     => ['X-Sync-Secret: ' . $this->secret, 'Accept: application/json'],
        ]);
        $raw  = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($err !== '') {
            return ['ok' => false, 'status' => $code, 'notifications' => [], 'error' => $err];
        }
        $data = json_decode((string) $raw, true);
        if (!is_array($data) || empty($data['ok'])) {
            return [
                'ok' => false, 'status' => $code, 'notifications' => [],
                'error' => (string) ($data['error'] ?? ('HTTP ' . $code)),
            ];
        }
        return [
            'ok' => true, 'status' => $code,
            'notifications' => (array) ($data['notifications'] ?? []),
            'error' => '',
        ];
    }

    /** Đếm nhanh số task sẽ gửi (dùng cho cron log, không cần DB). */
    public function summary(): string
    {
        if (!$this->configured()) {
            return 'phone-sync: chưa cấu hình (bỏ qua)';
        }
        try {
            [$tasks, $missing] = $this->collect();
        } catch (Throwable $e) {
            return 'phone-sync: lỗi đọc DB — ' . $e->getMessage();
        }
        return sprintf('phone-sync: %d task, %d id sẽ báo xoá, snapshot=%s',
            count($tasks), count($missing), $this->snapshot ? 'có' : 'không');
    }

    /**
     * Gom dữ liệu. Chỉ chọn các task 'pending' + task đã xong trong 3 ngày gần
     * đây (đủ để đánh dấu hoàn thành phía điện thoại, không phình dữ liệu).
     *
     * @return array{0:array,1:array} [tasks, deletedIds]
     */
    private function collect(): array
    {
        $rows = Database::all(
            "SELECT id, user_id, title, detail, category, priority, status,
                    due_at, remind_at, remind_lead
             FROM tasks
             WHERE status = 'pending'
                OR (status <> 'pending' AND updated_at > now() - interval '3 days')
             ORDER BY id ASC"
        );

        // Dọn các task đã hoàn thành từ lâu khỏi điện thoại.
        $stale = Database::all(
            "SELECT id FROM tasks
             WHERE status <> 'pending' AND updated_at <= now() - interval '3 days'"
        );

        $channels = $this->channelsByUser();
        $lastMarks = $this->lastSentMarks();

        $tasks = [];
        $alive = [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $alive[$id] = true;
            $uid = (int) ($row['user_id'] ?? 0);

            $tasks[] = [
                'id'         => $id,
                'user_id'    => $uid,
                'title'      => (string) $row['title'],
                'detail'     => (string) ($row['detail'] ?? ''),
                'category'   => (string) ($row['category'] ?? 'khac'),
                'priority'   => (string) ($row['priority'] ?? 'normal'),
                'status'     => (string) ($row['status'] ?? 'pending'),
                'due_at'     => self::iso($row['due_at'] ?? null),
                'remind_at'  => self::iso($row['remind_at'] ?? null),
                'remind_lead'=> (int) ($row['remind_lead'] ?? 30),
                'channels'   => $channels[$uid] ?? [],
                // Mốc đã gửi ở PC: điện thoại ghi nhận để không gửi lại.
                'last_reminder_sent_at' => $lastMarks['reminder'][$id] ?? '',
                'last_overdue_sent_at'  => $lastMarks['overdue'][$id] ?? '',
            ];
        }

        // ID đã bị xoá/hoàn thành lâu trên PC nhưng điện thoại có thể còn.
        $missing = [];
        foreach ($stale as $r) {
            $missing[] = (int) $r['id'];
        }
        try {
            $known = json_decode((string) Database::setting('phone_sync_known_ids', '[]'), true);
            foreach ((array) $known as $id) {
                $id = (int) $id;
                if ($id > 0 && !isset($alive[$id])) {
                    $missing[] = $id;
                }
            }
        } catch (Throwable $e) {
            // settings có thể chưa có bản ghi — bỏ qua an toàn.
        }

        // Ghi lại danh sách id đang có để lần sau phát hiện xoá.
        try {
            Database::setSetting('phone_sync_known_ids', json_encode(array_keys($alive)));
        } catch (Throwable $e) {
            // không chặn sync vì lỗi ghi settings
        }

        return [$tasks, $missing];
    }

    /** @return array<int,array<int,array{kind:string,address:string}>> userId => channels */
    private function channelsByUser(): array
    {
        $out = [];
        $default = [
            'email'    => (string) (getenv('TASK_DEFAULT_EMAIL') ?: ''),
            'telegram' => (string) (getenv('TELEGRAM_CHAT_ID') ?: ''),
        ];
        try {
            $rows = Database::all('SELECT user_id, kind, address FROM task_channels WHERE is_active = 1 ORDER BY id');
        } catch (Throwable $e) {
            $rows = [];
        }
        foreach ($rows as $row) {
            $uid = (int) ($row['user_id'] ?? 0);
            $addr = trim((string) $row['address']);
            $kind = (string) $row['kind'];
            if ($addr === '' || !in_array($kind, ['email', 'telegram'], true)) {
                continue;
            }
            $out[$uid][] = ['kind' => $kind, 'address' => $addr];
        }
        // Người dùng chưa khai kênh -> kênh mặc định từ .env.
        if (!isset($out[0])) {
            foreach ($default as $kind => $addr) {
                if ($addr !== '') {
                    $out[0][] = ['kind' => $kind, 'address' => $addr];
                }
            }
        }
        return $out;
    }

    /**
     * Lần gửi THÀNH CÔNG gần nhất của mỗi task/kênh để chuyển sang điện thoại.
     * @return array{reminder:array<int,string>, overdue:array<int,string>}
     */
    private function lastSentMarks(): array
    {
        $out = ['reminder' => [], 'overdue' => []];
        try {
            $rows = Database::all(
                "SELECT task_id, channel, MAX(sent_at) AS sent_at
                 FROM task_notifications
                 WHERE status = 'sent' AND sent_at IS NOT NULL
                 GROUP BY task_id, channel"
            );
        } catch (Throwable $e) {
            return $out;
        }
        foreach ($rows as $row) {
            $id = (int) $row['task_id'];
            $ts = self::iso($row['sent_at']);
            if ($ts === '') {
                continue;
            }
            if (str_starts_with((string) $row['channel'], 'overdue')) {
                $out['overdue'][$id] = $ts;
            } else {
                $out['reminder'][$id] = $ts;
            }
        }
        return $out;
    }

    /** @param array<string,mixed> $payload */
    private function post(string $path, array $payload): array
    {
        $ch = curl_init($this->url . $path);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'X-Sync-Secret: ' . $this->secret,
                'Accept: application/json',
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);
        $raw  = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($err !== '') {
            return ['ok' => false, 'status' => $code, 'body' => '', 'error' => $err];
        }
        $data = json_decode((string) $raw, true);
        if (!is_array($data) || empty($data['ok'])) {
            return [
                'ok' => false, 'status' => $code, 'body' => (string) $raw,
                'error' => (string) ($data['error'] ?? ('HTTP ' . $code)),
            ];
        }
        return ['ok' => true, 'status' => $code, 'body' => (string) $raw, 'error' => ''];
    }

    /** Chuyển timestamptz sang RFC3339 (giữ offset), rỗng nếu null. */
    private static function iso($value): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        $ts = strtotime((string) $value);
        if ($ts === false) {
            return '';
        }
        return date('c', $ts);
    }
}
