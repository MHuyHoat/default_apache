<?php

/**
 * Client Ollama: chat, embeddings, quản lý model, khởi động service.
 * Cấu hình qua biến môi trường OLLAMA_HOST (mặc định http://127.0.0.1:11434).
 */
class OllamaClient
{
    private string $host;

    public function __construct(?string $host = null)
    {
        $this->host = rtrim($host ?? (getenv('OLLAMA_HOST') ?: 'http://127.0.0.1:11434'), '/');
        if (!str_starts_with($this->host, 'http')) {
            $this->host = 'http://' . $this->host;
        }
    }

    public function host(): string
    {
        return $this->host;
    }

    /* ---------------- Health & models ---------------- */

    public function alive(): bool
    {
        $res = $this->request('GET', '/api/tags', null, 3);
        return $res !== null && isset($res['models']);
    }

    public function models(): array
    {
        $res = $this->request('GET', '/api/tags');
        return $res['models'] ?? [];
    }

    public function running(): array
    {
        $res = $this->request('GET', '/api/ps');
        return $res['models'] ?? [];
    }

    public function show(string $model): ?array
    {
        return $this->request('POST', '/api/show', ['name' => $model]);
    }

    /* ---------------- Chat ---------------- */

    /**
     * Chat không streaming.
     * @return array{content:string,prompt_tokens:int,output_tokens:int,duration_ms:int,model:string}
     */
    public function chat(string $model, array $messages, array $options = []): array
    {
        $payload = [
            'model'    => $model,
            'messages' => $messages,
            'stream'   => false,
            'options'  => $options ?: ['temperature' => 0.4],
        ];

        $started = microtime(true);
        $res = $this->request('POST', '/api/chat', $payload, 180);
        $elapsedMs = (int) round((microtime(true) - $started) * 1000);

        if ($res === null) {
            throw new RuntimeException('Không kết nối được Ollama. Kiểm tra service đã chạy chưa.');
        }
        if (isset($res['error'])) {
            throw new RuntimeException('Ollama: ' . $res['error']);
        }

        return [
            'content'       => (string) ($res['message']['content'] ?? ''),
            'prompt_tokens' => (int) ($res['prompt_eval_count'] ?? 0),
            'output_tokens' => (int) ($res['eval_count'] ?? 0),
            'duration_ms'   => $elapsedMs,
            'model'         => (string) ($res['model'] ?? $model),
            'done_reason'   => (string) ($res['done_reason'] ?? ''),
        ];
    }

    /* ---------------- Embeddings ---------------- */

    /**
     * @return float[]|null Vector 768 chiều (nomic-embed-text) hoặc null nếu lỗi.
     */
    public function embed(string $model, string $text): ?array
    {
        $res = $this->request('POST', '/api/embeddings', [
            'model'  => $model,
            'prompt' => $text,
        ], 60);

        if ($res === null || !isset($res['embedding']) || !is_array($res['embedding'])) {
            return null;
        }
        return array_map('floatval', $res['embedding']);
    }

    /* ---------------- Tài khoản & số dư (Ollama Cloud) ---------------- */

    /**
     * Thông tin tài khoản đang đăng nhập.
     * @return array{id:string,email:string,name:string,plan:string,avatarurl:string}|null
     */
    public function account(): ?array
    {
        $res = $this->request('POST', '/api/me', [], 8);
        if ($res === null || empty($res['email'])) {
            return null;
        }
        return [
            'id'        => (string) ($res['id'] ?? ''),
            'email'     => (string) $res['email'],
            'name'      => (string) ($res['name'] ?? ''),
            'plan'      => (string) ($res['plan'] ?? 'free'),
            'avatarurl' => (string) ($res['avatarurl'] ?? ''),
        ];
    }

    /**
     * Số dư tín dụng cloud.
     * @return array{included_balance:float,allowance:float,purchased:float,period_from:string,period_until:string,used:float}|null
     */
    public function balance(): ?array
    {
        $res = $this->request('GET', '/api/balance', null, 8);
        if ($res === null) {
            return null;
        }
        $included  = $res['included'] ?? [];
        $purchased = $res['purchased'] ?? [];

        $allowance = (float) ($included['allowance_usd'] ?? 0);
        $balance   = (float) ($included['balance_usd'] ?? 0);

        return [
            'included_balance' => $balance,
            'allowance'        => $allowance,
            'purchased'        => (float) ($purchased['balance_usd'] ?? 0),
            'period_from'      => (string) ($included['period']['from'] ?? ''),
            'period_until'     => (string) ($included['period']['until'] ?? ''),
            'used'             => max(0, $allowance - $balance),
        ];
    }

    /**
     * Thống kê sử dụng thật từ Ollama Cloud.
     * @param string $range 24h|7d|30d|90d
     * @return array{totals:array,buckets:array,by_model:array}|null
     */
    public function usage(string $range = '7d'): ?array
    {
        $raw = $this->request('GET', '/api/usage?range=' . urlencode($range) . '&group_by=model', null, 15);
        if ($raw === null) {
            return null;
        }

        $totals = $raw['totals'] ?? [];

        // groups nằm trong totals khi group_by=model
        $byModel = [];
        foreach ($totals['groups'] ?? [] as $group) {
            $byModel[] = [
                'model'         => (string) ($group['model'] ?? ''),
                'requests'      => (int) ($group['request_count'] ?? 0),
                'usd'           => (float) ($group['usage_usd'] ?? 0),
                'input'         => (int) ($group['input_tokens'] ?? 0),
                'cached_input'  => (int) ($group['cached_input_tokens'] ?? 0),
                'output'        => (int) ($group['output_tokens'] ?? 0),
            ];
        }
        usort($byModel, static fn($a, $b) => $b['usd'] <=> $a['usd']);

        return [
            'range'    => (string) ($raw['range'] ?? $range),
            'from'     => (string) ($raw['from'] ?? ''),
            'until'    => (string) ($raw['until'] ?? ''),
            'totals'   => [
                'requests'       => (int) ($totals['request_count'] ?? 0),
                'usd'            => (float) ($totals['usage_usd'] ?? 0),
                'input'          => (int) ($totals['input_tokens'] ?? 0),
                'cached_input'   => (int) ($totals['cached_input_tokens'] ?? 0),
                'output'         => (int) ($totals['output_tokens'] ?? 0),
            ],
            'buckets'  => is_array($raw['buckets'] ?? null) ? $raw['buckets'] : [],
            'by_model' => $byModel,
        ];
    }

    /** Chi tiết một model (context, tham số, lượng tử hoá, khả năng). */
    public function details(string $model): ?array
    {
        $res = $this->request('POST', '/api/show', ['name' => $model], 15);
        if ($res === null) {
            return null;
        }

        return [
            'parameters'    => (string) ($res['parameters'] ?? ''),
            'template'      => (string) ($res['template'] ?? ''),
            'details'       => is_array($res['details'] ?? null) ? $res['details'] : [],
            'model_info'    => is_array($res['model_info'] ?? null) ? $res['model_info'] : [],
            'capabilities'  => is_array($res['capabilities'] ?? null) ? $res['capabilities'] : [],
            'modified_at'   => (string) ($res['modified_at'] ?? ''),
        ];
    }

    /* ---------------- Service control ---------------- */

    /**
     * Đường dẫn script điều khiển Ollama (do root sở hữu, sudoers cho phép).
     *
     * Không gọi `ollama serve` trực tiếp trong PHP vì:
     *   - `ollama serve` chạy nền vô hạn → exec() treo tới khi hết timeout.
     *   - www-data không thể điều khiển tiến trình Ollama thuộc user khác.
     * Helper được sudoers cho phép đúng các thao tác cần thiết, tách tiến
     * trình khỏi request và chạy bằng user sở hữu kho model.
     */
    private function controlScript(): string
    {
        return dirname(__DIR__) . '/bin/ollama-control.sh';
    }

    /** Chạy script điều khiển, trả về [mã thoát, đầu ra]. */
    private function runControl(string $action): array
    {
        $script = $this->controlScript();
        if (!is_file($script)) {
            return [127, 'Không tìm thấy bin/ollama-control.sh'];
        }

        // sudo nếu cần (trên máy chủ thật www-data đi qua sudoers NOPASSWD).
        $prefix = function_exists('posix_geteuid') && posix_geteuid() === 0 ? '' : 'sudo -n ';
        $cmd = $prefix . escapeshellarg($script) . ' ' . escapeshellarg($action) . ' 2>&1';

        $out = [];
        $code = 1;
        @exec($cmd, $out, $code);
        return [$code, implode("\n", $out)];
    }

    /** Bật Ollama khi service đang tắt (chỉ trên máy chủ nội bộ). */
    public function startService(): array
    {
        if ($this->alive()) {
            return ['ok' => true, 'message' => 'Ollama đã chạy sẵn.'];
        }

        [$code, $out] = $this->runControl('start');

        // Script chỉ trả 0 khi API đã trả lời; kiểm tra lại cho chắc.
        for ($i = 0; $i < 10; $i++) {
            if ($this->alive()) {
                return ['ok' => true, 'message' => 'Đã bật Ollama.'];
            }
            usleep(300000);
        }

        $hint = trim($out);
        return [
            'ok'      => false,
            'message' => 'Không bật được Ollama.'
                . ($hint !== '' ? ' Chi tiết: ' . mb_substr($hint, 0, 300) : '')
                . ' Xem /var/log/apache2/ollama-hub.log.',
        ];
    }

    public function stopService(): array
    {
        [$code, $out] = $this->runControl('stop');

        for ($i = 0; $i < 10; $i++) {
            if (!$this->alive()) {
                return ['ok' => true, 'message' => 'Đã dừng Ollama.'];
            }
            usleep(300000);
        }

        $hint = trim($out);
        return [
            'ok'      => false,
            'message' => 'Không dừng được Ollama.'
                . ($hint !== '' ? ' Chi tiết: ' . mb_substr($hint, 0, 300) : ''),
        ];
    }

    /* ---------------- HTTP ---------------- */

    private function request(string $method, string $path, ?array $body = null, int $timeout = 30): ?array
    {
        $ch = curl_init($this->host . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE));
        }

        $raw  = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if (!is_string($raw) || $raw === '' || $code >= 400) {
            return null;
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : null;
    }
}
