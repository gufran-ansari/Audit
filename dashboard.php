<?php
/**
 * Dashboard: what needs attention across the projects you can see.
 * Data: /api/dashboard (overview + activity), rendered by assets/js/dashboard.js.
 */
require __DIR__ . '/app/bootstrap.php';

use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Services\AuthService;

(new AuthMiddleware())->handle();
$currentUser = (new AuthService())->user();
$csrfToken = CsrfMiddleware::getToken() ?: CsrfMiddleware::generateToken();
$isSuper = ($currentUser['role'] ?? '') === 'super_admin';

$pageTitle = 'Dashboard';
$activeNav = 'dashboard';
$pagePath = ['dashboard'];
$pageActions = $isSuper
    ? '<a href="/projects.php?create=1" class="btn btn-primary mr-2"><i class="bi bi-plus-lg"></i><span class="hidden sm:inline">New project</span></a>'
    : '';
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$hour = (int) date('G');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
$firstName = explode(' ', trim($currentUser['name'] ?? ''))[0] ?: 'there';
?>
<!DOCTYPE html>
<html lang="en">
<head><?php require __DIR__ . '/templates/layout/head.php'; ?></head>
<body class="antialiased overflow-hidden">
<?php require __DIR__ . '/templates/layout/app-start.php'; ?>

<div class="max-w-7xl">
    <section>
        <h2 class="font-display text-[1.75rem] sm:text-[2.125rem] font-bold leading-tight tracking-tight"><?= $e($greeting) ?>, <?= $e($firstName) ?>.</h2>
        <p class="text-gray-600 dark:text-gray-400 mt-1" id="dashSummary">Loading what needs your attention…</p>
    </section>

    <!-- Overview: ledger, findings sheet, jobs, reports (dashboard.js) -->
    <div id="dashboardOverview" class="mt-6" aria-live="polite"></div>

    <section class="mt-8">
        <h3 class="eyebrow mb-3">Recent activity</h3>
        <div id="activityFeed" class="sheet divide-y divide-gray-100 dark:divide-gray-800">
            <p class="px-5 py-4 text-sm text-gray-400">Loading activity…</p>
        </div>
    </section>
</div>

<?php require __DIR__ . '/templates/layout/app-end.php'; ?>
<script>
(function () {
    var esc = UI.esc;
    function timeAgo(dateStr) {
        if (!dateStr) return '';
        var diff = Math.floor((Date.now() - new Date(dateStr.replace(' ', 'T') + 'Z').getTime()) / 1000);
        if (isNaN(diff)) return '';
        if (diff < 60) return 'just now';
        if (diff < 3600) return Math.floor(diff / 60) + 'm ago';
        if (diff < 86400) return Math.floor(diff / 3600) + 'h ago';
        if (diff < 604800) return Math.floor(diff / 86400) + 'd ago';
        return new Date(dateStr.replace(' ', 'T') + 'Z').toLocaleDateString();
    }

    function loadActivity() {
        var feed = document.getElementById('activityFeed');
        UI.api('/api/dashboard', { action: 'activity', limit: 12 }).then(function (data) {
            if (!data.success) {
                feed.innerHTML = '<p class="px-5 py-4 text-sm text-red-700">Couldn\'t load activity. Refresh to try again.</p>';
                return;
            }
            if (!data.activity || !data.activity.length) {
                feed.innerHTML = '<p class="px-5 py-4 text-sm text-gray-500">Nothing yet. Imports, audits and report changes will show up here.</p>';
                return;
            }
            feed.innerHTML = data.activity.map(function (a) {
                var who = a.user_name || 'System';
                return '<div class="px-5 py-3 flex items-start gap-3">' +
                    '<span class="avatar sm alt">' + esc(UI.initials(who)) + '</span>' +
                    '<div class="flex-1 min-w-0"><p class="text-sm">' + esc(a.description || a.action) + '</p>' +
                    '<p class="text-xs text-gray-500 mt-0.5">' + esc(who) + (a.project_name ? ' · <span class="font-mono">' + esc(a.project_name) + '</span>' : '') + '</p></div>' +
                    '<time class="font-mono text-[11px] text-gray-400 flex-shrink-0" datetime="' + esc(a.created_at) + '">' + timeAgo(a.created_at) + '</time></div>';
            }).join('');
        });
    }

    window.Dashboard.loadOverview(document.getElementById('dashboardOverview'));
    loadActivity();
})();
</script>
</body>
</html>
