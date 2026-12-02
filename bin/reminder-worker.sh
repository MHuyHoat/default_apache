#!/usr/bin/env bash
# ============================================================
#  Gửi nhắc việc tới hạn (email + Telegram).
#  Chạy bởi systemd timer mỗi phút, hoặc bằng tay:
#     sudo -u www-data bin/reminder-worker.sh
# ============================================================
set -uo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PHP_BIN="${PHP_BIN:-/usr/bin/php}"
LOG="$ROOT/storage/logs/reminder.log"

mkdir -p "$(dirname "$LOG")"

/usr/bin/php -d display_errors=0 -r '
require "'"$ROOT"'/vendor/autoload.php";
require "'"$ROOT"'/helpers/Env.php";
Env::load("'"$ROOT"'/.env");
require "'"$ROOT"'/config/Database.php";
require "'"$ROOT"'/model/TaskRepository.php";
require "'"$ROOT"'/service/Task/Mailer.php";
require "'"$ROOT"'/service/Task/TelegramClient.php";
require "'"$ROOT"'/service/Task/ReminderDispatcher.php";

$d = new ReminderDispatcher();
$r = $d->run(50);
$stamp = date("Y-m-d H:i:s");

if ($r["sent"] > 0 || $r["failed"] > 0) {
    $lines = [$stamp . " sent=" . $r["sent"] . " failed=" . $r["failed"]];
    foreach ($r["details"] as $item) {
        $lines[] = "  - [" . $item["kind"] . "] " . $item["task"]
            . " => " . implode(" | ", $item["channels"]);
    }
    file_put_contents("'"$ROOT"'/storage/logs/reminder.log", implode(PHP_EOL, $lines) . PHP_EOL, FILE_APPEND);
    echo implode(PHP_EOL, $lines) . PHP_EOL;
}
' 2>&1 | tee -a "$LOG"
