<?php

require_once __DIR__ . '/Controller.php';

/**
 * Phục vụ ảnh do trình soạn thảo tải lên (storage/images).
 *
 * Thư mục storage/ bị .htaccess chặn nên phải đi qua controller này thay vì
 * trỏ thẳng URL tới file — tránh lộ danh sách tài liệu khác trong storage.
 */
class MediaController extends Controller
{
    private const ALLOWED = ['png', 'jpg', 'jpeg', 'gif', 'webp', 'svg'];
    private const MAX_SIZE = 8 * 1024 * 1024;

    /** POST /api/media/upload — nhận ảnh từ TinyMCE, trả JSON {location}. */
    public function upload(): void
    {
        if (!Security::isTeacher()) {
            $this->json(['error' => 'Chỉ giáo viên được tải ảnh lên.'], 403);
        }

        // Security::verifyCsrf() là void và tự exit; API cần JSON nên kiểm tra thủ công.
        $token = $_POST['_csrf'] ?? '';
        if (!is_string($token) || !hash_equals(Security::csrfToken(), $token)) {
            $this->json(['error' => 'Phiên làm việc hết hạn, tải lại trang.'], 419);
        }

        $file = $_FILES['file'] ?? null;
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $this->json(['error' => 'Không nhận được tệp.'], 400);
        }
        if (($file['size'] ?? 0) > self::MAX_SIZE) {
            $this->json(['error' => 'Ảnh quá lớn (tối đa 8MB).'], 400);
        }

        $ext = Security::extOf((string) ($file['name'] ?? ''));
        if (!in_array($ext, self::ALLOWED, true)) {
            $this->json(['error' => 'Chỉ nhận ảnh PNG, JPG, GIF, WEBP, SVG.'], 400);
        }

        $dir = __DIR__ . '/../storage/images';
        if (!is_dir($dir) && !mkdir($dir, 0775, true)) {
            $this->json(['error' => 'Không tạo được thư mục lưu ảnh.'], 500);
        }

        $name = sprintf('%s_%s.%s', date('Ymd_His'), bin2hex(random_bytes(4)), $ext);
        if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
            $this->json(['error' => 'Không lưu được ảnh.'], 500);
        }
        @chmod($dir . '/' . $name, 0644);

        $this->json(['location' => '/media/' . $name]);
    }

    /** GET /media/{name} — stream ảnh đã tải lên. */
    public function show(array $params = []): void
    {
        $name = Security::safeSegment((string) ($params['name'] ?? ''));
        if ($name === '') {
            http_response_code(404);
            exit('Không tìm thấy ảnh');
        }

        $dir  = __DIR__ . '/../storage/images';
        $path = Security::resolveInside($dir, $name);
        if ($path === null || !is_file($path)) {
            http_response_code(404);
            exit('Không tìm thấy ảnh');
        }

        $ext = Security::extOf($path);
        if (!in_array($ext, self::ALLOWED, true)) {
            http_response_code(403);
            exit('Định dạng không cho phép');
        }

        $mime = match ($ext) {
            'png'         => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'gif'         => 'image/gif',
            'webp'        => 'image/webp',
            'svg'         => 'image/svg+xml',
            default       => 'application/octet-stream',
        };

        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($path));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: public, max-age=604800');
        // SVG có thể chứa script -> chặn thực thi khi mở trực tiếp.
        if ($ext === 'svg') {
            header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'");
        }
        readfile($path);
        exit;
    }
}
