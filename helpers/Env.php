<?php

/**
 * Nạp tệp .env vào biến môi trường (không ghi đè biến đã có).
 *
 * PHP CLI/Apache không tự đọc .env nên mọi cấu hình thực chất đang dựa vào
 * giá trị mặc định trong code. Hàm này cho phép đặt API key trong .env như
 * SMTP_PASS, TELEGRAM_BOT_TOKEN… mà không phải sửa httpd.conf.
 */
final class Env
{
    private static bool $loaded = false;

    public static function load(?string $file = null): void
    {
        if (self::$loaded) {
            return;
        }
        self::$loaded = true;

        $file = $file ?? __DIR__ . '/../.env';
        if (!is_readable($file)) {
            return;
        }

        $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            // Hỗ trợ cả dạng "export KEY=value"
            if (str_starts_with($line, 'export ')) {
                $line = substr($line, 7);
            }
            $pos = strpos($line, '=');
            if ($pos === false) {
                continue;
            }
            $key = trim(substr($line, 0, $pos));
            $value = trim(substr($line, $pos + 1));

            // Bỏ nháy bao quanh nếu có
            if ($value !== '' && ($value[0] === '"' || $value[0] === "'")) {
                $quote = $value[0];
                $value = trim($value, $quote);
                if ($quote === '"') {
                    $value = stripcslashes($value);
                }
            }

            if ($key === '' || getenv($key) !== false) {
                continue; // biến thật của hệ thống luôn thắng
            }
            putenv($key . '=' . $value);
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }
    }

    /** Đọc giá trị: ưu tiên env thật, sau đó tới bảng settings, cuối cùng mặc định. */
    public static function get(string $key, string $default = ''): string
    {
        $value = getenv($key);
        if ($value !== false && $value !== '') {
            return (string) $value;
        }

        // Lùi về bảng settings (giáo viên điền trên web)
        try {
            $dbKey = self::settingKeyFor($key);
            if ($dbKey !== null) {
                $stored = (string) (Database::setting($dbKey, '') ?? '');
                if ($stored !== '') {
                    return $stored;
                }
            }
        } catch (Throwable) {
            // chưa có DB (lần cài đầu)
        }

        return $default;
    }

    /** Ánh xạ tên biến môi trường sang khoá trong bảng settings. */
    private static function settingKeyFor(string $envKey): ?string
    {
        return match ($envKey) {
            'SMTP_HOST'          => 'smtp_host',
            'SMTP_PORT'          => 'smtp_port',
            'SMTP_USER'          => 'smtp_user',
            'SMTP_PASS'          => 'smtp_pass',
            'SMTP_SECURE'        => 'smtp_secure',
            'MAIL_FROM'          => 'mail_from',
            'MAIL_FROM_NAME'     => 'mail_from_name',
            'TELEGRAM_BOT_TOKEN' => 'telegram_bot_token',
            'TELEGRAM_CHAT_ID'   => 'telegram_chat_id',
            'TASK_DEFAULT_EMAIL' => 'task_default_email',
            'DEEPSEEK_API_KEY'   => 'deepseek_api_key',
            default              => null,
        };
    }
}
