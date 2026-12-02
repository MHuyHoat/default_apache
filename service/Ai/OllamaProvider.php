<?php

require_once __DIR__ . '/ChatProvider.php';
require_once __DIR__ . '/../OllamaClient.php';

/**
 * Provider Ollama (local hoặc cloud qua tài khoản Ollama).
 *
 * Hỗ trợ stream bằng cách đọc NDJSON từ /api/chat với stream=true.
 */
class OllamaProvider implements ChatProvider
{
    private OllamaClient $client;

    public function __construct(?OllamaClient $client = null)
    {
        $this->client = $client ?? new OllamaClient();
    }

    public function id(): string
    {
        return 'ollama';
    }

    public function label(): string
    {
        return 'Ollama (nội bộ)';
    }

    public function available(): bool
    {
        return $this->client->alive();
    }

    public function models(): array
    {
        if (!$this->available()) {
            return [];
        }
        $out = [];
        foreach ($this->client->models() as $m) {
            $name = (string) ($m['name'] ?? '');
            if ($name === '' || str_contains(strtolower($name), 'embed')) {
                continue; // model embedding không dùng để chat
            }
            $details = $m['details'] ?? [];
            $out[] = [
                'name'         => $name,
                'label'        => $name,
                'parameter'    => (string) ($details['parameter_size'] ?? ''),
                'family'       => (string) ($details['family'] ?? ''),
                'size'         => (int) ($m['size'] ?? 0),
                'context'      => (int) ($details['context_length'] ?? 0),
                'is_cloud'     => str_contains($name, 'cloud'),
                'supports_vision' => false,
            ];
        }
        return $out;
    }

    public function chat(string $model, array $messages, array $options = []): array
    {
        return $this->client->chat($model, $messages, $options ?: ['temperature' => 0.4]);
    }

    public function stream(string $model, array $messages, array $options, callable $onChunk): array
    {
        $payload = [
            'model'    => $model,
            'messages' => $messages,
            'stream'   => true,
            'options'  => $options ?: ['temperature' => 0.4],
        ];

        $started   = microtime(true);
        $full      = '';
        $promptTk  = 0;
        $outputTk  = 0;
        $lineBuf   = '';

        $ch = curl_init(rtrim($this->client->host(), '/') . '/api/chat');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_TIMEOUT        => 300,
            CURLOPT_WRITEFUNCTION  => function ($ch, $chunk) use (&$lineBuf, &$full, &$promptTk, &$outputTk, $onChunk) {
                $lineBuf .= $chunk;
                while (($pos = strpos($lineBuf, "\n")) !== false) {
                    $line = trim(substr($lineBuf, 0, $pos));
                    $lineBuf = substr($lineBuf, $pos + 1);
                    if ($line === '') {
                        continue;
                    }
                    $data = json_decode($line, true);
                    if (!is_array($data)) {
                        continue;
                    }
                    if (isset($data['error'])) {
                        $onChunk("\n[Lỗi: " . $data['error'] . "]");
                        continue;
                    }
                    $piece = (string) ($data['message']['content'] ?? '');
                    if ($piece !== '') {
                        $full .= $piece;
                        $onChunk($piece);
                    }
                    if (!empty($data['done'])) {
                        $promptTk = (int) ($data['prompt_eval_count'] ?? 0);
                        $outputTk = (int) ($data['eval_count'] ?? 0);
                    }
                }
                return strlen($chunk);
            },
        ]);
        curl_exec($ch);
        $err = curl_error($ch);
        curl_close($ch);

        if ($err !== '' && $full === '') {
            throw new RuntimeException('Không stream được từ Ollama: ' . $err);
        }

        return [
            'content'       => $full,
            'prompt_tokens' => $promptTk,
            'output_tokens' => $outputTk,
            'duration_ms'   => (int) round((microtime(true) - $started) * 1000),
            'model'         => $model,
        ];
    }
}
