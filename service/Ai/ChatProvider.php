<?php

/**
 * Giao diện chung cho mọi nhà cung cấp chat.
 *
 * Có 2 hiện thực:
 *   - OllamaProvider  : Ollama local/cloud (mặc định, dữ liệu không rời máy chủ)
 *   - DeepSeekProvider: API DeepSeek bên ngoài (mạnh hơn cho văn bản dài)
 */
interface ChatProvider
{
    /** Mã định danh: 'ollama' | 'deepseek'. */
    public function id(): string;

    /** Tên hiển thị cho người dùng. */
    public function label(): string;

    /** Kiểm tra provider sẵn sàng (service chạy / có API key). */
    public function available(): bool;

    /** Danh sách model khả dụng của provider. */
    public function models(): array;

    /**
     * Gửi hội thoại và nhận câu trả lời (không stream).
     *
     * @param string $model   Tên model phía provider
     * @param array  $messages [['role'=>'system|user|assistant','content'=>string], ...]
     * @param array  $options  ['temperature'=>float, 'max_tokens'=>int]
     * @return array{content:string,prompt_tokens:int,output_tokens:int,duration_ms:int,model:string}
     */
    public function chat(string $model, array $messages, array $options = []): array;

    /**
     * Như chat() nhưng đẩy từng đoạn văn bản ra $onChunk ngay khi nhận được.
     *
     * @param callable(string):void $onChunk
     * @return array{content:string,prompt_tokens:int,output_tokens:int,duration_ms:int,model:string}
     */
    public function stream(string $model, array $messages, array $options, callable $onChunk): array;
}
