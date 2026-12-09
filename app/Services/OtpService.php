<?php

namespace App\Services;

use Database\Database;

/**
 * 7-digit one-time codes sent by email (e.g. to confirm a password change).
 * Codes are hashed, expire after 10 minutes and allow 5 attempts.
 */
class OtpService
{
    public const LENGTH = 7;
    public const TTL_SECONDS = 600;
    public const MAX_ATTEMPTS = 5;
    public const RESEND_SECONDS = 60;

    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Issue a code and email it. Returns ['sent' => bool, 'error' => ?string, 'retry_after' => int].
     */
    public function send(array $user, string $purpose, string $what): array
    {
        $last = $this->db->fetch(
            "SELECT created_at FROM user_otps WHERE user_id = ? AND purpose = ? ORDER BY id DESC LIMIT 1",
            [$user['id'], $purpose]
        );
        if ($last) {
            $wait = self::RESEND_SECONDS - (time() - strtotime($last['created_at']));
            if ($wait > 0) {
                return ['sent' => false, 'error' => "Wait {$wait} seconds before requesting another code.", 'retry_after' => $wait];
            }
        }

        $code = str_pad((string) random_int(0, 10 ** self::LENGTH - 1), self::LENGTH, '0', STR_PAD_LEFT);

        $this->db->execute("DELETE FROM user_otps WHERE user_id = ? AND purpose = ?", [$user['id'], $purpose]);
        $this->db->insert(
            "INSERT INTO user_otps (user_id, purpose, code_hash, expires_at) VALUES (?, ?, ?, ?)",
            [$user['id'], $purpose, password_hash($code, PASSWORD_DEFAULT), date('Y-m-d H:i:s', time() + self::TTL_SECONDS)]
        );

        $appName = getenv('APP_NAME') ?: 'Audit withGufran';
        $minutes = (int) (self::TTL_SECONDS / 60);
        $text = "Hi {$user['name']},\n\nYour verification code to {$what} is:\n\n    {$code}\n\n"
            . "It expires in {$minutes} minutes. If you didn't request it, change your password and contact your administrator.\n\n— {$appName}";
        $html = '<div style="font-family:'Bricolage Grotesque',Arial,sans-serif;font-size:15px;color:#0E1B2C;max-width:520px">'
            . '<p>Hi ' . htmlspecialchars($user['name']) . ',</p>'
            . '<p>Your verification code to ' . htmlspecialchars($what) . ' is:</p>'
            . '<p style="font-family:'Bricolage Grotesque',Arial,sans-serif;font-size:28px;letter-spacing:6px;font-weight:bold">' . $code . '</p>'
            . '<p style="color:#5B6676;font-size:13px">It expires in ' . $minutes . ' minutes. If you didn\'t request it, change your password and contact your administrator.</p></div>';

        $mailer = new Mailer();
        $sent = $mailer->send($user['email'], "[{$appName}] Your verification code", $text, $html);
        if (!$sent) {
            $this->db->execute("DELETE FROM user_otps WHERE user_id = ? AND purpose = ?", [$user['id'], $purpose]);
        }

        return ['sent' => $sent, 'error' => $sent ? null : 'Could not send the email: ' . $mailer->getLastError(), 'retry_after' => self::RESEND_SECONDS];
    }

    /**
     * Check and consume a code. Returns null on success or an error message.
     */
    public function verify(int $userId, string $purpose, string $code): ?string
    {
        $code = preg_replace('/\D/', '', $code);
        $row = $this->db->fetch(
            "SELECT id, code_hash, attempts, expires_at, used_at FROM user_otps
             WHERE user_id = ? AND purpose = ? ORDER BY id DESC LIMIT 1",
            [$userId, $purpose]
        );

        if (!$row || $row['used_at'] !== null) {
            return 'Request a verification code first.';
        }
        if (strtotime($row['expires_at']) < time()) {
            return 'This code has expired. Request a new one.';
        }
        if ((int) $row['attempts'] >= self::MAX_ATTEMPTS) {
            return 'Too many wrong codes. Request a new one.';
        }
        if (strlen($code) !== self::LENGTH || !password_verify($code, $row['code_hash'])) {
            $this->db->execute("UPDATE user_otps SET attempts = attempts + 1 WHERE id = ?", [$row['id']]);
            $left = self::MAX_ATTEMPTS - (int) $row['attempts'] - 1;
            return $left > 0 ? "That code is wrong. {$left} attempt(s) left." : 'Too many wrong codes. Request a new one.';
        }

        $this->db->execute("UPDATE user_otps SET used_at = NOW() WHERE id = ?", [$row['id']]);
        return null;
    }
}
