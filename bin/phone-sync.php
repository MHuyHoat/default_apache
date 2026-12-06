<?php
/**
 * CLI: đẩy danh sách công việc sang phone-site.
 *
 *   php bin/phone-sync.php               # upsert thường (mỗi 2 phút)
 *   php bin/phone-sync.php --snapshot    # thay toàn bộ danh sách
 *   php bin/phone-sync.php --test        # kiểm tra cấu hình, không gửi
 *   php bin/phone-sync.php --pull        # chỉ đọc log gửi từ điện thoại
 *
 * Chạy bởi bin/phone-sync.sh hoặc systemd timer mẫu trong phone-site/deploy/.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Chỉ chạy bằng CLI.\n");
    exit(1);
}

$ROOT = dirname(__DIR__);

// Giống index.php: mọi mốc thời gian hiển thị/log theo giờ Việt Nam.
date_default_timezone_set(getenv('APP_TZ') ?: 'Asia/Ho_Chi_Minh');

require $ROOT . '/vendor/autoload.php';
require $ROOT . '/helpers/Env.php';
Env::load($ROOT . '/.env');

require $ROOT . '/config/Database.php';
require $ROOT . '/service/Task/PhoneSyncClient.php';

$logDir = $ROOT . '/storage/logs';
if (!is_dir($logDir)) {
    @mkdir($logDir, 0775, true);
}
$logFile = $logDir . '/phone-sync.log';

$log = static function (string $line) use ($logFile): void {
    $stamp = date('Y-m-d H:i:s');
    $text  = '[' . $stamp . '] ' . $line . PHP_EOL;
    echo $text;
    @file_put_contents($logFile, $text, FILE_APPEND | LOCK_EX);
};

$args     = $argv ?? [];
$snapshot = in_array('--snapshot', $args, true);
$dryTest  = in_array('--test', $args, true);
$pullOnly = in_array('--pull', $args, true);

$client = new PhoneSyncClient();

if (!$client->configured()) {
    $log('Bỏ qua: PHONE_SYNC_URL / PHONE_SYNC_SECRET chưa cấu hình trong .env.');
    exit(0);
}

if ($dryTest) {
    $log($client->summary());
    exit(0);
}

if ($pullOnly) {
    $res = $client->pullNotifications(date('c', time() - 86400));
    if (!$res['ok']) {
        $log('pull thất bại: ' . $res['error']);
        exit(2);
    }
    $log(sprintf('pull ok: %d notification trong 24 giờ', count($res['notifications'])));
    foreach (array_slice($res['notifications'], -20) as $n) {
        $log(sprintf('  - task=%s %s %s [%s] %s',
            $n['task_id'] ?? '?', $n['channel'] ?? '?', $n['status'] ?? '?',
            $n['target'] ?? '', $n['detail'] ?? ''));
    }
    exit(0);
}

$result = $client->push([], $snapshot ? true : null);

if (!$result['ok']) {
    $log('sync THẤT BẠI (HTTP ' . $result['status'] . '): ' . $result['error']);
    if ($result['body'] !== '') {
        $log('  body: ' . substr($result['body'], 0, 500));
    }
    exit(2);
}

$data = json_decode($result['body'], true) ?: [];
$log(sprintf(
    'sync ok: upserted=%d removed=%d imported_marks=%d total=%d snapshot=%s',
    $data['upserted'] ?? 0,
    $data['removed'] ?? 0,
    $data['imported_marks'] ?? 0,
    $data['total_tasks'] ?? 0,
    $snapshot ? 'có' : 'không'
));
exit(0);
