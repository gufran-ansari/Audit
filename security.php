<?php
/**
 * Security Monitoring Dashboard Page
 *
 * Super Admin only. All data is loaded dynamically via assets/js/security.js
 * from the SecurityDashboardController (routes/security.php). No static data.
 */

require __DIR__ . '/app/bootstrap.php';

use App\Middleware\RoleMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Services\AuthService;

// Protect this route — super admin only
(new \App\Middleware\AuthMiddleware())->handle();
$role = new RoleMiddleware();
$role->superAdmin();

$authService = new AuthService();
$currentUser = $authService->user();

// Generate CSRF token for AJAX requests
$csrfToken = CsrfMiddleware::getToken() ?: CsrfMiddleware::generateToken();
$pageTitle = 'Security';
$activeNav = 'security';
$breadcrumbs = [['Home', '/dashboard/'], ['Security', null]];
$pageScripts = ['assets/js/security.js'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php require __DIR__ . '/templates/layout/head.php'; ?>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
</head>
<body class="antialiased overflow-hidden">
<?php require __DIR__ . '/templates/layout/app-start.php'; ?>

<div class="max-w-7xl">
    <!-- Rendered by SecurityModule.renderSecurityDashboard() from /api/security -->
    <div id="securityContainer"></div>
</div>

<?php require __DIR__ . '/templates/layout/app-end.php'; ?>
<script>window.SecurityModule.renderSecurityDashboard(document.getElementById('securityContainer'));</script>
</body>
</html>
