<?php

require_once __DIR__ . "/../../config/Database.php";

require_once __DIR__ . '/ChatProvider.php';
require_once __DIR__ . '/OllamaProvider.php';
require_once __DIR__ . '/DeepSeekProvider.php';

/**
 * Chọn provider theo cài đặt trong bảng settings.
 *
 * Khoá:
 *   ai_public_provider / ai_public_model   → widget học sinh
 *   ai_admin_provider  / ai_admin_model    → trợ lý cho giáo viên
 */
class AiManager
{
    /** @var array<string,ChatProvider> */
    private array $providers = [];

    public function provider(string $id): ChatProvider
    {
        if (!isset($this->providers[$id])) {
            $this->providers[$id] = match ($id) {
                'deepseek' => new DeepSeekProvider(),
                default    => new OllamaProvider(),
            };
        }
        return $this->providers[$id];
    }

    public function all(): array
    {
        return [
            'ollama'   => $this->provider('ollama'),
            'deepseek' => $this->provider('deepseek'),
        ];
    }

    /**
     * Bộ đôi provider + model cho một phạm vi.
     * @return array{provider:ChatProvider,provider_id:string,model:string}
     */
    public function forScope(string $scope): array
    {
        $scope = $scope === 'public' ? 'public' : 'admin';

        $providerId = (string) (Database::setting("ai_{$scope}_provider", 'ollama') ?: 'ollama');
        $provider = $this->provider($providerId);

        // Nếu provider đã chọn không dùng được thì lùi về Ollama
        if (!$provider->available()) {
            $provider = $this->provider('ollama');
            $providerId = 'ollama';
        }

        $model = (string) (Database::setting("ai_{$scope}_model", '') ?: '');
        if ($model === '') {
            $model = $providerId === 'deepseek'
                ? (string) (Database::setting('deepseek_model', 'deepseek-chat') ?: 'deepseek-chat')
                : (string) (Database::setting('ai_default_model', 'qwen2.5-coder:7b') ?: 'qwen2.5-coder:7b');
        }

        return ['provider' => $provider, 'provider_id' => $providerId, 'model' => $model];
    }

    /** Model dùng cho embedding RAG (luôn là model local của Ollama). */
    public function embeddingModel(): string
    {
        return (string) (Database::setting('ai_embed_model', 'nomic-embed-text') ?: 'nomic-embed-text');
    }

    public function ragEnabled(): bool
    {
        return (Database::setting('ai_rag_enabled', '1') === '1');
    }

    public function graphEnabled(): bool
    {
        return (Database::setting('ai_graphrag_enabled', '0') === '1');
    }
}
