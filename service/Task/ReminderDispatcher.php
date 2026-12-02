<?php

require_once __DIR__ . '/../../config/Database.php';
require_once __DIR__ . '/../../helpers/Env.php';
require_once __DIR__ . '/../../model/TaskRepository.php';
require_once __DIR__ . '/Mailer.php';
require_once __DIR__ . '/TelegramClient.php';

/**
 * Gửi nhắc việc qua email + Telegram.
 *
 * Được gọi bởi bin/reminder-worker.sh (systemd timer mỗi phút) và bởi nút
 * "Gửi thử" trong trang quản lý. Chống gửi trùng bằng bảng task_notifications.
 */
class ReminderDispatcher
{
    private TaskRepository $repo;
    private Mailer $mailer;
    private TelegramClient $telegram;

    public function __construct()
    {
        $this->repo = new TaskRepository();
        $this->mailer = new Mailer();
        $this->telegram = new TelegramClient();
    }

    /** Thông tin kênh đang dùng (để hiển thị trạng thái trong admin). */
    public function status(): array
    {
        return [
            'email'    => $this->mailer->configured(),
            'telegram' => $this->telegram->configured(),
        ];
    }

    /**
     * Quét và gửi toàn bộ nhắc việc tới hạn.
     * @return array{sent:int,failed:int,details:array}
     */
    public function run(int $limit = 50): array
    {
        $sent = 0;
        $failed = 0;
        $details = [];

        // 1) Nhắc trước hạn
        foreach ($this->repo->dueReminders($limit) as $task) {
            $r = $this->notifyTask($task, 'reminder');
            $r['ok'] ? $sent++ : $failed++;
            $details[] = ['task' => $task['title'], 'kind' => 'reminder'] + $r;
        }

        // 2) Quá hạn
        foreach ($this->repo->overdueTasks($limit) as $task) {
            $r = $this->notifyTask($task, 'overdue');
            $r['ok'] ? $sent++ : $failed++;
            $details[] = ['task' => $task['title'], 'kind' => 'overdue'] + $r;
        }

        return ['sent' => $sent, 'failed' => $failed, 'details' => $details];
    }

    /**
     * Gửi nhắc cho một công việc trên mọi kênh đang bật.
     * @return array{ok:bool,channels:array}
     */
    public function notifyTask(array $task, string $kind = 'reminder'): array
    {
        $channels = $this->resolveChannels($task);
        if (!$channels) {
            return ['ok' => false, 'channels' => ['Chưa có kênh nhận nhắc nào được cấu hình.']];
        }

        [$subject, $html, $plain] = $this->compose($task, $kind);

        $results = [];
        $anyOk = false;

        foreach ($channels as $ch) {
            if ($ch['kind'] === 'email') {
                $res = $this->mailer->send($ch['address'], $subject, $html, $plain);
                $this->repo->logNotification(
                    (int) $task['id'],
                    $kind === 'overdue' ? 'overdue-email' : 'email',
                    $ch['address'],
                    $res['ok'],
                    $res['error']
                );
                $results[] = 'email ' . $ch['address'] . ': ' . ($res['ok'] ? 'đã gửi' : $res['error']);
                $anyOk = $anyOk || $res['ok'];
                continue;
            }

            if ($ch['kind'] === 'telegram') {
                $text = $this->htmlToTelegram($html);
                $res = $this->telegram->send($text, $ch['address']);
                $this->repo->logNotification(
                    (int) $task['id'],
                    $kind === 'overdue' ? 'overdue-telegram' : 'telegram',
                    $ch['address'],
                    $res['ok'],
                    $res['error']
                );
                $results[] = 'telegram ' . $ch['address'] . ': ' . ($res['ok'] ? 'đã gửi' : $res['error']);
                $anyOk = $anyOk || $res['ok'];
            }
        }

        return ['ok' => $anyOk, 'channels' => $results];
    }

    /**
     * Xác định nơi nhận: kênh của người tạo việc, nếu không có thì dùng
     * TASK_DEFAULT_EMAIL + TELEGRAM_CHAT_ID trong .env.
     */
    private function resolveChannels(array $task): array
    {
        $out = [];

        $rows = $this->repo->channels(isset($task['user_id']) ? (int) $task['user_id'] : null);
        foreach ($rows as $row) {
            $addr = (string) $row['address'];
            if ($addr === '') {
                continue;
            }
            $out[] = ['kind' => (string) $row['kind'], 'address' => $addr];
        }

        // Kênh mặc định từ .env chỉ dùng khi chưa khai báo kênh riêng
        if (!$out) {
            $defaultEmail = Env::get('TASK_DEFAULT_EMAIL', Env::get('MAIL_FROM', ''));
            if ($defaultEmail !== '') {
                $out[] = ['kind' => 'email', 'address' => $defaultEmail];
            }
            $tgChat = Env::get('TELEGRAM_CHAT_ID', '');
            if ($tgChat !== '') {
                $out[] = ['kind' => 'telegram', 'address' => $tgChat];
            }
        }

        return $out;
    }

    /** @return array{0:string,1:string,2:string} [subject, html, plain] */
    private function compose(array $task, string $kind): array
    {
        $title = (string) $task['title'];
        $due   = $task['due_at'] ? vn_datetime($task['due_at']) : '';
        $cat   = self::categoryLabel((string) $task['category']);
        $prio  = self::priorityLabel((string) $task['priority']);

        $isOverdue = $kind === 'overdue';
        $subject = ($isOverdue ? '⚠️ Quá hạn: ' : '⏰ Nhắc việc: ') . $title;

        $detail = trim((string) $task['detail']);

        $rows = '';
        if ($due !== '') {
            $rows .= '<tr><td style="padding:6px 0;color:#64748b">Hạn</td>'
                . '<td style="padding:6px 0;font-weight:600">' . htmlspecialchars($due) . '</td></tr>';
        }
        $rows .= '<tr><td style="padding:6px 0;color:#64748b">Nhóm</td>'
            . '<td style="padding:6px 0">' . htmlspecialchars($cat) . '</td></tr>';
        $rows .= '<tr><td style="padding:6px 0;color:#64748b">Ưu tiên</td>'
            . '<td style="padding:6px 0">' . htmlspecialchars($prio) . '</td></tr>';

        $html = '<div style="font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;'
            . 'max-width:560px;margin:0 auto;padding:24px;background:#f8fafc;border-radius:14px">'
            . '<div style="background:' . ($isOverdue ? '#dc2626' : '#4f46e5') . ';color:#fff;'
            . 'padding:16px 20px;border-radius:10px;font-size:16px;font-weight:700">'
            . ($isOverdue ? '⚠️ Công việc quá hạn' : '⏰ Nhắc việc')
            . '</div>'
            . '<div style="background:#fff;padding:20px;border-radius:10px;margin-top:12px">'
            . '<h2 style="margin:0 0 12px;font-size:19px;color:#0f172a">' . htmlspecialchars($title) . '</h2>'
            . ($detail !== '' ? '<p style="margin:0 0 14px;color:#475569;line-height:1.65">'
                . nl2br(htmlspecialchars($detail)) . '</p>' : '')
            . '<table style="font-size:14px;border-collapse:collapse">' . $rows . '</table>'
            . '<div style="margin-top:18px">'
            . '<a href="' . self::hubUrl() . '/admin/tasks" style="background:#4f46e5;color:#fff;'
            . 'padding:9px 16px;border-radius:8px;text-decoration:none;font-size:14px;font-weight:600">'
            . 'Mở danh sách công việc</a></div>'
            . '</div>'
            . '<p style="text-align:center;color:#94a3b8;font-size:12px;margin-top:16px">'
            . 'Hub Giáo viên Tin học — Mai Huy Hoạt</p></div>';

        $plain = ($isOverdue ? "[QUÁ HẠN] " : "[NHẮC VIỆC] ") . $title . "\n"
            . ($due !== '' ? "Hạn: $due\n" : '')
            . "Nhóm: $cat · Ưu tiên: $prio\n"
            . ($detail !== '' ? "\n$detail\n" : '');

        return [$subject, $html, $plain];
    }

    /** Đổi HTML sang định dạng Telegram hiểu (chỉ thẻ <b>, <i>, <a>). */
    private function htmlToTelegram(string $html): string
    {
        $text = preg_replace('~<h2[^>]*>(.*?)</h2>~s', "<b>$1</b>", $html) ?? $html;
        $text = preg_replace('~<a[^>]*href="([^"]*)"[^>]*>(.*?)</a>~s', '<a href="$1">$2</a>', $text) ?? $text;
        $text = preg_replace('~</?(div|table|tr|td|p|span|h2)[^>]*>~', "\n", $text) ?? $text;
        $text = preg_replace('~<br\s*/?>~', "\n", $text) ?? $text;
        $text = strip_tags($text, '<b><i><a>');
        $text = html_entity_decode($text, ENT_QUOTES, 'UTF-8');
        $text = preg_replace("~\n{3,}~", "\n\n", $text) ?? $text;
        return trim($text);
    }

    public static function categoryLabel(string $key): string
    {
        return match ($key) {
            'day'      => 'Dạy học',
            'grading'  => 'Chấm bài',
            'exam'     => 'Thi cử',
            'meeting'  => 'Họp',
            'admin'    => 'Hành chính',
            'personal' => 'Cá nhân',
            default    => 'Khác',
        };
    }

    public static function priorityLabel(string $key): string
    {
        return match ($key) {
            'high' => 'Cao',
            'low'  => 'Thấp',
            default => 'Bình thường',
        };
    }

    private static function hubUrl(): string
    {
        $url = (string) (Database::setting('site_url', '') ?: '');
        if ($url === '') {
            $url = (string) (getenv('HUB_URL') ?: 'http://localhost:81');
        }
        return rtrim($url, '/');
    }
}

/** Định dạng ngày giờ tiếng Việt cho email. */
function vn_datetime(?string $value): string
{
    if (!$value) {
        return '';
    }
    $ts = strtotime($value);
    if ($ts === false) {
        return '';
    }
    $days = ['CN', 'T2', 'T3', 'T4', 'T5', 'T6', 'T7'];
    return $days[(int) date('w', $ts)] . ', ' . date('d/m/Y H:i', $ts);
}
