<?php

require_once __DIR__ . '/../../config/Database.php';
require_once __DIR__ . '/../../helpers/Security.php';
require_once __DIR__ . '/DocumentExtractor.php';

/**
 * Nạp tài liệu từ một URL vào kho tri thức AI (RAG).
 *
 * Hỗ trợ:
 *   - PDF/DOCX/PPTX/XLSX/TXT công khai (link trực tiếp)
 *   - Trang HTML: bóc nội dung chính (bỏ menu, quảng cáo, footer)
 *
 * GIỚI HẠN CÓ CHỦ ĐÍCH: không xử lý trang cần vượt paywall hay chặn tải
 * (Scribd, Studocu, 123doc…). Đó là tài liệu có bản quyền của người khác;
 * tự động bẻ khoá để lấy về là xâm phạm quyền. Người dùng vẫn có thể nạp:
 *   - tài liệu do chính mình đăng (link chia sẻ công khai)
 *   - tài liệu mở: arXiv, .gov, .edu, OER, Wikipedia, GitHub…
 *   - bất kỳ trang HTML công khai (đọc như bài viết)
 */
class UrlImporter
{
    /** Tên miền bị chặn vì cần vượt bản quyền/paywall. */
    private const BLOCKED_HOSTS = [
        'scribd.com', 'studocu.com', 'studocu.vn', '123docz.net', '123doc.net',
        'tailieu.vn', 'text.123docz.net', 'coursehero.com', 'chegg.com',
        'slideshare.net', 'academia.edu', 'docplayer.net', 'dokumen.pub',
        'z-lib.org', 'libgen.is', 'libgen.rs', 'sci-hub.se', 'sci-hub.ru',
        'epub.pub', 'pdfcoffee.com', 'idoc.pub', 'vdocuments.net',
    ];

    /** Tên miền ưu tiên (tài liệu mở, tin cậy). */
    private const OPEN_HOSTS = [
        'arxiv.org', 'wikipedia.org', 'wikimedia.org', 'github.com', 'gitlab.com',
        'gov.vn', 'edu.vn', 'gov', 'edu', 'who.int', 'un.org', 'unesco.org',
        'openstax.org', 'oercommons.org', 'mit.edu', 'ocw.mit.edu',
        'archive.org', 'doaj.org', 'plos.org', 'nature.com',
    ];

    private const MAX_BYTES = 40 * 1024 * 1024;
    private const MAX_HTML_BYTES = 6 * 1024 * 1024;
    private const UA = 'Mozilla/5.0 (compatible; HubDocImporter/1.0; +https://maihuyhoat.io.vn)';

    private DocumentExtractor $extractor;
    private string $tempDir;

    public function __construct(?DocumentExtractor $extractor = null)
    {
        $this->extractor = $extractor ?? new DocumentExtractor();
        $this->tempDir = sys_get_temp_dir() . '/hub_import_' . bin2hex(random_bytes(4));
    }

    /**
     * Kiểm tra URL trước khi tải (để báo lỗi rõ ràng cho người dùng).
     * @return array{ok:bool,reason:string,host:string,kind:string}
     */
    public function inspect(string $url): array
    {
        $url = trim($url);
        if ($url === '') {
            return ['ok' => false, 'reason' => 'Chưa nhập link.', 'host' => '', 'kind' => ''];
        }
        if (!preg_match('~^https?://~i', $url)) {
            $url = 'https://' . $url;
        }
        $parts = parse_url($url);
        if (!$parts || empty($parts['host'])) {
            return ['ok' => false, 'reason' => 'Link không hợp lệ.', 'host' => '', 'kind' => ''];
        }

        $host = strtolower($parts['host']);
        $host = preg_replace('~^www\.~', '', $host) ?? $host;

        foreach (self::BLOCKED_HOSTS as $blocked) {
            if ($host === $blocked || str_ends_with($host, '.' . $blocked)) {
                return [
                    'ok'     => false,
                    'reason' => 'Trang này chứa tài liệu có bản quyền và yêu cầu vượt paywall. '
                        . 'Mình không hỗ trợ tải về. Bạn có thể tải tệp từ tài khoản của chính bạn '
                        . 'rồi gửi kèm trong chat, hoặc dùng nguồn tài liệu mở (arXiv, .edu, .gov…).',
                    'host'   => $host,
                    'kind'   => 'blocked',
                ];
            }
        }

        $path = (string) ($parts['path'] ?? '');
        $ext = Security::extOf($path);
        $kind = in_array($ext, ['pdf', 'docx', 'pptx', 'xlsx', 'txt', 'md', 'csv'], true)
            ? 'file' : 'html';

        $isOpen = false;
        foreach (self::OPEN_HOSTS as $open) {
            if ($host === $open || str_ends_with($host, '.' . $open)) {
                $isOpen = true;
                break;
            }
        }

        return ['ok' => true, 'reason' => $isOpen ? 'open' : '', 'host' => $host, 'kind' => $kind];
    }

    /**
     * Tải và trích nội dung.
     * @return array{ok:bool,error:string,title:string,text:string,kind:string,host:string,pages:int,bytes:int}
     */
    public function import(string $url): array
    {
        $check = $this->inspect($url);
        if (!$check['ok']) {
            return ['ok' => false, 'error' => $check['reason'], 'title' => '', 'text' => '',
                    'kind' => '', 'host' => $check['host'], 'pages' => 0, 'bytes' => 0];
        }

        $url = preg_match('~^https?://~i', $url) ? $url : 'https://' . $url;

        [$body, $contentType, $error, $finalUrl] = $this->download($url);
        if ($error !== '') {
            return ['ok' => false, 'error' => $error, 'title' => '', 'text' => '',
                    'kind' => $check['kind'], 'host' => $check['host'], 'pages' => 0, 'bytes' => 0];
        }

        // Nhận dạng theo Content-Type thực tế (server có thể trả PDF dù URL không có .pdf)
        $kind = $check['kind'];
        if (str_contains($contentType, 'application/pdf')) {
            $kind = 'file';
        } elseif (str_contains($contentType, 'wordprocessingml')
            || str_contains($contentType, 'presentationml')
            || str_contains($contentType, 'spreadsheetml')) {
            $kind = 'file';
        } elseif (str_contains($contentType, 'text/html')) {
            $kind = 'html';
        }

        if ($kind === 'file') {
            return $this->importFile($body, $finalUrl, $check['host']);
        }
        return $this->importHtml($body, $finalUrl, $check['host']);
    }

    /* ---------------- Tải ---------------- */

    /** @return array{0:string,1:string,2:string,3:string} [body, contentType, error, finalUrl] */
    private function download(string $url): array
    {
        $ch = curl_init($url);
        $body = '';
        $tooBig = false;

        curl_setopt_array($ch, [
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 5,
            CURLOPT_TIMEOUT        => 60,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_USERAGENT      => self::UA,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_ENCODING       => '',       // tự giải nén gzip
            CURLOPT_HTTPHEADER     => ['Accept: text/html,application/pdf,*/*;q=0.8'],
            // Giới hạn kích thước: cắt ngay khi vượt ngưỡng
            CURLOPT_NOPROGRESS     => false,
            CURLOPT_PROGRESSFUNCTION => function ($ch, $dlTotal, $dlNow) use (&$tooBig) {
                if ($dlNow > self::MAX_BYTES) {
                    $tooBig = true;
                    return 1; // huỷ
                }
                return 0;
            },
            CURLOPT_WRITEFUNCTION  => function ($ch, $chunk) use (&$body) {
                $body .= $chunk;
                return strlen($chunk);
            },
        ]);

        curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $type = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        $final = (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        $err = curl_error($ch);
        curl_close($ch);

        if ($tooBig) {
            return ['', '', 'Tệp quá lớn (giới hạn ' . (self::MAX_BYTES / 1048576) . 'MB).', $url];
        }
        if ($err !== '') {
            return ['', '', 'Không tải được: ' . $err, $url];
        }
        if ($code === 401 || $code === 403) {
            return ['', '', 'Trang yêu cầu đăng nhập hoặc chặn tải về (HTTP ' . $code . '). '
                . 'Nếu đây là tài liệu của bạn, hãy tải tệp rồi gửi kèm trong chat.', $url];
        }
        if ($code === 402 || $code === 451) {
            return ['', '', 'Trang yêu cầu trả phí hoặc bị giới hạn truy cập (HTTP ' . $code . ').', $url];
        }
        if ($code >= 400) {
            return ['', '', 'Máy chủ trả lỗi HTTP ' . $code . '.', $url];
        }
        if ($body === '') {
            return ['', '', 'Trang trả về nội dung rỗng.', $url];
        }

        return [$body, $type, '', $final !== '' ? $final : $url];
    }

    /* ---------------- Tệp ---------------- */

    private function importFile(string $body, string $url, string $host): array
    {
        if (!is_dir($this->tempDir)) {
            @mkdir($this->tempDir, 0700, true);
        }

        // Ưu tiên magic bytes: URL kiểu arxiv.org/pdf/1706.03762v1 không có đuôi tệp
        // và Security::extOf() sẽ trả về "03762v1" -> trích xuất thất bại.
        $ext = $this->detectExt($body, (string) parse_url($url, PHP_URL_PATH));

        $path = $this->tempDir . '/import.' . $ext;
        if (file_put_contents($path, $body) === false) {
            return ['ok' => false, 'error' => 'Không ghi được tệp tạm.', 'title' => '', 'text' => '',
                    'kind' => 'file', 'host' => $host, 'pages' => 0, 'bytes' => strlen($body)];
        }

        // Truyền tên tệp theo ext đã nhận dạng (không dùng tên từ URL) để extractor
        // không suy lại định dạng sai.
        $result = $this->extractor->extract($path, 'import.' . $ext);
        $this->cleanup();

        $title = $this->titleFromUrl($url);
        if ($result['text'] === '') {
            return [
                'ok'    => false,
                'error' => $result['warning'] !== '' ? $result['warning'] : 'Không trích được chữ từ tệp.',
                'title' => $title, 'text' => '', 'kind' => 'file', 'host' => $host,
                'pages' => $result['pages'], 'bytes' => strlen($body),
            ];
        }

        return [
            'ok'    => true, 'error' => '',
            'title' => $title,
            'text'  => $result['text'],
            'kind'  => 'file',
            'host'  => $host,
            'pages' => $result['pages'],
            'bytes' => strlen($body),
        ];
    }

    /* ---------------- HTML ---------------- */

    private function importHtml(string $html, string $url, string $host): array
    {
        if (strlen($html) > self::MAX_HTML_BYTES) {
            $html = substr($html, 0, self::MAX_HTML_BYTES);
        }

        $title = '';
        if (preg_match('~<title[^>]*>(.*?)</title>~is', $html, $m)) {
            $title = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES, 'UTF-8'));
        }
        if (preg_match('~<meta[^>]+property=["\']og:title["\'][^>]+content=["\']([^"\']+)~i', $html, $m)) {
            $title = trim(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8')) ?: $title;
        }
        if (preg_match('~<h1[^>]*>(.*?)</h1>~is', $html, $m)) {
            $h1 = trim(preg_replace('~\s+~', ' ', html_entity_decode(strip_tags($m[1]), ENT_QUOTES, 'UTF-8')) ?? '');
            if (mb_strlen($h1) > 8 && mb_strlen($h1) < 200) {
                $title = $h1;
            }
        }

        // Cắt phần thân
        $body = $html;
        if (preg_match('~<article[^>]*>(.*?)</article>~is', $html, $m)) {
            $body = $m[1];
        } elseif (preg_match('~<main[^>]*>(.*?)</main>~is', $html, $m)) {
            $body = $m[1];
        } elseif (preg_match('~<body[^>]*>(.*?)</body>~is', $html, $m)) {
            $body = $m[1];
        }

        // Bỏ khối rác
        $body = preg_replace('~<(script|style|noscript|nav|header|footer|aside|form|iframe|svg)[^>]*>.*?</\1>~is', ' ', $body) ?? $body;
        $body = preg_replace('~<!--.*?-->~s', ' ', $body) ?? $body;

        // Xuống dòng cho khối
        $body = preg_replace('~</(p|div|li|h[1-6]|tr|blockquote|section)>~i', "\n", $body) ?? $body;
        $body = preg_replace('~<br\s*/?>~i', "\n", $body) ?? $body;
        $body = preg_replace('~<(li)[^>]*>~i', '- ', $body) ?? $body;

        $text = strip_tags($body);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace("\xc2\xa0", ' ', $text);

        // Dọn dòng
        $lines = [];
        foreach (explode("\n", $text) as $line) {
            $line = trim(preg_replace('~[ \t]+~', ' ', $line) ?? $line);
            if (mb_strlen($line) < 2) {
                continue;
            }
            $lines[] = $line;
        }
        $text = implode("\n", $lines);

        // Bỏ đoạn lặp lại nhiều lần (menu, breadcrumb)
        $text = preg_replace("~\n{3,}~", "\n\n", $text) ?? $text;
        $text = trim($text);

        if (mb_strlen($text) < 120) {
            return [
                'ok' => false,
                'error' => 'Trang này không có nội dung văn bản đọc được (có thể là JavaScript-rendered '
                    . 'hoặc yêu cầu đăng nhập). Hãy thử link PDF trực tiếp, hoặc tải tệp rồi gửi kèm trong chat.',
                'title' => $title, 'text' => '', 'kind' => 'html', 'host' => $host,
                'pages' => 0, 'bytes' => strlen($html),
            ];
        }

        if (mb_strlen($text) > DocumentExtractor::MAX_CHARS) {
            $text = mb_substr($text, 0, DocumentExtractor::MAX_CHARS) . "\n\n[…đã cắt bớt]";
        }

        return [
            'ok'    => true, 'error' => '',
            'title' => $title !== '' ? mb_substr($title, 0, 200) : $this->titleFromUrl($url),
            'text'  => $text,
            'kind'  => 'html',
            'host'  => $host,
            'pages' => 0,
            'bytes' => strlen($html),
        ];
    }

    /* ---------------- Tiện ích ---------------- */

    /** Nhận dạng định dạng tệp: ưu tiên magic bytes, sau đó mới tới đuôi trong URL. */
    private function detectExt(string $body, string $urlPath): string
    {
        $head = substr($body, 0, 8);
        if (str_starts_with($head, '%PDF')) {
            return 'pdf';
        }
        if (str_starts_with($head, "PK\x03\x04")) {
            // ZIP container: phân biệt theo tên part bên trong
            $snippet = substr($body, 0, 4000);
            if (str_contains($snippet, 'word/')) {
                return 'docx';
            }
            if (str_contains($snippet, 'ppt/')) {
                return 'pptx';
            }
            if (str_contains($snippet, 'xl/')) {
                return 'xlsx';
            }
            return 'zip';
        }
        if (str_starts_with($head, "\xD0\xCF\x11\xE0")) {
            return 'doc'; // OLE2: doc/xls/ppt cũ, để LibreOffice tự nhận
        }

        $ext = Security::extOf($urlPath);
        $known = ['pdf', 'docx', 'pptx', 'xlsx', 'doc', 'ppt', 'xls', 'txt', 'md', 'csv'];
        return in_array($ext, $known, true) ? $ext : 'bin';
    }

    private function titleFromUrl(string $url): string
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        $base = basename($path);
        $base = urldecode($base);
        $base = preg_replace('~\.(pdf|docx?|pptx?|xlsx?|txt)$~i', '', $base) ?? $base;
        $base = str_replace(['-', '_'], ' ', $base);
        $base = trim(preg_replace('~\s+~', ' ', $base) ?? $base);
        return $base !== '' ? mb_substr($base, 0, 200) : 'Tài liệu từ ' . parse_url($url, PHP_URL_HOST);
    }

    public function cleanup(): void
    {
        if (!is_dir($this->tempDir)) {
            return;
        }
        foreach ((array) glob($this->tempDir . '/*') as $file) {
            @unlink((string) $file);
        }
        @rmdir($this->tempDir);
    }
}
