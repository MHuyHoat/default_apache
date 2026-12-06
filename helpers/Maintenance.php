<?php

/**
 * Chế độ bảo trì + tự chuyển hướng khi hub gặp lỗi.
 *
 * Ba tầng phối hợp (xem docs/MAINTENANCE.md):
 *   1) TẦNG APP (tệp này) — quyết định có chuyển hướng hay không, cho admin
 *      bypass, trả JSON cho /api/*, chống vòng lặp.
 *   2) TẦNG SCRIPT — bin/maintenance.sh bật/tắt nhanh bằng cách tạo/xoá cờ.
 *   3) TẦNG CLOUDFLARE — Custom Error Page 5xx trỏ về baotri (chỉ tầng này
 *      hoạt động khi PHP/Apache chết hẳn).
 *
 * KHÔNG redirect 404: link gõ sai không phải "site sập"; redirect 404 sẽ khiến
 * Google đánh dấu cả site lỗi và học sinh tưởng mất toàn bộ nội dung.
 */
final class Maintenance
{
    /** Tên cookie cho phép bỏ qua bảo trì (chỉ admin đã đăng nhập). */
    public const BYPASS_COOKIE = 'hub_maint_bypass';

    /** Thời gian sống của cờ bảo trì cưỡng bức (giây). */
    private const FLAG_MAX_AGE = 24 * 3600;

    /** Đang ở chế độ bảo trì chủ động? (cờ tệp hoặc env) */
    public static function isForced(): bool
    {
        if (self::flagActive()) {
            return true;
        }
        $env = strtolower(trim((string) getenv('MAINTENANCE_MODE')));
        return in_array($env, ['1', 'true', 'yes', 'on'], true);
    }

    /** Có chuyển hướng khi gặp lỗi runtime (exception) không? Mặc định CÓ. */
    public static function redirectOnError(): bool
    {
        $v = strtolower(trim((string) getenv('MAINTENANCE_REDIRECT_ON_ERROR')));
        if ($v === '') {
            return true;
        }
        return !in_array($v, ['0', 'false', 'no', 'off'], true);
    }

    /**
     * URL trang bảo trì. Thứ tự: MAINTENANCE_URL → MAINTENANCE_DEFAULT_URL →
     * (rỗng = dùng trang /baotri.html nội bộ nếu có).
     */
    public static function url(): string
    {
        $url = trim((string) getenv('MAINTENANCE_URL'));
        if ($url === '') {
            $url = trim((string) getenv('MAINTENANCE_DEFAULT_URL'));
        }
        if ($url === '') {
            $url = 'https://baotri.maihuyhoat.io.vn';
        }
        return rtrim($url, '/');
    }

    /** Đường dẫn tệp cờ bảo trì. */
    private static function flagPath(): string
    {
        $p = trim((string) getenv('MAINTENANCE_FLAG'));
        if ($p === '') {
            $p = dirname(__DIR__) . '/storage/maintenance.flag';
        }
        return $p;
    }

    /** Kiểm tra cờ bảo trì thủ công (tệp) còn hiệu lực. */
    private static function flagActive(): bool
    {
        $path = self::flagPath();
        if (!is_file($path)) {
            return false;
        }
        $raw = @file_get_contents($path);
        if ($raw === false) {
            return false;
        }
        $raw = trim($raw);
        // Nội dung rỗng hoặc "1" → bảo trì vô thời hạn.
        if ($raw === '' || $raw === '1') {
            return true;
        }
        $until = strtotime($raw);
        if ($until === false) {
            return true; // tệp tồn tại nhưng không parse được → coi như bật
        }
        if ($until < time()) {
            @unlink($path); // tự hết hạn
            return false;
        }
        if ($until - time() > self::FLAG_MAX_AGE) {
            return true; // vẫn còn hạn
        }
        return true;
    }

    /**
     * Bật bảo trì trong N giây (0 = vô thời hạn). Dùng bởi bin/maintenance.sh.
     */
    public static function enable(int $seconds = 0): bool
    {
        $path = self::flagPath();
        $dir  = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return false;
        }
        $body = $seconds > 0 ? date('c', time() + $seconds) : '1';
        return @file_put_contents($path, $body . PHP_EOL, LOCK_EX) !== false;
    }

    /** Tắt bảo trì. */
    public static function disable(): bool
    {
        $path = self::flagPath();
        return !is_file($path) || @unlink($path);
    }

    /* ============================================================
       Bypass
       ============================================================ */

    /** IP hiện tại có nằm trong allowlist không. */
    public static function ipAllowed(): bool
    {
        $list = trim((string) getenv('MAINTENANCE_ALLOW_IPS'));
        if ($list === '') {
            return false;
        }
        $ip = self::clientIp();
        foreach (explode(',', $list) as $item) {
            $item = trim($item);
            if ($item === '') {
                continue;
            }
            // Hỗ trợ CIDR /8 /16 /24 đơn giản.
            if (str_contains($item, '/')) {
                if (self::ipInCidr($ip, $item)) {
                    return true;
                }
                continue;
            }
            if ($ip === $item) {
                return true;
            }
        }
        return false;
    }

    /** Người dùng hiện tại có được bỏ qua bảo trì không.
     *
     * Bypass = admin đã đăng nhập (phiên giáo viên) HOẶC IP trong allowlist
     * HOẶC cookie bí mật khớp MAINTENANCE_BYPASS_SECRET.
     */
    public static function canBypass(): bool
    {
        if (self::ipAllowed()) {
            return true;
        }
        // Phiên giáo viên (không cần nạp Security để tránh vòng require).
        if (!empty($_SESSION['user']['role']) && $_SESSION['user']['role'] === 'teacher') {
            return true;
        }
        if (!empty($_SESSION['role']) && $_SESSION['role'] === 'teacher') {
            return true;
        }
        return self::cookieValid();
    }

    /** Cookie bypass có hợp lệ (so sánh constant-time với secret). */
    public static function cookieValid(): bool
    {
        $secret = trim((string) getenv('MAINTENANCE_BYPASS_SECRET'));
        if ($secret === '') {
            return false;
        }
        $got = (string) ($_COOKIE[self::BYPASS_COOKIE] ?? '');
        if ($got === '') {
            return false;
        }
        // Token = sha256(secret) — không lộ secret trong cookie.
        $want = hash('sha256', $secret);
        return hash_equals($want, $got);
    }

    /* ============================================================
       Quyết định chuyển hướng
       ============================================================ */

    /** Request hiện tại là API JSON? (không redirect, trả JSON 503). */
    public static function isApiPath(string $path): bool
    {
        return str_starts_with($path, '/api/');
    }

    /** Request hiện tại có được miễn bảo trì? (/admin, /login, asset tĩnh). */
    public static function isExemptPath(string $path): bool
    {
        if ($path === '/baotri' || str_starts_with($path, '/baotri')) {
            return true;
        }
        if (str_starts_with($path, '/admin')) {
            return true;
        }
        if ($path === '/login' || $path === '/healthz') {
            return true;
        }
        // Tài nguyên tĩnh để trang bảo trì/404 vẫn hiển thị được.
        foreach (['/assets/', '/storage/cv/', '/favicon'] as $prefix) {
            if (str_starts_with($path, $prefix)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Chuyển hướng sang trang bảo trì.
     *
     * Chống vòng lặp: nếu request đã có dấu hiệu đến từ baotri (Referer cùng
     * host baotri) hoặc đã redirect 1 lần trong phiên, chỉ trả 503 kèm thông
     * báo thay vì redirect tiếp.
     */
    public static function redirectToMaintenance(string $path, string $reason = 'maintenance'): never
    {
        $plan = self::plan($path, $reason);

        switch ($plan['action']) {
            case 'json':
                self::respondJSON($reason);
                // respondJSON() không trả về (never).
            case 'fallback':
                self::respondFallback($reason);
                // respondFallback() không trả về (never).
        }

        header('Retry-After: 300');
        header('Cache-Control: no-store');
        header('Location: ' . $plan['url'], true, 302);
        exit;
    }

    /**
     * Quyết định hành động mà KHÔNG gửi header/exit — để test được logic thuần.
     *
     * @return array{action:string,url:string,hops:int,loop:bool}
     */
    public static function plan(string $path, string $reason = 'maintenance'): array
    {
        $url = self::url();

        // API luôn trả JSON: redirect sẽ khiến fetch().json() của frontend vỡ.
        if (self::isApiPath($path)) {
            return ['action' => 'json', 'url' => $url, 'hops' => 0, 'loop' => false];
        }

        $hops = (int) ($_SESSION['__maint_hops'] ?? 0) + 1;

        $selfHost  = (string) ($_SERVER['HTTP_HOST'] ?? '');
        $maintHost = (string) parse_url($url, PHP_URL_HOST);
        $refHost   = '';
        if (!empty($_SERVER['HTTP_REFERER'])) {
            $refHost = (string) parse_url((string) $_SERVER['HTTP_REFERER'], PHP_URL_HOST);
        }

        // Chống vòng lặp: quá 2 lần, hoặc đang đứng ở chính host bảo trì,
        // hoặc request này được chuyển tới TỪ host bảo trì.
        $loopRisk = $hops > 2
            || ($maintHost !== '' && $selfHost !== '' && $selfHost === $maintHost)
            || ($refHost !== '' && $maintHost !== '' && $refHost === $maintHost);

        if ($loopRisk) {
            return ['action' => 'fallback', 'url' => $url, 'hops' => $hops, 'loop' => true];
        }
        return ['action' => 'redirect', 'url' => $url, 'hops' => $hops, 'loop' => false];
    }

    /** Trả JSON 503 cho API. */
    private static function respondJSON(string $reason): never
    {
        http_response_code(503);
        header('Content-Type: application/json; charset=utf-8');
        header('Retry-After: 300');
        header('Cache-Control: no-store');
        echo json_encode([
            'ok'      => false,
            'error'   => 'Hệ thống đang bảo trì. Vui lòng thử lại sau ít phút.',
            'reason'  => $reason,
            'maintenance_url' => self::url(),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    /** Trang HTML tối giản khi không thể redirect (chống vòng lặp). */
    private static function respondFallback(string $reason): never
    {
        http_response_code(503);
        header('Retry-After: 300');
        header('Cache-Control: no-store');
        header('Content-Type: text/html; charset=utf-8');
        $url = htmlspecialchars(self::url(), ENT_QUOTES, 'UTF-8');
        $msg = $reason === 'error'
            ? 'Hub đang gặp sự cố tạm thời.'
            : 'Hub đang bảo trì.';
        echo <<<HTML
<!DOCTYPE html>
<html lang="vi"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>{$msg}</title>
<style>body{margin:0;min-height:100dvh;display:grid;place-items:center;
font:16px/1.6 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Arial,sans-serif;
background:#f6f7fb;color:#0f172a;padding:24px;text-align:center}
h1{font-size:1.3rem;margin:0 0 8px}p{color:#52607a;margin:0 0 20px}
a{display:inline-block;padding:11px 20px;border-radius:10px;background:#4f46e5;
color:#fff;text-decoration:none;font-weight:600}</style></head>
<body><div><h1>{$msg}</h1>
<p>Vui lòng quay lại sau ít phút.</p>
<a href="{$url}" rel="noopener">Trang thông tin bảo trì</a></div></body></html>
HTML;
        exit;
    }

    /* ============================================================
       Tiện ích
       ============================================================ */

    /** IP thật của client (sau Cloudflare). */
    public static function clientIp(): string
    {
        foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP'] as $key) {
            if (!empty($_SERVER[$key])) {
                $first = trim(explode(',', (string) $_SERVER[$key])[0]);
                if ($first !== '') {
                    return $first;
                }
            }
        }
        return (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    }

    /** Kiểm tra IP có nằm trong dải CIDR (IPv4). */
    private static function ipInCidr(string $ip, string $cidr): bool
    {
        [$subnet, $bitsStr] = array_pad(explode('/', $cidr, 2), 2, '32');
        $bits = (int) $bitsStr;
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false
            || filter_var($subnet, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            return false;
        }
        if ($bits < 0 || $bits > 32) {
            return false;
        }
        $mask = $bits === 0 ? 0 : (0xFFFFFFFF << (32 - $bits)) & 0xFFFFFFFF;
        return (ip2long($ip) & $mask) === (ip2long($subnet) & $mask);
    }

    /** Gỡ cookie/đánh dấu vòng lặp sau khi trang tải thành công. */
    public static function clearLoopMark(): void
    {
        unset($_SESSION['__maint_hops']);
    }
}
