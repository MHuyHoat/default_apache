<?php

require_once __DIR__ . '/../../helpers/Env.php';

/**
 * Gửi tin nhắn qua Telegram Bot API.
 *
 * Cần 2 giá trị trong .env (hoặc /admin/settings):
 *   TELEGRAM_BOT_TOKEN — lấy từ @BotFather (/newbot)
 *   TELEGRAM_CHAT_ID   — chat với bot 1 lần rồi gọi getUpdates để lấy chat.id
 */
class TelegramClient
{
    private string $token;
    private string $chatId;

    public function __construct()
    {
        $this->token  = Env::get('TELEGRAM_BOT_TOKEN', '');
        $this->chatId = Env::get('TELEGRAM_CHAT_ID', '');
    }

    public function configured(): bool
    {
        return $this->token !== '' && $this->chatId !== '';
    }

    /**
     * Gửi tin nhắn HTML tới chat mặc định.
     * @return array{ok:bool,error:string}
     */
    public function send(string $text, ?string $chatId = null): array
    {
        $target = $chatId !== null && $chatId !== '' ? $chatId : $this->chatId;

        if ($this->token === '') {
            return ['ok' => false, 'error' => 'Chưa có TELEGRAM_BOT_TOKEN.'];
        }
        if ($target === '') {
            return ['ok' => false, 'error' => 'Chưa có TELEGRAM_CHAT_ID.'];
        }

        $url = 'https://api.telegram.org/bot' . $this->token . '/sendMessage';
        $payload = [
            'chat_id'    => $target,
            'text'       => $text,
            'parse_mode' => 'HTML',
            'disable_web_page_preview' => true,
        ];

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_DNS_CACHE_TIMEOUT => 60,
            CURLOPT_TCP_KEEPALIVE  => 1,
        ]);
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($err !== '') {
            return ['ok' => false, 'error' => 'Không kết nối Telegram: ' . $err];
        }

        $data = json_decode((string) $raw, true);
        if (!is_array($data)) {
            return ['ok' => false, 'error' => 'Telegram trả dữ liệu lạ (HTTP ' . $code . ').'];
        }
        if (empty($data['ok'])) {
            return ['ok' => false, 'error' => (string) ($data['description'] ?? ('HTTP ' . $code))];
        }

        return ['ok' => true, 'error' => ''];
    }

    /**
     * Lấy chat_id từ các cập nhật gần nhất — dùng cho nút "Tự lấy chat ID".
     * @return array{ok:bool,chats:array,error:string}
     */
    public function discoverChats(): array
    {
        if ($this->token === '') {
            return ['ok' => false, 'chats' => [], 'error' => 'Chưa có TELEGRAM_BOT_TOKEN.'];
        }

        $url = 'https://api.telegram.org/bot' . $this->token . '/getUpdates?limit=20';
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_DNS_CACHE_TIMEOUT => 60,
        ]);
        $raw = curl_exec($ch);
        $err = curl_error($ch);
        curl_close($ch);

        if ($err !== '') {
            return ['ok' => false, 'chats' => [], 'error' => $err];
        }

        $data = json_decode((string) $raw, true);
        if (!is_array($data) || empty($data['ok'])) {
            return ['ok' => false, 'chats' => [], 'error' => (string) ($data['description'] ?? 'getUpdates thất bại')];
        }

        $chats = [];
        foreach ((array) ($data['result'] ?? []) as $update) {
            $msg = $update['message'] ?? $update['edited_message'] ?? $update['channel_post'] ?? null;
            if (!is_array($msg) || !isset($msg['chat'])) {
                continue;
            }
            $chat = $msg['chat'];
            $id = (string) ($chat['id'] ?? '');
            if ($id === '') {
                continue;
            }
            $chats[$id] = [
                'id'    => $id,
                'name'  => (string) ($chat['title'] ?? trim(
                    ((string) ($chat['first_name'] ?? '')) . ' ' . ((string) ($chat['last_name'] ?? ''))
                )),
                'type'  => (string) ($chat['type'] ?? ''),
                'user'  => (string) ($chat['username'] ?? ''),
            ];
        }

        return ['ok' => true, 'chats' => array_values($chats), 'error' => ''];
    }
}
