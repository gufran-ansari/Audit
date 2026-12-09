<?php
/**
 * Set a new password from an emailed reset link (?id=&token=).
 * Like WordPress, a strong password is suggested and can be replaced.
 */
require __DIR__ . '/app/bootstrap.php';

use App\Middleware\CsrfMiddleware;
use App\Modules\Users\UserValidator;
use App\Services\ActivityLogService;
use App\Services\PasswordResetService;

$userId = (int) input('id', 0);
$token = (string) input('token', '');
$resets = new PasswordResetService();
$user = $resets->validate($userId, $token);
$errors = [];

if ($user && isMethod('POST')) {
    (new CsrfMiddleware())->handle();
    $password = (string) input('password', '');
    $confirm = (string) input('password_confirmation', '');
    $validator = new UserValidator();

    if (!$validator->checkPassword($password)) {
        $errors = $validator->getErrors();
    } elseif ($password !== $confirm) {
        $errors['password_confirmation'] = 'Passwords do not match';
    } elseif ($resets->reset($userId, $token, $password)) {
        ActivityLogService::getInstance()->log('password_reset', 'Password reset via email link', null, ['user_id' => $userId], 'user', $userId);
        flash('success', 'Your password has been reset. Sign in with your new password.');
        redirect('/login/');
    } else {
        $user = null; // token expired between page load and submit
    }
}

$csrfToken = CsrfMiddleware::getToken() ?: CsrfMiddleware::generateToken();
$pageTitle = 'Set a new password';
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
            <h2 class="mt-1">Set a new password</h2>

            <?php if (!$user): ?>
                <div class="mt-6 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">
                    <p class="font-semibold">This link is invalid or has expired</p>
                    <p class="mt-1">Reset links work once and expire after 1 hour. Request a new one.</p>
                </div>
                <a href="/forgot-password/" class="btn btn-primary w-full mt-6">Request a new link</a>
            <?php else: ?>
                <p class="text-sm text-gray-500 mt-2">For <span class="font-mono text-ink"><?= $e($user['username']) ?></span>. We've suggested a strong password; keep it or type your own.</p>
                <form method="POST" class="mt-6 space-y-4" id="resetForm" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
                    <input type="hidden" name="id" value="<?= (int) $userId ?>">
                    <input type="hidden" name="token" value="<?= $e($token) ?>">
                    <div class="field">
                        <div class="flex items-center justify-between">
                            <label for="password">New password</label>
                            <button type="button" id="generateBtn" class="text-xs font-medium text-indigo-700 hover:underline mb-1.5">Generate another</button>
                        </div>
                        <div class="relative">
                            <input id="password" name="password" type="text" class="input mono !pr-11<?= isset($errors['password']) ? ' is-invalid' : '' ?>" autocomplete="new-password" required>
                            <button type="button" class="absolute right-1.5 top-1/2 -translate-y-1/2 top-btn" id="togglePw" aria-label="Hide password"><i class="bi bi-eye-slash"></i></button>
                        </div>
                        <div class="strength"><i id="strengthBar"></i></div>
                        <p class="strength-label" id="strengthLabel"></p>
                        <?php if (isset($errors['password'])): ?><p class="err"><?= $e($errors['password']) ?></p><?php endif; ?>
                    </div>
                    <div class="field">
                        <label for="password_confirmation">Confirm new password</label>
                        <input id="password_confirmation" name="password_confirmation" type="password" class="input mono<?= isset($errors['password_confirmation']) ? ' is-invalid' : '' ?>" autocomplete="new-password" required>
                        <?php if (isset($errors['password_confirmation'])): ?><p class="err"><?= $e($errors['password_confirmation']) ?></p><?php endif; ?>
                    </div>
                    <button class="btn btn-primary w-full !py-3">Save new password</button>
                </form>
            <?php endif; ?>
        </div>
    </main>
</div>
<?php if ($user): ?>
<script src="<?= assetUrl('js/ui.js') ?>"></script>
<script>
(function () {
    var pw = document.getElementById('password');
    var confirmPw = document.getElementById('password_confirmation');
    function suggest() { pw.value = UI.generatePassword(20); confirmPw.value = ''; pw.dispatchEvent(new Event('input')); }
    if (!pw.value) suggest();
    document.getElementById('generateBtn').addEventListener('click', suggest);
    document.getElementById('togglePw').addEventListener('click', function () {
        var show = pw.type === 'password';
        pw.type = show ? 'text' : 'password';
        this.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        this.innerHTML = '<i class="bi ' + (show ? 'bi-eye-slash' : 'bi-eye') + '"></i>';
    });
    UI.bindStrength(pw, document.getElementById('strengthBar'), document.getElementById('strengthLabel'));
})();
</script>
<?php endif; ?>
</body>
</html>
