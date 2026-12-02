<?php

/**
 * Cầu nối tới DMOJ judge-server (https://github.com/DMOJ/judge-server).
 *
 * Kiến trúc DMOJ gồm 2 phần:
 *   1. judge-server (Python) — nhận bài qua TCP, chấm trong sandbox, trả kết quả
 *   2. site (Django)         — giao diện web, database, quản lý bài/đề
 *
 * Hub không tự viết lại phần chấm. Có 2 chế độ kết nối:
 *   - 'site'  : gọi REST/JSON tới DMOJ site (khuyến nghị khi chạy DMOJ site đầy đủ)
 *   - 'local' : gọi thẳng judge bằng CLI  (dmoj judge ...) cho môi trường nhỏ
 *
 * Cấu hình qua biến môi trường:
 *   DMOJ_MODE        = site | local        (mặc định local)
 *   DMOJ_SITE_URL    = https://judge.truong.edu.vn
 *   DMOJ_API_TOKEN   = token do DMOJ site cấp
 *   DMOJ_JUDGE_BIN   = /srv/dmoj/judge-server/venv/bin/dmoj
 *   DMOJ_PROBLEM_DIR = storage/dmoj/problems
 */
class DmojService
{
    private const LANGS = [
        'PY3'  => 'Python 3',
        'CPP17'=> 'C++ 17',
        'C11'  => 'C 11',
        'JAVA8'=> 'Java 8',
    ];

    public static function languages(): array
    {
        return self::LANGS;
    }

    public function mode(): string
    {
        return getenv('DMOJ_MODE') ?: 'local';
    }

    public function judgeBin(): string
    {
        return getenv('DMOJ_JUDGE_BIN') ?: '/srv/dmoj/judge-server/venv/bin/dmoj-cli';
    }

    public function configPath(): string
    {
        return getenv('DMOJ_CONFIG') ?: '/srv/dmoj/judge.yml';
    }

    public function problemDir(): string
    {
        $dir = getenv('DMOJ_PROBLEM_DIR') ?: __DIR__ . '/../storage/dmoj/problems';
        return rtrim($dir, '/');
    }

    /** Judge-server đã cài và gọi được chưa. */
    public function available(): bool
    {
        if ($this->mode() === 'site') {
            return $this->siteAvailable();
        }
        return is_executable($this->judgeBin());
    }

    public function info(): array
    {
        $mode = $this->mode();
        $info = [
            'mode'        => $mode,
            'judge_bin'   => $this->judgeBin(),
            'problem_dir' => $this->problemDir(),
            'installed'   => false,
            'version'     => null,
            'problems'    => 0,
            'site_url'    => getenv('DMOJ_SITE_URL') ?: '',
        ];

        if (is_executable($this->judgeBin())) {
            $info['installed'] = true;
            $out = [];
            @exec(escapeshellcmd($this->judgeBin()) . ' --version 2>&1', $out);
            $info['version'] = trim(implode(' ', array_slice($out, 0, 2)));
        }

        if (is_dir($this->problemDir())) {
            $info['problems'] = count(glob($this->problemDir() . '/*', GLOB_ONLYDIR) ?: []);
        }

        // Trạng thái kết nối site
        if ($mode === 'site') {
            $info['site_ok'] = $this->siteAvailable();
        }

        return $info;
    }

    /* =========================================================
       Chấm bài
       ========================================================= */

    /**
     * Chấm một lần nộp.
     * @return array{verdict:string, points:float, time_ms:int, memory_kb:int, cases:array, raw:string}
     */
    public function judge(string $code, string $source, string $language, string $author): array
    {
        $language = strtoupper($language);
        if (!isset(self::LANGS[$language])) {
            throw new RuntimeException('Ngôn ngữ không hỗ trợ.');
        }

        return $this->mode() === 'site'
            ? $this->judgeViaSite($code, $source, $language, $author)
            : $this->judgeLocally($code, $source, $language, $author);
    }

    /**
     * Chạy judge cục bộ: ghi code ra tệp tạm, gọi `dmoj judge <problem> <file>`,
     * đọc output JSON/`--json` của judge.
     */
    private function judgeLocally(string $code, string $source, string $language, string $author): array
    {
        if (!$this->available()) {
            throw new RuntimeException(
                'DMOJ judge-server chưa cài. Xem docs/README.md mục "Cài DMOJ".'
            );
        }

        $problemPath = $this->problemDir() . '/' . $code;
        if (!is_dir($problemPath)) {
            throw new RuntimeException('Không tìm thấy bộ test của bài ' . $code . ' trên máy chủ judge.');
        }

        $extension = ['PY3' => 'py', 'CPP17' => 'cpp', 'C11' => 'c', 'JAVA8' => 'java'][$language];
        $tmpDir = sys_get_temp_dir() . '/dmoj_' . bin2hex(random_bytes(6));
        if (!mkdir($tmpDir, 0777, true) && !is_dir($tmpDir)) {
            throw new RuntimeException('Không tạo được thư mục tạm.');
        }
        @chmod($tmpDir, 0777);

        $sourceFile = $tmpDir . '/submission.' . $extension;
        file_put_contents($sourceFile, $source);
        @chmod($sourceFile, 0666);

        // dmoj-cli submit <problem> <lang> <file> — chấm cục bộ, không cần site
        $cmd = sprintf(
            'timeout 90 %s -c %s -e %s --no-ansi submit %s %s %s 2>&1',
            escapeshellcmd($this->judgeBin()),
            escapeshellarg($this->configPath()),
            escapeshellarg($this->executorFor($language)),
            escapeshellarg($code),
            escapeshellarg($language),
            escapeshellarg($sourceFile)
        );

        $started  = microtime(true);
        $output   = [];
        $exitCode = 0;
        @exec($cmd, $output, $exitCode);
        $elapsed = (int) round((microtime(true) - $started) * 1000);

        $this->cleanup($tmpDir);
        $raw = trim(implode("\n", $output));

        return $this->parseCliOutput($raw, $elapsed, $exitCode);
    }

    /** DMOJ dùng tên executor khác tên ngôn ngữ ở vài chỗ. */
    private function executorFor(string $language): string
    {
        return match ($language) {
            'PY3'   => 'PY3',
            'CPP17' => 'CPP17',
            'C11'   => 'C11',
            'JAVA8' => 'JAVA8',
            default => $language,
        };
    }

    /** Đọc output của `dmoj-cli submit` thành cấu trúc thống nhất. */
    private function parseCliOutput(string $raw, int $elapsed, int $exitCode): array
    {
        $cases   = [];
        $verdict = 'IE';
        $best    = 0;
        $maxTime = 0;
        $maxMem  = 0;

        // "Test case  4 AC [0.019s (0.024s wall) | 10432kb | 149 switches]"
        if (preg_match_all(
            '/Test case\s+(\d+)\s+(AC|WA|TLE|MLE|RTE|OLE|IR|IE|CE)\s+\[([\d.]+)s[^|]*\|\s*(\d+)kb/i',
            $raw,
            $m,
            PREG_SET_ORDER
        )) {
            foreach ($m as $row) {
                $cases[] = [
                    'case'    => (int) $row[1],
                    'verdict' => strtoupper($row[2]),
                    'time'    => (float) $row[3],
                    'memory'  => (int) $row[4],
                ];
                $maxTime = max($maxTime, (float) $row[3]);
                $maxMem  = max($maxMem, (int) $row[4]);
            }
        }

        // Không có "Test case" → lỗi compile / internal
        if (!$cases) {
            if (stripos($raw, 'Compile Error') !== false || stripos($raw, 'compilation') !== false) {
                $verdict = 'CE';
            } elseif (stripos($raw, 'Unhandled exception') !== false
                   || stripos($raw, 'Traceback') !== false) {
                $verdict = 'IE';
            } elseif ($exitCode === 124) {
                $verdict = 'TLE';
            }
        } else {
            $priority = ['IE' => 6, 'CE' => 5, 'RTE' => 4, 'TLE' => 3, 'MLE' => 2, 'OLE' => 2, 'WA' => 1, 'AC' => 0];
            $verdict = 'AC';
            $acCount = 0;
            foreach ($cases as $case) {
                $v = $case['verdict'];
                if ($v === 'AC') {
                    $acCount++;
                }
                if (($priority[$v] ?? 9) > ($priority[$verdict] ?? 0)) {
                    $verdict = $v;
                }
            }
            $best = count($cases) > 0 ? round($acCount / count($cases) * 100, 2) : 0;
        }

        return [
            'verdict'   => $verdict,
            'points'    => $best,
            'time_ms'   => (int) round($maxTime * 1000) ?: $elapsed,
            'memory_kb' => $maxMem,
            'cases'     => $cases,
            'raw'       => mb_substr($raw, 0, 4000),
        ];
    }

    /** Gọi DMOJ site qua API JSON (khi chạy DMOJ site đầy đủ). */
    private function judgeViaSite(string $code, string $source, string $language, string $author): array
    {
        $base  = rtrim((string) (getenv('DMOJ_SITE_URL') ?: ''), '/');
        $token = (string) (getenv('DMOJ_API_TOKEN') ?: '');

        if ($base === '' || $token === '') {
            throw new RuntimeException('Chưa cấu hình DMOJ_SITE_URL / DMOJ_API_TOKEN.');
        }

        $payload = json_encode([
            'problem'  => $code,
            'language' => $language,
            'source'   => $source,
            'author'   => $author,
        ], JSON_UNESCAPED_UNICODE);

        $ch = curl_init($base . '/api/submit');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_TIMEOUT        => 90,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $token,
            ],
        ]);
        $response = curl_exec($ch);
        $status   = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if (!is_string($response) || $status >= 400) {
            throw new RuntimeException('DMOJ site từ chối bài nộp (HTTP ' . $status . ').');
        }

        $data = json_decode($response, true);
        if (!is_array($data)) {
            throw new RuntimeException('Phản hồi DMOJ site không hợp lệ.');
        }

        return [
            'verdict'   => strtoupper((string) ($data['result'] ?? 'IE')),
            'points'    => (float) ($data['points'] ?? 0),
            'time_ms'   => (int) ($data['time'] ?? 0),
            'memory_kb' => (int) ($data['memory'] ?? 0),
            'cases'     => $data['cases'] ?? [],
            'raw'       => $response,
        ];
    }

    private function siteAvailable(): bool
    {
        $base = (string) (getenv('DMOJ_SITE_URL') ?: '');
        if ($base === '') {
            return false;
        }

        $ch = curl_init(rtrim($base, '/') . '/api/ping');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 5,
            CURLOPT_CONNECTTIMEOUT => 3,
        ]);
        curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return $status >= 200 && $status < 400;
    }

    private function cleanup(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $file) {
            if ($file !== '.' && $file !== '..') {
                @unlink($dir . '/' . $file);
            }
        }
        @rmdir($dir);
    }
}
