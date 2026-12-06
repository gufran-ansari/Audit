<?php

namespace App\Services;

use Database\Database;

/**
 * Outgoing email over SMTP (no external dependencies).
 *
 * Configuration: Settings > Email (settings table, category 'mail') with
 * MAIL_* values in .env as fallback. When no SMTP host is configured the
 * PHP mail() function is used.
 */
class Mailer
{
    private array $config;
    private $socket = null;
    private string $lastError = '';

    public function __construct(?array $config = null)
    {
        $this->config = $config ?? self::loadConfig();
    }

    public static function loadConfig(): array
    {
        $db = [];
        try {
            $rows = Database::getInstance()->query(
                "SELECT setting_key, setting_value FROM settings WHERE category = 'mail'"
            ) ?: [];
            foreach ($rows as $row) {
                $db[$row['setting_key']] = $row['setting_value'];
            }
        } catch (\Throwable $e) {
            // settings table unavailable: fall back to .env only
        }

        $pick = function (string $key, string $env, $default = '') use ($db) {
            $value = $db[$key] ?? '';
            if ($value === '' || $value === null) {
                $value = getenv($env);
            }
            return ($value === false || $value === null || $value === '') ? $default : $value;
        };

        $appName = getenv('APP_NAME') ?: 'Audit withGufran';

        return [
            'host' => (string) $pick('mail_host', 'MAIL_HOST'),
            'port' => (int) $pick('mail_port', 'MAIL_PORT', 587),
            'encryption' => strtolower((string) $pick('mail_encryption', 'MAIL_ENCRYPTION', 'tls')),
            'username' => (string) $pick('mail_username', 'MAIL_USERNAME'),
            'password' => (string) $pick('mail_password', 'MAIL_PASSWORD'),
            'from_address' => (string) $pick('mail_from_address', 'MAIL_FROM_ADDRESS'),
            'from_name' => (string) $pick('mail_from_name', 'MAIL_FROM_NAME', trim($appName, '"\'')),
        ];
    }

    public function isConfigured(): bool
    {
        return $this->config['host'] !== '' && $this->fromAddress() !== '';
    }

    public function getLastError(): string
    {
        return $this->lastError;
    }

    /**
     * Send a message. Returns false (and logs) on failure; never throws.
     */
    public function send(string $to, string $subject, string $text, ?string $html = null): bool
    {
        $this->lastError = '';
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $this->lastError = 'Invalid recipient address';
            return false;
        }

        try {
            [$headers, $body] = $this->buildMessage($to, $subject, $text, $html);

            if ($this->config['host'] === '') {
                $ok = @mail($to, $this->encodeHeader($subject), $body, implode("\r\n", $headers));
                if (!$ok) {
                    $this->lastError = 'mail() failed (configure SMTP in Settings > Email)';
                }
                return $ok;
            }

            $this->smtpSend($to, $headers, $body, $subject);
            return true;
        } catch (\Throwable $e) {
            $this->lastError = $e->getMessage();
            logMessage('Mailer: ' . $e->getMessage(), 'error');
            return false;
        } finally {
            if ($this->socket) {
                @fclose($this->socket);
                $this->socket = null;
            }
        }
    }

    // ─── internals ────────────────────────────────────────────────

    private function fromAddress(): string
    {
        return $this->config['from_address'] ?: $this->config['username'];
    }

    private function buildMessage(string $to, string $subject, string $text, ?string $html): array
    {
        $from = $this->fromAddress() ?: ('noreply@' . (parse_url(getenv('APP_URL') ?: 'http://localhost', PHP_URL_HOST) ?: 'localhost'));
        $headers = [
            'From: ' . $this->encodeHeader($this->config['from_name']) . ' <' . $from . '>',
            'Reply-To: ' . $from,
            'MIME-Version: 1.0',
            'Date: ' . date('r'),
            'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . (explode('@', $from)[1] ?? 'localhost') . '>',
            'X-Mailer: AuditWithGufran',
        ];

        if ($html === null) {
            $headers[] = 'Content-Type: text/plain; charset=UTF-8';
            $headers[] = 'Content-Transfer-Encoding: base64';
            $body = chunk_split(base64_encode($text));
        } else {
            $boundary = 'b_' . bin2hex(random_bytes(12));
            $headers[] = 'Content-Type: multipart/alternative; boundary="' . $boundary . '"';
            $body = "--{$boundary}\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
                . chunk_split(base64_encode($text))
                . "--{$boundary}\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
                . chunk_split(base64_encode($html))
                . "--{$boundary}--\r\n";
        }

        return [$headers, $body];
    }

    private function encodeHeader(string $value): string
    {
        return preg_match('/[^\x20-\x7E]/', $value) ? '=?UTF-8?B?' . base64_encode($value) . '?=' : $value;
    }

    private function smtpSend(string $to, array $headers, string $body, string $subject): void
    {
        $host = $this->config['host'];
        $port = $this->config['port'] ?: 587;
        $enc = $this->config['encryption'];

        $remote = ($enc === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $context = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true]]);
        $this->socket = @stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $context);
        if (!$this->socket) {
            throw new \RuntimeException("Cannot connect to SMTP server {$host}:{$port} ({$errstr})");
        }
        stream_set_timeout($this->socket, 15);

        $this->expect(220);
        $ehloHost = parse_url(getenv('APP_URL') ?: 'http://localhost', PHP_URL_HOST) ?: 'localhost';
        $this->command("EHLO {$ehloHost}", 250);

        if ($enc === 'tls') {
            $this->command('STARTTLS', 220);
            if (!stream_socket_enable_crypto($this->socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new \RuntimeException('STARTTLS negotiation failed');
            }
            $this->command("EHLO {$ehloHost}", 250);
        }

        if ($this->config['username'] !== '') {
            $this->command('AUTH LOGIN', 334);
            $this->command(base64_encode($this->config['username']), 334);
            $this->command(base64_encode($this->config['password']), 235, true);
        }

        $from = $this->fromAddress();
        $this->command("MAIL FROM:<{$from}>", 250);
        $this->command("RCPT TO:<{$to}>", [250, 251]);
        $this->command('DATA', 354);

        $message = implode("\r\n", array_merge($headers, [
            'To: <' . $to . '>',
            'Subject: ' . $this->encodeHeader($subject),
        ])) . "\r\n\r\n" . $body;
        // Dot-stuffing: lines starting with '.' get an extra '.'
        $message = preg_replace('/^\./m', '..', str_replace(["\r\n", "\n"], ["\n", "\r\n"], $message));
        fwrite($this->socket, $message . "\r\n.\r\n");
        $this->expect(250);

        $this->command('QUIT', 221);
    }

    private function command(string $line, $expected, bool $secret = false): void
    {
        fwrite($this->socket, $line . "\r\n");
        $this->expect($expected, $secret ? '[credentials]' : $line);
    }

    private function expect($expected, string $sent = ''): void
    {
        $response = '';
        while (($line = fgets($this->socket, 515)) !== false) {
            $response .= $line;
            if (isset($line[3]) && $line[3] === ' ') {
                break;
            }
        }
        $code = (int) substr($response, 0, 3);
        if (!in_array($code, (array) $expected, true)) {
            $what = $sent !== '' ? " after '{$sent}'" : '';
            throw new \RuntimeException("SMTP error{$what}: " . trim($response ?: 'no response'));
        }
    }
}
