<?php

require_once __DIR__ . '/Controller.php';
require_once __DIR__ . '/../model/ContentRepository.php';
require_once __DIR__ . '/../service/LessonFileService.php';

class LessonController extends Controller
{
    public function index(): void
    {
        // Đồng bộ các PDF vừa convert xong trong hàng đợi để hiện nút "Xem"
        (new LessonFileService())->syncViewPaths();

        $repo  = new LessonRepository();
        $level = $this->query('level');
        $class = $this->query('class');

        $this->view('hub/lessons', [
            'nav'     => 'lessons',
            'title'   => 'Tài liệu buổi học — Mai Huy Hoạt',
            'lessons' => $repo->withFiles($level ?: null, $class ?: null),
            'level'   => $level,
            'class'   => $class,
            'classes' => $repo->classes(),
            'levels'  => [
                'tieu-hoc' => 'Tiểu học',
                'thcs'     => 'THCS',
                'thpt'     => 'THPT',
                'khac'     => 'Khác',
            ],
        ]);
    }

    /** Trang xem online: PDF/ảnh hiển thị inline, Office đã convert sẵn sang PDF. */
    public function showFile(array $params = []): void
    {
        $fileId = (int) ($params['id'] ?? 0);
        $file   = (new LessonFileRepository())->find($fileId);
        if (!$file || $file['view_path'] === '') {
            $this->redirect('/bai-giang');
        }

        $this->view('hub/lesson_view', [
            'nav'       => 'lessons',
            'title'     => $file['title'] . ' — Tài liệu buổi học',
            'file'      => $file,
            'lesson'    => (new LessonRepository())->find((int) $file['lesson_id']),
            'inlineUrl' => '/bai-giang/' . $fileId . '/file',
            'canInline' => $this->isInlineable($file['view_path']),
        ]);
    }

    /** Stream bản xem online (chỉ trong storage/lessons/view). */
    public function stream(array $params = []): void
    {
        $fileId = (int) ($params['id'] ?? 0);
        $file   = (new LessonFileRepository())->find($fileId);
        if (!$file || $file['view_path'] === '') {
            http_response_code(404);
            exit('Không tìm thấy tài liệu');
        }

        $service = new LessonFileService();
        $path    = $service->viewAbsolutePath($file['view_path']);
        if ($path === null || !is_file($path)) {
            http_response_code(404);
            exit('Không tìm thấy tài liệu');
        }

        header('Content-Type: ' . $service->viewMime($file['view_path']));
        header('Content-Disposition: inline; filename="' . $this->downloadName($file, $path) . '"');
        header('Content-Length: ' . filesize($path));
        header('X-Content-Type-Options: nosniff');
        readfile($path);
        exit;
    }

    /** Tải file gốc (Word, PPT, ZIP...) hoặc PDF. */
    public function download(array $params = []): void
    {
        $fileId = (int) ($params['id'] ?? 0);
        $file   = (new LessonFileRepository())->find($fileId);
        if (!$file || $file['file_path'] === '') {
            http_response_code(404);
            exit('Không tìm thấy tài liệu');
        }

        $service = new LessonFileService();
        $path    = $service->originalAbsolutePath($file['file_path']);
        if ($path === null || !is_file($path)) {
            http_response_code(404);
            exit('Không tìm thấy tài liệu');
        }

        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $this->downloadName($file, $path) . '"');
        header('Content-Length: ' . filesize($path));
        readfile($path);
        exit;
    }

    /**
     * Tên file gợi ý khi tải về: dùng tiêu đề tài liệu thay cho tên nội bộ
     * (l9_20261202_053828_9faa4b.pdf) để học sinh nhận ra tài liệu.
     */
    private function downloadName(array $file, string $absolutePath): string
    {
        $ext   = Security::extOf($absolutePath) ?: Security::extOf((string) $file['file_path']);
        $title = trim((string) ($file['title'] ?? ''));

        if ($title === '') {
            return basename($absolutePath);
        }

        // Bỏ ký tự không hợp lệ trong header, giữ nguyên dấu tiếng Việt (RFC 5987).
        $safe = preg_replace('/[\x00-\x1f\x7f"\\\/]/u', '', $title) ?? $title;
        $safe = trim(mb_substr($safe, 0, 120));

        return $ext !== '' ? $safe . '.' . $ext : $safe;
    }

    private function isInlineable(string $viewPath): bool
    {
        return in_array(
            Security::extOf($viewPath),
            ['pdf', 'html', 'png', 'jpg', 'jpeg', 'gif', 'webp'],
            true
        );
    }
}
