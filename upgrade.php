<?php
/**
 * Database upgrade (Super Admin). Runs App\Services\SchemaUpgrader, which is
 * idempotent: safe to run more than once. For hosts without SSH.
 */
require __DIR__ . '/app/bootstrap.php';

use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\RoleMiddleware;
use App\Services\ActivityLogService;
use App\Services\AuthService;
use App\Services\SchemaUpgrader;

(new AuthMiddleware())->handle();
(new RoleMiddleware())->superAdmin();

$upgrader = new SchemaUpgrader();
$log = null;
$error = null;

if (isMethod('POST')) {
    (new CsrfMiddleware())->handle();
    try {
        $log = $upgrader->run();
        unset($_SESSION['schema_ok_at']);
        try {
            ActivityLogService::getInstance()->log('database_upgraded', 'Database upgraded', null, ['steps' => $log], 'system', null);
        } catch (\Throwable $e) {
            // logging must not hide the result
        }
    } catch (\Throwable $e) {
        $error = $e->getMessage();
        if ($e->getPrevious()) {
            $error .= ' (' . $e->getPrevious()->getMessage() . ')';
        }
        logMessage('Database upgrade failed: ' . $e->getMessage(), 'error');
    }
}

$currentUser = (new AuthService())->user();
$csrfToken = CsrfMiddleware::getToken() ?: CsrfMiddleware::generateToken();
$needed = $upgrader->needsUpgrade();

$pageTitle = 'Database upgrade';
$activeNav = 'settings';
$breadcrumbs = [['Home', '/dashboard/'], ['Settings', '/settings/'], ['Database upgrade', null]];
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head><?php require __DIR__ . '/templates/layout/head.php'; ?></head>
<body class="antialiased overflow-hidden">
<?php require __DIR__ . '/templates/layout/app-start.php'; ?>

<div class="max-w-3xl">
    <section class="sheet p-6">
        <p class="eyebrow">Maintenance</p>
        <h2 class="text-xl font-bold mt-1">Bring the database up to date</h2>
        <p class="text-sm text-gray-600 mt-2">
            Adds missing tables and columns, switches roles to Super Admin / User, keeps former admins' access to the projects they created, and adds missing default settings.
            It never deletes data and is safe to run more than once. Take a backup first if you can (phpMyAdmin → Export).
        </p>

        <?php if ($error): ?>
            <div class="mt-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
                <p class="font-semibold">The upgrade stopped</p>
                <p class="mt-1 font-mono text-xs break-all"><?= $e($error) ?></p>
                <p class="mt-2">Nothing after this step ran. Send this message to your developer; it is also in <span class="font-mono">storage/logs/errors.log</span>.</p>
            </div>
        <?php elseif ($log !== null): ?>
            <div class="mt-5 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-900" role="status">
                <p class="font-semibold">Upgrade finished</p>
                <ul class="mt-2 list-disc pl-5 space-y-1">
                    <?php foreach ($log as $line): ?><li><?= $e($line) ?></li><?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="POST" class="mt-6 flex items-center gap-3">
            <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
            <button class="btn btn-primary"><?= $needed ? 'Upgrade database' : 'Run again' ?></button>
            <span class="text-sm <?= $needed ? 'text-amber-700' : 'text-green-700' ?>">
                <?= $needed ? 'An upgrade is needed.' : 'The database is up to date.' ?>
            </span>
        </form>
    </section>
</div>

<?php require __DIR__ . '/templates/layout/app-end.php'; ?>
</body>
</html>
