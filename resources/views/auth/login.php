<?php
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$pageTitle = 'Sign in';
$error = flash('error');
$success = flash('success');
$oldLogin = old('login', $_COOKIE['remember_user'] ?? '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php require __DIR__ . '/../../../templates/layout/head.php'; ?>
    <script>if (localStorage.getItem('theme') === 'dark') document.documentElement.classList.add('dark');</script>
</head>
<body>
<div class="auth-wrap">
    <?php require __DIR__ . '/../../../templates/layout/auth-specimen.php'; ?>

    <main class="auth-panel">
        <div class="auth-card">
            <p class="shell-brand lg:hidden !text-ink mb-10">Audit<small>withGufran</small></p>

            <p class="eyebrow">Welcome back</p>
            <h2 class="mt-1">Sign in</h2>
            <p class="text-sm text-gray-500 mt-2">Use the username or email your administrator gave you.</p>

            <?php if ($error): ?>
            <div class="mt-6 flex gap-2 rounded-lg border border-red-200 bg-red-50 px-3 py-2.5 text-sm text-red-700" role="alert">
                <i class="bi bi-exclamation-octagon mt-0.5"></i><span><?= $e($error) ?></span>
            </div>
            <?php endif; ?>
            <?php if ($success): ?>
            <div class="mt-6 flex gap-2 rounded-lg border border-green-200 bg-green-50 px-3 py-2.5 text-sm text-green-800" role="status">
                <i class="bi bi-check2-circle mt-0.5"></i><span><?= $e($success) ?></span>
            </div>
            <?php endif; ?>

            <form method="POST" action="/login.php" id="loginForm" class="mt-6 space-y-4" novalidate>
                <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">

                <div class="field">
                    <label for="login">Username or email</label>
                    <input id="login" name="login" type="text" class="input" value="<?= $e($oldLogin) ?>"
                           autocomplete="username" autocapitalize="none" spellcheck="false" required autofocus>
                </div>

                <div class="field">
                    <div class="flex items-center justify-between">
                        <label for="password">Password</label>
                        <a href="/forgot-password.php" class="text-xs font-medium text-indigo-700 hover:underline mb-1.5">Lost your password?</a>
                    </div>
                    <div class="relative">
                        <input id="password" name="password" type="password" class="input !pr-11" autocomplete="current-password" required>
                        <button type="button" class="absolute right-1.5 top-1/2 -translate-y-1/2 top-btn" data-toggle-password="password" aria-label="Show password">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                </div>

                <label class="flex items-center gap-2 text-sm text-gray-600 select-none">
                    <input type="checkbox" name="remember" class="w-4 h-4 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                    Remember my username on this device
                </label>

                <button type="submit" class="btn btn-primary w-full !py-3">Sign in</button>
            </form>

            <p class="mt-10 text-xs text-gray-400">© <?= date('Y') ?> Audit withGufran · Codezyners</p>
        </div>
    </main>
</div>

<script>
document.querySelectorAll('[data-toggle-password]').forEach(function (btn) {
    btn.addEventListener('click', function () {
        var input = document.getElementById(btn.dataset.togglePassword);
        var show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        btn.innerHTML = '<i class="bi ' + (show ? 'bi-eye-slash' : 'bi-eye') + '"></i>';
    });
});
document.getElementById('loginForm').addEventListener('submit', function () {
    var b = this.querySelector('button[type="submit"]');
    b.classList.add('is-busy'); b.textContent = 'Signing in…';
});
</script>
<?php clearOld(); ?>
</body>
</html>
