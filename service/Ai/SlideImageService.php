<?php

require_once __DIR__ . '/../../config/Database.php';
require_once __DIR__ . '/../../helpers/Security.php';

/**
 * Tìm hoặc tạo ảnh cho từng slide.
 *
 * Thứ tự ưu tiên (dừng ở nguồn đầu tiên trả về ảnh hợp lệ):
 *   1. Pollinations  — sinh ảnh AI theo mô tả (đúng chủ đề nhất, không vướng bản quyền)
 *   2. Wikimedia     — ảnh thật, giấy phép tự do, tìm theo từ khoá
 *   3. Openverse     — ảnh CC từ Flickr và nhiều kho khác
 *
 * Mọi ảnh được chuẩn hoá về JPEG 16:9 (cắt giữa) và lưu cache theo hash của
 * (từ khoá + seed) để lần tạo lại cùng chủ đề không phải gọi mạng.
 */
class SlideImageService
{
    /** Ảnh lưu tại storage/ai/images — dùng đường dẫn tuyệt đối (xem AiChatController). */
    private const DIR = '/var/www/root/storage/ai/images';
    private const UA  = 'HubAI-SlideBot/1.0 (+https://maihuyhoat.io.vn)';
    private const MAX_BYTES = 12582912;

    private bool $aiEnabled;
    private string $style;
    private int $timeout;
    private string $apiKey;
    private string $model;

    public function __construct()
    {
        $this->aiEnabled = Database::setting('ai_slide_image_ai', '1') === '1';
        $this->style     = (string) (Database::setting('ai_slide_image_style', '') ?: '');
        $this->timeout   = max(15, (int) (Database::setting('ai_slide_image_timeout', '35') ?: 35));
        // Có API key (pollinations.ai hoặc tương thích) thì không bị giới hạn 402
        $this->apiKey    = trim((string) (Database::setting('ai_slide_image_key', '')
            ?: (getenv('POLLINATIONS_API_KEY') ?: '')));
        $this->model     = trim((string) (Database::setting('ai_slide_image_model', '') ?: ''));

        if (!is_dir(self::DIR)) {
            @mkdir(self::DIR, 0775, true);
        }
    }

    /** Có bật sinh ảnh không (để controller báo trước cho UI). */
    public function enabled(): bool
    {
        return $this->aiEnabled;
    }

    /**
     * Lấy ảnh cho một slide. Trả về tên tệp trong storage/ai/images hoặc ''.
     *
     * @param string $query    Từ khoá/mô tả ảnh (tiếng Anh cho kết quả tốt nhất)
     * @param string $fallback Từ khoá dự phòng lấy từ tiêu đề deck
     * @param int    $seed     Seed để ảnh ổn định giữa các lần tạo
     */
    public function find(string $query, string $fallback = '', int $seed = 0): string
    {
        $query = trim($query);
        if ($query === '') {
            $query = trim($fallback);
        }
        if ($query === '') {
            return '';
        }

        $key = sha1(mb_strtolower($query) . '|' . $seed . '|' . $this->style);
        $cached = self::DIR . '/' . $key . '.jpg';
        if (is_file($cached) && filesize($cached) > 4096) {
            return $key . '.jpg';
        }

        if ($this->aiEnabled) {
            $bytes = $this->fromPollinations($query, $seed);
            if ($bytes !== '') {
                return $this->store($key, $bytes);
            }
        }

        // Chủ đề trừu tượng (code, thuật toán…) không có ảnh thật phù hợp:
        // thà để layout vẽ nền gradient còn hơn chèn ảnh sai nghĩa.
        if ($this->isAbstract($query)) {
            return '';
        }

        // Ảnh thật: thu hẹp dần từ khoá (3 từ → 2 từ → 1 từ) cho tới khi có kết quả
        foreach ($this->queryLadder($query) as $q) {
            $bytes = $this->fromOpenverse($q);
            if ($bytes === '') {
                $bytes = $this->fromWikimedia($q);
            }
            if ($bytes !== '') {
                return $this->store($key, $bytes);
            }
        }

        return '';
    }

    /**
     * Lấy ảnh cho nhiều slide CÙNG LÚC (curl_multi).
     *
     * Sinh ảnh AI tuần tự sẽ mất ~6–10s mỗi ảnh; với một bộ 10 slide là hơn một
     * phút. Hàm này gom tất cả yêu cầu vào một lượt tải song song nên thời gian
     * gần như chỉ còn bằng ảnh chậm nhất.
     *
     * @param array<int,string> $queries [khoá => từ khoá]; khoá do caller quyết định
     * @param string $fallback Từ khoá dự phòng cho cả bộ
     * @return array<int,string> [khoá => tên tệp hoặc '']
     */
    public function findMany(array $queries, string $fallback = '', ?callable $onProgress = null): array
    {
        $out = [];
        $todo = [];          // khoá => [query, seed, key]
        $finished = 0;
        $total = count($queries);

        // Báo tiến trình theo số ảnh đã có kết quả (thành công hoặc bỏ trống).
        $done = function () use (&$finished, $total, $onProgress): void {
            $finished++;
            if ($onProgress) {
                $onProgress($finished, $total);
            }
        };

        foreach ($queries as $id => $query) {
            $query = trim((string) $query);
            if ($query === '') {
                $query = trim($fallback);
            }
            if ($query === '') {
                $out[$id] = '';
                $done();
                continue;
            }
            $seed = 1000 + (int) (crc32($id . '|' . $query) % 8000);
            $key = sha1(mb_strtolower($query) . '|' . $seed . '|' . $this->style);
            $cached = self::DIR . '/' . $key . '.jpg';
            if (is_file($cached) && filesize($cached) > 4096) {
                $out[$id] = $key . '.jpg';
                $done();
                continue;
            }
            $todo[$id] = ['query' => $query, 'seed' => $seed, 'key' => $key];
        }

        // Vòng 1: sinh ảnh AI theo lô 2. Dịch vụ miễn phí giới hạn số yêu cầu
        // đồng thời nên gửi nhiều cùng lúc sẽ bị 402 hàng loạt.
        if ($this->aiEnabled && $todo) {
            foreach (array_chunk($todo, 2, true) as $batch) {
                $requests = [];
                foreach ($batch as $id => $item) {
                    $requests[$id] = $this->pollinationsUrl($item['query'], $item['seed']);
                }
                // Mỗi lần thử chỉ chờ tối đa 18s để còn kịp thử lại.
                foreach ($this->httpMulti($requests, min($this->timeout, 18)) as $id => $bytes) {
                    if ($bytes === '' || $bytes === null) {
                        continue;
                    }
                    $file = $this->store($todo[$id]['key'], $bytes);
                    if ($file !== '') {
                        $out[$id] = $file;
                        unset($todo[$id]);
                        $done();
                    }
                }
                if ($todo) {
                    usleep(400000);
                }
            }
        }

        // Vòng 2: thử lại từng ảnh còn thiếu, lùi dần thời gian chờ.
        // Dịch vụ miễn phí hay trả 402 trong vài giây rồi hết, nên kiên trì sẽ qua.
        if ($this->aiEnabled && $todo) {
            foreach ([800000, 2000000, 3500000] as $wait) {
                if (!$todo) {
                    break;
                }
                usleep($wait);
                foreach ($todo as $id => $item) {
                    $bytes = $this->fromPollinations($item['query'], $item['seed'] + (int) ($wait / 1000000));
                    if ($bytes === '') {
                        continue;
                    }
                    $file = $this->store($item['key'], $bytes);
                    if ($file !== '') {
                        $out[$id] = $file;
                        unset($todo[$id]);
                        $done();
                        break;          // mỗi lượt chỉ xin 1 ảnh để không bị chặn tiếp
                    }
                }
            }
        }

        // Vòng 3: ảnh thật từ kho mở cho những slide còn thiếu.
        // Chủ đề trừu tượng (code, thuật toán…) thì để trống cho layout tự vẽ nền.
        foreach ($todo as $id => $item) {
            $out[$id] = '';
            if (!$this->isAbstract($item['query'])) {
                foreach ($this->queryLadder($item['query']) as $q) {
                    $bytes = $this->fromOpenverse($q);
                    if ($bytes === '') {
                        $bytes = $this->fromWikimedia($q);
                    }
                    if ($bytes !== '') {
                        $found = $this->store($item['key'], $bytes);
                        if ($found !== '') {
                            $out[$id] = $found;
                            break;
                        }
                    }
                }
            }
            $done();
        }

        return $out;
    }

    /** URL sinh ảnh AI cho một từ khoá. */
    private function pollinationsUrl(string $query, int $seed): string
    {
        $prompt = $query;
        if ($this->style !== '') {
            $prompt .= ', ' . $this->style;
        } else {
            $prompt .= ', professional editorial photograph, cinematic lighting, '
                . 'shallow depth of field, high detail, no text, no watermark, 16:9';
        }
        $url = 'https://image.pollinations.ai/prompt/' . rawurlencode($prompt)
            . '?width=1280&height=720&seed=' . ($seed % 9999) . '&nologo=true';
        if ($this->model !== '') {
            $url .= '&model=' . rawurlencode($this->model);
        }
        return $url;
    }

    /**
     * Tải nhiều URL song song bằng curl_multi.
     * @param array<int|string,string> $urls
     * @return array<int|string,string|null> URL => body (null nếu lỗi)
     */
    private function httpMulti(array $urls, int $timeout): array
    {
        $multi = curl_multi_init();
        $handles = [];
        $buffers = [];

        foreach ($urls as $id => $url) {
            $buffers[$id] = '';
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS      => 3,
                CURLOPT_TIMEOUT        => $timeout,
                CURLOPT_CONNECTTIMEOUT => 12,
                CURLOPT_USERAGENT      => self::UA,
                CURLOPT_ENCODING       => '',
                CURLOPT_HTTPHEADER     => $this->headers(),
                CURLOPT_NOPROGRESS     => false,
                CURLOPT_PROGRESSFUNCTION => static function ($c, $total, $now) {
                    return $now > self::MAX_BYTES ? 1 : 0;
                },
                CURLOPT_WRITEFUNCTION  => static function ($c, $chunk) use (&$buffers, $id) {
                    $buffers[$id] .= $chunk;
                    return strlen($chunk);
                },
            ]);
            curl_multi_add_handle($multi, $ch);
            $handles[$id] = $ch;
        }

        $running = null;
        do {
            $status = curl_multi_exec($multi, $running);
            if ($running) {
                curl_multi_select($multi, 1.0);
            }
        } while ($running && $status === CURLM_OK);

        $result = [];
        foreach ($handles as $id => $ch) {
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $type = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
            $body = $buffers[$id];
            $result[$id] = ($code === 200 && $body !== '' && str_starts_with($type, 'image/'))
                ? $body
                : null;
            curl_multi_remove_handle($multi, $ch);
            curl_close($ch);
        }
        curl_multi_close($multi);

        return $result;
    }

    /** Đường dẫn tuyệt đối của ảnh đã lưu (dùng cho PptxBuilder). */
    public static function path(string $file): ?string
    {
        if ($file === '' || !preg_match('~^[a-f0-9]{40}\.jpg$~', $file)) {
            return null;
        }
        $path = self::DIR . '/' . $file;
        return is_file($path) ? $path : null;
    }

    /** URL công khai để hiển thị trong trình duyệt. */
    public static function url(string $file): string
    {
        return '/admin/ai/image/' . $file;
    }

    /** Xoá ảnh cũ hơn $days ngày để không phình ổ đĩa. */
    public function cleanup(int $days = 30): int
    {
        $limit = time() - $days * 86400;
        $n = 0;
        foreach (glob(self::DIR . '/*.jpg') ?: [] as $f) {
            if (is_file($f) && filemtime($f) < $limit) {
                @unlink($f);
                $n++;
            }
        }
        return $n;
    }

    /* =========================================================
       Nguồn ảnh
       ========================================================= */

    /** Sinh ảnh bằng AI — prompt tiếng Anh, phong cách nhiếp ảnh chuyên nghiệp. */
    private function fromPollinations(string $query, int $seed): string
    {
        $url = $this->pollinationsUrl($query, $seed);
        $attemptTimeout = min($this->timeout, 20);

        // Dịch vụ miễn phí hay trả 402/503 khi quá tải → thử lại vài lần rồi bỏ.
        for ($attempt = 0; $attempt < 3; $attempt++) {
            [$body, $type, $code] = $this->http($url, $attemptTimeout);
            if ($code === 200 && $body !== '' && str_starts_with($type, 'image/')) {
                return $body;
            }
            // 402 = hết lượt miễn phí trong giây lát: chờ lâu hơn
            usleep($code === 402 ? 1500000 : 700000);
        }
        return '';
    }

    /**
     * Từ khoá chỉ khái niệm lập trình/trừu tượng — không thể tìm ảnh thật đúng nghĩa.
     * Gặp những từ này thì bỏ qua kho ảnh, để layout tự vẽ nền.
     */
    private function isAbstract(string $query): bool
    {
        static $abstract = [
            'code', 'coding', 'program', 'programming', 'python', 'java', 'javascript',
            'loop', 'for', 'while', 'range', 'function', 'variable', 'array', 'list',
            'algorithm', 'syntax', 'debug', 'compiler', 'recursion', 'boolean', 'integer',
            'string', 'object', 'class', 'method', 'query', 'database', 'api', 'json',
            'software', 'framework', 'library', 'script', 'runtime', 'exception', 'index',
            'thuật toán', 'vòng lặp', 'lập trình', 'biến', 'hàm', 'mảng', 'cú pháp',
            'dữ liệu', 'cơ sở dữ liệu', 'máy tính', 'phần mềm',
        ];
        $q = mb_strtolower($query);
        foreach ($this->keywords($query) as $word) {
            if (in_array($word, $abstract, true)) {
                return true;
            }
        }
        // Cụm nhiều từ: "thuật toán", "vòng lặp", "cơ sở dữ liệu"…
        foreach (['thuật toán', 'vòng lặp', 'lập trình', 'cơ sở dữ liệu', 'mã nguồn',
                  'cú pháp', 'sắp xếp', 'tìm kiếm nhị phân', 'đệ quy'] as $phrase) {
            if (str_contains($q, $phrase)) {
                return true;
            }
        }
        return false;
    }

    /** Kết quả tìm được có thật sự liên quan? (ít nhất 1 từ khoá xuất hiện) */
    private function relevant(string $query, string $haystack): bool
    {
        $haystack = mb_strtolower($haystack);
        foreach ($this->keywords($query) as $word) {
            if (mb_strlen($word) >= 4 && str_contains($haystack, $word)) {
                return true;
            }
        }
        return false;
    }

    /** Ảnh thật giấy phép tự do từ Wikimedia Commons. */
    private function fromWikimedia(string $query): string
    {
        $api = 'https://commons.wikimedia.org/w/api.php?action=query&format=json'
            . '&generator=search&gsrnamespace=6&gsrlimit=6'
            . '&gsrsearch=' . rawurlencode($query)
            . '&prop=imageinfo&iiprop=url|size|mime&iiurlwidth=1280';

        [$body, , $code] = $this->http($api, 20);
        if ($code !== 200 || $body === '') {
            return '';
        }
        $data = json_decode($body, true);
        $pages = (array) ($data['query']['pages'] ?? []);
        // Ưu tiên ảnh ngang, đủ lớn, và tên tệp phải khớp từ khoá
        $candidates = [];
        foreach ($pages as $page) {
            if (!$this->relevant($query, (string) ($page['title'] ?? ''))) {
                continue;
            }
            $info = $page['imageinfo'][0] ?? null;
            if (!is_array($info)) {
                continue;
            }
            $mime = (string) ($info['mime'] ?? '');
            if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                continue;
            }
            $w = (int) ($info['thumbwidth'] ?? $info['width'] ?? 0);
            $h = (int) ($info['thumbheight'] ?? $info['height'] ?? 0);
            // Ưu tiên ảnh ngang đủ lớn; ảnh nhỏ/vuông vẫn dùng được sau khi cắt.
            if ($h <= 0 || $w < 640 || $w < $h * 0.92) {
                continue;
            }
            $candidates[] = (string) ($info['thumburl'] ?? $info['url'] ?? '');
        }

        foreach (array_slice($candidates, 0, 5) as $imgUrl) {
            if ($imgUrl === '') {
                continue;
            }
            [$img, $type, $c] = $this->http($imgUrl, 25);
            if ($c === 200 && $img !== '' && str_starts_with($type, 'image/')) {
                return $img;
            }
        }
        return '';
    }

    /** Ảnh CC từ Openverse (Flickr, museums, …). */
    private function fromOpenverse(string $query): string
    {
        $api = 'https://api.openverse.org/v1/images/?page_size=6&aspect_ratio=wide'
            . '&q=' . rawurlencode($query);

        [$body, , $code] = $this->http($api, 20);
        if ($code !== 200 || $body === '') {
            return '';
        }
        $data = json_decode($body, true);
        foreach (array_slice((array) ($data['results'] ?? []), 0, 8) as $item) {
            $haystack = ($item['title'] ?? '') . ' ' . implode(' ', (array) ($item['tags'] ?? []));
            if (!$this->relevant($query, (string) $haystack)) {
                continue;
            }
            $imgUrl = (string) ($item['url'] ?? '');
            if ($imgUrl === '') {
                continue;
            }
            [$img, $type, $c] = $this->http($imgUrl, 25);
            if ($c === 200 && $img !== '' && str_starts_with($type, 'image/')) {
                return $img;
            }
        }
        return '';
    }

    /** Các biến thể từ khoá từ dài tới ngắn, dùng để thử lần lượt. */
    private function queryLadder(string $query): array
    {
        $words = $this->keywords($query);
        $out = [];
        if ($query !== trim($query) || true) {
            $out[] = $query;
        }
        foreach ([4, 3, 2, 1] as $n) {
            $q = implode(' ', array_slice($words, 0, $n));
            if ($q !== '' && !in_array($q, $out, true)) {
                $out[] = $q;
            }
        }
        return array_slice($out, 0, 4);
    }

    /** Bỏ từ nối và từ mô tả phong cách, giữ lại danh từ mang nghĩa. */
    private function keywords(string $query): array
    {
        $stop = ['a', 'an', 'the', 'of', 'with', 'and', 'or', 'in', 'on', 'at', 'to', 'for', 'from',
                 'by', 'as', 'is', 'are', 'be', 'close', 'up', 'very', 'professional', 'photograph',
                 'photo', 'photography', 'image', 'images', 'high', 'detail', 'detailed', 'lighting',
                 'light', 'lit', 'scene', 'view', 'shot', 'cinematic', 'shallow', 'depth', 'field',
                 'no', 'text', 'watermark', 'editorial', 'modern', 'variation', 'sunrise'];
        $words = preg_split('~[^\p{L}\p{N}]+~u', mb_strtolower($query)) ?: [];
        $keep = [];
        foreach ($words as $w) {
            if ($w === '' || in_array($w, $stop, true) || mb_strlen($w) < 3) {
                continue;
            }
            $keep[] = $w;
        }
        return $keep;
    }

    /* =========================================================
       Lưu & chuẩn hoá
       ========================================================= */

    private function store(string $key, string $bytes): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'sldimg');
        if ($tmp === false) {
            return '';
        }
        file_put_contents($tmp, $bytes);

        $info = @getimagesize($tmp);
        if ($info === false) {
            @unlink($tmp);
            return '';
        }

        $src = match ($info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($tmp),
            IMAGETYPE_PNG  => @imagecreatefrompng($tmp),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($tmp) : false,
            IMAGETYPE_GIF  => @imagecreatefromgif($tmp),
            default        => false,
        };
        if ($src === false) {
            // Không giải mã được nhưng vẫn là JPEG hợp lệ thì dùng nguyên bản.
            @unlink($tmp);
            if ($info[2] === IMAGETYPE_JPEG && strlen($bytes) > 4096) {
                file_put_contents(self::DIR . '/' . $key . '.jpg', $bytes);
                return $key . '.jpg';
            }
            return '';
        }

        $dstW = 1600;
        $dstH = 900;
        $sw = imagesx($src);
        $sh = imagesy($src);

        // Cắt giữa theo tỉ lệ 16:9 rồi thu về 1600x900
        $targetRatio = $dstW / $dstH;
        $srcRatio = $sw / max(1, $sh);
        if ($srcRatio > $targetRatio) {
            $cropH = $sh;
            $cropW = (int) round($sh * $targetRatio);
        } else {
            $cropW = $sw;
            $cropH = (int) round($sw / $targetRatio);
        }
        // Lùi vào 4% mỗi cạnh: bỏ watermark ở góc của nguồn ảnh miễn phí.
        $inset = (int) round(min($cropW, $cropH) * 0.04);
        $cropW -= $inset * 2;
        $cropH -= $inset * 2;
        $sx = (int) max(0, ($sw - $cropW) / 2);
        $sy = (int) max(0, ($sh - $cropH) / 2);

        $dst = imagecreatetruecolor($dstW, $dstH);
        imagecopyresampled($dst, $src, 0, 0, $sx, $sy, $dstW, $dstH, $cropW, $cropH);

        $path = self::DIR . '/' . $key . '.jpg';
        $ok = imagejpeg($dst, $path, 84);

        imagedestroy($dst);
        imagedestroy($src);
        @unlink($tmp);

        if (!$ok || !is_file($path)) {
            return '';
        }
        @chmod($path, 0644);
        return $key . '.jpg';
    }

    /** Header chung: gửi Bearer token nếu có API key. */
    private function headers(): array
    {
        $h = ['Accept: image/jpeg,image/png,image/*;q=0.8'];
        if ($this->apiKey !== '') {
            $h[] = 'Authorization: Bearer ' . $this->apiKey;
        }
        return $h;
    }

    /** GET một URL, trả về [body, contentType, httpCode]. */
    private function http(string $url, int $timeout): array
    {
        $ch = curl_init($url);
        $body = '';
        curl_setopt_array($ch, [
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 4,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => 12,
            CURLOPT_USERAGENT      => self::UA,
            CURLOPT_ENCODING       => '',
            CURLOPT_HTTPHEADER     => $this->headers(),
            CURLOPT_NOPROGRESS     => false,
            CURLOPT_PROGRESSFUNCTION => function ($c, $total, $now) {
                return $now > self::MAX_BYTES ? 1 : 0;
            },
            CURLOPT_WRITEFUNCTION  => function ($c, $chunk) use (&$body) {
                $body .= $chunk;
                return strlen($chunk);
            },
        ]);
        curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $type = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        curl_close($ch);

        return [$body, $type, $code];
    }
}
