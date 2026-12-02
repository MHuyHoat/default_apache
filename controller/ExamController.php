<?php

require_once __DIR__ . '/Controller.php';
require_once __DIR__ . '/../helpers/Security.php';

/**
 * Form nộp bài nhanh (route cũ /examSubmit).
 * Giữ cho tương thích — hệ thống mới dùng /ky-thi.
 */
class ExamController extends Controller
{
    private const ALLOWED_EXT = [
        'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx',
        'png', 'jpg', 'jpeg', 'gif', 'webp', 'txt', 'zip', 'rar', '7z',
        'py', 'sb3', 'sb2', 'js', 'html', 'css', 'java', 'cs', 'ino',
    ];

    private const MAX_SIZE = 25 * 1024 * 1024;

    public function submit(array $params = null): void
    {
        require_once __DIR__ . '/../view/exam_submit_view.php';
    }

    public function handleSubmit(array $params = null): void
    {
        try {
            $fullName = Security::safeSegment((string) ($_POST['fullName'] ?? ''), '');
            $class    = Security::safeSegment(strtoupper((string) ($_POST['class'] ?? '')), 'khac');

            if (mb_strlen($fullName) < 3) {
                throw new RuntimeException('Vui lòng nhập họ và tên đầy đủ.');
            }

            $rootFolder = realpath(__DIR__ . '/../storage/exams');
            if ($rootFolder === false) {
                throw new RuntimeException('Thư mục lưu bài không tồn tại.');
            }

            // Tên đã làm sạch → không thể thoát ra ngoài storage/exams
            $folderPath = $rootFolder . '/' . $class . '_' . $fullName;
            if (!is_dir($folderPath) && !mkdir($folderPath, 0775, true) && !is_dir($folderPath)) {
                throw new RuntimeException('Không tạo được thư mục lưu bài.');
            }

            $files = $_FILES['files'] ?? null;
            $saved = 0;

            if (is_array($files) && isset($files['name']) && is_array($files['name'])) {
                foreach ($files['name'] as $index => $originalName) {
                    if (($files['error'][$index] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                        continue;
                    }
                    if (($files['size'][$index] ?? 0) > self::MAX_SIZE) {
                        continue;
                    }

                    $ext = Security::extOf((string) $originalName);
                    if (!in_array($ext, self::ALLOWED_EXT, true)) {
                        continue;
                    }

                    $base = Security::safeSegment(pathinfo((string) $originalName, PATHINFO_FILENAME), 'file');
                    $path = $folderPath . '/' . $base . '.' . $ext;
                    $i = 1;
                    while (file_exists($path)) {
                        $path = $folderPath . '/' . $base . '-' . $i++ . '.' . $ext;
                    }

                    if (move_uploaded_file($files['tmp_name'][$index], $path)) {
                        $saved++;
                    }
                }
            }

            if ($saved === 0) {
                throw new RuntimeException('Không có tệp hợp lệ nào được tải lên.');
            }

            http_response_code(200);
            echo json_encode([
                'status'  => 'success',
                'message' => 'Nộp bài thành công!',
                'files'   => $saved,
            ], JSON_UNESCAPED_UNICODE);
            exit;
        } catch (Throwable $th) {
            http_response_code(400);
            echo json_encode([
                'status'  => 'error',
                'message' => $th->getMessage(),
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }
}
