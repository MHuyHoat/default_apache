<?php

require_once __DIR__ . '/../helpers/Str.php';

/**
 * Đọc file Excel/CSV cho hai mục đích:
 *   1) Danh sách học sinh (import hàng loạt)
 *   2) Bảng điểm — tự động nhận diện cột, map với học sinh trong hệ thống
 *
 * Không phụ thuộc vị trí cột: dò theo tiêu đề (header) với nhiều từ khoá đồng nghĩa,
 * để file Excel của bất kỳ trường nào cũng đọc được.
 */
class ExcelImportService
{
    /** Từ khoá nhận diện cột học sinh. */
    private const NAME_KEYS = [
        'ho va ten', 'họ và tên', 'ho ten', 'họ tên', 'ten hoc sinh', 'tên học sinh',
        'full name', 'fullname', 'student name', 'name', 'ten', 'tên',
    ];
    private const CODE_KEYS = [
        'ma hoc sinh', 'mã học sinh', 'ma hs', 'mã hs', 'ma', 'mã',
        'student code', 'code', 'ma dinh danh', 'mã định danh',
    ];
    private const CLASS_KEYS = ['lop', 'lớp', 'class', 'class name', 'ten lop', 'tên lớp'];
    private const EMAIL_KEYS = ['email', 'thu dien tu', 'thư điện tử', 'mail'];
    private const USERNAME_KEYS = ['ten dang nhap', 'tên đăng nhập', 'username', 'tai khoan', 'tài khoản'];
    private const SCORE_HINTS = ['diem', 'điểm', 'score', 'grade', 'kt', 'ktra', 'ktra ', 'bai kiem tra', 'bài kiểm tra'];

    /** Đọc danh sách học sinh: [full_name, class_name, email, student_code] */
    public function readStudentList(string $tmpPath, string $originalName): array
    {
        $rows = $this->readTable($tmpPath, $originalName);
        if (!$rows) {
            throw new RuntimeException('Tệp không có dữ liệu.');
        }

        $headerIndex = $this->findHeaderRow($rows, [self::NAME_KEYS]);
        if ($headerIndex === null) {
            // Không có header: coi cột 1 là họ tên, cột 2 là lớp
            return $this->mapRowsWithoutHeader($rows);
        }

        $map = $this->buildColumnMap($rows[$headerIndex]);
        $nameCol  = $this->firstMatch($map, self::NAME_KEYS);
        $classCol = $this->firstMatch($map, self::CLASS_KEYS);
        $emailCol = $this->firstMatch($map, self::EMAIL_KEYS);
        $codeCol  = $this->firstMatch($map, self::CODE_KEYS);

        if ($nameCol === null) {
            throw new RuntimeException('Không tìm thấy cột "Họ và tên" trong tệp.');
        }

        $out = [];
        foreach (array_slice($rows, $headerIndex + 1) as $row) {
            $name = trim((string) ($row[$nameCol] ?? ''));
            if ($name === '' || $this->looksLikeHeader($name)) {
                continue;
            }
            $out[] = [
                'full_name'    => $name,
                'class_name'   => $classCol !== null ? trim((string) ($row[$classCol] ?? '')) : '',
                'email'        => $emailCol !== null ? trim((string) ($row[$emailCol] ?? '')) : '',
                'student_code' => $codeCol !== null ? strtoupper(trim((string) ($row[$codeCol] ?? ''))) : '',
            ];
        }
        return $out;
    }

    /**
     * Đọc bảng điểm. Trả về:
     *   ['columns' => [...tên cột điểm...], 'rows' => [[name, code, class, scores => [col => điểm]]]]
     */
    public function readScoreSheet(string $tmpPath, string $originalName): array
    {
        $rows = $this->readTable($tmpPath, $originalName);
        if (!$rows) {
            throw new RuntimeException('Tệp không có dữ liệu.');
        }

        $headerIndex = $this->findHeaderRow($rows, [self::NAME_KEYS]);
        if ($headerIndex === null) {
            throw new RuntimeException('Không tìm thấy dòng tiêu đề có cột "Họ và tên".');
        }

        $map = $this->buildColumnMap($rows[$headerIndex]);
        $nameCol  = $this->firstMatch($map, self::NAME_KEYS);
        $codeCol  = $this->firstMatch($map, self::CODE_KEYS);
        $classCol = $this->firstMatch($map, self::CLASS_KEYS);

        if ($nameCol === null && $codeCol === null) {
            throw new RuntimeException('Cần ít nhất cột "Họ và tên" hoặc "Mã học sinh".');
        }

        // Cột điểm = mọi cột còn lại (không phải thông tin định danh)
        $scoreCols = [];
        foreach ($map as $index => $normalized) {
            if (in_array($index, [$nameCol, $codeCol, $classCol], true)) {
                continue;
            }
            $isScore = false;
            foreach (self::SCORE_HINTS as $hint) {
                if (str_contains($normalized, $hint)) {
                    $isScore = true;
                    break;
                }
            }
            // Hoặc tiêu đề dạng số (1, 2, 15p, 45p, GK, CK...)
            if (!$isScore && preg_match('/^(c?\d+|15p|45p|gk|ck|giua ky|cuoi ky|thuong xuyen)$/u', $normalized)) {
                $isScore = true;
            }
            if ($isScore) {
                $scoreCols[$index] = trim((string) ($rows[$headerIndex][$index] ?? 'Cột ' . ($index + 1)));
            }
        }

        if (!$scoreCols) {
            throw new RuntimeException('Không tìm thấy cột điểm nào (cần tiêu đề như "Điểm 15 phút", "Giữa kỳ"...).');
        }

        $students = [];
        foreach (array_slice($rows, $headerIndex + 1) as $row) {
            $name = $nameCol !== null ? trim((string) ($row[$nameCol] ?? '')) : '';
            $code = $codeCol !== null ? strtoupper(trim((string) ($row[$codeCol] ?? ''))) : '';

            if ($name === '' && $code === '') {
                continue;
            }
            if ($this->looksLikeHeader($name)) {
                continue;
            }

            $scores = [];
            foreach (array_keys($scoreCols) as $col) {
                $raw = trim((string) ($row[$col] ?? ''));
                $scores[$col] = $this->parseScore($raw);
            }

            $students[] = [
                'name'       => $name,
                'code'       => $code,
                'class_name' => $classCol !== null ? trim((string) ($row[$classCol] ?? '')) : '',
                'scores'     => $scores,
            ];
        }

        return [
            'columns' => $scoreCols,
            'rows'    => $students,
            'header'  => $rows[$headerIndex],
        ];
    }

    /* =========================================================
       Đọc bảng thô từ xlsx/xls/csv
       ========================================================= */

    /** @return array<int, array<int, string>> */
    public function readTable(string $tmpPath, string $originalName): array
    {
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        if ($ext === 'csv') {
            return $this->readCsv($tmpPath);
        }
        if (!in_array($ext, ['xlsx', 'xls'], true)) {
            throw new RuntimeException('Chỉ hỗ trợ .xlsx, .xls hoặc .csv');
        }

        if (!class_exists(\PhpOffice\PhpSpreadsheet\IOFactory::class)) {
            throw new RuntimeException('Chưa cài PhpSpreadsheet (chạy composer install).');
        }

        $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($tmpPath);
        $reader->setReadDataOnly(true);
        $spreadsheet = $reader->load($tmpPath);
        $sheet = $spreadsheet->getActiveSheet();

        $out = [];
        foreach ($sheet->toArray(null, true, false, false) as $row) {
            $out[] = array_map(static fn($v) => trim((string) $v), $row);
        }
        $spreadsheet->disconnectWorksheets();
        unset($spreadsheet);

        return $out;
    }

    private function readCsv(string $path): array
    {
        $content = (string) file_get_contents($path);
        // Bỏ BOM
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;

        // Đoán dấu phân cách
        $delimiter = ',';
        $firstLine = strtok($content, "\n") ?: '';
        if (substr_count($firstLine, ';') > substr_count($firstLine, ',')) {
            $delimiter = ';';
        } elseif (substr_count($firstLine, "\t") > substr_count($firstLine, ',')) {
            $delimiter = "\t";
        }

        $rows = [];
        $handle = fopen('php://memory', 'r+');
        fwrite($handle, $content);
        rewind($handle);
        while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
            $rows[] = array_map(static fn($v) => trim((string) $v), $row);
        }
        fclose($handle);
        return $rows;
    }

    /* =========================================================
       Nhận diện header & cột
       ========================================================= */

    private function findHeaderRow(array $rows, array $requiredKeyGroups): ?int
    {
        foreach ($rows as $index => $row) {
            if ($index > 20) {
                break; // header luôn ở 20 dòng đầu
            }
            $map = $this->buildColumnMap($row);
            foreach ($requiredKeyGroups as $group) {
                if ($this->firstMatch($map, $group) !== null) {
                    return $index;
                }
            }
        }
        return null;
    }

    /** @return array<int,string> cột => tiêu đề đã chuẩn hoá (bỏ dấu, lowercase) */
    private function buildColumnMap(array $headerRow): array
    {
        $map = [];
        foreach ($headerRow as $index => $value) {
            $normalized = Str::slug((string) $value, '');
            if ($normalized !== '') {
                $map[$index] = $normalized;
            }
        }
        return $map;
    }

    private function firstMatch(array $map, array $keys): ?int
    {
        // Ưu tiên khớp chính xác, rồi mới khớp chứa
        foreach ($keys as $key) {
            $needle = Str::slug($key, '');
            foreach ($map as $index => $normalized) {
                if ($normalized === $needle) {
                    return $index;
                }
            }
        }
        foreach ($keys as $key) {
            $needle = Str::slug($key, '');
            foreach ($map as $index => $normalized) {
                if ($needle !== '' && str_contains($normalized, $needle)) {
                    return $index;
                }
            }
        }
        return null;
    }

    private function mapRowsWithoutHeader(array $rows): array
    {
        $out = [];
        foreach ($rows as $index => $row) {
            $name = trim((string) ($row[0] ?? ''));
            if ($name === '') {
                continue;
            }
            $out[] = [
                'full_name'    => $name,
                'class_name'   => trim((string) ($row[1] ?? '')),
                'email'        => '',
                'student_code' => '',
            ];
        }
        return $out;
    }

    private function looksLikeHeader(string $value): bool
    {
        $normalized = Str::slug($value, '');
        foreach (self::NAME_KEYS as $key) {
            if ($normalized === Str::slug($key, '')) {
                return true;
            }
        }
        return false;
    }

    /** "8.5" | "8,5" | "8,5 (Tốt)" | "" → float|null */
    private function parseScore(string $raw): ?float
    {
        if ($raw === '' || strtoupper($raw) === 'X') {
            return null;
        }

        // Lấy số đầu tiên trong chuỗi (bỏ chữ, ghi chú)
        if (!preg_match('/-?\d+(?:[.,]\d+)?/', $raw, $m)) {
            return null;
        }
        $score = (float) str_replace(',', '.', $m[0]);

        // Chỉ chấp nhận thang điểm 0..10 (hoặc 0..100)
        if ($score < 0) {
            return null;
        }
        if ($score > 10 && $score <= 100) {
            $score = $score / 10;
        }
        if ($score > 10) {
            return null;
        }
        return round($score, 2);
    }
}
