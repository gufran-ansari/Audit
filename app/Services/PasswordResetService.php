<?php

namespace App\Services;

use App\Models\User;
use Database\Database;

/**
 * WordPress-style password reset links: a single-use, hashed token that
 * expires after an hour, sent to the account's email address.
 */
class PasswordResetService
{
    public const TTL_SECONDS = 3600;

    private $db;
    private User $users;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->users = new User();
    }

    /**
     * Create a reset link for a user and email it.
     * Returns ['sent' => bool, 'error' => ?string].
     */
    public function sendResetLink(array $user, bool $byAdmin = false): array
    {
        $token = bin2hex(random_bytes(32));

        // Only the newest link is valid
        $this->db->execute("DELETE FROM password_resets WHERE user_id = ?", [$user['id']]);
        $this->db->insert(
            "INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, ?)",
            [$user['id'], hash('sha256', $token), date('Y-m-d H:i:s', time() + self::TTL_SECONDS)]
        );

        $url = rtrim((require __DIR__ . '/../../config/app.php')['url'], '/')
            . '/reset-password.php?id=' . (int) $user['id'] . '&token=' . $token;
        $appName = getenv('APP_NAME') ?: 'Audit withGufran';

        $intro = $byAdmin
            ? "An administrator asked for a password reset for your account."
            : "Someone asked to reset the password for your account.";
        $text = "Hi {$user['name']},\n\n{$intro}\n\nUsername: {$user['username']}\n\n"
            . "To set a new password, open this link (valid for 1 hour, single use):\n{$url}\n\n"
            . "If you didn't ask for this, ignore this email. Your password stays the same.\n\n— {$appName}";
        $html = $this->html($user, $intro, $url, $appName);

        $mailer = new Mailer();
        $sent = $mailer->send($user['email'], "[{$appName}] Password reset", $text, $html);

        return ['sent' => $sent, 'error' => $sent ? null : $mailer->getLastError()];
    }

    /**
     * Return the user for a valid, unused, unexpired token; null otherwise.
     */
    public function validate(int $userId, string $token): ?array
    {
        if ($userId <= 0 || !preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }
        $row = $this->db->fetch(
            "SELECT id, token_hash, expires_at, used_at FROM password_resets
             WHERE user_id = ? ORDER BY id DESC LIMIT 1",
            [$userId]
        );
        if (!$row || $row['used_at'] !== null || strtotime($row['expires_at']) < time()
            || !hash_equals($row['token_hash'], hash('sha256', $token))) {
            return null;
        }
        $user = $this->users->findById($userId);
        return ($user && $this->users->isActive($user)) ? $user : null;
    }

    /**
     * Set the new password and burn the token.
     */
    public function reset(int $userId, string $token, string $password): bool
    {
        if (!$this->validate($userId, $token)) {
            return false;
        }
        $this->users->update($userId, ['password' => $password]);
        $this->db->execute("UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL", [$userId]);
        return true;
    }

    private function html(array $user, string $intro, string $url, string $appName): string
    {
        $e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        return '<div style="font-family:'Bricolage Grotesque',Arial,sans-serif;font-size:15px;color:#0E1B2C;max-width:520px">'
            . '<p>Hi ' . $e($user['name']) . ',</p><p>' . $e($intro) . '</p>'
            . '<p>Username: <strong>' . $e($user['username']) . '</strong></p>'
            . '<p><a href="' . $e($url) . '" style="display:inline-block;background:#2D4BE0;color:#fff;padding:10px 18px;border-radius:6px;text-decoration:none">Set a new password</a></p>'
            . '<p style="color:#5B6676;font-size:13px">The link works once and expires in 1 hour. If you didn\'t ask for this, ignore this email.</p>'
            . '<p style="color:#5B6676;font-size:13px">— ' . $e($appName) . '</p></div>';
    }
}
