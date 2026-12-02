<?php

require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/Security.php';

/**
 * Phân quyền theo nhóm chức năng.
 * Mặc định đọc từ bảng settings (khoá access_<key> = 'public' | 'auth'),
 * để giáo viên có thể mở/đóng từng nhóm ngay trên web.
 */
class Access
{
    /** Nhóm chức năng + mô tả + mức mặc định. */
    public const GROUPS = [
        'ai' => [
            'label'   => 'Trợ lý AI cho giáo viên (chat, tạo tài liệu)',
            'default' => 'auth',
            // Chỉ endpoint admin; widget công khai nằm ở nhóm ai_public bên dưới.
            'paths'   => ['/ai', '/api/ai/admin', '/admin/ai/chat', '/admin/ai/file', '/admin/ai/preview'],
        ],
        'ai_public' => [
            'label'   => 'Widget trợ lý AI cho học sinh (chỉ RAG)',
            'default' => 'public',
            'paths'   => ['/api/ai/widget'],
        ],
        'achievements' => [
            'label'   => 'Bảng vàng thành tích',
            'default' => 'auth',
            'paths'   => ['/thanh-tich'],
        ],
        'contests' => [
            'label'   => 'Nộp bài theo kỳ thi',
            'default' => 'public',
            'paths'   => ['/ky-thi'],
        ],
        'judge' => [
            'label'   => 'Chấm code Python (luyện tập của học sinh)',
            'default' => 'public',
            'paths'   => ['/judge', '/api/judge'],
        ],
        'lessons' => [
            'label'   => 'Tài liệu buổi học',
            'default' => 'public',
            'paths'   => ['/bai-giang'],
        ],
        'resources' => [
            'label'   => 'Kho tài nguyên',
            'default' => 'public',
            'paths'   => ['/tai-nguyen', '/api/resources'],
        ],
        'blog' => [
            'label'   => 'Góc viết',
            'default' => 'public',
            'paths'   => ['/blog'],
        ],
        'cv' => [
            'label'   => 'Trang CV',
            'default' => 'public',
            'paths'   => ['/cv'],
        ],
    ];

    /** Mức truy cập hiện tại của một nhóm. */
    public static function level(string $group): string
    {
        $default = self::GROUPS[$group]['default'] ?? 'public';
        $value = Database::setting('access_' . $group);
        return in_array($value, ['public', 'auth'], true) ? $value : $default;
    }

    public static function isPublic(string $group): bool
    {
        return self::level($group) === 'public';
    }

    public static function setLevel(string $group, string $level): void
    {
        if (!isset(self::GROUPS[$group]) || !in_array($level, ['public', 'auth'], true)) {
            return;
        }
        Database::setSetting('access_' . $group, $level);
    }

    /** Nhóm chứa đường dẫn này (null nếu là trang luôn công khai như /, /cv...). */
    public static function groupForPath(string $path): ?string
    {
        foreach (self::GROUPS as $group => $meta) {
            foreach ($meta['paths'] as $prefix) {
                if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
                    return $group;
                }
            }
        }
        return null;
    }

    /** Chặn truy cập nếu nhóm yêu cầu đăng nhập mà chưa đăng nhập. */
    public static function guard(string $path): void
    {
        $group = self::groupForPath($path);
        if ($group === null) {
            return;
        }
        if (self::isPublic($group)) {
            return;
        }
        if (Security::check()) {
            return;
        }

        // API thì trả JSON thay vì redirect
        if (str_starts_with($path, '/api/')) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success' => false,
                'error'   => 'Chức năng này chỉ dành cho giáo viên. Vui lòng đăng nhập.',
                'login'   => '/admin/login',
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $_SESSION['after_login'] = $path;
        header('Location: /admin/login');
        exit;
    }
}
