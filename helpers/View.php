<?php

class View
{
    /**
     * Render một view trong layout; $data được extract thành biến.
     *
     * LƯU Ý: dùng tiền tố __view cho các biến nội bộ. Trước đây tham số $layout
     * bị chính view ghi đè (view slide có biến $layout cho bố cục slide), khiến
     * layout 'admin_layout' biến thành 'content' và trang mất toàn bộ CSS.
     */
    public static function render(string $template, array $data = [], string $layoutName = 'layout'): void
    {
        $__viewTemplatePath = self::path($template);

        ob_start();
        extract($data, EXTR_SKIP);
        require $__viewTemplatePath;
        $content = ob_get_clean();

        $__viewLayoutPath = __DIR__ . '/../view/' . $layoutName . '.php';
        if (is_file($__viewLayoutPath)) {
            require $__viewLayoutPath;
        } else {
            echo $content;
        }
    }

    public static function partial(string $template, array $data = []): void
    {
        extract($data, EXTR_SKIP);
        require self::path($template);
    }

    private static function path(string $template): string
    {
        // Chỉ cho phép ký tự an toàn: chống LFI qua tên template
        if (!preg_match('#^[a-zA-Z0-9_\-/]+$#', $template) || str_contains($template, '..')) {
            http_response_code(400);
            exit('Template không hợp lệ');
        }
        $path = __DIR__ . '/../view/' . $template . '.php';
        if (!is_file($path)) {
            http_response_code(404);
            exit('Không tìm thấy trang');
        }
        return $path;
    }

    public static function e(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

function e(?string $value): string
{
    return View::e($value);
}

/** Định dạng ngày giờ tiếng Việt ngắn gọn. */
function vn_date(?string $value, string $format = 'd/m/Y H:i'): string
{
    if (!$value) {
        return '—';
    }
    $ts = strtotime($value);
    return $ts ? date($format, $ts) : '—';
}

/** Đếm ngược tới hạn nộp. */
function due_label(?string $dueAt): array
{
    if (!$dueAt) {
        return ['Không giới hạn', 'text-success'];
    }
    $ts = strtotime($dueAt);
    if ($ts === false) {
        return ['Không giới hạn', 'text-success'];
    }
    $diff = $ts - time();
    if ($diff <= 0) {
        return ['Đã hết hạn', 'text-danger'];
    }
    $days = (int) floor($diff / 86400);
    if ($days >= 1) {
        return ["Còn {$days} ngày", $days <= 2 ? 'text-warning' : 'text-success'];
    }
    $hours = max(1, (int) floor($diff / 3600));
    return ["Còn {$hours} giờ", 'text-warning'];
}

/**
 * URL tài nguyên kèm version theo thời điểm sửa tệp.
 *
 * Trình duyệt cache JS/CSS khá lâu (chỉ dựa vào Last-Modified), nên sau khi
 * deploy bản mới người dùng vẫn chạy code cũ. Thêm ?v=<mtime> để buộc tải lại
 * đúng khi tệp thay đổi, mà vẫn cache được khi không đổi.
 */
function asset(string $path): string
{
    $path = '/' . ltrim($path, '/');
    $file = __DIR__ . '/..' . $path;
    $ver  = is_file($file) ? (string) filemtime($file) : '1';
    return $path . '?v=' . $ver;
}
