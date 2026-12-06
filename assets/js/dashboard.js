/**
 * Dashboard Module — Overview, Activity, Search, Notifications
 * 
 * Provides the polished dashboard experience with:
 * - Overview stats and quick actions
 * - Activity timeline
 * - Global search (instant results)
 * - In-app notifications (dismissible)
 * - Toast messages
 * - Dark mode toggle
 */
(function () {
    'use strict';

    const API = 'api/dashboard';
    let notificationPollInterval = null;

    // --- Public API ---
    window.Dashboard = {
        init: init,
        loadOverview: loadOverview,
        search: doSearch,
        showToast: showToast,
        loadNotifications: loadNotifications
    };

    function init() {
        injectGlobalUI();
        bindSearch();
        bindNotifications();
        // Theme toggle is handled globally by app.js (single persistent manager).
        startNotificationPolling();
    }

    // ==========================================
    // GLOBAL UI INJECTION
    // ==========================================
    function injectGlobalUI() {
        // Toast container
        if (!document.getElementById('toastContainer')) {
            var tc = document.createElement('div');
            tc.id = 'toastContainer';
            tc.className = 'fixed bottom-4 right-4 z-[9999] space-y-2 max-w-sm w-full pointer-events-none';
            document.body.appendChild(tc);
        }

        // Search modal
        if (!document.getElementById('searchModal')) {
            var sm = document.createElement('div');
            sm.id = 'searchModal';
            sm.className = 'fixed inset-0 z-[9990] hidden';
            sm.innerHTML = renderSearchModal();
            document.body.appendChild(sm);
        }

        // Notification dropdown
        if (!document.getElementById('notifDropdown')) {
            var nd = document.createElement('div');
            nd.id = 'notifDropdown';
            nd.className = 'absolute right-0 top-full mt-2 w-80 bg-white dark:bg-gray-800 rounded-xl shadow-2xl border border-gray-200 dark:border-gray-700 hidden z-[9980] overflow-hidden';
            var notifBtn = document.querySelector('[data-notif-trigger]');
            if (notifBtn && notifBtn.parentElement) {
                notifBtn.parentElement.style.position = 'relative';
                notifBtn.parentElement.appendChild(nd);
            }
        }
    }

    // ==========================================
    // OVERVIEW
    // ==========================================
    function loadOverview(container) {
        if (!container) return;
        container.innerHTML = renderSkeleton();

        fetch(API + '?action=overview')
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data.success) renderOverview(container, data.data);
                else container.innerHTML = '<p class="text-sm text-red-500 p-4">Failed to load dashboard.</p>';
            })
            .catch(function () {
                container.innerHTML = '<p class="text-sm text-red-500 p-4">Network error.</p>';
            });
    }

    function renderOverview(container, data) {
        var s = data.stats || {};
        var findings = data.findings || { modules: [], projects: [] };
        var html = '';

        // One-line summary under the greeting
        var summary = document.getElementById('dashSummary');
        if (summary) {
            summary.textContent = (s.total_projects || 0) === 0
                ? 'No projects yet. A Super Admin can create one and give you access.'
                : (s.issue_pages || 0) + ' ' + plural(s.issue_pages, 'page needs', 'pages need') + ' attention across ' +
                  (s.total_projects || 0) + ' ' + plural(s.total_projects, 'project', 'projects') + '.';
        }

        // Ledger: four figures separated by rules (not cards)
        html += '<dl class="sheet grid grid-cols-2 lg:grid-cols-4 divide-y lg:divide-y-0 lg:divide-x divide-gray-200 dark:divide-gray-800">';
        html += figure('Active projects', s.total_projects, '');
        html += figure('URLs tracked', s.total_pages, '');
        html += figure('Pages with issues', s.issue_pages, (s.issue_pages || 0) > 0 ? 'text-red-700 dark:text-red-400' : '');
        html += figure('Manual overrides', s.total_overrides, '');
        html += '</dl>';

        html += '<div class="grid grid-cols-1 xl:grid-cols-3 gap-5 mt-5">';

        // Findings sheet
        html += '<section class="sheet xl:col-span-2 overflow-hidden" aria-labelledby="findingsTitle">';
        html += '<div class="px-5 pt-4 pb-3 flex items-end justify-between gap-3 border-b border-gray-200 dark:border-gray-800">';
        html += '<div><p class="eyebrow">Findings</p><h3 id="findingsTitle" class="text-base font-bold mt-0.5">Pages failing each check</h3></div>';
        html += '<p class="text-xs text-gray-500 hidden sm:flex items-center gap-3">' +
                '<span class="inline-flex items-center gap-1"><i class="w-2 h-2 rounded-full bg-red-600 inline-block"></i>fail</span>' +
                '<span class="inline-flex items-center gap-1"><i class="w-2 h-2 rounded-full bg-amber-500 inline-block"></i>warning</span>' +
                '<span class="inline-flex items-center gap-1"><i class="bi bi-check2 text-green-700"></i>clean</span></p>';
        html += '</div>';

        if (!findings.projects.length) {
            html += '<div class="px-5 py-12 text-center"><p class="text-gray-500 text-sm">No audited projects yet.</p>' +
                    '<a href="projects.php" class="btn btn-ghost mt-4">Go to projects</a></div>';
        } else {
            html += '<div class="overflow-x-auto"><table class="w-full text-sm">';
            html += '<thead><tr class="border-b border-gray-200 dark:border-gray-800"><th scope="col" class="text-left px-5 py-2.5 eyebrow font-normal">Project</th>';
            findings.modules.forEach(function (m) {
                html += '<th scope="col" class="px-2 py-2.5 eyebrow font-normal text-center" title="' + esc(m.label) + '">' + esc(m.short) + '</th>';
            });
            html += '</tr></thead><tbody>';
            findings.projects.forEach(function (p) {
                html += '<tr class="border-b border-gray-100 dark:border-gray-800 last:border-0 hover:bg-gray-50 dark:hover:bg-gray-900 cursor-pointer" data-href="project.php?uuid=' + encodeURIComponent(p.uuid) + '">';
                html += '<th scope="row" class="text-left px-5 py-3 font-normal"><a class="font-semibold hover:underline" href="project.php?uuid=' + encodeURIComponent(p.uuid) + '">' + esc(p.project_name) + '</a>' +
                        '<span class="block font-mono text-xs text-gray-500 truncate max-w-[18rem]">' + esc(p.primary_domain) + ' · ' + Number(p.total_pages || 0).toLocaleString() + ' URLs</span></th>';
                findings.modules.forEach(function (m) {
                    html += '<td class="px-2 py-3 text-center">' + cell(p.cells ? p.cells[m.module_name] : null, m.label) + '</td>';
                });
                html += '</tr>';
            });
            html += '</tbody></table></div>';
        }
        html += '</section>';

        // Right column: jobs + reports
        html += '<div class="space-y-5">';

        html += '<section class="sheet p-5" aria-labelledby="jobsTitle"><p class="eyebrow">Audit jobs</p><h3 id="jobsTitle" class="text-base font-bold mt-0.5">Queue</h3>';
        html += '<div class="grid grid-cols-2 gap-3 mt-4">';
        html += jobTile('Running or queued', data.running_jobs ? data.running_jobs.count : 0, 'bi-arrow-repeat', 'text-indigo-700 dark:text-indigo-300');
        html += jobTile('Failed', data.failed_jobs ? data.failed_jobs.count : 0, 'bi-x-octagon', (data.failed_jobs && data.failed_jobs.count) ? 'text-red-700 dark:text-red-400' : '');
        html += '</div></section>';

        html += '<section class="sheet" aria-labelledby="reportsTitle"><div class="px-5 pt-4 pb-3"><p class="eyebrow">Client reports</p><h3 id="reportsTitle" class="text-base font-bold mt-0.5">Recently updated</h3></div>';
        if (!data.recent_reports || !data.recent_reports.length) {
            html += '<p class="px-5 pb-5 text-sm text-gray-500">No reports yet. Open a project and choose Report to create one.</p>';
        } else {
            html += '<ul class="divide-y divide-gray-100 dark:divide-gray-800 border-t border-gray-100 dark:border-gray-800">';
            data.recent_reports.slice(0, 5).forEach(function (r) {
                var pub = r.visibility === 'public';
                html += '<li><a class="px-5 py-3 flex items-center justify-between gap-3 hover:bg-gray-50 dark:hover:bg-gray-900" href="/report/' + encodeURIComponent(r.report_slug) + '" target="_blank" rel="noopener">' +
                        '<span class="min-w-0"><span class="block text-sm truncate">' + esc(r.project_name) + '</span>' +
                        '<span class="block font-mono text-xs text-gray-500 truncate">/report/' + esc(r.report_slug) + '</span></span>' +
                        '<span class="pill ' + (pub ? 'pill-active' : 'pill-inactive') + '">' + (pub ? 'Public' : 'Private') + '</span></a></li>';
            });
            html += '</ul>';
        }
        html += '</section>';

        html += '</div></div>';

        container.innerHTML = html;

        container.querySelectorAll('tr[data-href]').forEach(function (tr) {
            tr.addEventListener('click', function (e) {
                if (!e.target.closest('a')) window.location.href = tr.dataset.href;
            });
        });
    }

    function plural(n, one, many) { return Number(n) === 1 ? one : many; }

    function figure(label, value, tone) {
        return '<div class="px-5 py-4"><dt class="eyebrow">' + label + '</dt>' +
            '<dd class="font-display font-bold text-[2rem] leading-none mt-2 tabular-nums ' + tone + '">' + Number(value || 0).toLocaleString() + '</dd></div>';
    }

    function cell(c, label) {
        if (!c || (c.pass + c.warn + c.fail) === 0) {
            return '<span class="text-gray-300 dark:text-gray-600" title="' + esc(label) + ': not run">–</span>';
        }
        if (c.fail > 0) {
            return '<span class="inline-flex min-w-[2rem] justify-center rounded-md bg-red-50 dark:bg-red-950 text-red-700 dark:text-red-300 font-mono text-xs font-semibold px-1.5 py-1" title="' +
                esc(label) + ': ' + c.fail + ' failing, ' + c.warn + ' warnings">' + c.fail + '</span>';
        }
        if (c.warn > 0) {
            return '<span class="inline-flex min-w-[2rem] justify-center rounded-md bg-amber-50 dark:bg-amber-950 text-amber-800 dark:text-amber-300 font-mono text-xs font-semibold px-1.5 py-1" title="' +
                esc(label) + ': ' + c.warn + ' warnings">' + c.warn + '</span>';
        }
        return '<i class="bi bi-check2 text-green-700 dark:text-green-400 text-base" title="' + esc(label) + ': all ' + c.pass + ' pages pass"></i>';
    }

    function jobTile(label, count, icon, tone) {
        return '<div class="rounded-lg bg-gray-50 dark:bg-gray-900 px-3 py-3"><i class="bi ' + icon + ' ' + (tone || 'text-gray-400') + '"></i>' +
            '<p class="font-display font-bold text-2xl mt-1 tabular-nums ' + tone + '">' + Number(count || 0) + '</p>' +
            '<p class="text-xs text-gray-500">' + label + '</p></div>';
    }

    // ==========================================
    // GLOBAL SEARCH
    // ==========================================
    function renderSearchModal() {
        return '<div class="fixed inset-0 bg-black/50 backdrop-blur-sm" id="searchOverlay"></div>' +
            '<div class="fixed top-[15%] left-1/2 -translate-x-1/2 w-[90vw] max-w-lg bg-white dark:bg-gray-800 rounded-xl shadow-2xl border border-gray-200 dark:border-gray-700 overflow-hidden">' +
            '<div class="flex items-center gap-3 px-4 py-3 border-b border-gray-200 dark:border-gray-700">' +
            '<i class="bi bi-search text-gray-400"></i>' +
            '<input type="text" id="globalSearchInput" class="flex-1 text-sm bg-transparent outline-none text-gray-800 dark:text-gray-200 placeholder-gray-400" placeholder="Search projects, URLs, reports..." autocomplete="off">' +
            '<kbd class="hidden sm:inline-block px-1.5 py-0.5 text-[10px] font-mono bg-gray-100 dark:bg-gray-700 text-gray-500 rounded">ESC</kbd>' +
            '</div>' +
            '<div id="searchResults" class="max-h-80 overflow-y-auto p-2">' +
            '<p class="text-xs text-gray-400 text-center py-6">Type to search...</p>' +
            '</div></div>';
    }

    function bindSearch() {
        // Keyboard shortcut: Ctrl+K or Cmd+K
        document.addEventListener('keydown', function (e) {
            if ((e.ctrlKey || e.metaKey) && e.key === 'k') {
                e.preventDefault();
                openSearch();
            }
        });

        // Search button in header
        var searchBtns = document.querySelectorAll('[data-search-trigger]');
        searchBtns.forEach(function (btn) {
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                openSearch();
            });
        });
    }

    function openSearch() {
        var modal = document.getElementById('searchModal');
        if (!modal) return;
        modal.classList.remove('hidden');

        var input = document.getElementById('globalSearchInput');
        if (input) {
            input.value = '';
            input.focus();
            input.addEventListener('input', debounce(function () {
                doSearch(this.value);
            }, 200));
        }

        // Close handlers
        var overlay = document.getElementById('searchOverlay');
        if (overlay) overlay.onclick = closeSearch;
        document.addEventListener('keydown', searchEscHandler);
    }

    function closeSearch() {
        var modal = document.getElementById('searchModal');
        if (modal) modal.classList.add('hidden');
        document.removeEventListener('keydown', searchEscHandler);
    }

    function searchEscHandler(e) {
        if (e.key === 'Escape') closeSearch();
    }

    function doSearch(query) {
        var resultsDiv = document.getElementById('searchResults');
        if (!resultsDiv) return;
        if (!query || query.length < 2) {
            resultsDiv.innerHTML = '<p class="text-xs text-gray-400 text-center py-6">Type to search...</p>';
            return;
        }

        resultsDiv.innerHTML = '<p class="text-xs text-gray-400 text-center py-4"><i class="bi bi-arrow-repeat animate-spin"></i> Searching...</p>';

        fetch(API + '?action=search&q=' + encodeURIComponent(query))
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data.success) renderSearchResults(resultsDiv, data.results, query);
            })
            .catch(function () {
                resultsDiv.innerHTML = '<p class="text-xs text-red-400 text-center py-4">Search failed.</p>';
            });
    }

    function renderSearchResults(container, results, query) {
        if (!results || results.length === 0) {
            container.innerHTML = '<p class="text-xs text-gray-400 text-center py-6">No results for "' + esc(query) + '"</p>';
            return;
        }

        var html = '';
        for (var i = 0; i < results.length; i++) {
            var r = results[i];
            html += '<button class="w-full flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 transition text-left search-result-item" data-type="' + r.type + '" data-id="' + r.id + '">';
            html += '<div class="w-8 h-8 bg-gray-100 dark:bg-gray-700 rounded-lg flex items-center justify-center flex-shrink-0"><i class="bi ' + r.icon + ' text-gray-500"></i></div>';
            html += '<div class="min-w-0 flex-1">';
            html += '<p class="text-sm font-medium text-gray-800 dark:text-gray-200 truncate">' + esc(r.title) + '</p>';
            html += '<p class="text-xs text-gray-400 truncate">' + esc(r.subtitle) + '</p>';
            html += '</div>';
            html += '<span class="text-[10px] text-gray-400 bg-gray-100 dark:bg-gray-700 px-1.5 py-0.5 rounded capitalize">' + r.type + '</span>';
            html += '</button>';
        }
        container.innerHTML = html;

        // Navigate on click (results carry a `url` from the backend)
        container.querySelectorAll('.search-result-item').forEach(function (item, idx) {
            item.addEventListener('click', function () {
                var target = results[idx] && results[idx].url;
                if (target) window.location.href = target;
            });
        });
    }

    // ==========================================
    // NOTIFICATIONS
    // ==========================================
    function bindNotifications() {
        var btn = document.querySelector('[data-notif-trigger]');
        if (!btn) return;

        btn.addEventListener('click', function (e) {
            e.stopPropagation();
            toggleNotifDropdown();
        });

        document.addEventListener('click', function () {
            var dd = document.getElementById('notifDropdown');
            if (dd) dd.classList.add('hidden');
        });
    }

    function toggleNotifDropdown() {
        var dd = document.getElementById('notifDropdown');
        if (!dd) return;
        if (dd.classList.contains('hidden')) {
            loadNotifications();
            dd.classList.remove('hidden');
        } else {
            dd.classList.add('hidden');
        }
    }

    function loadNotifications() {
        fetch(API + '?action=notifications')
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data.success) renderNotifications(data.notifications);
            })
            .catch(function () { /* silent */ });
    }

    function renderNotifications(notifications) {
        var dd = document.getElementById('notifDropdown');
        if (!dd) return;

        var html = '<div class="px-4 py-3 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">';
        html += '<h4 class="text-sm font-semibold text-gray-800 dark:text-gray-200">Notifications</h4>';
        html += '<button class="text-xs text-brand-600 hover:underline" id="markAllReadBtn">Mark all read</button>';
        html += '</div>';

        if (!notifications || notifications.length === 0) {
            html += '<div class="px-4 py-8 text-center"><i class="bi bi-bell-slash text-2xl text-gray-300"></i>';
            html += '<p class="text-xs text-gray-400 mt-2">No notifications</p></div>';
        } else {
            html += '<div class="max-h-72 overflow-y-auto divide-y divide-gray-100 dark:divide-gray-700">';
            for (var i = 0; i < Math.min(notifications.length, 10); i++) {
                var n = notifications[i];
                var unreadClass = n.is_read === '0' || n.is_read === 0 ? 'bg-blue-50/50 dark:bg-blue-900/10' : '';
                html += '<div class="px-4 py-3 ' + unreadClass + ' flex items-start gap-3 notif-item" data-id="' + n.id + '">';
                html += '<div class="w-7 h-7 bg-gray-100 dark:bg-gray-700 rounded-full flex items-center justify-center flex-shrink-0 mt-0.5">';
                html += '<i class="bi ' + getNotifIcon(n.type) + ' text-xs text-gray-500"></i></div>';
                html += '<div class="flex-1 min-w-0">';
                html += '<p class="text-xs font-medium text-gray-800 dark:text-gray-200">' + esc(n.title) + '</p>';
                if (n.message) html += '<p class="text-[11px] text-gray-500 mt-0.5 truncate">' + esc(n.message) + '</p>';
                html += '<p class="text-[10px] text-gray-400 mt-1">' + timeAgo(n.created_at) + '</p>';
                html += '</div>';
                html += '<button class="notif-dismiss text-gray-300 hover:text-gray-500 flex-shrink-0" data-id="' + n.id + '"><i class="bi bi-x text-sm"></i></button>';
                html += '</div>';
            }
            html += '</div>';
        }

        dd.innerHTML = html;

        // Bind dismiss
        dd.querySelectorAll('.notif-dismiss').forEach(function (btn) {
            btn.addEventListener('click', function (e) {
                e.stopPropagation();
                var id = parseInt(this.dataset.id);
                fetch(API, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': getCsrfToken() }, body: JSON.stringify({ action: 'notification_dismiss', id: id }) });
                this.closest('.notif-item').remove();
            });
        });

        // Mark all read
        var markAllBtn = document.getElementById('markAllReadBtn');
        if (markAllBtn) {
            markAllBtn.addEventListener('click', function () {
                fetch(API, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': getCsrfToken() }, body: JSON.stringify({ action: 'notifications_read_all' }) });
                dd.querySelectorAll('.notif-item').forEach(function (el) { el.classList.remove('bg-blue-50/50', 'dark:bg-blue-900/10'); });
                updateBadge(0);
            });
        }
    }

    function startNotificationPolling() {
        // Poll every 60 seconds
        notificationPollInterval = setInterval(function () {
            fetch(API + '?action=notifications')
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (data.success) {
                        var unread = data.notifications.filter(function (n) { return n.is_read === '0' || n.is_read === 0; }).length;
                        updateBadge(unread);
                    }
                })
                .catch(function () { /* silent */ });
        }, 60000);
    }

    function updateBadge(count) {
        var badge = document.querySelector('[data-notif-badge]');
        if (badge) {
            if (count > 0) {
                badge.textContent = count > 9 ? '9+' : count;
                badge.classList.remove('hidden');
            } else {
                badge.classList.add('hidden');
            }
        }
    }

    function getNotifIcon(type) {
        var icons = {
            'audit_complete': 'bi-check-circle',
            'project_created': 'bi-folder-plus',
            'error': 'bi-exclamation-triangle',
            'report_updated': 'bi-file-earmark-check',
            'retry_finished': 'bi-arrow-clockwise'
        };
        return icons[type] || 'bi-bell';
    }

    // ==========================================
    // TOAST NOTIFICATIONS
    // ==========================================
    function showToast(message, type) {
        type = type || 'info';
        var container = document.getElementById('toastContainer');
        if (!container) return;

        var colors = {
            success: 'bg-green-600',
            error: 'bg-red-600',
            warning: 'bg-yellow-500',
            info: 'bg-brand-600'
        };
        var icons = {
            success: 'bi-check-circle',
            error: 'bi-x-circle',
            warning: 'bi-exclamation-triangle',
            info: 'bi-info-circle'
        };

        var toast = document.createElement('div');
        toast.className = 'pointer-events-auto flex items-center gap-3 px-4 py-3 rounded-lg text-white shadow-lg ' + (colors[type] || colors.info) + ' fade-in';
        toast.innerHTML = '<i class="bi ' + (icons[type] || icons.info) + '"></i><span class="text-sm font-medium flex-1">' + esc(message) + '</span>' +
            '<button class="text-white/70 hover:text-white" onclick="this.parentElement.remove()"><i class="bi bi-x"></i></button>';

        container.appendChild(toast);

        setTimeout(function () {
            toast.style.opacity = '0';
            toast.style.transition = 'opacity 0.3s';
            setTimeout(function () { toast.remove(); }, 300);
        }, 4000);
    }

    // ==========================================
    // SKELETON LOADER
    // ==========================================
    function renderSkeleton() {
        var html = '<div class="space-y-4 animate-pulse">';
        html += '<div class="grid grid-cols-2 md:grid-cols-4 gap-4">';
        for (var i = 0; i < 4; i++) {
            html += '<div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4 h-20"></div>';
        }
        html += '</div>';
        html += '<div class="grid grid-cols-2 sm:grid-cols-6 gap-3">';
        for (var j = 0; j < 6; j++) {
            html += '<div class="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 p-3 h-16"></div>';
        }
        html += '</div>';
        html += '<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">';
        html += '<div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 h-48"></div>';
        html += '<div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 h-48"></div>';
        html += '</div></div>';
        return html;
    }

    // ==========================================
    // UTILITIES
    // ==========================================
    function esc(str) {
        if (!str) return '';
        var div = document.createElement('div');
        div.appendChild(document.createTextNode(str));
        return div.innerHTML;
    }

    function timeAgo(dateStr) {
        if (!dateStr) return '';
        var d = new Date(dateStr);
        var now = new Date();
        var diff = Math.floor((now - d) / 1000);
        if (diff < 60) return 'just now';
        if (diff < 3600) return Math.floor(diff / 60) + 'm ago';
        if (diff < 86400) return Math.floor(diff / 3600) + 'h ago';
        if (diff < 604800) return Math.floor(diff / 86400) + 'd ago';
        return d.toLocaleDateString();
    }

    function debounce(fn, delay) {
        var timer;
        return function () {
            var ctx = this, args = arguments;
            clearTimeout(timer);
            timer = setTimeout(function () { fn.apply(ctx, args); }, delay);
        };
    }

    /**
     * Get CSRF token from meta tag
     */
    function getCsrfToken() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    // --- Boot ---
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

})();
