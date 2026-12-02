<?php

require_once __DIR__ . '/../../helpers/Env.php';

/**
 * Gửi email qua SMTP thuần socket (không cần thư viện ngoài).
 *
 * Hỗ trợ STARTTLS (587), SMTPS (465) và không mã hoá (25).
 * Đủ dùng cho email nhắc việc; không xử lý tệp đính kèm phức tạp.
 */
class Mailer
{
    private string $host;
    private int $port;
    private string $user;
    private string $pass;
    private string $secure;
    private string $from;
    private string $fromName;

    public function __construct()
    {
        $this->host     = Env::get('SMTP_HOST', '');
        $this->port     = (int) Env::get('SMTP_PORT', '587');
        $this->user     = Env::get('SMTP_USER', '');
        $this->pass     = Env::get('SMTP_PASS', '');
        $this->secure   = strtolower(Env::get('SMTP_SECURE', 'tls'));
        $this->from     = Env::get('MAIL_FROM', $this->user);
        $this->fromName = Env::get('MAIL_FROM_NAME', 'Hub Mai Huy Hoạt');
    }

    public function configured(): bool
    {
        return $this->host !== '' && $this->from !== '';
    }

    /**
     * @return array{ok:bool,error:string}
     */
    public function send(string $to, string $subject, string $htmlBody, string $textBody = ''): array
    {
        if (!$this->configured()) {
            return ['ok' => false, 'error' => 'Chưa cấu hình SMTP (SMTP_HOST / MAIL_FROM).'];
        }
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => 'Địa chỉ email không hợp lệ: ' . $to];
        }

        $boundary = 'hub_' . bin2hex(random_bytes(8));
        $text = $textBody !== '' ? $textBody : trim(strip_tags(str_replace(['<br>', '</p>'], "\n", $htmlBody)));

        $headers = [
            'From: ' . $this->encodeHeader($this->fromName) . ' <' . $this->from . '>',
            'To: <' . $to . '>',
            'Subject: ' . $this->encodeHeader($subject),
            'MIME-Version: 1.0',
            'Date: ' . date('r'),
            'Message-ID: <' . bin2hex(random_bytes(10)) . '@' . ($this->fromDomain() ?: 'localhost') . '>',
            'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
        ];

        $body = "--$boundary\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($text), 76, "\r\n")
            . "--$boundary\r\n"
            . "Content-Type: text/html; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($htmlBody), 76, "\r\n")
            . "--$boundary--\r\n";

        return $this->smtpSend($to, implode("\r\n", $headers), $body);
    }

    /** Gửi thô qua SMTP. */
    private function smtpSend(string $to, string $headers, string $body): array
    {
        $transport = $this->secure === 'ssl' ? 'ssl://' : '';
        $context = stream_context_create([
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'allow_self_signed' => false],
        ]);

        $errno = 0;
        $errstr = '';
        $sock = @stream_socket_client(
            $transport . $this->host . ':' . $this->port,
            $errno,
            $errstr,
            15,
            STREAM_CLIENT_CONNECT,
            $context
        );

        if (!$sock) {
            return ['ok' => false, 'error' => "Không kết nối được SMTP {$this->host}:{$this->port} — $errstr"];
        }

        stream_set_timeout($sock, 20);

        try {
            $this->expect($sock, '220');
            $hostname = gethostname() ?: 'localhost';
            $this->cmd($sock, 'EHLO ' . $hostname, '250');

            if ($this->secure === 'tls') {
                $this->cmd($sock, 'STARTTLS', '220');
                $ok = @stream_socket_enable_crypto($sock, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
                if ($ok !== true) {
                    throw new RuntimeException('Không bật được STARTTLS.');
                }
                $this->cmd($sock, 'EHLO ' . $hostname, '250');
            }

            if ($this->user !== '') {
                $this->cmd($sock, 'AUTH LOGIN', '334');
                $this->cmd($sock, base64_encode($this->user), '334');
                $this->cmd($sock, base64_encode($this->pass), '235');
            }

            $this->cmd($sock, 'MAIL FROM:<' . $this->from . '>', '250');
            $this->cmd($sock, 'RCPT TO:<' . $to . '>', '250');
            $this->cmd($sock, 'DATA', '354');

            $data = preg_replace('~\r?\n~', "\r\n", $headers . "\r\n\r\n" . $body) ?? $body;
            $data = preg_replace('~^\.~m', '..', $data) ?? $data;
            fwrite($sock, $data . "\r\n.\r\n");
            $this->expect($sock, '250');

            $this->cmd($sock, 'QUIT', '221');
            fclose($sock);

            return ['ok' => true, 'error' => ''];
        } catch (Throwable $th) {
            @fclose($sock);
            return ['ok' => false, 'error' => $th->getMessage()];
        }
    }

    private function cmd($sock, string $command, string $expectCode): void
    {
        fwrite($sock, $command . "\r\n");
        $this->expect($sock, $expectCode);
    }

    private function expect($sock, string $expectCode): void
    {
        $response = '';
        while (($line = fgets($sock, 1024)) !== false) {
            $response .= $line;
            if (preg_match('~^\d{3} ~', $line)) {
                break;
            }
        }
        if ($response === '') {
            throw new RuntimeException('SMTP không trả lời.');
        }
        if (!str_starts_with($response, $expectCode)) {
            throw new RuntimeException('SMTP trả về: ' . trim($response));
        }
    }

    /** Mã hoá header theo RFC 2047 (cần cho tiếng Việt). */
    private function encodeHeader(string $value): string
    {
        if (preg_match('~[\x80-\xFF]~', $value)) {
            return '=?UTF-8?B?' . base64_encode($value) . '?=';
        }
        return $value;
    }

    private function fromDomain(): string
    {
        $parts = explode('@', $this->from);
        return $parts[1] ?? '';
    }
}
