<?php
/**
 * Public Report Page — Interactive Client-Facing SEO Report
 * 
 * URL: /report/client-name-a81x/
 * 
 * No authentication required for public reports.
 * Read-only. No admin controls, no internal IDs, no system data exposed.
 */

require __DIR__ . '/app/bootstrap.php';

use App\Modules\Reports\ReportService;

$slug = input('slug');

if (!$slug) {
    http_response_code(404);
    include __DIR__ . '/templates/report-404.php';
    exit;
}

$reportService = new ReportService();
// Public reports for everyone; private reports only for their owner (preview)
$report = $reportService->getReportBySlug((string) $slug);

if (!$report) {
    http_response_code(404);
    include __DIR__ . '/templates/report-404.php';
    exit;
}

$projectId = (int) $report['project_id'];

// Owners get a lock button to switch public/private; visitors never see it.
// Only Super Admins may change visibility (the API enforces this too)
$isOwner = \App\Services\AuthorizationService::getInstance()->canAccessProject($projectId)
    && (new \App\Services\AuthService())->isSuperAdmin();
$isPublic = ($report['visibility'] ?? 'private') === 'public';
$csrfToken = $isOwner ? (\App\Middleware\CsrfMiddleware::getToken() ?: \App\Middleware\CsrfMiddleware::generateToken()) : '';
$data = $reportService->generateForReport($report);

$hero = $data['hero'];
$overview = $data['overview'];
$modules = $data['modules'];
$pages = $data['pages'];
$summary = $data['summary'] ?? [];

// Strip internal IDs before exposing to public page
$publicPages = array_map(function ($p) {
    unset($p['id']);
    return $p;
}, $pages);

// Encode pages as JSON for JS-driven interactivity
$pagesJson = json_encode($publicPages, JSON_HEX_TAG | JSON_HEX_AMP);
$modulesJson = json_encode($modules, JSON_HEX_TAG | JSON_HEX_AMP);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($hero['project_name']) ?> · SEO audit report</title>
    <meta name="robots" content="noindex, nofollow">
    <?php if ($isOwner): ?><meta name="csrf-token" content="<?= htmlspecialchars($csrfToken) ?>"><?php endif; ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,500..800&family=Inter:wght@400;500;600;700&display=swap">
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="<?= assetUrl('js/tw-config.js') ?>"></script>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <link rel="stylesheet" href="<?= assetUrl('css/app.css') ?>">
    <style>
        /* Status badges (rendered by report.js) */
        .s-badge { display:inline-flex; align-items:center; gap:3px; padding:2px 10px; border-radius:9999px; font-size:11px; font-weight:600; white-space:nowrap; }
        .s-pass { color:#15803d; background:#f0fdf4; box-shadow: inset 0 0 0 1px #bbf7d0; }
        .s-warning { color:#a16207; background:#fefce8; box-shadow: inset 0 0 0 1px #fef08a; }
        .s-fail { color:#dc2626; background:#fef2f2; box-shadow: inset 0 0 0 1px #fecaca; }
        .s-error { color:#b91c1c; background:#fef2f2; box-shadow: inset 0 0 0 1px #fecaca; }
        .s-none { color:#71717A; background:#FAFAFA; box-shadow: inset 0 0 0 1px #E4E4E7; }

        .expand-content { max-height:0; overflow:hidden; transition:max-height 0.3s ease-out, opacity 0.2s ease; opacity:0; }
        .expand-content.open { max-height:800px; opacity:1; transition:max-height 0.4s ease-in, opacity 0.3s ease; }

        /* Filter chips: portfolio nav pills */
        .filter-chip { cursor:pointer; transition: background-color 0.25s, color 0.25s, box-shadow 0.25s; color: var(--text-2); background: transparent; box-shadow: inset 0 0 0 1px var(--rule); border: 0 !important; }
        .filter-chip.active { background: var(--accent); color:#fff; box-shadow:none; }
        .filter-chip:not(.active):hover { background: var(--accent-soft); color: var(--accent); box-shadow: inset 0 0 0 1px var(--accent-soft-2); }
        .filter-chip-card.active, .module-filter-card.active { border-color: var(--accent) !important; box-shadow: 0 0 0 3px rgba(19,78,74,0.12); }

        .sort-btn .sort-icon { transition:transform 0.2s; }
        .sort-btn.asc .sort-icon { transform:rotate(0deg); }
        .sort-btn.desc .sort-icon { transform:rotate(180deg); }
        html { scroll-behavior:smooth; scroll-padding-top: 6rem; }
        .custom-scroll::-webkit-scrollbar { width:6px; height:6px; }
        .custom-scroll::-webkit-scrollbar-track { background:#F4F4F5; border-radius:3px; }
        .custom-scroll::-webkit-scrollbar-thumb { background:#D4D4D8; border-radius:3px; }

        /* Portfolio elements */
        .eyebrow-dash { display:inline-flex; align-items:center; gap:0.75rem; font-size:0.75rem; font-weight:600; letter-spacing:0.14em; text-transform:uppercase; color: var(--accent-2); }
        .eyebrow-dash::before { content:""; width:1.5rem; height:2px; background: var(--accent); border-radius:2px; }
        .nav-pill { padding:0.4rem 0.9rem; border-radius:999px; font-size:0.875rem; font-weight:500; color: var(--text-2); transition: background-color 0.25s, color 0.25s; }
        .nav-pill:hover { background: var(--accent-soft); color: var(--accent); }
        .figure-rule > * + * { border-left: 1px solid var(--rule); }
        .health-ring svg { transform:rotate(-90deg); }
        .copy-tooltip { position:absolute; top:calc(100% + 8px); left:50%; transform:translateX(-50%); background: var(--ink); color:#fff; padding:4px 10px; border-radius:999px; font-size:11px; white-space:nowrap; opacity:0; transition:opacity 0.2s; pointer-events:none; }
        .copy-tooltip.show { opacity:1; }
        .icon-btn { width:2.5rem; height:2.5rem; padding:0 !important; }

        @media print {
            body { background:#fff !important; -webkit-print-color-adjust:exact; print-color-adjust:exact; }
            header.report-nav { position:static !important; box-shadow:none !important; }
            .no-print, .no-print * { display:none !important; }
            .filter-chip, .filter-chip-card, .module-filter-card { pointer-events:none; }
            #reportSearch, #clearSearch, .sort-btn .sort-icon, .expand-toggle, .pg-btn, #paginationControls { display:none !important; }
            .expand-content { max-height:none !important; opacity:1 !important; overflow:visible !important; }
            section, main, footer { break-inside:avoid; }
            table { font-size:10px !important; }
        }
    </style>
</head>
<body class="antialiased" style="background: var(--page);">

    <!-- Floating pill navigation (portfolio style) -->
    <header class="report-nav sticky top-3 z-50 px-3 sm:px-6 no-print-shadow">
        <div class="max-w-7xl mx-auto bg-white/90 backdrop-blur border border-gray-200 rounded-full shadow-[0_8px_30px_-12px_rgba(24,24,27,0.18)] pl-3 pr-2 py-2 flex items-center justify-between gap-3">
            <a href="#top" class="flex items-center gap-2.5 min-w-0">
                <span class="avatar"><?= htmlspecialchars(\App\Models\User::initials($hero['project_name'])) ?></span>
                <span class="hidden sm:block min-w-0">
                    <span class="block text-sm font-bold text-gray-900 truncate font-display"><?= htmlspecialchars($hero['project_name']) ?></span>
                    <span class="block text-xs text-gray-500">SEO audit report</span>
                </span>
            </a>
            <nav class="hidden md:flex items-center gap-1 no-print" aria-label="Report sections">
                <a href="#overview" class="nav-pill">Overview</a>
                <a href="#summary" class="nav-pill">Summary</a>
                <a href="#modules" class="nav-pill">Checks</a>
                <a href="#results" class="nav-pill">Pages</a>
            </nav>
            <div class="flex items-center gap-1.5 no-print">
                <?php if ($isOwner): ?>
                <button type="button" id="visibilityBtn" class="btn btn-ghost icon-btn"
                        data-project-id="<?= (int) $projectId ?>"
                        data-visibility="<?= $isPublic ? 'public' : 'private' ?>"
                        aria-pressed="<?= $isPublic ? 'false' : 'true' ?>">
                    <i class="bi <?= $isPublic ? 'bi-unlock' : 'bi-lock-fill' ?>" aria-hidden="true"></i>
                </button>
                <?php endif; ?>
                <div class="relative" id="copyLinkWrap">
                    <button id="copyLinkBtn" class="btn btn-ghost icon-btn sm:!w-auto sm:!px-4" data-tip="Copy the link to this report">
                        <i class="bi bi-link-45deg"></i><span class="hidden lg:inline">Copy link</span>
                    </button>
                    <span class="copy-tooltip" id="copyTooltip">Link copied</span>
                </div>
                <button id="exportCsvBtn" class="btn btn-ghost hidden sm:inline-flex" data-tip="Download every page's results as a spreadsheet (CSV)">
                    <i class="bi bi-filetype-csv"></i><span class="hidden lg:inline">CSV</span>
                </button>
                <button id="exportPdfBtn" class="btn btn-primary" data-tip="Download this report as a PDF">
                    <i class="bi bi-download"></i><span class="hidden lg:inline">PDF</span>
                </button>
            </div>
        </div>
    </header>

    <?php
    $score = (int) ($summary['health_score'] ?? 0);
    $scoreTone = $score >= 80 ? 'text-green-700' : ($score >= 50 ? 'text-amber-700' : 'text-red-700');
    $scoreWord = $score >= 80 ? 'In good shape' : ($score >= 50 ? 'Needs some work' : 'Needs attention');
    ?>

    <!-- Hero -->
    <section id="top" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-14 sm:pt-20 pb-12">
        <div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)] gap-10 lg:gap-16 items-center">
            <div>
                <p class="eyebrow-dash">SEO audit report</p>
                <h1 class="font-display font-extrabold tracking-tight leading-[1.04] text-[2.5rem] sm:text-6xl mt-5 text-gray-900">
                    <?= htmlspecialchars($hero['project_name']) ?>
                </h1>
                <p class="text-base font-medium text-accent-600 mt-3 break-all"><?= htmlspecialchars($hero['domain']) ?></p>
                <p class="text-lg text-gray-500 mt-5 max-w-xl leading-relaxed">
                    Every page in the sitemap checked for headings, meta tags, indexing, FAQ schema, placeholder text and staging links.
                </p>
                <dl class="flex flex-wrap figure-rule mt-9">
                    <div class="pr-8"><dt class="sr-only">Pages</dt><dd class="font-display font-bold text-4xl text-gray-900"><?= number_format((int) $hero['total_urls']) ?></dd><dd class="text-sm text-gray-500 mt-1">Pages in sitemap</dd></div>
                    <div class="px-8"><dt class="sr-only">Audited</dt><dd class="font-display font-bold text-4xl text-gray-900"><?= number_format((int) $hero['audited_pages']) ?></dd><dd class="text-sm text-gray-500 mt-1">Pages audited</dd></div>
                    <?php if ($hero['last_audit_date']): ?>
                    <div class="pl-8"><dt class="sr-only">Last audit</dt><dd class="font-display font-bold text-4xl text-gray-900"><?= date('j M', strtotime($hero['last_audit_date'])) ?></dd><dd class="text-sm text-gray-500 mt-1">Last audit, <?= date('Y', strtotime($hero['last_audit_date'])) ?></dd></div>
                    <?php endif; ?>
                </dl>
            </div>

            <!-- Health score card (portfolio "current role" card) -->
            <div class="rounded-[1.5rem] border border-accent-100 bg-accent-50 p-7 sm:p-8">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-[0.12em] text-accent-600">Health score</p>
                        <p class="font-display text-2xl font-bold text-gray-900 mt-1"><?= $scoreWord ?></p>
                    </div>
                    <span class="pill pill-user">Overall</span>
                </div>
                <div class="flex items-center gap-6 mt-6">
                    <div class="health-ring relative w-28 h-28 flex-shrink-0">
                        <svg width="112" height="112" viewBox="0 0 100 100" aria-hidden="true">
                            <circle cx="50" cy="50" r="42" fill="none" stroke="#dcf3ec" stroke-width="9"/>
                            <circle cx="50" cy="50" r="42" fill="none" stroke="#134e4a" stroke-width="9"
                                stroke-dasharray="<?= round($score / 100 * 263.9) ?> 263.9" stroke-linecap="round"/>
                        </svg>
                        <span class="absolute inset-0 flex items-center justify-center font-display text-3xl font-extrabold text-gray-900"><?= $score ?><span class="text-lg">%</span></span>
                    </div>
                    <p class="text-sm text-gray-600 leading-relaxed">
                        <b class="text-gray-900"><?= number_format((int) ($summary['total_passed'] ?? 0)) ?></b> of
                        <b class="text-gray-900"><?= number_format((int) ($summary['total_checks'] ?? 0)) ?></b> checks passed across all audited pages.
                    </p>
                </div>
                <div class="grid grid-cols-3 figure-rule mt-7 pt-6 border-t border-accent-100 text-center">
                    <div><p class="font-display text-2xl font-bold text-green-700"><?= number_format((int) $overview['passed']) ?></p><p class="text-xs text-gray-500 mt-0.5">Pages passing</p></div>
                    <div><p class="font-display text-2xl font-bold text-amber-700"><?= number_format((int) $overview['warnings']) ?></p><p class="text-xs text-gray-500 mt-0.5">With warnings</p></div>
                    <div><p class="font-display text-2xl font-bold text-red-700"><?= number_format((int) $overview['failed']) ?></p><p class="text-xs text-gray-500 mt-0.5">Failing</p></div>
                </div>
            </div>
        </div>
    </section>

    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pb-16">

        <!-- Overview: click to filter the pages table -->
        <section id="overview" class="pt-10 border-t border-gray-200">
            <div class="flex flex-wrap items-end justify-between gap-3 mb-6">
                <div>
                    <p class="eyebrow-dash">Overview</p>
                    <h2 class="font-display text-3xl font-bold text-gray-900 mt-3">Pages by result</h2>
                </div>
                <p class="text-sm text-gray-500">Pick a result to filter the pages below.</p>
            </div>
            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3 sm:gap-4">
                <?php
                $cards = [
                    ['all', 'All pages', $overview['total'], 'text-gray-900'],
                    ['pass', 'Passing', $overview['passed'], 'text-green-700'],
                    ['warning', 'Warnings', $overview['warnings'], 'text-amber-700'],
                    ['fail', 'Failing', $overview['failed'], 'text-red-700'],
                    ['error', "Couldn't check", $overview['errors'], 'text-red-500'],
                    ['none', 'Not audited', $overview['not_audited'], 'text-gray-400'],
                ];
                foreach ($cards as [$key, $label, $n, $tone]): ?>
                <button type="button" class="sheet card-hover text-left p-5 filter-chip-card" data-filter="<?= $key ?>">
                    <p class="font-display text-3xl font-bold <?= $tone ?>"><?= number_format((int) $n) ?></p>
                    <p class="text-sm text-gray-500 mt-1"><?= $label ?></p>
                </button>
                <?php endforeach; ?>
            </div>
        </section>

        <!-- Summary -->
        <?php if (!empty($summary)): ?>
        <section id="summary" class="pt-16">
            <p class="eyebrow-dash">Summary</p>
            <h2 class="font-display text-3xl sm:text-4xl font-bold text-gray-900 mt-3 max-w-2xl leading-tight">What to fix <span class="text-accent-600">first.</span></h2>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mt-8">
                <div class="sheet p-6">
                    <div class="flex items-center gap-3"><span class="w-11 h-11 rounded-2xl bg-red-50 text-red-700 flex items-center justify-center"><i class="bi bi-exclamation-triangle"></i></span><h3 class="font-display text-lg font-bold text-gray-900">Checks with most issues</h3></div>
                    <?php if (!empty($summary['top_problems'])): ?>
                    <ul class="mt-5 space-y-3">
                        <?php foreach (array_slice($summary['top_problems'], 0, 4) as $prob): ?>
                        <li class="flex items-center justify-between gap-3 text-sm"><span class="text-gray-700"><i class="bi <?= htmlspecialchars($prob['icon']) ?> mr-1.5 text-accent-600"></i><?= htmlspecialchars($prob['label']) ?></span><span class="font-semibold text-red-700"><?= (int) $prob['issue_count'] ?></span></li>
                        <?php endforeach; ?>
                    </ul>
                    <?php else: ?><p class="mt-5 text-sm text-green-700 font-medium">No check has problems.</p><?php endif; ?>
                </div>
                <div class="sheet p-6">
                    <div class="flex items-center gap-3"><span class="w-11 h-11 rounded-2xl bg-amber-50 text-amber-700 flex items-center justify-center"><i class="bi bi-list-check"></i></span><h3 class="font-display text-lg font-bold text-gray-900">Most common issues</h3></div>
                    <?php if (!empty($summary['common_issues'])): ?>
                    <ul class="mt-5 space-y-3">
                        <?php foreach (array_slice($summary['common_issues'], 0, 4) as $issue): ?>
                        <li class="flex items-center justify-between gap-3 text-sm"><span class="text-gray-700"><?= htmlspecialchars($issue['label']) ?></span><span class="s-badge <?= $issue['result_status'] === 'FAIL' ? 's-fail' : ($issue['result_status'] === 'WARNING' ? 's-warning' : 's-error') ?>"><?= (int) $issue['cnt'] ?></span></li>
                        <?php endforeach; ?>
                    </ul>
                    <?php else: ?><p class="mt-5 text-sm text-green-700 font-medium">No issues found.</p><?php endif; ?>
                </div>
                <div class="sheet p-6">
                    <div class="flex items-center gap-3"><span class="w-11 h-11 rounded-2xl bg-accent-50 text-accent-600 flex items-center justify-center"><i class="bi bi-flag"></i></span><h3 class="font-display text-lg font-bold text-gray-900">Pages needing attention</h3></div>
                    <?php if (!empty($summary['pages_needing_attention'])): ?>
                    <ul class="mt-5 space-y-3">
                        <?php foreach (array_slice($summary['pages_needing_attention'], 0, 4) as $p):
                            $short = preg_replace('#^https?://[^/]+#', '', $p['original_url']) ?: '/'; ?>
                        <li class="flex items-center justify-between gap-3 text-sm"><span class="text-gray-700 truncate" title="<?= htmlspecialchars($p['original_url']) ?>"><?= htmlspecialchars($short) ?></span><span class="font-semibold text-red-700 whitespace-nowrap"><?= (int) $p['fail_count'] ?> failing</span></li>
                        <?php endforeach; ?>
                    </ul>
                    <?php else: ?><p class="mt-5 text-sm text-green-700 font-medium">Every page is healthy.</p><?php endif; ?>
                </div>
            </div>
        </section>
        <?php endif; ?>

        <!-- Checks (portfolio "industries" cards) -->
        <?php if (!empty($modules)): ?>
        <section id="modules" class="pt-16">
            <p class="eyebrow-dash">Checks</p>
            <h2 class="font-display text-3xl sm:text-4xl font-bold text-gray-900 mt-3 leading-tight">Results by <span class="text-accent-600">check.</span></h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4 mt-8">
                <?php foreach (array_values($modules) as $i => $mod):
                    $passRate = $mod['total'] > 0 ? round(($mod['pass'] / $mod['total']) * 100) : 0; ?>
                <button type="button" class="sheet card-hover text-left p-6 module-filter-card flex flex-col" data-module="<?= htmlspecialchars($mod['module_name']) ?>">
                    <div class="flex items-start justify-between w-full">
                        <span class="w-12 h-12 rounded-2xl bg-accent-50 text-accent-600 flex items-center justify-center text-lg"><i class="bi <?= htmlspecialchars($mod['icon']) ?>"></i></span>
                        <span class="text-sm text-gray-400"><?= str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT) ?></span>
                    </div>
                    <h3 class="font-display text-xl font-bold text-gray-900 mt-5"><?= htmlspecialchars(str_replace(' Audit', '', $mod['label'])) ?></h3>
                    <p class="text-sm text-gray-500 mt-1"><?= $passRate ?>% of <?= number_format((int) $mod['total']) ?> pages pass</p>
                    <div class="w-full h-2 bg-gray-100 rounded-full mt-4 overflow-hidden flex">
                        <?php $t = max(1, (int) $mod['total']); ?>
                        <span class="bg-green-600" style="width:<?= round($mod['pass'] / $t * 100, 1) ?>%"></span>
                        <span class="bg-amber-500" style="width:<?= round($mod['warning'] / $t * 100, 1) ?>%"></span>
                        <span class="bg-red-600" style="width:<?= round(($mod['fail'] + $mod['error']) / $t * 100, 1) ?>%"></span>
                    </div>
                    <p class="text-xs text-gray-600 mt-3"><?= (int) $mod['pass'] ?> pass · <?= (int) $mod['warning'] ?> warning · <span class="<?= ($mod['fail'] + $mod['error']) ? 'text-red-700 font-semibold' : '' ?>"><?= (int) ($mod['fail'] + $mod['error']) ?> failing</span></p>
                    <span class="mt-5 text-sm font-semibold text-accent-600 inline-flex items-center gap-1.5">Show these pages <i class="bi bi-arrow-right"></i></span>
                </button>
                <?php endforeach; ?>
            </div>
        </section>
        <?php endif; ?>

        <!-- Pages -->
        <?php if (!empty($pages)): ?>
        <section id="results" class="pt-16">
            <p class="eyebrow-dash">Pages</p>
            <h2 class="font-display text-3xl sm:text-4xl font-bold text-gray-900 mt-3 leading-tight">Every page, <span class="text-accent-600">every check.</span></h2>
            <div class="sheet mt-8 overflow-clip">
                <div class="p-5 sm:p-6 border-b border-gray-200 flex flex-col gap-4">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                        <p class="text-sm text-gray-500"><span id="resultCount" class="font-semibold text-gray-900"><?= count($pages) ?></span> pages</p>
                        <div class="relative w-full sm:w-80">
                            <input type="text" id="reportSearch" placeholder="Search URL, H1 or meta title" class="input !pl-10 !rounded-full">
                            <i class="bi bi-search absolute left-4 top-1/2 -translate-y-1/2 text-gray-400 text-sm"></i>
                            <button id="clearSearch" class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600 hidden" aria-label="Clear search"><i class="bi bi-x-lg text-xs"></i></button>
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-xs font-semibold uppercase tracking-wider text-gray-400 mr-1">Result</span>
                        <button class="filter-chip active text-xs px-3.5 py-1.5 rounded-full font-medium" data-status="all">All</button>
                        <button class="filter-chip text-xs px-3.5 py-1.5 rounded-full font-medium" data-status="pass">Passing</button>
                        <button class="filter-chip text-xs px-3.5 py-1.5 rounded-full font-medium" data-status="warning">Warnings</button>
                        <button class="filter-chip text-xs px-3.5 py-1.5 rounded-full font-medium" data-status="fail">Failing</button>
                        <button class="filter-chip text-xs px-3.5 py-1.5 rounded-full font-medium" data-status="error">Couldn't check</button>
                        <button class="filter-chip text-xs px-3.5 py-1.5 rounded-full font-medium" data-status="none">Not audited</button>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-xs font-semibold uppercase tracking-wider text-gray-400 mr-1">Check</span>
                        <button class="filter-chip active text-xs px-3.5 py-1.5 rounded-full font-medium" data-module-filter="all">All</button>
                        <button class="filter-chip text-xs px-3.5 py-1.5 rounded-full font-medium" data-module-filter="h1">H1</button>
                        <button class="filter-chip text-xs px-3.5 py-1.5 rounded-full font-medium" data-module-filter="meta">Meta</button>
                        <button class="filter-chip text-xs px-3.5 py-1.5 rounded-full font-medium" data-module-filter="noindex">Indexing</button>
                        <button class="filter-chip text-xs px-3.5 py-1.5 rounded-full font-medium" data-module-filter="faq">FAQ</button>
                        <button class="filter-chip text-xs px-3.5 py-1.5 rounded-full font-medium" data-module-filter="lorem">Placeholder</button>
                        <button class="filter-chip text-xs px-3.5 py-1.5 rounded-full font-medium" data-module-filter="staging">Staging</button>
                        <button class="filter-chip text-xs px-3.5 py-1.5 rounded-full font-medium" data-module-filter="word">Keywords</button>
                    </div>
                </div>

                <div class="hidden lg:block custom-scroll overflow-x-auto">
                    <table class="w-full text-sm" id="resultsTable">
                        <thead class="bg-gray-50 border-b border-gray-200">
                            <tr>
                                <?php foreach ([['url', 'Page', 'left'], ['h1', 'H1', 'center'], ['meta', 'Meta', 'center'], ['noindex', 'Indexing', 'center'], ['faq', 'FAQ', 'center'], ['lorem', 'Placeholder', 'center'], ['staging', 'Staging', 'center'], ['word', 'Keywords', 'center']] as [$key, $label, $align]): ?>
                                <th class="px-<?= $key === 'url' ? '5' : '3' ?> py-3.5 text-<?= $align ?> font-display text-sm font-bold text-gray-900 sort-btn cursor-pointer select-none" data-sort="<?= $key ?>">
                                    <span class="inline-flex items-center gap-1"><?= $label ?> <i class="bi bi-arrow-down-up sort-icon text-gray-400 text-xs"></i></span>
                                </th>
                                <?php endforeach; ?>
                                <th class="px-3 py-3 w-10"><span class="sr-only">Details</span></th>
                            </tr>
                        </thead>
                        <tbody id="resultsBody" class="divide-y divide-gray-100"></tbody>
                    </table>
                </div>

                <div class="lg:hidden" id="mobileResults"></div>

                <div class="px-5 sm:px-6 py-4 border-t border-gray-200 flex flex-col sm:flex-row items-center justify-between gap-3">
                    <p class="text-sm text-gray-500" id="paginationInfo">Showing 1–25 of <?= count($pages) ?></p>
                    <div class="flex items-center gap-2" id="paginationControls"></div>
                </div>

                <div id="noResults" class="hidden px-6 py-14 text-center">
                    <i class="bi bi-search text-3xl text-gray-300"></i>
                    <p class="text-gray-500 mt-3 text-sm">No pages match these filters.</p>
                    <button onclick="resetFilters()" class="btn btn-ghost mt-4">Clear filters</button>
                </div>
            </div>
        </section>
        <?php endif; ?>
    </main>

    <footer class="border-t border-gray-200">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 flex flex-col sm:flex-row items-center justify-between gap-3 text-sm text-gray-500">
            <p><span class="font-display font-bold text-gray-900">Audit</span> <span class="text-accent-600 font-medium">withGufran</span></p>
            <?php if ($hero['last_audit_date']): ?>
            <p>Last updated <?= date('j F Y, g:i A', strtotime($hero['last_audit_date'])) ?> UTC</p>
            <?php endif; ?>
            <p>Made by <span class="font-semibold text-gray-700">Codezyners</span></p>
        </div>
    </footer>

    <div class="toast-stack" id="toastStack" aria-live="polite"></div>

    <script>
        const REPORT_DATA = <?= $pagesJson ?>;
        const MODULE_DATA = <?= $modulesJson ?>;
        const REPORT_SLUG = <?= json_encode($slug) ?>;
        const REPORT_META = {
            projectName: <?= json_encode($hero['project_name']) ?>,
            domain: <?= json_encode($hero['domain']) ?>,
            lastAudit: <?= json_encode($hero['last_audit_date']) ?>,
            totalUrls: <?= json_encode($hero['total_urls']) ?>,
            auditedPages: <?= json_encode($hero['audited_pages']) ?>,
            healthScore: <?= json_encode($summary['health_score'] ?? 0) ?>
        };
    </script>
    <script src="<?= assetUrl('js/ui.js') ?>"></script>
    <script src="<?= assetUrl('js/report.js') ?>"></script>
    <script src="<?= assetUrl('js/report-export.js') ?>"></script>
    <?php if ($isOwner): ?>
    <script>
    // Owner-only: lock button toggles public/private without reloading
    (function () {
        var btn = document.getElementById('visibilityBtn');
        if (!btn) return;
        function paint(vis) {
            var isPublic = vis === 'public';
            btn.dataset.visibility = vis;
            btn.setAttribute('aria-pressed', String(!isPublic));
            btn.innerHTML = '<i class="bi ' + (isPublic ? 'bi-unlock' : 'bi-lock-fill') + '" aria-hidden="true"></i>';
            var tip = isPublic
                ? 'Public: anyone with the link can view this report.\nClick to make it private.'
                : 'Private: only you and people with access to the project can see it.\nClick to make it public.';
            btn.setAttribute('data-tip', tip);
            btn.setAttribute('aria-label', tip.replace('\n', ' '));
        }
        paint(btn.dataset.visibility);
        btn.addEventListener('click', function () {
            var next = btn.dataset.visibility === 'public' ? 'private' : 'public';
            UI.busy(btn, true);
            UI.api('/api/reports', { action: 'visibility', project_id: Number(btn.dataset.projectId), visibility: next }, 'POST').then(function (res) {
                UI.busy(btn, false);
                if (!res.success) { UI.toast(res.error || 'Could not change who can see this report', 'error'); paint(btn.dataset.visibility); return; }
                paint(next);
                UI.toast(next === 'public' ? 'Report is public: anyone with the link can view it' : 'Report is private');
            });
        });
    })();
    </script>
    <?php endif; ?>
</body>
</html>
