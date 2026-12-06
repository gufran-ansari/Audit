<?php
/**
 * Project Details Page
 * 
 * Display project workspace and audit results
 */

require __DIR__ . '/app/bootstrap.php';

use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Services\AuthService;
use App\Modules\Projects\ProjectService;
use App\Modules\Sitemaps\SitemapService;

// Protect this route
$auth = new AuthMiddleware();
$auth->handle();

// Get current user
$authService = new AuthService();
$currentUser = $authService->user();

// Get project UUID from query string
$uuid = input('uuid');

if (!$uuid) {
    redirect('/projects.php');
    exit;
}

// Get project details
$projectService = new ProjectService();
$project = $projectService->getProjectByUuid($uuid);

if (!$project) {
    flash('error', 'Project not found or access denied');
    redirect('/projects.php');
    exit;
}

// Generate CSRF token for AJAX requests
$csrfToken = CsrfMiddleware::getToken() ?: CsrfMiddleware::generateToken();

// Get sitemap statistics
$sitemapService = new SitemapService();
$sitemapStats = $sitemapService->getSitemapStats($project['id']);

$isSuper = ($currentUser['role'] ?? '') === 'super_admin';
$members = (new \App\Services\ProjectAssignmentService())->getProjectUsers((int) $project['id']);
$st = $project['stats'];
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

$pageTitle = $project['project_name'];
$activeNav = 'projects';
$pagePath = ['projects', $project['primary_domain']];
$pageActions = '<button type="button" onclick="openProjectReport(this)" class="btn btn-ghost mr-2"><i class="bi bi-file-earmark-text"></i><span class="hidden sm:inline">Client report</span></button>';
$pageScripts = ['assets/js/project-sitemaps.js', 'assets/js/project-pages.js', 'assets/js/project-audits.js', 'assets/js/overrides.js'];
?>
<!DOCTYPE html>
<html lang="en">
<head><?php require __DIR__ . '/templates/layout/head.php'; ?></head>
<body class="antialiased overflow-hidden <?= $isSuper ? 'role-super' : 'role-user' ?>">
<?php require __DIR__ . '/templates/layout/app-start.php'; ?>

<div class="max-w-[90rem]">
                <!-- Project header -->
                <section class="flex flex-col xl:flex-row xl:items-stretch gap-5 mb-6">
                    <dl class="sheet flex-1 grid grid-cols-2 sm:grid-cols-4 divide-y sm:divide-y-0 sm:divide-x divide-gray-200 dark:divide-gray-800">
                        <div class="px-5 py-4"><dt class="eyebrow">URLs</dt><dd class="font-display font-bold text-[2rem] leading-none mt-2 tabular-nums"><?= number_format((int) $st['total_urls']) ?></dd></div>
                        <div class="px-5 py-4"><dt class="eyebrow">Passing</dt><dd class="font-display font-bold text-[2rem] leading-none mt-2 tabular-nums text-green-700 dark:text-green-400"><?= number_format((int) $st['passed']) ?></dd></div>
                        <div class="px-5 py-4"><dt class="eyebrow">Warnings</dt><dd class="font-display font-bold text-[2rem] leading-none mt-2 tabular-nums text-amber-700 dark:text-amber-400"><?= number_format((int) $st['warnings']) ?></dd></div>
                        <div class="px-5 py-4"><dt class="eyebrow">Failing</dt><dd class="font-display font-bold text-[2rem] leading-none mt-2 tabular-nums text-red-700 dark:text-red-400"><?= number_format((int) $st['failed']) ?></dd></div>
                    </dl>
                    <aside class="sheet xl:w-80 px-5 py-4 flex flex-col" aria-label="Who can see this project">
                        <div class="flex items-center justify-between">
                            <p class="eyebrow">Access</p>
                            <span class="pill <?= $project['project_status'] === 'active' ? 'pill-active' : 'pill-inactive' ?>"><?= $project['project_status'] === 'active' ? 'Active' : 'Archived' ?></span>
                        </div>
                        <?php if ($isSuper): ?>
                            <div class="flex items-center mt-3 -space-x-2" id="accessAvatars">
                                <?php foreach (array_slice($members, 0, 6) as $m): ?>
                                    <span class="avatar sm alt ring-2 ring-white dark:ring-gray-900" title="<?= $e($m['name']) ?>"><?= $e(\App\Models\User::initials($m['name'])) ?></span>
                                <?php endforeach; ?>
                            </div>
                            <p class="text-sm text-gray-600 dark:text-gray-400 mt-2" id="accessSummary">
                                <?= count($members) ? count($members) . ' ' . (count($members) === 1 ? 'user' : 'users') . ' plus Super Admins' : 'Only Super Admins can see this project' ?>
                            </p>
                            <button type="button" class="btn btn-ghost mt-auto !py-1.5 !text-xs self-start" onclick="setActiveTab('access')"><i class="bi bi-people"></i>Manage access</button>
                        <?php else: ?>
                            <p class="text-sm text-gray-600 dark:text-gray-400 mt-3">Shared with you by a Super Admin. You can run audits and add overrides; sitemaps and settings are managed by Super Admins.</p>
                        <?php endif; ?>
                    </aside>
                </section>

                <!-- Workspace Tabs -->
                <div class="sheet overflow-hidden">
                    
                    <!-- Tab Navigation -->
                    <div class="px-4 pt-1">
                        <div class="tabs !border-b-0" role="tablist" aria-label="Project workspace">
                            <button id="sitemapsTab" class="tab workspace-tab" role="tab" aria-selected="true" aria-controls="sitemapsTabContent"><i class="bi bi-diagram-3"></i>Sitemaps</button>
                            <button id="urlsTab" class="tab workspace-tab" role="tab" aria-selected="false" aria-controls="urlsTabContent"><i class="bi bi-link-45deg"></i>URLs &amp; audits</button>
                            <?php if ($isSuper): ?>
                            <button id="accessTab" class="tab workspace-tab" role="tab" aria-selected="false" aria-controls="accessTabContent"><i class="bi bi-people"></i>Access</button>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="border-b border-gray-200 dark:border-gray-800"></div>

                    <!-- Sitemaps Tab Content -->
                    <div id="sitemapsTabContent" class="workspace-tab-content">
                        <!-- Sitemap Section Header -->
                        <div class="px-6 py-4 border-b border-gray-200">
                            <div class="flex items-center justify-between">
                                <div>
                                    <h2 class="text-lg font-bold">Sitemaps</h2>
                                    <p class="text-sm text-gray-600 mt-1"><?= $isSuper ? "Find this site's sitemaps, then import their URLs." : "Sitemaps this project imports URLs from." ?></p>
                                </div>
                                <div class="flex gap-2 super-only">
                                    <button id="discoverSitemapsBtn" class="btn btn-primary">
                                        <i class="bi bi-search mr-2"></i>
                                        Auto-Discover
                                    </button>
                                    <button id="addSitemapBtn" class="btn btn-ghost">
                                        <i class="bi bi-plus-lg mr-2"></i>
                                        Add Manually
                                    </button>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Sitemap Stats -->
                        <?php if ($sitemapStats['total_sitemaps'] > 0): ?>
                        <div class="px-6 py-4 bg-gray-50 border-b border-gray-200">
                            <div class="grid grid-cols-2 md:grid-cols-5 gap-4">
                                <div class="text-center">
                                    <p class="text-2xl font-bold text-gray-800"><?= $sitemapStats['total_sitemaps'] ?></p>
                                    <p class="text-xs text-gray-600 mt-1">Total Sitemaps</p>
                                </div>
                                <div class="text-center">
                                    <p class="text-2xl font-bold text-green-600"><?= $sitemapStats['validated'] ?></p>
                                    <p class="text-xs text-gray-600 mt-1">Validated</p>
                                </div>
                                <div class="text-center">
                                    <p class="text-2xl font-bold text-red-600"><?= $sitemapStats['invalid'] ?></p>
                                    <p class="text-xs text-gray-600 mt-1">Invalid</p>
                                </div>
                                <div class="text-center">
                                    <p class="text-2xl font-bold text-orange-600"><?= $sitemapStats['unreachable'] ?></p>
                                    <p class="text-xs text-gray-600 mt-1">Unreachable</p>
                                </div>
                                <div class="text-center">
                                    <p class="text-2xl font-bold text-indigo-600"><?= $sitemapStats['total_urls'] ?></p>
                                    <p class="text-xs text-gray-600 mt-1">Total URLs</p>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                        
                        <!-- Sitemaps List -->
                        <div class="p-6">
                            <div id="sitemapsContainer">
                                <!-- Sitemaps will be loaded here -->
                                <div class="text-center py-8">
                                    <div class="inline-flex items-center justify-center w-16 h-16 bg-gray-100 rounded-full mb-3">
                                        <i class="bi bi-diagram-3 text-3xl text-gray-400"></i>
                                    </div>
                                    <p class="text-sm text-gray-600">Loading sitemaps...</p>
                                </div>
                            </div>
                            
                            <!-- Empty State -->
                            <div id="sitemapsEmptyState" class="hidden text-center py-8">
                                <div class="inline-flex items-center justify-center w-16 h-16 bg-gray-100 rounded-full mb-3">
                                    <i class="bi bi-diagram-3 text-3xl text-gray-400"></i>
                                </div>
                                <h5 class="text-base font-semibold text-gray-800 mb-2">No Sitemaps Yet</h5>
                                <p class="text-sm text-gray-600 mb-4">Discover sitemaps automatically or add them manually</p>
                                <button onclick="document.getElementById('discoverSitemapsBtn').click()" class="btn btn-primary super-only">
                                    <i class="bi bi-search mr-2"></i>
                                    Discover Sitemaps
                                </button>
                            </div>
                        </div>
                    </div>
                    
                    <!-- URLs Tab Content -->
                    <div id="urlsTabContent" class="workspace-tab-content hidden">
                        <!-- URLs Section Header -->
                        <div class="px-6 py-4 border-b border-gray-200">
                            <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
                                <div>
                                    <h2 class="text-lg font-bold">Pages &amp; URLs</h2>
                                    <p class="text-sm text-gray-600 mt-1">All URLs imported from sitemaps</p>
                                </div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <!-- Search -->
                                    <div class="relative">
                                        <input 
                                            type="text" 
                                            id="pagesSearchInput" 
                                            placeholder="Search URLs..." 
                                            class="pl-10 pr-4 py-2 text-sm border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500 w-64"
                                        >
                                        <i class="bi bi-search absolute left-3 top-1/2 transform -translate-y-1/2 text-gray-400"></i>
                                    </div>
                                    
                                    <!-- Sitemap Filter -->
                                    <select id="sitemapFilterSelect" class="px-3 py-2 text-sm border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500">
                                        <option value="">All Sitemaps</option>
                                        <!-- Will be populated dynamically -->
                                    </select>
                                    
                                    <!-- Status Filter -->
                                    <select id="urlStatusFilterSelect" class="px-3 py-2 text-sm border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500">
                                        <option value="">All Statuses</option>
                                        <option value="active">Active</option>
                                        <option value="disabled">Disabled</option>
                                        <option value="removed">Removed</option>
                                        <option value="pending_audit">Pending Audit</option>
                                    </select>
                                    
                                    <!-- Word Occurrence Filter -->
                                    <select id="wordResultFilterSelect" class="px-3 py-2 text-sm border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500">
                                        <option value="">All Word Results</option>
                                        <option value="found">Keyword Found</option>
                                        <option value="missing">Keyword Missing</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Audit Module Controls -->
                        <div class="px-6 py-4 bg-white border-b border-gray-200">
                            <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
                                <div class="flex flex-wrap items-center gap-4">
                                    <label class="flex items-center gap-2 cursor-pointer">
                                        <input type="checkbox" id="h1AuditCheckbox" class="w-4 h-4 text-indigo-600 border-gray-300 rounded focus:ring-indigo-500" checked>
                                        <span class="text-sm font-medium text-gray-700">
                                            <i class="bi bi-tag mr-1"></i>
                                            H1
                                        </span>
                                    </label>
                                    <label class="flex items-center gap-2 cursor-pointer">
                                        <input type="checkbox" id="metaAuditCheckbox" class="w-4 h-4 text-indigo-600 border-gray-300 rounded focus:ring-indigo-500" checked>
                                        <span class="text-sm font-medium text-gray-700">
                                            <i class="bi bi-card-text mr-1"></i>
                                            Meta
                                        </span>
                                    </label>
                                    <label class="flex items-center gap-2 cursor-pointer">
                                        <input type="checkbox" id="noindexAuditCheckbox" class="w-4 h-4 text-indigo-600 border-gray-300 rounded focus:ring-indigo-500" checked>
                                        <span class="text-sm font-medium text-gray-700">
                                            <i class="bi bi-eye-slash mr-1"></i>
                                            Noindex
                                        </span>
                                    </label>
                                    <label class="flex items-center gap-2 cursor-pointer">
                                        <input type="checkbox" id="faqAuditCheckbox" class="w-4 h-4 text-indigo-600 border-gray-300 rounded focus:ring-indigo-500" checked>
                                        <span class="text-sm font-medium text-gray-700">
                                            <i class="bi bi-question-circle mr-1"></i>
                                            FAQ
                                        </span>
                                    </label>
                                    <label class="flex items-center gap-2 cursor-pointer">
                                        <input type="checkbox" id="loremAuditCheckbox" class="w-4 h-4 text-indigo-600 border-gray-300 rounded focus:ring-indigo-500" checked>
                                        <span class="text-sm font-medium text-gray-700">
                                            <i class="bi bi-file-text mr-1"></i>
                                            Lorem
                                        </span>
                                    </label>
                                    <label class="flex items-center gap-2 cursor-pointer">
                                        <input type="checkbox" id="stagingAuditCheckbox" class="w-4 h-4 text-indigo-600 border-gray-300 rounded focus:ring-indigo-500" checked>
                                        <span class="text-sm font-medium text-gray-700">
                                            <i class="bi bi-hdd-network mr-1"></i>
                                            Staging
                                        </span>
                                    </label>
                                    <label class="flex items-center gap-2 cursor-pointer">
                                        <input type="checkbox" id="wordAuditCheckbox" class="w-4 h-4 text-indigo-600 border-gray-300 rounded focus:ring-indigo-500">
                                        <span class="text-sm font-medium text-gray-700">
                                            <i class="bi bi-search mr-1"></i>
                                            Word Occurrence
                                        </span>
                                    </label>
                                </div>
                                <button id="runAuditsBtn" class="btn btn-primary">
                                    <i class="bi bi-play-circle mr-2"></i>
                                    Run Selected Audits
                                </button>
                                <button id="runSelectedPagesBtn" class="btn btn-ghost">
                                    <i class="bi bi-check2-square mr-2"></i>
                                    Run Selected Pages
                                </button>
                            </div>

                            <!-- Word Occurrence Keyword Input -->
                            <div id="wordOccurrenceInputArea" class="mt-4 pt-4 border-t border-gray-100 hidden">
                                <label class="block text-sm font-semibold text-gray-700 mb-2">
                                    <i class="bi bi-search mr-1"></i>
                                    Word Occurrence Keywords
                                </label>
                                <div class="flex flex-col sm:flex-row gap-2">
                                    <input
                                        type="text"
                                        id="wordKeywordInput"
                                        placeholder="e.g. solar table lamp, free shipping, contact us"
                                        class="flex-1 px-4 py-2 text-sm border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500"
                                    >
                                </div>
                                <p class="text-xs text-gray-500 mt-1">
                                    Enter a single keyword, a phrase, or multiple comma-separated keywords. Required when Word Occurrence is selected.
                                </p>
                                <!-- Search History / Suggestions -->
                                <div id="wordSearchHistory" class="mt-2 flex flex-wrap gap-2"></div>
                            </div>
                        </div>
                        
                        <!-- Job Status Panel -->
                        <div id="jobStatusWrapper" class="px-6 py-3 bg-white border-b border-gray-200">
                            <div class="flex items-center justify-between mb-2">
                                <h5 class="text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                    <i class="bi bi-lightning mr-1"></i>Background Jobs
                                </h5>
                                <button onclick="loadJobStatusPanel()" class="text-xs text-gray-400 hover:text-indigo-600" title="Refresh">
                                    <i class="bi bi-arrow-clockwise"></i>
                                </button>
                            </div>
                            <div id="jobStatusPanel">
                                <p class="text-xs text-gray-400 text-center py-1">Loading...</p>
                            </div>
                        </div>
                        
                        <!-- Retry / Resume Info Panel -->
                        <div id="retryInfoPanel" class="px-6 py-3 bg-orange-50 border-b border-orange-100 hidden">
                            <!-- Populated by loadRetryInfo() -->
                        </div>
                        
                        <!-- Processing Health Panel -->
                        <div id="healthPanel" class="px-6 py-2 bg-gray-50 border-b border-gray-200">
                            <!-- Populated by loadHealthPanel() -->
                        </div>
                        
                        <!-- Audit result summary (project-audits.js) -->
                        <div id="auditSummaryStats" class="px-6 py-4 bg-gray-50 border-b border-gray-200 empty:hidden"></div>

                        <!-- Manual override summary (overrides.js) -->
                        <div id="overrideSummaryCards" class="px-6 py-3 bg-white border-b border-gray-200 flex flex-wrap gap-2 empty:hidden"></div>

                        <!-- URL Stats -->
                        <div id="pagesStats" class="px-6 py-4 bg-gray-50 border-b border-gray-200">
                            <!-- Stats will be loaded here -->
                            <div class="text-center py-2">
                                <p class="text-sm text-gray-600">Loading statistics...</p>
                            </div>
                        </div>
                        
                        <!-- URLs Table -->
                        <div class="overflow-x-auto">
                            <table class="w-full">
                                <thead class="bg-gray-50 border-b border-gray-200">
                                    <tr>
                                        <th class="px-4 py-3 text-left">
                                            <input type="checkbox" id="selectAllPages" />
                                        </th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                            URL
                                        </th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                            H1
                                        </th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                            Meta
                                        </th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                            Noindex
                                        </th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                            FAQ
                                        </th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                            Lorem
                                        </th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                            Staging
                                        </th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                            Word
                                        </th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                            Actions
                                        </th>
                                    </tr>
                                </thead>
                                <tbody id="pagesTableBody" class="bg-white divide-y divide-gray-200">
                                    <!-- URLs will be loaded here -->
                                    <tr>
                                        <td colspan="10" class="px-6 py-12 text-center">
                                            <div class="flex flex-col items-center justify-center">
                                                <div class="animate-spin rounded-full h-12 w-12 border-b-2 border-indigo-600 mb-4"></div>
                                                <p class="text-sm text-gray-600">Loading URLs...</p>
                                            </div>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        
                        <!-- Pagination -->
                        <div id="pagesPagination" class="px-6 py-4 border-t border-gray-200 flex items-center justify-center gap-2 hidden">
                            <!-- Pagination will be loaded here -->
                        </div>
                    </div>
                    
                    <?php if ($isSuper): ?>
                    <!-- Access Tab Content -->
                    <div id="accessTabContent" class="workspace-tab-content hidden" role="tabpanel">
                        <div class="px-6 py-5 border-b border-gray-200 dark:border-gray-800">
                            <h2 class="text-lg font-bold">Who can see this project</h2>
                            <p class="text-sm text-gray-600 dark:text-gray-400 mt-1">Super Admins always see every project. Tick the users who should see this one and its client report.</p>
                        </div>
                        <div class="p-6">
                            <div class="relative max-w-sm">
                                <i class="bi bi-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400" aria-hidden="true"></i>
                                <input type="search" id="accessSearch" class="input !pl-9" placeholder="Filter users" aria-label="Filter users">
                            </div>
                            <div id="accessList" class="sheet mt-4 divide-y divide-gray-100 dark:divide-gray-800 max-h-[28rem] overflow-y-auto">
                                <p class="px-4 py-3 text-sm text-gray-400">Loading users…</p>
                            </div>
                            <div class="flex items-center gap-3 mt-4">
                                <button type="button" class="btn btn-primary" id="saveAccessBtn" disabled>Save access</button>
                                <span class="text-sm text-gray-500" id="accessStatus" aria-live="polite"></span>
                                <a href="/users.php" class="text-sm text-indigo-700 hover:underline ml-auto">Add a new user</a>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
                
                <!-- Project Activity Log -->
                <div class="mt-6 sheet">
                    <div class="px-6 py-4 border-b border-gray-200">
                        <h2 class="text-base font-bold">Activity</h2>
                    </div>
                    <div class="p-6">
                        <div class="space-y-4">
                            <?php 
                            $activities = $projectService->getActivityLogs($project['id'], 10);
                            if (empty($activities)): 
                            ?>
                                <p class="text-sm text-gray-500 text-center py-4">No activity yet</p>
                            <?php else: ?>
                                <?php foreach ($activities as $activity): ?>
                                    <div class="flex items-start gap-3 pb-4 border-b border-gray-100 last:border-0">
                                        <div class="w-8 h-8 bg-indigo-100 rounded-full flex items-center justify-center flex-shrink-0">
                                            <i class="bi bi-clock text-indigo-600 text-sm"></i>
                                        </div>
                                        <div class="flex-1 min-w-0">
                                            <p class="text-sm font-medium text-gray-800"><?= htmlspecialchars($activity['activity_description']) ?></p>
                                            <p class="text-xs text-gray-500 mt-1">
                                                by <?= htmlspecialchars($activity['user_name']) ?> • 
                                                <?= timeAgo($activity['created_at']) ?>
                                            </p>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                
</div>

    <!-- Add Sitemap Modal -->
    <div id="addSitemapModal" class="fixed inset-0 bg-ink/60 z-[60] hidden flex items-start justify-center p-4 pt-[8vh]" role="dialog" aria-modal="true">
        <div class="modal !max-w-lg">
            <div class="px-6 py-5 border-b border-gray-200">
                <div class="flex items-center justify-between">
                    <h3 class="text-xl font-bold text-gray-800">Add Sitemap Manually</h3>
                    <button id="closeAddSitemapModal" class="text-gray-400 hover:text-gray-600">
                        <i class="bi bi-x-lg text-xl"></i>
                    </button>
                </div>
            </div>
            <div class="px-6 py-6">
                <form id="addSitemapForm">
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">
                            Sitemap URL <span class="text-red-500">*</span>
                        </label>
                        <input 
                            type="text" 
                            id="sitemapUrlInput"
                            name="sitemap_url"
                            placeholder="https://example.com/sitemap.xml"
                            class="w-full px-4 py-3 text-sm border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500"
                            required
                        >
                        <p class="text-xs text-gray-500 mt-2">
                            <i class="bi bi-info-circle mr-1"></i>
                            Enter the full URL of your sitemap XML file
                        </p>
                        <p id="sitemapUrlError" class="text-xs text-red-600 mt-1 hidden"></p>
                    </div>
                    <div class="mt-4 hidden" id="addSitemapValidationMessage">
                        <div class="bg-red-50 border border-red-200 rounded-lg p-3">
                            <p class="text-sm text-red-700">
                                <i class="bi bi-exclamation-circle mr-2"></i>
                                <span id="addSitemapValidationText"></span>
                            </p>
                        </div>
                    </div>
                    <div class="mt-4 hidden" id="addSitemapSuccessMessage">
                        <div class="bg-green-50 border border-green-200 rounded-lg p-3">
                            <p class="text-sm text-green-700">
                                <i class="bi bi-check-circle mr-2"></i>
                                Sitemap added successfully!
                            </p>
                        </div>
                    </div>
                </form>
            </div>
            <div class="px-6 py-5 border-t border-gray-200 bg-gray-50 flex justify-end gap-3 rounded-b-2xl">
                <button id="cancelAddSitemapModal" class="btn btn-ghost">
                    Cancel
                </button>
                <button type="submit" id="addSitemapSubmitBtn" form="addSitemapForm" class="btn btn-primary">
                    <i class="bi bi-plus-lg mr-2"></i>
                    Add Sitemap
                </button>
            </div>
        </div>
    </div>
    
    <script>
        // Project data
        const projectId = <?= (int) $project['id'] ?>;
        const projectUuid = <?= json_encode($project['uuid']) ?>;
        window.APP = { isSuperAdmin: <?= $isSuper ? 'true' : 'false' ?> };
    </script>
<?php require __DIR__ . '/templates/layout/app-end.php'; ?>
    <script>
        // Initialize the Manual Override system for this project (loads override
        // map + summary from routes/overrides.php and injects the popup).
        (function () {
            function initOverrides() {
                if (window.OverrideSystem && typeof window.OverrideSystem.init === 'function') {
                    window.OverrideSystem.init(projectId);
                }
            }
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', initOverrides);
            } else {
                initOverrides();
            }
        })();
    </script>
    
    <script>
        // Tab switching (ARIA tabs). #access opens the Access tab.
        const tabs = {};
        ['sitemaps', 'urls', 'access'].forEach(name => {
            const btn = document.getElementById(name + 'Tab');
            if (btn) tabs[name] = { btn: btn, content: document.getElementById(name + 'TabContent') };
        });

        function setActiveTab(tabName) {
            if (!tabs[tabName]) return;
            Object.keys(tabs).forEach(key => {
                const on = key === tabName;
                tabs[key].btn.setAttribute('aria-selected', String(on));
                tabs[key].btn.classList.toggle('active', on);
                tabs[key].content.classList.toggle('hidden', !on);
            });
            if (tabName === 'urls' && typeof initializePagesTab === 'function') {
                initializePagesTab();
            }
            if (tabName === 'access' && typeof initAccessTab === 'function') {
                initAccessTab();
            }
            if (history.replaceState) history.replaceState(null, '', '#' + tabName);
        }

        Object.keys(tabs).forEach(key => tabs[key].btn.addEventListener('click', () => setActiveTab(key)));
        if (tabs[location.hash.slice(1)]) setActiveTab(location.hash.slice(1));

        // Client report: create if needed, then open /report/<slug>
        async function openProjectReport(btn) {
            const tab = window.open('about:blank', '_blank');
            UI.busy(btn, true);
            const res = await UI.api('/api/reports', { action: 'create', project_id: projectId }, 'POST');
            UI.busy(btn, false);
            if (res.success && res.report && res.report.report_slug) {
                const url = '/report/' + encodeURIComponent(res.report.report_slug);
                if (tab) tab.location.href = url; else location.href = url;
            } else {
                if (tab) tab.close();
                UI.toast(res.error || 'Could not open the report', 'error');
            }
        }

        // Access tab (Super Admin): assign users to this project
        let accessLoaded = false, accessSaved = [], accessUsers = [];
        function initAccessTab() {
            if (accessLoaded || !document.getElementById('accessList')) return;
            accessLoaded = true;
            UI.api('/api/users', { action: 'project_users', project_id: projectId }).then(res => {
                const list = document.getElementById('accessList');
                if (!res.success) { list.innerHTML = '<p class="px-4 py-3 text-sm text-red-700">' + UI.esc(res.error || 'Could not load users') + '</p>'; return; }
                accessUsers = res.users || [];
                accessSaved = (res.assigned || []).map(u => Number(u.id));
                paintAccess();
            });
        }
        function paintAccess() {
            const list = document.getElementById('accessList');
            const q = (document.getElementById('accessSearch').value || '').toLowerCase();
            if (!accessUsers.length) {
                list.innerHTML = '<p class="px-4 py-6 text-sm text-gray-500 text-center">No users yet. <a class="text-indigo-700 hover:underline" href="/users.php">Add one</a> to share this project.</p>';
                return;
            }
            const checked = new Set(currentAccess());
            list.innerHTML = accessUsers.filter(u => !q || (u.name + ' ' + u.username + ' ' + u.email).toLowerCase().includes(q)).map(u => `
                <label class="flex items-center gap-3 px-4 py-2.5 hover:bg-gray-50 dark:hover:bg-gray-900 cursor-pointer">
                    <input type="checkbox" value="${Number(u.id)}" class="w-4 h-4 rounded text-indigo-600 access-box" ${checked.has(Number(u.id)) ? 'checked' : ''}>
                    <span class="avatar sm alt">${UI.esc(UI.initials(u.name))}</span>
                    <span class="flex-1 min-w-0"><span class="block text-sm font-medium truncate">${UI.esc(u.name)}</span>
                    <span class="block font-mono text-xs text-gray-500 truncate">@${UI.esc(u.username)} · ${UI.esc(u.email)}</span></span>
                    ${u.status !== 'active' ? '<span class="pill pill-inactive">Inactive</span>' : ''}
                </label>`).join('') || '<p class="px-4 py-3 text-sm text-gray-500">No users match.</p>';
        }
        let accessDraft = null;
        function currentAccess() { return accessDraft || accessSaved; }
        document.addEventListener('change', e => {
            if (!e.target.classList.contains('access-box')) return;
            const set = new Set(currentAccess());
            e.target.checked ? set.add(Number(e.target.value)) : set.delete(Number(e.target.value));
            accessDraft = Array.from(set);
            const dirty = accessDraft.slice().sort().join() !== accessSaved.slice().sort().join();
            document.getElementById('saveAccessBtn').disabled = !dirty;
            document.getElementById('accessStatus').textContent = dirty ? 'Unsaved changes' : '';
        });
        document.getElementById('accessSearch') && document.getElementById('accessSearch').addEventListener('input', paintAccess);
        document.getElementById('saveAccessBtn') && document.getElementById('saveAccessBtn').addEventListener('click', function () {
            const btn = this;
            UI.busy(btn, true, 'Saving');
            UI.api('/api/users', { action: 'set_project_users', project_id: projectId, user_ids: currentAccess() }, 'POST').then(res => {
                UI.busy(btn, false);
                if (!res.success) { UI.toast(res.error || 'Could not save access', 'error'); return; }
                accessSaved = res.assigned.map(u => Number(u.id));
                accessDraft = null;
                btn.disabled = true;
                document.getElementById('accessStatus').textContent = 'Saved';
                const n = res.assigned.length;
                document.getElementById('accessSummary').textContent = n ? n + ' ' + (n === 1 ? 'user' : 'users') + ' plus Super Admins' : 'Only Super Admins can see this project';
                document.getElementById('accessAvatars').innerHTML = res.assigned.slice(0, 6).map(u => '<span class="avatar sm alt ring-2 ring-white dark:ring-gray-900" title="' + UI.esc(u.name) + '">' + UI.esc(UI.initials(u.name)) + '</span>').join('');
                UI.toast('Access saved');
            });
        });
    </script>
    
</body>
</html>
