<?php
/**
 * Projects: every project for Super Admins, assigned projects for Users.
 * Rendered by assets/js/projects.js from /api/projects.
 */
require __DIR__ . '/app/bootstrap.php';

use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Services\AuthService;

(new AuthMiddleware())->handle();
$currentUser = (new AuthService())->user();
$csrfToken = CsrfMiddleware::getToken() ?: CsrfMiddleware::generateToken();
$isSuper = ($currentUser['role'] ?? '') === 'super_admin';

$pageTitle = $isSuper ? 'Projects' : 'My projects';
$activeNav = 'projects';
$breadcrumbs = [['Home', '/dashboard/'], [$isSuper ? 'Projects' : 'My projects', null]];
$pageActions = $isSuper
    ? '<button id="createProjectBtn" class="btn btn-primary mr-2"><i class="bi bi-plus-lg"></i><span class="hidden sm:inline">New project</span></button>'
    : '';
$pageScripts = ['assets/js/projects.js'];
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head><?php require __DIR__ . '/templates/layout/head.php'; ?></head>
<body class="antialiased overflow-hidden">
<?php require __DIR__ . '/templates/layout/app-start.php'; ?>

<div class="max-w-7xl">
    <p class="text-gray-600 dark:text-gray-400 max-w-2xl">
        <?= $isSuper
            ? 'Every site you audit. Open a project to import sitemaps, run checks and decide who can see it.'
            : 'The sites you have access to. Open one to see its findings and client report.' ?>
    </p>

    <div class="mt-5 flex flex-col sm:flex-row gap-3">
        <div class="flex-1 relative">
            <i class="bi bi-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400" aria-hidden="true"></i>
            <input type="search" id="searchInput" placeholder="Search by name or domain" aria-label="Search projects" class="input !pl-9">
        </div>
        <select id="statusFilter" class="input sm:w-48" aria-label="Show">
            <option value="active">Active</option>
            <option value="archived">Inactive</option>
            <option value="">All</option>
        </select>
    </div>

    <div id="loadingState" class="hidden mt-6" aria-hidden="true">
        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5">
            <div class="sheet p-5 animate-pulse"><div class="h-5 bg-gray-200 rounded w-2/3"></div><div class="h-3 bg-gray-200 rounded w-1/3 mt-3"></div><div class="h-2 bg-gray-200 rounded mt-8"></div></div>
            <div class="sheet p-5 animate-pulse hidden md:block"><div class="h-5 bg-gray-200 rounded w-1/2"></div><div class="h-3 bg-gray-200 rounded w-1/4 mt-3"></div><div class="h-2 bg-gray-200 rounded mt-8"></div></div>
            <div class="sheet p-5 animate-pulse hidden xl:block"><div class="h-5 bg-gray-200 rounded w-3/5"></div><div class="h-3 bg-gray-200 rounded w-2/5 mt-3"></div><div class="h-2 bg-gray-200 rounded mt-8"></div></div>
        </div>
    </div>

    <div id="projectsGrid" class="mt-6 grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5"></div>

    <div id="emptyState" class="hidden sheet mt-6 px-6 py-14 text-center">
        <i class="bi bi-folder2-open text-3xl text-gray-400" aria-hidden="true"></i>
        <?php if ($isSuper): ?>
            <h2 class="text-lg font-bold mt-3">No projects here</h2>
            <p class="text-gray-600 mt-1">Create a project from a domain or sitemap URL to start auditing.</p>
            <button onclick="document.getElementById('createProjectBtn').click()" class="btn btn-primary mt-5"><i class="bi bi-plus-lg"></i>New project</button>
        <?php else: ?>
            <h2 class="text-lg font-bold mt-3">No projects shared with you yet</h2>
            <p class="text-gray-600 mt-1">Ask your Super Admin to give you access to a project.</p>
        <?php endif; ?>
    </div>

    <div id="paginationContainer" class="mt-8 flex items-center justify-center gap-2 hidden"></div>
</div>

<?php if ($isSuper): ?>
<!-- New project -->
<div id="createProjectModal" class="fixed inset-0 bg-ink/60 z-[60] hidden flex items-start justify-center p-4 pt-[8vh]" role="dialog" aria-modal="true" aria-labelledby="createProjectTitle">
    <div class="modal !max-w-lg">
        <div class="flex items-start justify-between px-6 pt-5">
            <div>
                <p class="eyebrow">New project</p>
                <h2 class="text-xl font-bold mt-1" id="createProjectTitle">Add a site to audit</h2>
            </div>
            <button id="closeModalBtn" class="top-btn" aria-label="Close"><i class="bi bi-x-lg"></i></button>
        </div>
        <form id="createProjectForm" class="px-6 py-5 space-y-4" novalidate>
            <div class="field">
                <label for="projectNameInput">Project name</label>
                <input type="text" id="projectNameInput" name="project_name" placeholder="Acme Store" class="input" required>
                <p id="projectNameError" class="err hidden"></p>
            </div>
            <div class="field">
                <label for="domainInput">Domain or sitemap URL</label>
                <input type="text" id="domainInput" name="primary_domain" placeholder="acme.com or https://acme.com/sitemap.xml" class="input mono" required>
                <p class="hint">We'll look for sitemaps on the domain automatically.</p>
                <p id="domainError" class="err hidden"></p>
            </div>
            <div class="hidden rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700" id="validationMessage" role="alert">
                <i class="bi bi-exclamation-octagon mr-1"></i><span id="validationText">Check the fields above and try again.</span>
            </div>
            <div class="hidden rounded-lg border border-green-200 bg-green-50 px-3 py-2 text-sm text-green-800" id="successMessage" role="status">
                <i class="bi bi-check2-circle mr-1"></i>Project created.
            </div>
            <p class="text-xs text-gray-500">The project is owned by Super Admins. You can give users access from the project page.</p>
        </form>
        <div class="flex items-center justify-end gap-2 px-6 py-4 border-t border-gray-200 bg-gray-50 rounded-b-[14px]">
            <button id="cancelModalBtn" class="btn btn-ghost">Cancel</button>
            <button type="submit" id="createProjectSubmitBtn" form="createProjectForm" class="btn btn-primary">Create project</button>
        </div>
    </div>
</div>
<?php endif; ?>

<script>window.APP = { isSuperAdmin: <?= $isSuper ? 'true' : 'false' ?> };</script>
<?php require __DIR__ . '/templates/layout/app-end.php'; ?>
</body>
</html>
