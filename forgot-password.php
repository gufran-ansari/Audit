<?php
/**
 * "Lost your password?": email a reset link (WordPress style).
 * The response is the same whether or not the account exists.
 */
require __DIR__ . '/app/bootstrap.php';

use App\Middleware\CsrfMiddleware;
use App\Models\User;
use App\Services\AuthService;
use App\Services\PasswordResetService;
use App\Services\RateLimiter;
use App\Services\SecurityService;

if ((new AuthService())->check()) {
    redirect('/profile.php');
}

$sent = false;
$error = null;
$login = '';

if (isMethod('POST')) {
    (new CsrfMiddleware())->handle();
    $login = trim((string) input('login', ''));
    $limiter = new RateLimiter();

    if ($login === '') {
        $error = 'Enter your username or email address.';
    } elseif (!$limiter->attempt('forgot:' . SecurityService::getClientIp(), 5, 900)) {
        $error = 'Too many requests. Try again in a few minutes.';
    } else {
        $users = new User();
        $user = $users->findByLogin($login);
        // Max 3 emails per account per hour; silently skip beyond that
        if ($user && $users->isActive($user) && $limiter->attempt('forgot_user:' . $user['id'], 3, 3600)) {
            $result = (new PasswordResetService())->sendResetLink($user);
            if (!$result['sent']) {
                logMessage('Password reset email failed for user ' . $user['id'] . ': ' . $result['error'], 'error');
            }
        }
        $sent = true;
    }
}

$csrfToken = CsrfMiddleware::getToken() ?: CsrfMiddleware::generateToken();
$pageTitle = 'Lost password';
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php require __DIR__ . '/templates/layout/head.php'; ?>
</head>
<body>
<div class="auth-wrap">
    <?php require __DIR__ . '/templates/layout/auth-specimen.php'; ?>
    <main class="auth-panel">
        <div class="auth-card">
            <p class="shell-brand lg:hidden !text-ink mb-10">Audit<small>withGufran</small></p>
            <p class="eyebrow">Account recovery</p>
            <h2 class="mt-1">Lost your password?</h2>

            <?php if ($sent): ?>
                <div class="mt-6 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800" role="status">
                    <p class="font-semibold">Check your email</p>
                    <p class="mt-1">If an account matches <span class="font-mono"><?= $e($login) ?></span>, we've sent a link to set a new password. It works once and expires in 1 hour.</p>
                </div>
                <a href="/login.php" class="btn btn-ghost w-full mt-6">Back to sign in</a>
            <?php else: ?>
                <p class="text-sm text-gray-500 mt-2">Enter your username or email. We'll email you a link to create a new password.</p>
                <?php if ($error): ?>
                <div class="mt-6 flex gap-2 rounded-lg border border-red-200 bg-red-50 px-3 py-2.5 text-sm text-red-700" role="alert">
                    <i class="bi bi-exclamation-octagon mt-0.5"></i><span><?= $e($error) ?></span>
                </div>
                <?php endif; ?>
                <form method="POST" class="mt-6 space-y-4">
                    <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
                    <div class="field">
                        <label for="login">Username or email</label>
                        <input id="login" name="login" class="input" value="<?= $e($login) ?>" autocomplete="username" autocapitalize="none" required autofocus>
                    </div>
                    <button class="btn btn-primary w-full !py-3">Email me a reset link</button>
                </form>
                <a href="/login.php" class="block text-center text-sm text-gray-500 hover:text-ink mt-6">← Back to sign in</a>
            <?php endif; ?>
        </div>
    </main>
</div>
</body>
</html>
