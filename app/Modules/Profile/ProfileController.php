<?php

namespace App\Modules\Profile;

use App\Middleware\ApiAuthMiddleware;
use App\Models\User;
use App\Modules\Users\UserValidator;
use App\Services\ActivityLogService;
use App\Services\AuthService;
use App\Services\Mailer;
use App\Services\OtpService;
use App\Services\RateLimiter;

/**
 * /api/profile — the signed-in user's own account.
 *
 *   GET  get                   profile
 *   POST update                name, email, phone
 *   POST request_password_code email a 7-digit code
 *   POST change_password       code, current_password, password, password_confirmation
 */
class ProfileController
{
    private const OTP_PURPOSE = 'password_change';

    private User $users;
    private AuthService $auth;

    public function __construct()
    {
        $this->users = new User();
        $this->auth = new AuthService();
    }

    public function handle(): void
    {
        (new ApiAuthMiddleware(['auth' => true, 'csrf' => true, 'api' => true]))->handle();

        $userId = (int) ($this->auth->user()['id'] ?? 0);
        $user = $this->users->findById($userId);
        if (!$user) {
            jsonResponse(['error' => 'Account not found'], 404);
        }

        $action = input('action', 'get');
        if ($action !== 'get' && !isMethod('POST')) {
            jsonResponse(['error' => 'Method not allowed'], 405);
        }

        switch ($action) {
            case 'get':
                jsonResponse(['success' => true, 'profile' => $this->publicProfile($user)]);
                break;
            case 'update':
                $this->update($user);
                break;
            case 'request_password_code':
                $this->requestCode($user);
                break;
            case 'change_password':
                $this->changePassword($user);
                break;
            default:
                jsonResponse(['error' => 'Invalid action'], 400);
        }
    }

    private function update(array $user): void
    {
        $data = UserValidator::normalise(array_intersect_key(inputs(), array_flip(['name', 'email', 'phone'])));
        $validator = new UserValidator($this->users);
        if (!$validator->validate($data, (int) $user['id'], ['name', 'email'])) {
            jsonResponse(['success' => false, 'errors' => $validator->getErrors()], 422);
        }

        $this->users->update((int) $user['id'], $data);
        $fresh = $this->users->findById((int) $user['id']);

        // Keep the session in step with the new name/email
        $_SESSION['user_name'] = $fresh['name'];
        $_SESSION['user_email'] = $fresh['email'];

        if (strcasecmp($fresh['email'], $user['email']) !== 0) {
            // Tell the old address, so a hijacked session can't silently take the account
            $appName = getenv('APP_NAME') ?: 'Audit withGufran';
            (new Mailer())->send(
                $user['email'],
                "[{$appName}] Your email address was changed",
                "Hi {$user['name']},\n\nThe email address on your account was changed to {$fresh['email']}.\n"
                . "If you didn't do this, contact your administrator immediately.\n\n— {$appName}"
            );
        }

        ActivityLogService::getInstance()->log('profile_updated', 'Profile updated', null, ['fields' => array_keys($data)], 'user', (int) $user['id']);

        jsonResponse(['success' => true, 'message' => 'Profile saved', 'profile' => $this->publicProfile($fresh)]);
    }

    private function requestCode(array $user): void
    {
        $limiter = new RateLimiter();
        if (!$limiter->attempt('otp_send:' . $user['id'], 5, 3600)) {
            jsonResponse(['success' => false, 'error' => 'Too many codes requested. Try again in an hour.'], 429);
        }

        $result = (new OtpService())->send($user, self::OTP_PURPOSE, 'change your password');
        if (!$result['sent']) {
            jsonResponse(['success' => false, 'error' => $result['error'], 'retry_after' => $result['retry_after']], 400);
        }

        jsonResponse([
            'success' => true,
            'message' => 'We emailed a 7-digit code to ' . $this->maskEmail($user['email']),
            'expires_in' => OtpService::TTL_SECONDS,
            'retry_after' => $result['retry_after'],
        ]);
    }

    private function changePassword(array $user): void
    {
        $code = (string) input('code', '');
        $current = (string) input('current_password', '');
        $password = (string) input('password', '');
        $confirm = (string) input('password_confirmation', '');

        $errors = [];
        if (!$this->users->verifyPassword($current, $user['password'])) {
            $errors['current_password'] = 'Your current password is incorrect';
        }
        $validator = new UserValidator($this->users);
        if (!$validator->checkPassword($password)) {
            $errors += $validator->getErrors();
        } elseif ($password !== $confirm) {
            $errors['password_confirmation'] = 'Passwords do not match';
        } elseif ($this->users->verifyPassword($password, $user['password'])) {
            $errors['password'] = 'Choose a password you are not already using';
        }
        if ($errors) {
            jsonResponse(['success' => false, 'errors' => $errors], 422);
        }

        // The code is checked last so typos above don't burn attempts
        if ($otpError = (new OtpService())->verify((int) $user['id'], self::OTP_PURPOSE, $code)) {
            jsonResponse(['success' => false, 'errors' => ['code' => $otpError]], 422);
        }

        $this->users->update((int) $user['id'], ['password' => $password]);
        session_regenerate_id(true);
        \App\Middleware\CsrfMiddleware::regenerateToken();

        ActivityLogService::getInstance()->log('password_changed', 'Password changed (email code verified)', null, [], 'user', (int) $user['id']);

        jsonResponse([
            'success' => true,
            'message' => 'Password changed',
            'csrf_token' => \App\Middleware\CsrfMiddleware::getToken(),
        ]);
    }

    private function publicProfile(array $user): array
    {
        return [
            'id' => (int) $user['id'],
            'username' => $user['username'],
            'name' => $user['name'],
            'email' => $user['email'],
            'phone' => $user['phone'],
            'role' => $user['role'],
            'initials' => User::initials($user['name']),
            'created_at' => $user['created_at'],
        ];
    }

    private function maskEmail(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');
        $visible = substr($local, 0, min(2, strlen($local)));
        return $visible . str_repeat('•', max(1, strlen($local) - strlen($visible))) . '@' . $domain;
    }
}
