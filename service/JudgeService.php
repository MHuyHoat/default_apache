<?php

require_once __DIR__ . '/../model/ProblemRepository.php';

/**
 * Chấm code Python trong sandbox bubblewrap + prlimit.
 * Không có mạng, filesystem chỉ đọc ngoài thư mục làm việc, giới hạn CPU/RAM/fsize.
 */
class JudgeService
{
    private const BWRAP  = '/usr/bin/bwrap';
    private const PRLIMIT = '/usr/bin/prlimit';
    private const PYTHON  = '/usr/bin/python3';
    private const WORKROOT = __DIR__ . '/../storage/judge';

    /** @var string[] */
    private array $roPaths = ['/usr', '/lib', '/lib64', '/bin', '/sbin', '/etc/alternatives'];

    public function available(): bool
    {
        return is_executable(self::BWRAP)
            && is_executable(self::PRLIMIT)
            && is_executable(self::PYTHON);
    }

    public function problemRepo(): ProblemRepository
    {
        return new ProblemRepository();
    }

    /**
     * @return array{verdict:string,passed:int,total:int,time_ms:int,detail:array,run_id:int}
     */
    public function judge(int $problemId, string $source, string $student = ''): array
    {
        $repo    = $this->problemRepo();
        $problem = $repo->find($problemId);
        if (!$problem) {
            throw new InvalidArgumentException('Không tìm thấy bài toán');
        }

        if (!$this->available()) {
            throw new RuntimeException(
                'Máy chấm chưa sẵn sàng: cần cài bubblewrap và prlimit trên server.'
            );
        }

        if (strlen($source) > 100000) {
            throw new InvalidArgumentException('Source code quá dài (tối đa 100KB)');
        }

        $cases = $repo->testcases($problemId);
        if (!$cases) {
            throw new RuntimeException('Bài toán chưa có test case');
        }

        $workDir = $this->makeWorkDir();
        $runId   = null;

        try {
            file_put_contents($workDir . '/main.py', $source);

            $detail    = [];
            $passed    = 0;
            $totalMs   = 0;
            $verdict   = 'AC';
            $timeLimit = max(1.0, (float) $problem['time_limit']);

            foreach ($cases as $case) {
                $result = $this->runCase($workDir, $case, $timeLimit);
                $totalMs += $result['time_ms'];

                $ok = $result['ok'];
                $passed += $ok ? 1 : 0;

                $caseVerdict = $result['verdict'];
                if (!$ok && $this->worse($caseVerdict, $verdict)) {
                    $verdict = $caseVerdict;
                }

                $detail[] = [
                    'case'      => (int) $case['ordinal'],
                    'sample'    => (int) $case['is_sample'] === 1,
                    'verdict'   => $caseVerdict,
                    'time_ms'   => $result['time_ms'],
                    'input'     => (int) $case['is_sample'] === 1 ? $case['input'] : '(ẩn)',
                    'expected'  => (int) $case['is_sample'] === 1 ? $case['expected'] : '(ẩn)',
                    'actual'    => $result['output'],
                    'error'     => $result['error'],
                ];

                if ($caseVerdict === 'CE') {
                    break;
                }
            }

            $runId = Database::insert('judge_runs', [
                'problem_id' => $problemId,
                'student'    => mb_substr($student, 0, 120),
                'language'   => 'python',
                'source'     => $source,
                'verdict'    => $verdict,
                'passed'     => $passed,
                'total'      => count($cases),
                'time_ms'    => $totalMs,
                'detail'     => json_encode($detail, JSON_UNESCAPED_UNICODE),
            ]);

            return [
                'verdict' => $verdict,
                'passed'  => $passed,
                'total'   => count($cases),
                'time_ms' => $totalMs,
                'detail'  => $detail,
                'run_id'  => $runId,
            ];
        } finally {
            $this->cleanup($workDir);
        }
    }

    private function runCase(string $workDir, array $case, float $timeLimit): array
    {
        $started = microtime(true);

        $cmd = [
            self::PRLIMIT,
            '--as=' . (string) (256 * 1024 * 1024),
            '--cpu=' . (string) max(1, (int) ceil($timeLimit + 1)),
            '--fsize=' . (string) (2 * 1024 * 1024),
            '--nofile=64',
        ];

        $cmd[] = self::BWRAP;

        foreach ($this->roPaths as $path) {
            if (file_exists($path)) {
                $cmd[] = '--ro-bind';
                $cmd[] = $path;
                $cmd[] = $path;
            }
        }

        $cmd = array_merge($cmd, [
            '--dev', '/dev',
            // Apache bị systemd đặt ProtectKernelTunables=yes nên sandbox không
            // thể mount /proc mới. Bind read-only từ host là tương đương về an toàn
            // (không ghi được) và vẫn chạy được trong unit của Apache.
            '--ro-bind', '/proc', '/proc',
            '--tmpfs', '/tmp',
            '--ro-bind', $workDir, '/work',
            // Liệt kê từng namespace thay vì --unshare-all: --unshare-all gồm cả
            // namespace cgroup, thứ mà systemd chặn với Apache (RestrictNamespaces).
            '--unshare-user',
            '--unshare-pid',
            '--unshare-net',
            '--unshare-ipc',
            '--unshare-uts',
            '--die-with-parent',
            '--clearenv',
            '--setenv', 'PATH', '/usr/local/bin:/usr/bin:/bin',
            '--setenv', 'HOME', '/tmp',
            '--setenv', 'PYTHONDONTWRITEBYTECODE', '1',
            '--chdir', '/work',
            self::PYTHON, '-I', '-B', '/work/main.py',
        ]);

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = @proc_open($cmd, $descriptors, $pipes);
        if (!is_resource($process)) {
            return ['ok' => false, 'verdict' => 'RTE', 'time_ms' => 0, 'output' => '', 'error' => 'Không khởi chạy được sandbox'];
        }

        fwrite($pipes[0], (string) $case['input']);
        fclose($pipes[0]);

        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $stdout    = '';
        $stderr    = '';
        $deadline  = microtime(true) + $timeLimit;
        $timedOut  = false;
        $truncated = false;
        $limitOut  = 65536;

        while (true) {
            $status  = proc_get_status($process);
            $stdout .= (string) stream_get_contents($pipes[1]);
            $stderr .= (string) stream_get_contents($pipes[2]);

            if (strlen($stdout) > $limitOut) {
                $stdout    = substr($stdout, 0, $limitOut);
                $truncated = true;
                break;
            }
            if (strlen($stderr) > $limitOut) {
                $stderr = substr($stderr, 0, $limitOut);
            }

            if (!$status['running']) {
                break;
            }
            if (microtime(true) > $deadline) {
                $timedOut = true;
                break;
            }
            usleep(5000);
        }

        if ($timedOut) {
            proc_terminate($process, 9);
        }

        $stdout .= (string) stream_get_contents($pipes[1]);
        $stderr .= (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);

        $elapsedMs = (int) round((microtime(true) - $started) * 1000);

        if ($timedOut || $elapsedMs > ($timeLimit * 1000) + 700) {
            return [
                'ok' => false, 'verdict' => 'TLE', 'time_ms' => $elapsedMs,
                'output' => '', 'error' => 'Quá thời gian cho phép (' . $timeLimit . 's)',
            ];
        }

        if ($truncated) {
            return [
                'ok' => false, 'verdict' => 'OLE', 'time_ms' => $elapsedMs,
                'output' => '', 'error' => 'Xuất quá nhiều dữ liệu',
            ];
        }

        if (trim($stderr) !== '') {
            return [
                'ok' => false, 'verdict' => 'RTE', 'time_ms' => $elapsedMs,
                'output' => $stdout, 'error' => trim($stderr),
            ];
        }

        $ok = $this->normalize($stdout) === $this->normalize((string) $case['expected']);
        return [
            'ok'      => $ok,
            'verdict' => $ok ? 'AC' : 'WA',
            'time_ms' => $elapsedMs,
            'output'  => $stdout,
            'error'   => '',
        ];
    }

    private function normalize(string $text): string
    {
        $lines = preg_split('/\r\n|\r|\n/', $text) ?: [];
        $lines = array_map(fn($l) => rtrim($l, " \t"), $lines);
        while ($lines && trim(end($lines)) === '') {
            array_pop($lines);
        }
        return implode("\n", $lines);
    }

    private function worse(string $candidate, string $current): bool
    {
        $rank = ['AC' => 0, 'WA' => 1, 'PE' => 2, 'OLE' => 3, 'RTE' => 4, 'TLE' => 5, 'CE' => 6];
        return ($rank[$candidate] ?? 9) > ($rank[$current] ?? 0);
    }

    private function makeWorkDir(): string
    {
        if (!is_dir(self::WORKROOT)) {
            mkdir(self::WORKROOT, 0775, true);
        }
        $dir = self::WORKROOT . '/run_' . bin2hex(random_bytes(8));
        mkdir($dir, 0770, true);
        return $dir;
    }

    private function cleanup(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $file) {
            if ($file === '.' || $file === '..') {
                continue;
            }
            $path = $dir . '/' . $file;
            is_dir($path) ? $this->cleanup($path) : @unlink($path);
        }
        @rmdir($dir);
    }
}
