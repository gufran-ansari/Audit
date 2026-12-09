<?php
/**
 * Shared error page (404, 403) in the app's design.
 * Expects: $errorCode (int). Optional: $errorTitle, $errorMessage.
 * Works with or without a signed-in user and without the app shell.
 */
$errorCode = (int) ($errorCode ?? 404);
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

$copy = [
    404 => ['Page not found', "We checked this address and there's nothing here. It may have moved, or the link has a typo.", 'bi-signpost-split', 'Not Found'],
    403 => ['No access to this page', "You're signed in, but this page isn't shared with you. Ask a Super Admin if you think it should be.", 'bi-shield-lock', 'Forbidden'],
];
[$defTitle, $defMessage, $icon, $statusText] = $copy[$errorCode] ?? $copy[404];
$errorTitle = $errorTitle ?? $defTitle;
$errorMessage = $errorMessage ?? $defMessage;

$signedIn = false;
try {
    $signedIn = class_exists(\App\Services\AuthService::class) && (new \App\Services\AuthService())->check();
} catch (\Throwable $t) {
    $signedIn = false;
}
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if (strlen($path) > 60) $path = substr($path, 0, 57) . '…';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title><?= $errorCode ?> · <?= $e($errorTitle) ?> · Audit withGufran</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,500..800&family=Inter:wght@400;500;600;700&display=swap">
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="<?= assetUrl('js/tw-config.js') ?>"></script>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <link rel="stylesheet" href="<?= assetUrl('css/app.css') ?>">
    <script>try { if (localStorage.getItem('theme') === 'dark') document.documentElement.classList.add('dark'); } catch (e) {}</script>
</head>
<body class="antialiased min-h-screen flex flex-col">
    <header class="px-6 sm:px-10 pt-7">
        <a href="<?= $signedIn ? '/dashboard/' : '/login/' ?>" class="font-display text-lg font-bold">Audit <span class="text-accent-600 dark:text-accent-400">withGufran</span></a>
    </header>

    <main class="flex-1 grid place-items-center px-6 py-12">
        <div class="err-wrap w-full max-w-5xl grid lg:grid-cols-[1.1fr_1fr] gap-12 lg:gap-16 items-center">
            <div>
                <p class="err-eyebrow">Error <?= $errorCode ?></p>
                <h1 class="font-display font-extrabold tracking-tight text-[2.5rem] sm:text-5xl leading-[1.05] mt-4">
                    <?= $e($errorTitle) ?><span class="text-accent-600 dark:text-accent-400">.</span>
                </h1>
                <p class="mt-4 text-[1.0625rem] leading-relaxed text-gray-600 dark:text-gray-400 max-w-md"><?= $e($errorMessage) ?></p>
                <div class="mt-8 flex flex-wrap gap-3">
                    <?php if ($signedIn): ?>
                        <a href="/dashboard/" class="btn btn-primary"><i class="bi bi-house-door"></i>Go to dashboard</a>
                        <a href="/projects/" class="btn btn-ghost"><i class="bi bi-folder2"></i>Your projects</a>
                    <?php else: ?>
                        <a href="/login/" class="btn btn-primary"><i class="bi bi-box-arrow-in-right"></i>Sign in</a>
                    <?php endif; ?>
                    <button type="button" class="btn btn-ghost" id="errBack" hidden><i class="bi bi-arrow-left"></i>Go back</button>
                </div>
            </div>

            <!-- The error, shown the way the app shows a failed check -->
            <div class="relative" aria-hidden="true">
                <p class="err-code font-display"><?= $errorCode ?></p>
                <div class="sheet err-card">
                    <div class="flex items-center justify-between gap-3">
                        <p class="text-xs font-semibold uppercase tracking-[0.12em] text-gray-500">URL check</p>
                        <span class="s-fail-pill"><i class="bi bi-x-circle-fill"></i>Fail</span>
                    </div>
                    <p class="mt-3 font-semibold text-gray-900 dark:text-gray-100 break-all"><?= $e($path) ?></p>
                    <dl class="mt-4 grid grid-cols-2 gap-3 text-sm">
                        <div class="err-cell"><dt>Status</dt><dd><?= $errorCode ?> <?= $e($statusText) ?></dd></div>
                        <div class="err-cell"><dt>Checked</dt><dd>Just now</dd></div>
                    </dl>
                    <div class="mt-4 flex items-center gap-2 text-sm text-gray-600 dark:text-gray-400">
                        <i class="bi <?= $icon ?> text-accent-600 dark:text-accent-400"></i>
                        <span><?= $errorCode === 403 ? 'Access is limited to assigned users.' : 'Try the dashboard to find what you need.' ?></span>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <footer class="px-6 sm:px-10 pb-7 text-xs text-gray-500">Audit withGufran</footer>

    <script>
        (function () {
            var back = document.getElementById('errBack');
            // Only offer "Go back" when there is a page in this app to go back to
            if (document.referrer && document.referrer.indexOf(location.origin) === 0 && history.length > 1) {
                back.hidden = false;
                back.addEventListener('click', function () { history.back(); });
            }
        })();
    </script>
</body>
</html>
