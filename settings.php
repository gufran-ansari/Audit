<?php
/**
 * Settings Page
 *
 * Super Admin only. All data is loaded dynamically via assets/js/settings.js
 * from the existing SettingsController (routes/settings.php). No static data.
 */

require __DIR__ . '/app/bootstrap.php';

use App\Middleware\RoleMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Services\AuthService;

// Protect this route — super admin only (matches SettingsController gating)
(new \App\Middleware\AuthMiddleware())->handle();
$role = new RoleMiddleware();
$role->superAdmin();

$authService = new AuthService();
$currentUser = $authService->user();

// Generate CSRF token for AJAX requests
$csrfToken = CsrfMiddleware::getToken() ?: CsrfMiddleware::generateToken();
$pageTitle = 'Settings';
$activeNav = 'settings';
$breadcrumbs = [['Home', '/dashboard/'], ['Settings', null]];
$pageScripts = ['assets/js/settings.js'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php require __DIR__ . '/templates/layout/head.php'; ?>
</head>
<body class="antialiased overflow-hidden">
<?php require __DIR__ . '/templates/layout/app-start.php'; ?>

<div class="max-w-5xl">
    <!-- Rendered by SettingsModule.renderSettingsPage() from /api/settings -->
    <div id="settingsContainer"></div>
</div>

<?php require __DIR__ . '/templates/layout/app-end.php'; ?>
<script>window.SettingsModule.renderSettingsPage(document.getElementById('settingsContainer'));</script>
</body>
</html>
