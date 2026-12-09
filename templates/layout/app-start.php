<?php
/**
 * App shell: sidebar + top bar. Expects:
 *   $currentUser  ['name','role','username','initials']
 *   $activeNav    'dashboard' | 'projects' | 'users' | 'settings' | 'security' | 'profile'
 *   $pageTitle    page heading
 *   $breadcrumbs  [[label, href|null], ...], e.g. [['Home', '/dashboard/'], ['Projects', '/projects/'], ['Acme', null]];
 *                 the last crumb (href null) is the current page
 *   $pageActions  optional HTML for the right side of the top bar (already escaped)
 */
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$isSuper = ($currentUser['role'] ?? '') === 'super_admin';
$activeNav = $activeNav ?? '';
$breadcrumbs = $breadcrumbs ?? [['Home', '/dashboard/'], [$pageTitle ?? '', null]];
$nav = function (string $key, string $href, string $icon, string $label) use ($activeNav, $e) {
    $active = $activeNav === $key;
    return '<a href="' . $e($href) . '" class="nav-item' . ($active ? ' active' : '') . '"' . ($active ? ' aria-current="page"' : '') . '>'
        . '<i class="bi ' . $e($icon) . '" aria-hidden="true"></i><span>' . $e($label) . '</span></a>';
};
?>
<a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:top-2 focus:left-2 focus:z-[100] btn btn-primary">Skip to content</a>
<div class="flex h-screen">

    <aside id="sidebar" class="shell-sidebar fixed lg:static inset-y-0 left-0 z-50 w-64 transform transition-transform duration-300 ease-in-out -translate-x-full lg:translate-x-0" aria-label="Main navigation">
        <div class="flex items-center justify-between h-[4.5rem] px-5">
            <a href="/dashboard/" class="shell-brand">Audit<small>withGufran</small></a>
            <button id="closeSidebar" class="lg:hidden shell-icon-btn" aria-label="Close menu"><i class="bi bi-x-lg"></i></button>
        </div>

        <nav class="flex-1 px-3 pb-4 overflow-y-auto">
            <p class="shell-section">Work</p>
            <div class="space-y-0.5">
                <?= $nav('dashboard', '/dashboard/', 'bi-grid-1x2', 'Dashboard') ?>
                <?= $nav('projects', '/projects/', 'bi-folder2', $isSuper ? 'Projects' : 'My projects') ?>
            </div>
            <?php if ($isSuper): ?>
            <p class="shell-section">Admin</p>
            <div class="space-y-0.5">
                <?= $nav('users', '/users/', 'bi-people', 'Users') ?>
                <?= $nav('settings', '/settings/', 'bi-sliders', 'Settings') ?>
                <?= $nav('security', '/security/', 'bi-shield-lock', 'Security') ?>
            </div>
            <?php endif; ?>
        </nav>

        <div class="p-3 border-t border-white/10">
            <div class="shell-user">
                <a href="/profile/" class="flex items-center gap-3 min-w-0 flex-1" title="Your profile">
                    <span class="avatar" data-avatar><?= $e($currentUser['initials'] ?? '?') ?></span>
                    <span class="who">
                        <b data-user-name><?= $e($currentUser['name'] ?? '') ?></b>
                        <span><?= $isSuper ? 'Super Admin' : 'User' ?> · <?= $e($currentUser['username'] ?? '') ?></span>
                    </span>
                </a>
                <form method="POST" action="/login/?action=logout">
                    <input type="hidden" name="csrf_token" value="<?= $e(\App\Middleware\CsrfMiddleware::getToken() ?? '') ?>">
                    <button type="submit" class="shell-icon-btn" title="Sign out" aria-label="Sign out"><i class="bi bi-box-arrow-right"></i></button>
                </form>
            </div>
        </div>
    </aside>

    <div class="flex-1 flex flex-col overflow-hidden">
        <header class="shell-top flex items-center justify-between gap-4 px-5 lg:px-8 py-3">
            <div class="flex items-center gap-3 min-w-0">
                <button id="openSidebar" class="lg:hidden top-btn" aria-label="Open menu"><i class="bi bi-list text-xl"></i></button>
                <div class="min-w-0">
                    <nav aria-label="Breadcrumb" class="breadcrumb">
                        <ol>
                            <?php foreach ($breadcrumbs as $i => [$label, $href]): ?>
                            <li>
                                <?php if ($i > 0): ?><i class="bi bi-chevron-right crumb-sep" aria-hidden="true"></i><?php endif; ?>
                                <?php if ($href): ?>
                                    <a href="<?= $e($href) ?>" class="crumb-link"><?php if ($i === 0): ?><i class="bi bi-house-door" aria-hidden="true"></i><?php endif; ?><?= $e($label) ?></a>
                                <?php else: ?>
                                    <span class="crumb-current" aria-current="page"><?= $e($label) ?></span>
                                <?php endif; ?>
                            </li>
                            <?php endforeach; ?>
                        </ol>
                    </nav>
                    <h1 class="page-title truncate"><?= $e($pageTitle ?? '') ?></h1>
                </div>
            </div>
            <div class="flex items-center gap-1 flex-shrink-0">
                <?= $pageActions ?? '' ?>
                <!-- Shown while an audit runs in the background (assets/js/activity.js) -->
                <a id="bgJobIndicator" href="#" class="top-btn hidden items-center gap-2" data-tip="" aria-live="polite">
                    <span class="bg-ring" aria-hidden="true"></span>
                    <span class="text-xs font-semibold tabular-nums" id="bgJobPct"></span>
                </a>
                <button data-search-trigger class="top-btn hidden sm:inline-flex items-center gap-2" title="Search (Ctrl+K)">
                    <i class="bi bi-search"></i><span class="kbd">Ctrl K</span>
                </button>
                <button data-notif-trigger class="relative top-btn" title="Notifications" aria-label="Notifications">
                    <i class="bi bi-bell text-lg"></i>
                    <span data-notif-badge class="hidden absolute top-0.5 right-0.5 min-w-[16px] h-4 px-1 bg-red-600 rounded-full text-[10px] text-white flex items-center justify-center"></span>
                </button>
                <button id="themeToggle" class="top-btn" title="Toggle dark mode" aria-label="Toggle dark mode"><i class="bi bi-moon text-lg"></i></button>
            </div>
        </header>

        <main id="main" class="flex-1 overflow-y-auto px-5 lg:px-8 py-6">
<?php
// Super Admins: warn when the database schema is older than the code.
// Checked at most every 5 minutes once it is known to be current.
if ($isSuper && basename($_SERVER['SCRIPT_NAME'] ?? '') !== 'upgrade.php'
    && (time() - (int) ($_SESSION['schema_ok_at'] ?? 0)) > 300) {
    if ((new \App\Services\SchemaUpgrader())->needsUpgrade()) {
        echo '<div class="mb-5 flex flex-wrap items-center gap-3 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="alert">'
            . '<i class="bi bi-database-exclamation text-lg"></i>'
            . '<span class="flex-1 min-w-[16rem]"><b>Database upgrade needed.</b> Some pages will fail until the database matches this version of the app.</span>'
            . '<a href="/upgrade/" class="btn btn-primary !py-1.5">Review and upgrade</a></div>';
    } else {
        $_SESSION['schema_ok_at'] = time();
    }
}
?>
