<?php

require_once __DIR__ . '/../config/Database.php';

/**
 * Các tiện ích bảo mật dùng chung: CSRF, xác thực, chuẩn hoá đường dẫn/file.
 */
class Security
{
    /* ---------------- CSRF ---------------- */

    public static function csrfToken(): string
    {
        if (empty($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf'];
    }

    public static function csrfField(): string
    {
        return '<input type="hidden" name="_csrf" value="' . htmlspecialchars(self::csrfToken(), ENT_QUOTES) . '">';
    }

    public static function verifyCsrf(): void
    {
        $token = $_POST['_csrf'] ?? '';
        if (!is_string($token) || !hash_equals(self::csrfToken(), $token)) {
            http_response_code(419);
            exit('Phiên làm việc đã hết hạn, vui lòng tải lại trang.');
        }
    }

    /* ---------------- Auth ---------------- */

    public static function attempt(string $username, string $password): bool
    {
        $user = Database::one('SELECT * FROM users WHERE username = ?', [$username]);
        if (!$user || !password_verify($password, $user['password'])) {
            return false;
        }
        if ((int) ($user['is_active'] ?? 1) !== 1) {
            return false;
        }

        session_regenerate_id(true);
        $_SESSION['user'] = [
            'id'           => (int) $user['id'],
            'username'     => $user['username'],
            'full_name'    => $user['full_name'],
            'role'         => $user['role'] ?? 'teacher',
            'class_name'   => $user['class_name'] ?? '',
            'student_code' => $user['student_code'] ?? null,
        ];
        Database::query('UPDATE users SET last_login = now() WHERE id = ?', [(int) $user['id']]);
        return true;
    }

    /** Vai trò hiện tại: teacher | student | null. */
    public static function role(): ?string
    {
        return $_SESSION['user']['role'] ?? null;
    }

    public static function isTeacher(): bool
    {
        return self::check() && (self::role() ?? 'teacher') !== 'student';
    }

    public static function isStudent(): bool
    {
        return self::check() && self::role() === 'student';
    }

    /** Bắt buộc là giáo viên (chặn học sinh vào khu quản trị). */
    public static function requireTeacher(): void
    {
        if (!self::check()) {
            header('Location: /login');
            exit;
        }
        if (!self::isTeacher()) {
            http_response_code(403);
            require __DIR__ . '/../view/403.php';
            exit;
        }
    }

    public static function user(): ?array
    {
        return $_SESSION['user'] ?? null;
    }

    public static function check(): bool
    {
        return isset($_SESSION['user']);
    }

    public static function requireLogin(string $redirect = '/login'): void
    {
        if (!self::check()) {
            header('Location: ' . $redirect);
            exit;
        }
    }

    public static function logout(): void
    {
        unset($_SESSION['user']);
        session_regenerate_id(true);
    }

    /* ---------------- Đường dẫn / file ---------------- */

    /** Đưa chuỗi về dạng an toàn để dùng làm tên thư mục/file. */
    public static function safeSegment(string $value, string $fallback = 'unknown'): string
    {
        $value = trim($value);
        $value = str_replace(['/', '\\', "\0", ':', '*', '?', '"', '<', '>', '|'], '_', $value);
        $value = preg_replace('/\s+/u', ' ', $value) ?? '';
        $value = preg_replace('/[^\p{L}\p{N} _.\-]/u', '', $value) ?? '';
        $value = trim($value, " ._");
        $value = mb_substr($value, 0, 120);
        return $value === '' ? $fallback : $value;
    }

    /** Chỉ cho phép đường dẫn nằm trong $baseDir (chống path traversal). */
    public static function resolveInside(string $baseDir, string $relative): ?string
    {
        $base = realpath($baseDir);
        if ($base === false) {
            return null;
        }
        $candidate = realpath($base . '/' . ltrim($relative, '/'));
        if ($candidate === false) {
            return null;
        }
        $baseNorm = rtrim($base, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if (!str_starts_with($candidate, $baseNorm)) {
            return null;
        }
        return $candidate;
    }

    /** Kiểm tra MIME thật của file upload theo whitelist phần mở rộng. */
    public static function isAllowedUpload(string $tmpPath, array $allowedExt): bool
    {
        if (!is_file($tmpPath) || filesize($tmpPath) > 25 * 1024 * 1024) {
            return false;
        }
        $ext = self::extOf((string) ($_FILES['name'] ?? ''));
        return in_array($ext, $allowedExt, true);
    }

    public static function extOf(string $filename): string
    {
        return strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    }

    public static function clientIp(): string
    {
        return (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    }
}
