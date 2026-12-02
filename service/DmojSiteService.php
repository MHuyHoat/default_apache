<?php

/**
 * Đọc dữ liệu từ database của DMOJ site (PostgreSQL riêng).
 *
 * Hub KHÔNG tự chấm code, KHÔNG tự quản lý bài nộp. Hub chỉ:
 *   - Đọc thống kê: bài nộp, AC, user, contest
 *   - Liên kết tài khoản hub ↔ DMOJ (cùng username)
 *   - Điều khiển tiến trình DMOJ (bật/tắt) từ trang admin
 *
 * Cấu hình qua biến môi trường:
 *   DMOJ_SITE_URL       = http://127.0.0.1:8081   (link sang hệ thống DMOJ)
 *   DMOJ_DB_HOST/PORT/NAME/USER/PASSWORD          (đọc thống kê)
 */
require_once __DIR__ . '/../config/Database.php';

class DmojSiteService
{
    private ?PDO $pdo = null;
    private bool $connected = false;

    /* =========================================================
       Kết nối DB DMOJ
       ========================================================= */

    /**
     * Địa chỉ nội bộ để hub tự kiểm tra sức khoẻ DMOJ.
     *
     * KHÔNG dùng tên miền công khai cho việc này: khi triển khai thật, tên miền đi
     * qua CDN/reverse proxy nên hub gọi vào chính nó sẽ vòng ra ngoài internet,
     * chậm và có thể sai (Cloudflare chặn, SSL nội bộ...). Luôn ping 127.0.0.1.
     */
    public function internalUrl(): string
    {
        $url = (string) (getenv('DMOJ_INTERNAL_URL') ?: 'http://127.0.0.1:8081');
        return rtrim($url, '/');
    }

    /**
     * Tên miền công khai của DMOJ site (dùng để tạo link cho học sinh).
     *
     * Ưu tiên cài đặt trong /admin/settings (đổi được trên web), sau đó mới tới
     * biến môi trường DMOJ_SITE_URL, cuối cùng là địa chỉ nội bộ.
     */
    public function siteUrl(): string
    {
        $fromDb = '';
        try {
            $fromDb = (string) (Database::setting('dmoj_site_url', '') ?? '');
        } catch (Throwable) {
            // Bảng settings chưa sẵn sàng (lần chạy đầu) -> dùng env
        }

        $url = $fromDb !== '' ? $fromDb : (string) (getenv('DMOJ_SITE_URL') ?: 'http://127.0.0.1:8081');

        return rtrim($url, '/');
    }

    public function pdo(): ?PDO
    {
        if ($this->connected) {
            return $this->pdo;
        }
        $this->connected = true;

        $host = getenv('DMOJ_DB_HOST') ?: '127.0.0.1';
        $port = getenv('DMOJ_DB_PORT') ?: '5432';
        $name = getenv('DMOJ_DB_NAME') ?: 'dmoj';
        $user = getenv('DMOJ_DB_USER') ?: 'dmoj';
        $pass = getenv('DMOJ_DB_PASSWORD') ?: 'dmoj_secure_2026';

        try {
            $this->pdo = new PDO(
                "pgsql:host=$host;port=$port;dbname=$name",
                $user,
                $pass,
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_TIMEOUT            => 3,
                ]
            );
        } catch (Throwable) {
            $this->pdo = null;
        }
        return $this->pdo;
    }

    public function isAvailable(): bool
    {
        return $this->pdo() !== null;
    }

    private function query(string $sql, array $params = []): array
    {
        $pdo = $this->pdo();
        if (!$pdo) {
            return [];
        }
        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll();
        } catch (Throwable) {
            return [];
        }
    }

    private function scalar(string $sql, array $params = [], mixed $default = null): mixed
    {
        $rows = $this->query($sql, $params);
        if (!$rows) {
            return $default;
        }
        return array_values($rows[0])[0] ?? $default;
    }

    /* =========================================================
       Thống kê tổng quan
       ========================================================= */

    public function stats(): array
    {
        if (!$this->isAvailable()) {
            return [
                'available'  => false,
                'problems'   => 0,
                'users'      => 0,
                'submissions'=> 0,
                'accepted'   => 0,
                'contests'   => 0,
                'judges'     => 0,
            ];
        }

        return [
            'available'   => true,
            'problems'    => (int) $this->scalar('SELECT COUNT(*) FROM judge_problem WHERE is_public'),
            'users'       => (int) $this->scalar("SELECT COUNT(*) FROM auth_user WHERE is_active"),
            'submissions' => (int) $this->scalar('SELECT COUNT(*) FROM judge_submission'),
            'accepted'    => (int) $this->scalar("SELECT COUNT(*) FROM judge_submission WHERE result = 'AC'"),
            'contests'    => (int) $this->scalar('SELECT COUNT(*) FROM judge_contest'),
            'judges'      => (int) $this->scalar('SELECT COUNT(*) FROM judge_judge WHERE online'),
        ];
    }

    /** Top học sinh theo điểm AC. */
    public function leaderboard(int $limit = 20): array
    {
        // Tên hiển thị: ưu tiên username_display_override, rồi first_name + last_name
        return $this->query(
            "SELECT u.username,
                    COALESCE(NULLIF(p.username_display_override, ''),
                             NULLIF(TRIM(CONCAT_WS(' ', u.first_name, u.last_name)), ''),
                             u.username) AS full_name,
                    COUNT(DISTINCT s.problem_id) AS solved,
                    COUNT(*) AS attempts,
                    COUNT(*) FILTER (WHERE s.result = 'AC') AS accepted,
                    MAX(s.points) AS best_points
             FROM judge_submission s
             JOIN judge_profile p ON p.id = s.user_id
             JOIN auth_user u ON u.id = p.user_id
             WHERE s.result IS NOT NULL
             GROUP BY u.username, p.username_display_override, u.first_name, u.last_name
             ORDER BY solved DESC, accepted DESC
             LIMIT ?",
            [$limit]
        );
    }

    /** Bài nộp gần đây. */
    public function recentSubmissions(int $limit = 20): array
    {
        return $this->query(
            "SELECT s.id, s.result, s.points, s.time, s.date, l.key AS language,
                    pr.code, pr.name AS problem_name,
                    u.username,
                    COALESCE(NULLIF(p.username_display_override, ''),
                             NULLIF(TRIM(CONCAT_WS(' ', u.first_name, u.last_name)), ''),
                             u.username) AS full_name
             FROM judge_submission s
             LEFT JOIN judge_problem pr ON pr.id = s.problem_id
             LEFT JOIN judge_language l ON l.id = s.language_id
             LEFT JOIN judge_profile p ON p.id = s.user_id
             LEFT JOIN auth_user u ON u.id = p.user_id
             ORDER BY s.id DESC
             LIMIT ?",
            [$limit]
        );
    }

    /** Bài nộp gần đây của một user (theo username). */
    public function submissionsOf(string $username, int $limit = 20): array
    {
        return $this->query(
            "SELECT s.id, s.result, s.points, s.time, s.date, l.key AS language,
                    pr.code, pr.name AS problem_name
             FROM judge_submission s
             JOIN judge_profile p ON p.id = s.user_id
             JOIN auth_user u ON u.id = p.user_id
             LEFT JOIN judge_problem pr ON pr.id = s.problem_id
             LEFT JOIN judge_language l ON l.id = s.language_id
             WHERE u.username = ?
             ORDER BY s.id DESC
             LIMIT ?",
            [$username, $limit]
        );
    }

    /** Danh sách bài (để admin xem nhanh từ hub). */
    public function problems(int $limit = 200): array
    {
        return $this->query(
            "SELECT code, name, points, is_public,
                    (SELECT COUNT(*) FROM judge_submission s WHERE s.problem_id = judge_problem.id) AS submissions,
                    (SELECT COUNT(*) FROM judge_submission s WHERE s.problem_id = judge_problem.id AND s.result='AC') AS solved
             FROM judge_problem
             ORDER BY code
             LIMIT ?",
            [$limit]
        );
    }

    /** Thống kê theo ngày (14 ngày gần nhất). */
    public function dailyActivity(int $days = 14): array
    {
        return $this->query(
            "SELECT DATE(time) AS day, COUNT(*) AS submissions,
                    COUNT(*) FILTER (WHERE result = 'AC') AS accepted
             FROM judge_submission
             WHERE time > NOW() - (? || ' days')::interval
             GROUP BY DATE(time)
             ORDER BY day",
            [$days]
        );
    }

    /** Contest trong DMOJ + số người tham gia. */
    public function contests(int $limit = 50): array
    {
        return $this->query(
            "SELECT c.id, c.key, c.name, c.start_time, c.end_time, c.is_visible,
                    (SELECT COUNT(*) FROM judge_contestparticipation cp WHERE cp.contest_id = c.id) AS participants
             FROM judge_contest c
             ORDER BY c.start_time DESC
             LIMIT ?",
            [$limit]
        );
    }

    /**
     * Trạng thái judge: cột online trong DB có thể lệch nếu judge khởi động lại
     * mà chưa kịp cập nhật. Ta coi judge đang "hoạt động" khi site phản hồi
     * và judge có start_time gần đây, rồi để view hiển thị cả giá trị thô.
     */
    public function judgeStatus(): array
    {
        $rows = $this->query(
            'SELECT name, online, start_time, ping, load, last_ip, is_blocked
             FROM judge_judge ORDER BY id'
        );

        $siteUp = $this->siteResponding();
        $procRunning = $this->processStatus()['judge']['running'] ?? false;

        foreach ($rows as &$row) {
            // Coi là hoạt động nếu DB báo online HOẶC tiến trình judge đang chạy
            $row['effective_online'] = (bool) $row['online'] || ($siteUp && $procRunning);
        }
        return $rows;
    }

    /* =========================================================
       Kiểm soát tiến trình DMOJ
       ========================================================= */

    private function run(string $cmd): array
    {
        $out = [];
        $code = 0;
        @exec($cmd . ' 2>&1', $out, $code);
        return ['code' => $code, 'output' => trim(implode("\n", $out))];
    }

    /** Trạng thái các tiến trình (dựa trên PID file). */

    public function siteResponding(): bool
    {
        $url = $this->internalUrl();
        $ch = curl_init($url . '/');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 5,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_NOBODY         => true,
        ]);
        curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return $code >= 200 && $code < 400;
    }

    /** Bật DMOJ qua systemd. */
    public function start(): array
    {
        $result = $this->run('sudo -n /usr/bin/systemctl start dmoj-bridged dmoj-site dmoj-judge');
        // Event daemon + Celery bật kèm để realtime và hàng đợi hoạt động
        $this->run('sudo -n /usr/bin/systemctl start dmoj-events dmoj-celery');

        for ($i = 0; $i < 25; $i++) {
            usleep(1000000);
            if ($this->siteResponding()) {
                return [
                    'ok'      => true,
                    'message' => 'Đã bật DMOJ site (mất ' . ($i + 1) . 's).',
                    'output'  => $result['output'],
                ];
            }
        }

        return [
            'ok'      => false,
            'message' => 'Đã gửi lệnh bật nhưng DMOJ chưa phản hồi. Xem dmoj/logs/site.log.',
            'output'  => $result['output'],
        ];
    }

    public function stop(): array
    {
        $result = $this->run('sudo -n /usr/bin/systemctl stop dmoj-judge dmoj-site dmoj-bridged dmoj-celery dmoj-events');
        sleep(3);

        return [
            'ok'      => !$this->siteResponding(),
            'message' => $this->siteResponding() ? 'Chưa dừng được DMOJ.' : 'Đã dừng DMOJ site.',
            'output'  => $result['output'],
        ];
    }

    /** Trạng thái 5 service systemd. */
    public function processStatus(): array
    {
        $status = [];
        foreach (['site', 'bridged', 'judge', 'celery', 'events'] as $name) {
            $out = [];
            @exec('systemctl is-active ' . escapeshellarg("dmoj-$name") . ' 2>/dev/null', $out);
            $state = trim($out[0] ?? 'inactive');
            $status[$name] = ['pid' => 0, 'running' => $state === 'active', 'state' => $state];
        }
        return $status;
    }

    /* =========================================================
       Đồng bộ tài khoản học sinh sang DMOJ
       ========================================================= */

    /**
     * Sinh hash mật khẩu đúng định dạng Django: pbkdf2_sha256$<iter>$<salt>$<b64>.
     *
     * Không dùng password_hash() của PHP vì DMOJ nhận diện hasher qua tiền tố
     * (`pbkdf2_sha256`, `bcrypt$...`, `argon2$...`); hash bcrypt thô `$2y$...`
     * không có tiền tố nên Django không tìm được hasher -> đăng nhập luôn sai.
     */
    private function djangoHash(string $password, ?int $iterations = null): string
    {
        // Lấy số vòng lặp từ hash sẵn có để bám theo cấu hình Django đang chạy.
        if ($iterations === null) {
            $sample = $this->query(
                "SELECT password FROM auth_user WHERE password LIKE 'pbkdf2_sha256$%' LIMIT 1"
            );
            $iterations = 600000;
            if ($sample && preg_match('/^pbkdf2_sha256\$(\d+)\$/', $sample[0]['password'], $m)) {
                $iterations = (int) $m[1];
            }
        }

        // Django dùng get_random_string(128bit) -> 22 ký tự [a-zA-Z0-9]
        $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
        $salt  = '';
        for ($i = 0; $i < 22; $i++) {
            $salt .= $chars[random_int(0, strlen($chars) - 1)];
        }

        $raw = hash_pbkdf2('sha256', $password, $salt, $iterations, 32, true);

        return sprintf('pbkdf2_sha256$%d$%s$%s', $iterations, $salt, base64_encode($raw));
    }

    /**
     * Tạo tài khoản trên DMOJ cho học sinh trong hub (cùng username/password).
     * DMOJ dùng Django auth: bảng auth_user + judge_profile.
     */
    public function createOrUpdateUser(string $username, string $email, string $fullName, string $password): bool
    {
        $pdo = $this->pdo();
        if (!$pdo) {
            return false;
        }

        try {
            $existing = $this->query('SELECT id FROM auth_user WHERE username = ?', [$username]);
            // DMOJ (Django) chỉ hiểu hash theo định dạng của chính nó — bcrypt của PHP
            // ($2y$...) sẽ khiến Django từ chối đăng nhập dù mật khẩu đúng.
            $hash = $this->djangoHash($password);
            $now  = date('Y-m-d H:i:s');

            if ($existing) {
                $userId = (int) $existing[0]['id'];
                $stmt = $pdo->prepare(
                    'UPDATE auth_user SET password = ?, email = ?, is_active = TRUE WHERE id = ?'
                );
                $stmt->execute([$hash, $email, $userId]);
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO auth_user
                     (password, last_login, is_superuser, username, first_name, last_name,
                      email, is_staff, is_active, date_joined)
                     VALUES (?, NULL, FALSE, ?, ?, ?, ?, FALSE, TRUE, ?)
                     RETURNING id'
                );
                $stmt->execute([$hash, $username, '', $fullName, $email, $now]);
                $userId = (int) $stmt->fetchColumn();

                // Tạo profile (DMOJ bắt buộc có profile)
                // judge_profile yêu cầu nhiều cột NOT NULL
                $pdo->prepare(
                    'INSERT INTO judge_profile
                     (user_id, timezone, points, performance_points, problem_count,
                      ace_theme, last_access, display_rank, mute, is_unlisted,
                      user_script, math_engine, is_totp_enabled, is_webauthn_enabled,
                      language_id, username_display_override, is_banned_from_problem_voting)
                     VALUES (?, \'Asia/Ho_Chi_Minh\', 0, 0, 0,
                             \'default\', NOW(), \'user\', FALSE, FALSE,
                             \'\', \'latex\', FALSE, FALSE,
                             (SELECT id FROM judge_language WHERE key = \'PY3\' LIMIT 1),
                             ?, FALSE)'
                )->execute([$userId, mb_substr($fullName, 0, 100)]);
            }

            return true;
        } catch (Throwable) {
            return false;
        }
    }
}
