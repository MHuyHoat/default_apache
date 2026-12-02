<?php

require_once __DIR__ . '/../../helpers/Security.php';

use PhpOffice\PhpSpreadsheet\IOFactory as SpreadsheetIO;

/**
 * Trích xuất văn bản từ tệp người dùng gửi kèm để đưa vào ngữ cảnh chat.
 *
 * Hỗ trợ:
 *   pdf            → pdftotext (poppler-utils)
 *   docx/pptx/xlsx → PHPSpreadsheet + giải nén OOXML
 *   doc/ppt/xls    → LibreOffice chuyển sang bản mới rồi trích
 *   ảnh            → đọc bằng model vision nếu có, ngược lại báo không hỗ trợ
 *   txt/md/csv/code→ đọc trực tiếp
 */
class DocumentExtractor
{
    private const TEXT_EXT = [
        'txt', 'md', 'markdown', 'csv', 'tsv', 'json', 'xml', 'yml', 'yaml',
        'html', 'htm', 'log', 'ini', 'sql',
        'py', 'js', 'ts', 'php', 'java', 'cpp', 'c', 'h', 'cs', 'go', 'rs',
        'rb', 'kt', 'swift', 'sh', 'css', 'scss',
    ];

    private const IMAGE_EXT = ['png', 'jpg', 'jpeg', 'gif', 'webp', 'bmp'];

    private const OFFICE_EXT = ['doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx', 'odt', 'odp', 'ods'];

    /** Giới hạn ký tự đưa vào prompt để không tràn context. */
    public const MAX_CHARS = 60000;

    /**
     * @return array{text:string,ext:string,pages:int,warning:string}
     */
    public function extract(string $absolutePath, string $originalName = ''): array
    {
        if (!is_file($absolutePath)) {
            return ['text' => '', 'ext' => '', 'pages' => 0, 'warning' => 'Không tìm thấy tệp.'];
        }

        $ext = Security::extOf($originalName !== '' ? $originalName : $absolutePath);

        $result = match (true) {
            $ext === 'pdf'                                 => $this->fromPdf($absolutePath),
            in_array($ext, ['docx', 'pptx'], true)         => $this->fromOoxml($absolutePath, $ext),
            in_array($ext, ['xlsx', 'xls'], true)          => $this->fromSpreadsheet($absolutePath),
            in_array($ext, self::OFFICE_EXT, true)         => $this->fromLegacyOffice($absolutePath, $ext),
            in_array($ext, self::IMAGE_EXT, true)          => ['text' => '', 'pages' => 0, 'warning' => 'image'],
            in_array($ext, self::TEXT_EXT, true)           => $this->fromPlainText($absolutePath),
            default                                        => ['text' => '', 'pages' => 0, 'warning' => 'Định dạng .' . $ext . ' chưa hỗ trợ trích văn bản.'],
        };

        $text = trim((string) $result['text']);
        if (mb_strlen($text) > self::MAX_CHARS) {
            $text = mb_substr($text, 0, self::MAX_CHARS)
                . "\n\n[…đã cắt bớt, tệp gốc dài hơn " . number_format(mb_strlen((string) $result['text'])) . ' ký tự]';
        }

        return [
            'text'    => $text,
            'ext'     => $ext,
            'pages'   => (int) ($result['pages'] ?? 0),
            'warning' => (string) ($result['warning'] ?? ''),
        ];
    }

    /* ---------------- PDF ---------------- */

    private function fromPdf(string $path): array
    {
        // Ưu tiên pdftotext: nhanh, giữ được xuống dòng
        $bin = $this->which('pdftotext');
        if ($bin !== null) {
            $out = $this->exec([$bin, '-layout', '-enc', 'UTF-8', $path, '-']);
            if (trim($out) !== '') {
                $pages = substr_count($out, "\f");
                return ['text' => str_replace("\f", "\n", $out), 'pages' => max(1, $pages)];
            }
        }

        // Dự phòng: LibreOffice chuyển PDF → txt
        $tmp = $this->convertWithLibreOffice($path, 'txt');
        if ($tmp !== null) {
            $text = (string) file_get_contents($tmp);
            @unlink($tmp);
            if (trim($text) !== '') {
                return ['text' => $text, 'pages' => 0];
            }
        }

        return ['text' => '', 'pages' => 0, 'warning' => 'PDF có thể là bản scan (ảnh) — không trích được chữ.'];
    }

    /* ---------------- OOXML (docx, pptx) ---------------- */

    private function fromOoxml(string $path, string $ext): array
    {
        if (!class_exists('ZipArchive')) {
            return ['text' => '', 'pages' => 0, 'warning' => 'Thiếu extension zip.'];
        }

        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            return ['text' => '', 'pages' => 0, 'warning' => 'Không mở được tệp ' . $ext . '.'];
        }

        $parts = [];
        if ($ext === 'docx') {
            $parts[] = 'word/document.xml';
        } else {
            // pptx: mỗi slide là một part riêng, phải sắp theo số thứ tự
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                if (preg_match('~^ppt/slides/slide(\d+)\.xml$~', $name, $m)) {
                    $parts[(int) $m[1]] = $name;
                }
            }
            ksort($parts);
            $parts = array_values($parts);
        }

        $chunks = [];
        $pages = 0;
        foreach ($parts as $idx => $part) {
            $xml = $zip->getFromName($part);
            if ($xml === false) {
                continue;
            }
            $pages++;
            $text = $this->xmlToText($xml);
            if ($text === '') {
                continue;
            }
            $chunks[] = $ext === 'pptx'
                ? ("[Slide " . ($idx + 1) . "]\n" . $text)
                : $text;
        }
        $zip->close();

        return ['text' => implode("\n\n", $chunks), 'pages' => $pages];
    }

    /** Bóc chữ từ XML OOXML: giữ xuống dòng của w:p và a:p, ngăn cách ô bảng bằng tab. */
    private function xmlToText(string $xml): string
    {
        // Ngắt dòng giữa các đoạn văn
        $xml = preg_replace('~</(w:p|a:p|w:tr)>~', "\n", $xml) ?? $xml;
        // Tab giữa các ô trong bảng Word
        $xml = preg_replace('~</w:tc>~', "\t", $xml) ?? $xml;
        // Tách riêng thẻ text để lấy nội dung
        $xml = preg_replace('~<w:tab[^>]*/>~', "\t", $xml) ?? $xml;
        $xml = preg_replace('~<w:br[^>]*/>~', "\n", $xml) ?? $xml;

        $text = strip_tags($xml);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_XML1, 'UTF-8');

        // Dọn khoảng trắng thừa nhưng giữ cấu trúc dòng
        $lines = array_map(
            static fn(string $line): string => trim(preg_replace('~[ \t]+~', ' ', $line) ?? $line),
            explode("\n", $text)
        );
        $lines = array_filter($lines, static fn(string $line): bool => $line !== '');

        return implode("\n", $lines);
    }

    /* ---------------- Excel ---------------- */

    private function fromSpreadsheet(string $path): array
    {
        if (class_exists('PhpOffice\\PhpSpreadsheet\\IOFactory')) {
            try {
                $reader = SpreadsheetIO::createReaderForFile($path);
                $reader->setReadDataOnly(true);
                $book = $reader->load($path);
                $out = [];
                foreach ($book->getWorksheetIterator() as $sheet) {
                    $rows = [];
                    $maxRow = min($sheet->getHighestDataRow(), 500); // chặn file khổng lồ
                    for ($r = 1; $r <= $maxRow; $r++) {
                        $cells = [];
                        foreach ($sheet->getRowIterator($r, $r) as $row) {
                            foreach ($row->getCellIterator() as $cell) {
                                $v = $cell->getValue();
                                if ($v === null || $v === '') {
                                    $cells[] = '';
                                    continue;
                                }
                                $cells[] = is_scalar($v) ? (string) $v : json_encode($v, JSON_UNESCAPED_UNICODE);
                            }
                        }
                        $line = rtrim(implode("\t", $cells));
                        if (trim($line) !== '') {
                            $rows[] = $line;
                        }
                    }
                    if ($rows) {
                        $out[] = '[Trang tính: ' . $sheet->getTitle() . "]\n" . implode("\n", $rows);
                    }
                }
                $book->disconnectWorksheets();
                return ['text' => implode("\n\n", $out), 'pages' => count($out)];
            } catch (Throwable) {
                // rơi xuống nhánh LibreOffice
            }
        }

        return $this->fromLegacyOffice($path, 'xls');
    }

    /* ---------------- Office cũ (doc, ppt, xls) ---------------- */

    private function fromLegacyOffice(string $path, string $ext): array
    {
        $tmp = $this->convertWithLibreOffice($path, 'txt');
        if ($tmp === null) {
            return ['text' => '', 'pages' => 0, 'warning' => 'Không chuyển được .' . $ext . ' (cần LibreOffice).'];
        }
        $text = (string) file_get_contents($tmp);
        @unlink($tmp);
        return ['text' => $text, 'pages' => 0];
    }

    private function fromPlainText(string $path): array
    {
        $raw = (string) file_get_contents($path, false, null, 0, 2_000_000);
        // Bỏ BOM nếu có
        $raw = preg_replace('~^\xEF\xBB\xBF~', '', $raw) ?? $raw;
        if (!mb_check_encoding($raw, 'UTF-8')) {
            $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1258,ISO-8859-1,UTF-8');
        }
        return ['text' => $raw, 'pages' => 0];
    }

    /* ---------------- LibreOffice ---------------- */

    /**
     * Chuyển Office → txt bằng LibreOffice headless.
     * Trả về đường dẫn tệp tạm hoặc null.
     */
    private function convertWithLibreOffice(string $source, string $targetExt): ?string
    {
        $soffice = $this->which('soffice') ?? $this->which('libreoffice');
        if ($soffice === null) {
            return null;
        }

        $outDir = sys_get_temp_dir() . '/ai_doc_' . bin2hex(random_bytes(5));
        if (!mkdir($outDir, 0700, true)) {
            return null;
        }
        $profile = $outDir . '/profile';

        $cmd = sprintf(
            'HOME=%s %s --headless --norestore --nologo --nolockcheck -env:UserInstallation=%s '
            . '--convert-to %s --outdir %s %s 2>&1',
            escapeshellarg(sys_get_temp_dir()),
            escapeshellcmd($soffice),
            escapeshellarg('file://' . $profile),
            escapeshellarg($targetExt),
            escapeshellarg($outDir),
            escapeshellarg($source)
        );
        $this->exec($cmd);

        $base = pathinfo($source, PATHINFO_FILENAME) . '.' . $targetExt;
        $candidate = $outDir . '/' . $base;
        if (!is_file($candidate)) {
            // LibreOffice có thể đặt tên khác -> lấy tệp đầu tiên tìm được
            foreach ((array) glob($outDir . '/*.' . $targetExt) as $f) {
                $candidate = (string) $f;
                break;
            }
        }
        if (!is_file($candidate)) {
            $this->rmrf($outDir);
            return null;
        }

        // Đưa ra ngoài để có thể xoá thư mục tạm
        $final = sys_get_temp_dir() . '/ai_extract_' . bin2hex(random_bytes(6)) . '.' . $targetExt;
        rename($candidate, $final);
        $this->rmrf($outDir);

        return $final;
    }

    /* ---------------- Tiện ích ---------------- */

    private function which(string $bin): ?string
    {
        foreach (['/usr/bin/', '/usr/local/bin/', '/bin/'] as $dir) {
            if (is_executable($dir . $bin)) {
                return $dir . $bin;
            }
        }
        return null;
    }

    private function exec(array|string $cmd): string
    {
        $out = [];
        $code = 0;
        // Lệnh dạng mảng đã được escapeshellarg từng phần (dùng cho pdftotext).
        $spec = is_array($cmd)
            ? implode(' ', array_map('escapeshellarg', $cmd))
            : $cmd;
        @exec($spec . ' 2>/dev/null', $out, $code);
        return implode("\n", $out);
    }

    private function rmrf(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($dir);
    }
}
