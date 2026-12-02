<?php

require_once __DIR__ . "/../../config/Database.php";

require_once __DIR__ . '/ChatProvider.php';

/**
 * Provider DeepSeek (API bên ngoài, tương thích OpenAI Chat Completions).
 *
 * Dùng khi giáo viên cần soạn văn bản dài / suy luận tốt hơn model local.
 * Cấu hình ở /admin/settings: base URL, model, API key.
 */
class DeepSeekProvider implements ChatProvider
{
    private string $baseUrl;
    private string $apiKey;
    private string $defaultModel;

    public function __construct()
    {
        $this->baseUrl      = rtrim((string) (Database::setting('deepseek_base_url', 'https://api.deepseek.com') ?: 'https://api.deepseek.com'), '/');
        $this->apiKey       = (string) (Database::setting('deepseek_api_key', '') ?: '');
        $this->defaultModel = (string) (Database::setting('deepseek_model', 'deepseek-chat') ?: 'deepseek-chat');
    }

    public function id(): string
    {
        return 'deepseek';
    }

    public function label(): string
    {
        return 'DeepSeek (API ngoài)';
    }

    public function available(): bool
    {
        return $this->apiKey !== '';
    }

    public function models(): array
    {
        return [
            ['name' => 'deepseek-chat',     'label' => 'DeepSeek V3 (chat)',   'parameter' => '', 'family' => 'deepseek', 'size' => 0, 'context' => 65536, 'is_cloud' => true, 'supports_vision' => false],
            ['name' => 'deepseek-reasoner', 'label' => 'DeepSeek R1 (suy luận)', 'parameter' => '', 'family' => 'deepseek', 'size' => 0, 'context' => 65536, 'is_cloud' => true, 'supports_vision' => false],
        ];
    }

    public function chat(string $model, array $messages, array $options = []): array
    {
        $started = microtime(true);
        $res = $this->request($model, $messages, $options, false);
        return [
            'content'       => $res['content'],
            'prompt_tokens' => $res['prompt_tokens'],
            'output_tokens' => $res['output_tokens'],
            'duration_ms'   => (int) round((microtime(true) - $started) * 1000),
            'model'         => $model,
        ];
    }

    public function stream(string $model, array $messages, array $options, callable $onChunk): array
    {
        $started = microtime(true);
        $res = $this->request($model, $messages, $options, true, $onChunk);
        return [
            'content'       => $res['content'],
            'prompt_tokens' => $res['prompt_tokens'],
            'output_tokens' => $res['output_tokens'],
            'duration_ms'   => (int) round((microtime(true) - $started) * 1000),
            'model'         => $model,
        ];
    }

    /**
     * Gọi /chat/completions. Khi $stream=true thì đọc SSE và đẩy từng delta.
     * @return array{content:string,prompt_tokens:int,output_tokens:int}
     */
    private function request(string $model, array $messages, array $options, bool $stream, ?callable $onChunk = null): array
    {
        if (!$this->available()) {
            throw new RuntimeException('Chưa cấu hình DeepSeek API key (vào /admin/settings).');
        }

        $payload = [
            'model'       => $model ?: $this->defaultModel,
            'messages'    => $messages,
            'stream'      => $stream,
            'temperature' => (float) ($options['temperature'] ?? 0.6),
        ];
        if (!empty($options['max_tokens'])) {
            $payload['max_tokens'] = (int) $options['max_tokens'];
        }
        if ($stream) {
            // DeepSeek gửi usage trong chunk cuối nếu bật cờ này
            $payload['stream_options'] = ['include_usage' => true];
        }

        $ch = curl_init($this->baseUrl . '/chat/completions');
        $headers = [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $this->apiKey,
        ];

        $full = '';
        $promptTk = 0;
        $outputTk = 0;
        $buf = '';

        curl_setopt_array($ch, [
            CURLOPT_POST          => true,
            CURLOPT_HTTPHEADER    => $headers,
            CURLOPT_POSTFIELDS    => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_TIMEOUT       => 300,
            CURLOPT_RETURNTRANSFER => !$stream,
            CURLOPT_WRITEFUNCTION => function ($ch, $chunk) use (&$buf, &$full, &$promptTk, &$outputTk, $onChunk) {
                $buf .= $chunk;
                while (($pos = strpos($buf, "\n")) !== false) {
                    $line = trim(substr($buf, 0, $pos));
                    $buf = substr($buf, $pos + 1);
                    if ($line === '' || !str_starts_with($line, 'data:')) {
                        continue;
                    }
                    $json = trim(substr($line, 5));
                    if ($json === '[DONE]') {
                        continue;
                    }
                    $data = json_decode($json, true);
                    if (!is_array($data)) {
                        continue;
                    }
                    if (isset($data['error']['message'])) {
                        $onChunk("\n[Lỗi DeepSeek: " . $data['error']['message'] . "]");
                        continue;
                    }
                    $piece = (string) ($data['choices'][0]['delta']['content'] ?? '');
                    if ($piece !== '') {
                        $full .= $piece;
                        $onChunk($piece);
                    }
                    if (!empty($data['usage'])) {
                        $promptTk = (int) ($data['usage']['prompt_tokens'] ?? 0);
                        $outputTk = (int) ($data['usage']['completion_tokens'] ?? 0);
                    }
                }
                return strlen($chunk);
            },
        ]);

        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($err !== '') {
            throw new RuntimeException('Không kết nối được DeepSeek: ' . $err);
        }

        if ($stream) {
            if ($code >= 400 && $full === '') {
                throw new RuntimeException('DeepSeek trả lỗi HTTP ' . $code);
            }
            return ['content' => $full, 'prompt_tokens' => $promptTk, 'output_tokens' => $outputTk];
        }

        $data = json_decode((string) $raw, true);
        if (!is_array($data)) {
            throw new RuntimeException('DeepSeek trả về dữ liệu không hợp lệ (HTTP ' . $code . ').');
        }
        if (isset($data['error']['message'])) {
            throw new RuntimeException('DeepSeek: ' . $data['error']['message']);
        }

        return [
            'content'       => (string) ($data['choices'][0]['message']['content'] ?? ''),
            'prompt_tokens' => (int) ($data['usage']['prompt_tokens'] ?? 0),
            'output_tokens' => (int) ($data['usage']['completion_tokens'] ?? 0),
        ];
    }
}
