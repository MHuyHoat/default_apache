<?php
/**
 * Kiểm thử helpers/Maintenance.php (không cần DB, không cần Apache).
 *
 *   php tests/maintenance.test.php
 *
 * Các case mã hoá hành vi đã chốt:
 *   - bật/tắt bằng cờ tệp; cờ có hạn tự hết hạn
 *   - MAINTENANCE_MODE=1 cũng bật
 *   - /api/* trả JSON 503, KHÔNG redirect
 *   - /admin, /login, /assets/* được miễn
 *   - admin đã đăng nhập / IP allowlist / cookie bypass được miễn
 *   - chống vòng lặp: sau 2 lần thì trả 503 thay vì redirect tiếp
 */

declare(strict_types=1);

require_once __DIR__ . '/../helpers/Maintenance.php';

$fail = 0;
$pass = 0;

function check(string $name, bool $cond, string $detail = ''): void
{
    global $fail, $pass;
    if ($cond) {
        $pass++;
        echo "  ok   {$name}\n";
    } else {
        $fail++;
        echo "  FAIL {$name}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
    }
}

function reset_state(): void
{
    $_COOKIE = [];
    $_SESSION = [];
    putenv('MAINTENANCE_MODE');
    putenv('MAINTENANCE_ALLOW_IPS');
    putenv('MAINTENANCE_BYPASS_SECRET');
    putenv('MAINTENANCE_REDIRECT_ON_ERROR');
    Maintenance::disable();
}

function tmpflag(): string
{
    $p = sys_get_temp_dir() . '/hub-maint-test-' . getmypid() . '.flag';
    putenv('MAINTENANCE_FLAG=' . $p);
    @unlink($p);
    return $p;
}

/* ---------------- Cờ tệp ---------------- */

reset_state();
$flag = tmpflag();

check('mặc định TẮT', Maintenance::isForced() === false);

Maintenance::enable();
check('enable() → bật', Maintenance::isForced() === true);
check('tệp cờ tồn tại', is_file($flag));

Maintenance::disable();
check('disable() → tắt', Maintenance::isForced() === false);
check('tệp cờ đã xoá', !is_file($flag));

// Cờ có hạn còn hiệu lực
Maintenance::enable(3600);
check('cờ hạn 1h → bật', Maintenance::isForced() === true);
$body = trim((string) file_get_contents($flag));
check('nội dung là mốc ISO', (bool) strtotime($body), "body={$body}");

// Cờ đã hết hạn → tự tắt và xoá tệp
file_put_contents($flag, date('c', time() - 60) . "\n");
check('cờ hết hạn → tắt', Maintenance::isForced() === false);
check('tệp hết hạn bị xoá', !is_file($flag));

/* ---------------- Env ---------------- */

reset_state();
tmpflag();
putenv('MAINTENANCE_MODE=1');
check('MAINTENANCE_MODE=1 → bật', Maintenance::isForced() === true);
putenv('MAINTENANCE_MODE=0');
check('MAINTENANCE_MODE=0 → tắt', Maintenance::isForced() === false);
putenv('MAINTENANCE_MODE');

/* ---------------- URL ---------------- */

reset_state();
putenv('MAINTENANCE_URL');
putenv('MAINTENANCE_DEFAULT_URL');
check('URL mặc định là baotri', Maintenance::url() === 'https://baotri.maihuyhoat.io.vn');

putenv('MAINTENANCE_URL=https://baotri.maihuyhoat.io.vn/');
check('URL bỏ dấu / cuối', Maintenance::url() === 'https://baotri.maihuyhoat.io.vn');

/* ---------------- Phân loại path ---------------- */

check('/api/* là API', Maintenance::isApiPath('/api/ai/chat') === true);
check('/ai không phải API', Maintenance::isApiPath('/ai') === false);

foreach (['/admin', '/admin/tasks', '/login', '/healthz', '/assets/css/hub.css',
          '/storage/cv/x.pdf', '/baotri'] as $p) {
    check("miễn: {$p}", Maintenance::isExemptPath($p) === true);
}
foreach (['/', '/blog', '/ky-thi/1', '/api/ai/chat'] as $p) {
    check("không miễn: {$p}", Maintenance::isExemptPath($p) === false);
}

/* ---------------- Bypass ---------------- */

reset_state();
tmpflag();

// IP allowlist
putenv('MAINTENANCE_ALLOW_IPS=203.0.113.7');
$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
check('IP trong allowlist → bypass', Maintenance::canBypass() === true);

$_SERVER['REMOTE_ADDR'] = '198.51.100.9';
check('IP ngoài allowlist → không bypass', Maintenance::canBypass() === false);

// CIDR
putenv('MAINTENANCE_ALLOW_IPS=10.0.0.0/8');
$_SERVER['REMOTE_ADDR'] = '10.5.6.7';
check('CIDR /8 → bypass', Maintenance::canBypass() === true);
$_SERVER['REMOTE_ADDR'] = '11.5.6.7';
check('ngoài CIDR → không', Maintenance::canBypass() === false);

// Cloudflare header ưu tiên hơn REMOTE_ADDR
$_SERVER['HTTP_CF_CONNECTING_IP'] = '10.1.1.1';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
check('CF-Connecting-IP được dùng', Maintenance::clientIp() === '10.1.1.1');
unset($_SERVER['HTTP_CF_CONNECTING_IP']);

// Cookie bypass
putenv('MAINTENANCE_ALLOW_IPS');
putenv('MAINTENANCE_BYPASS_SECRET=bi-mat-kiem-thu-32-ky-tu-abcdef');
$_SERVER['REMOTE_ADDR'] = '198.51.100.9';
check('không cookie → không bypass', Maintenance::canBypass() === false);

$_COOKIE[Maintenance::BYPASS_COOKIE] = 'sai';
check('cookie sai → không bypass', Maintenance::canBypass() === false);

$_COOKIE[Maintenance::BYPASS_COOKIE] = hash('sha256', 'bi-mat-kiem-thu-32-ky-tu-abcdef');
check('cookie đúng → bypass', Maintenance::canBypass() === true);

// Cookie không được chứa secret thô
check('cookie không chứa secret thô',
    $_COOKIE[Maintenance::BYPASS_COOKIE] !== 'bi-mat-kiem-thu-32-ky-tu-abcdef');

// Phiên giáo viên
reset_state();
tmpflag();
check('chưa đăng nhập → không bypass', Maintenance::canBypass() === false);
$_SESSION['user'] = ['role' => 'teacher'];
check('phiên giáo viên → bypass', Maintenance::canBypass() === true);
$_SESSION['user'] = ['role' => 'student'];
check('phiên học sinh → không bypass', Maintenance::canBypass() === false);

/* ---------------- redirectOnError ---------------- */

reset_state();
putenv('MAINTENANCE_REDIRECT_ON_ERROR');
check('mặc định redirect khi lỗi', Maintenance::redirectOnError() === true);
putenv('MAINTENANCE_REDIRECT_ON_ERROR=0');
check('=0 → không redirect', Maintenance::redirectOnError() === false);
putenv('MAINTENANCE_REDIRECT_ON_ERROR=false');
check('=false → không redirect', Maintenance::redirectOnError() === false);
putenv('MAINTENANCE_REDIRECT_ON_ERROR');

/* ---------------- plan(): quyết định hành động (thuần, test được) ---------------- */

reset_state();
tmpflag();

$_SERVER['HTTP_HOST'] = 'maihuyhoat.io.vn';
unset($_SERVER['HTTP_REFERER']);

$plan = Maintenance::plan('/blog');
check('trang HTML → redirect', $plan['action'] === 'redirect', $plan['action']);
check('redirect tới baotri', $plan['url'] === 'https://baotri.maihuyhoat.io.vn', $plan['url']);

$plan = Maintenance::plan('/api/ai/chat');
check('API → json (không redirect)', $plan['action'] === 'json', $plan['action']);

// hops tăng dần → tới lần thứ 3 thì fallback
$_SESSION = [];
$_SESSION['__maint_hops'] = 0;
$h = [];
for ($i = 0; $i < 3; $i++) {
    $p2 = Maintenance::plan('/blog');
    $h[] = $p2['action'];
    $_SESSION['__maint_hops'] = $p2['hops'];
}
check('hop 1,2 redirect', $h[0] === 'redirect' && $h[1] === 'redirect', implode(',', $h));
check('hop 3 → fallback (chống vòng)', $h[2] === 'fallback', implode(',', $h));

// Đang ở chính host bảo trì → fallback ngay
$_SESSION = [];
$_SERVER['HTTP_HOST'] = 'baotri.maihuyhoat.io.vn';
check('host baotri → fallback', Maintenance::plan('/x')['action'] === 'fallback');

// Request tới TỪ baotri (Referer) → fallback
$_SESSION = [];
$_SERVER['HTTP_HOST'] = 'maihuyhoat.io.vn';
$_SERVER['HTTP_REFERER'] = 'https://baotri.maihuyhoat.io.vn/';
check('referer baotri → fallback', Maintenance::plan('/x')['action'] === 'fallback');
unset($_SERVER['HTTP_REFERER']);

// MAINTENANCE_URL trỏ cùng host với site → fallback (tránh tự redirect mình)
$_SESSION = [];
putenv('MAINTENANCE_URL=https://maihuyhoat.io.vn/baotri');
$_SERVER['HTTP_HOST'] = 'maihuyhoat.io.vn';
check('URL bảo trì cùng host → fallback', Maintenance::plan('/x')['action'] === 'fallback');
putenv('MAINTENANCE_URL');

/* ---------------- Dọn ---------------- */

reset_state();
putenv('MAINTENANCE_FLAG');

echo "\n" . ($pass) . "/" . ($pass + $fail) . " test pass\n";
exit($fail === 0 ? 0 : 1);
