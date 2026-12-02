<?php

require_once __DIR__ . '/../helpers/Security.php';
require_once __DIR__ . '/../model/ContentRepository.php';

/**
 * Xử lý tài liệu buổi học: lưu file gốc và tạo bản xem online (PDF).
 * - PDF: xem trực tiếp
 * - DOC/DOCX/PPT/PPTX/XLS/XLSX: convert sang PDF bằng LibreOffice
 * - Ảnh: hiển thị trực tiếp
 */
class LessonFileService
{
    private const ALLOWED = [
        'pdf', 'doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx',
        'png', 'jpg', 'jpeg', 'gif', 'webp', 'txt', 'zip',
    ];

    private const VIEWABLE_IMAGE = ['png', 'jpg', 'jpeg', 'gif', 'webp'];

    private const MAX_SIZE = 40 * 1024 * 1024;

    private string $storageDir;
    private string $viewDir;

    public function __construct()
    {
        $this->storageDir = __DIR__ . '/../storage/lessons';
        $this->viewDir    = __DIR__ . '/../storage/lessons/view';
        foreach ([$this->storageDir, $this->viewDir] as $dir) {
            if (!is_dir($dir)) {
                mkdir($dir, 0775, true);
            }
        }
    }

    public function allowedExtensions(): array
    {
        return self::ALLOWED;
    }

    /**
     * Lưu một file tài liệu của buổi học.
     * @return array{title,file_path,view_path,file_type,file_size}
     */
    public function store(int $lessonId, array $file, string $title = ''): array
    {
        $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($error !== UPLOAD_ERR_OK) {
            throw new RuntimeException($this->uploadError($error));
        }
        if (($file['size'] ?? 0) > self::MAX_SIZE) {
            throw new RuntimeException('File quá lớn (tối đa 40MB).');
        }

        $originalName = (string) ($file['name'] ?? '');
        $ext = Security::extOf($originalName);
        if (!in_array($ext, self::ALLOWED, true)) {
            throw new RuntimeException('Định dạng không hỗ trợ: .' . $ext);
        }

        $base = Security::safeSegment(pathinfo($originalName, PATHINFO_FILENAME), 'tai-lieu');
        $name = sprintf('l%d_%s_%s.%s', $lessonId, date('Ymd_His'), bin2hex(random_bytes(3)), $ext);
        $target = $this->storageDir . '/' . $name;

        if (!move_uploaded_file($file['tmp_name'], $target)) {
            throw new RuntimeException('Không lưu được file lên máy chủ.');
        }

        $viewPath = $this->makeViewCopy($target, $ext, $lessonId, $name);

        return [
            'title'     => $title !== '' ? mb_substr($title, 0, 160) : mb_substr($base, 0, 160),
            'file_path' => $name,
            'view_path' => $viewPath,
            'file_type' => $ext,
            'file_size' => (int) filesize($target),
        ];
    }

    /** Tạo bản xem online. Trả về tên file trong storage/lessons/view ('' nếu không xem được). */
    private function makeViewCopy(string $sourcePath, string $ext, int $lessonId, string $fileName): string
    {
        // PDF và ảnh: xem trực tiếp bằng file gốc
        if ($ext === 'pdf' || in_array($ext, self::VIEWABLE_IMAGE, true)) {
            return $fileName;
        }

        // Text: bọc thành trang HTML để xem
        if ($ext === 'txt') {
            $content = (string) file_get_contents($sourcePath);
            $html = '<!DOCTYPE html><html lang="vi"><meta charset="utf-8">'
                . '<style>body{font-family:system-ui,sans-serif;max-width:820px;margin:32px auto;padding:0 20px;line-height:1.7;color:#101828}'
                . 'pre{white-space:pre-wrap;word-wrap:break-word}</style>'
                . '<pre>' . htmlspecialchars($content, ENT_QUOTES) . '</pre></html>';
            $viewName = $fileName . '.html';
            file_put_contents($this->viewDir . '/' . $viewName, $html);
            return $viewName;
        }

        // Office: convert bằng LibreOffice sang PDF.
        // Server chạy Apache bị chặn /proc nên phải đẩy qua worker ngoài;
        // nếu môi trường cho phép chạy trực tiếp (CLI, Docker) thì convert ngay.
        if (in_array($ext, ['doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx'], true)) {
            if (PHP_SAPI === 'cli') {
                $pdf = $this->convertToPdf($sourcePath);
                if ($pdf !== null) {
                    return $pdf;
                }
            }
            $pdf = $this->queueConversion($sourcePath);
            if ($pdf !== null) {
                return $pdf;
            }
        }

        return '';
    }

    /** Convert Office → PDF bằng LibreOffice headless. */
    private function convertToPdf(string $sourcePath): ?string
    {
        $soffice = $this->findSoffice();
        if ($soffice === null) {
            return null;
        }

        $outDir = $this->viewDir;
        $profileDir = sys_get_temp_dir() . '/lo_profile_' . getmypid() . '_' . bin2hex(random_bytes(3));
        $userInstall = '-env:UserInstallation=' . escapeshellarg('file://' . $profileDir);
        $cmd = sprintf(
            'HOME=%s %s --headless --norestore --nologo --nolockcheck %s '
            . '--convert-to pdf --outdir %s %s 2>&1',
            escapeshellarg(sys_get_temp_dir()),
            escapeshellcmd($soffice),
            $userInstall,
            escapeshellarg($outDir),
            escapeshellarg($sourcePath)
        );
        @exec($cmd, $output, $code);

        $pdfPath = $outDir . '/' . pathinfo($sourcePath, PATHINFO_FILENAME) . '.pdf';
        if (is_file($pdfPath)) {
            return basename($pdfPath);
        }
        return null;
    }

    /**
     * Apache bị systemd chặn /proc nên LibreOffice không chạy được trong request.
     * Cách xử lý: đẩy job vào hàng đợi cho worker chạy ngoài (systemd hub-convert),
     * chờ ngắn để job kịp xử lý, nếu chưa xong thì trang xem sẽ hiển thị "đang xử lý".
     */
    private function queueConversion(string $sourcePath): ?string
    {
        $queueDir = __DIR__ . '/../storage/convert/queue';
        if (!is_dir($queueDir) && !@mkdir($queueDir, 0775, true) && !is_dir($queueDir)) {
            return null;
        }

        $base = pathinfo($sourcePath, PATHINFO_FILENAME);
        $job  = $queueDir . '/' . $base . '.job';

        if (@file_put_contents($job, $sourcePath . "\n") === false) {
            return null;
        }

        $pdfPath = $this->viewDir . '/' . $base . '.pdf';

        // Chờ tối đa ~45s để worker kịp convert (đủ cho file bài giảng thông thường)
        for ($i = 0; $i < 90; $i++) {
            if (is_file($pdfPath)) {
                return $base . '.pdf';
            }
            usleep(500000);
        }

        return null;
    }

    private function findSoffice(): ?string
    {
        foreach (['/usr/bin/soffice', '/usr/bin/libreoffice', '/opt/libreoffice/program/soffice'] as $bin) {
            if (is_executable($bin)) {
                return $bin;
            }
        }
        return null;
    }

    public function deleteFile(?string $filePath, ?string $viewPath): void
    {
        if ($filePath) {
            @unlink($this->storageDir . '/' . basename($filePath));
            @unlink($this->viewDir . '/' . basename($filePath));
        }
        if ($viewPath && $viewPath !== $filePath) {
            @unlink($this->viewDir . '/' . basename($viewPath));
        }
    }

    /**
     * Worker convert chạy bất đồng bộ nên lúc upload có thể chưa có PDF.
     * Hàm này kiểm tra và cập nhật view_path khi PDF đã sẵn sàng.
     */
    public function syncViewPaths(): int
    {
        $rows = Database::all(
            "SELECT id, file_path, view_path FROM lesson_files
             WHERE view_path = '' AND file_path <> ''"
        );

        $updated = 0;
        foreach ($rows as $row) {
            $base = pathinfo($row['file_path'], PATHINFO_FILENAME);
            $pdf  = $this->viewDir . '/' . $base . '.pdf';
            if (is_file($pdf)) {
                Database::update('lesson_files', (int) $row['id'], ['view_path' => $base . '.pdf']);
                $updated++;
            }
        }
        return $updated;
    }

    /**
     * Đường dẫn tuyệt đối an toàn tới file xem online.
     *
     * PDF và ảnh dùng thẳng file gốc (nằm trong storage/lessons), còn Office/TXT
     * có bản chuyển riêng trong storage/lessons/view. Phải thử cả hai thư mục,
     * nếu chỉ tìm trong view/ thì mọi tài liệu PDF đều 404.
     */
    public function viewAbsolutePath(string $viewName): ?string
    {
        $name = basename($viewName);
        return Security::resolveInside($this->viewDir, $name)
            ?? Security::resolveInside($this->storageDir, $name);
    }

    /** MIME để trình duyệt hiển thị inline. */
    public function viewMime(string $viewName): string
    {
        $ext = Security::extOf($viewName);
        return match ($ext) {
            'pdf'          => 'application/pdf',
            'png'          => 'image/png',
            'jpg', 'jpeg'  => 'image/jpeg',
            'gif'          => 'image/gif',
            'webp'         => 'image/webp',
            'html'         => 'text/html; charset=utf-8',
            default        => 'application/octet-stream',
        };
    }

    public function originalAbsolutePath(string $fileName): ?string
    {
        return Security::resolveInside($this->storageDir, basename($fileName));
    }

    private function uploadError(int $code): string
    {
        return match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'File vượt quá giới hạn cho phép.',
            UPLOAD_ERR_PARTIAL    => 'File tải lên không trọn vẹn, vui lòng thử lại.',
            UPLOAD_ERR_NO_FILE    => 'Chưa chọn file.',
            UPLOAD_ERR_NO_TMP_DIR => 'Máy chủ thiếu thư mục tạm.',
            UPLOAD_ERR_CANT_WRITE => 'Không ghi được file lên máy chủ.',
            default               => 'Lỗi tải file (mã ' . $code . ').',
        };
    }
}
