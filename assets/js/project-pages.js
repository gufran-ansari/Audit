/**
 * Project Pages (URLs) JavaScript
 * 
 * Handles URL listing, filtering, and management in workspace
 */

// State management
let currentPage = 1;
let currentFilters = {
    sitemap_id: '',
    url_status: '',
    search: '',
    word_result: ''
};

// DOM Elements - will be initialized when tab is loaded
let pagesTableBody, paginationContainer, pageStatsContainer;
let searchInput, sitemapFilter, urlStatusFilter, wordResultFilter;

// Currently open detail-drawer page id (for override-change refresh)
let currentDetailPageId = null;

// When a manual override is saved/removed via OverrideSystem, refresh the
// workspace table and, if open, the detail drawer so the change is reflected.
document.addEventListener('overrideChanged', function () {
    if (typeof loadPages === 'function') loadPages();
    if (typeof loadPageStats === 'function') loadPageStats();
    if (currentDetailPageId && typeof viewPageDetails === 'function') {
        viewPageDetails(currentDetailPageId);
    }
});

/**
 * Initialize pages tab
 */
function initializePagesTab() {
    // Get DOM elements
    pagesTableBody = document.getElementById('pagesTableBody');
    paginationContainer = document.getElementById('pagesPagination');
    pageStatsContainer = document.getElementById('pagesStats');
    searchInput = document.getElementById('pagesSearchInput');
    sitemapFilter = document.getElementById('sitemapFilterSelect');
    urlStatusFilter = document.getElementById('urlStatusFilterSelect');
    wordResultFilter = document.getElementById('wordResultFilterSelect');
    
    if (!pagesTableBody) {
        console.error('Pages table body not found');
        return;
    }
    
    // Initialize event listeners
    if (searchInput) {
        let searchTimeout;
        searchInput.addEventListener('input', function() {
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(() => {
                currentFilters.search = this.value.trim();
                currentPage = 1;
                loadPages();
            }, 500);
        });
    }
    
    if (sitemapFilter) {
        sitemapFilter.addEventListener('change', function() {
            currentFilters.sitemap_id = this.value;
            currentPage = 1;
            loadPages();
        });
    }
    
    if (urlStatusFilter) {
        urlStatusFilter.addEventListener('change', function() {
            currentFilters.url_status = this.value;
            currentPage = 1;
            loadPages();
        });
    }
    
    if (wordResultFilter) {
        wordResultFilter.addEventListener('change', function() {
            currentFilters.word_result = this.value;
            currentPage = 1;
            loadPages();
        });
    }
    
    // Load sitemaps for filter dropdown
    loadSitemapFilter();
    
    // Load pages
    loadPages();
    loadPageStats();
}

/**
 * Load sitemaps for filter dropdown
 */
async function loadSitemapFilter() {
    if (!sitemapFilter) return;
    
    try {
        const response = await fetch(`/api/sitemaps?action=list&project_id=${projectId}`);
        const data = await response.json();
        
        if (data.success && data.sitemaps) {
            let options = '<option value="">All sitemaps</option>';
            data.sitemaps.forEach(sitemap => {
                const label = sitemap.sitemap_url.length > 60 
                    ? sitemap.sitemap_url.substring(0, 60) + '...' 
                    : sitemap.sitemap_url;
                options += `<option value="${sitemap.id}">${escapeHtml(label)}</option>`;
            });
            sitemapFilter.innerHTML = options;
        }
    } catch (error) {
        console.error('Error loading sitemaps for filter:', error);
    }
}

/**
 * Load pages from API
 */
async function loadPages() {
    if (!pagesTableBody) return;
    
    showPagesLoading();
    
    try {
        const params = new URLSearchParams({
            action: 'list',
            project_id: projectId,
            page: currentPage,
            per_page: 50
        });
        
        // Add filters
        if (currentFilters.sitemap_id) {
            params.append('sitemap_id', currentFilters.sitemap_id);
        }
        if (currentFilters.url_status) {
            params.append('url_status', currentFilters.url_status);
        }
        if (currentFilters.search) {
            params.append('search', currentFilters.search);
        }
        // Word occurrence result filter: maps found->PASS, missing->FAIL on the word module
        if (currentFilters.word_result) {
            params.append('module_name', 'word_occurrence_audit');
            params.append('module_status', currentFilters.word_result === 'found' ? 'PASS' : 'FAIL');
        }
        
        const response = await fetch(`/api/pages?${params}`);
        const data = await response.json();
        
        if (data.success && data.pages) {
            renderPages(data.pages, data.pagination);
        } else {
            showPagesEmpty();
        }
    } catch (error) {
        console.error('Error loading pages:', error);
        showPagesError('Failed to load URLs');
    }
}

/**
 * Render pages table
 */
function renderPages(pages, pagination) {
    if (pages.length === 0) {
        showPagesEmpty();
        return;
    }
    
    // Store current pages for detail drawer access
    window.currentPages = pages;
    
    pagesTableBody.innerHTML = pages.map(page => `
        <tr class="hover:bg-gray-50">
            <td class="px-4 py-3">
                <input type="checkbox" class="page-checkbox" data-page-id="${page.id}" />
            </td>
            <td class="px-3 py-3 min-w-[18rem] max-w-[28rem]">
                <p class="text-[0.9375rem] font-bold leading-snug text-gray-900">${escapeHtml(pageName(page))}</p>
                <a href="${escapeHtml(page.original_url)}" target="_blank" rel="noopener" class="block text-xs text-gray-500 hover:text-indigo-700 hover:underline break-all mt-0.5">${escapeHtml(simpleUrl(page.original_url))}</a>
            </td>
            <td class="px-3 py-3">
                ${getAuditResultBadge(page.h1_status, page.h1_data, 'h1')}
            </td>
            <td class="px-3 py-3">
                ${getAuditResultBadge(page.meta_status, page.meta_data, 'meta')}
            </td>
            <td class="px-3 py-3">
                ${getAuditResultBadge(page.noindex_status, page.noindex_data, 'noindex')}
            </td>
            <td class="px-3 py-3">
                ${getAuditResultBadge(page.faq_status, page.faq_data, 'faq')}
            </td>
            <td class="px-3 py-3">
                ${getAuditResultBadge(page.lorem_status, page.lorem_data, 'lorem')}
            </td>
            <td class="px-3 py-3">
                ${getAuditResultBadge(page.staging_status, page.staging_data, 'staging')}
            </td>
            <td class="px-3 py-3">
                ${getAuditResultBadge(page.word_status, page.word_data, 'word')}
            </td>
            <td class="px-6 py-4">
                <button onclick="viewPageDetails(${page.id})" class="text-gray-400 hover:text-indigo-600 transition-colors" title="View details">
                    <i class="bi bi-eye"></i>
                </button>
            </td>
        </tr>
    `).join('');
    
    renderPagesPagination(pagination);

    // Re-bind row selection after each render (rows are recreated each load)
    bindPageSelection();
}

/**
 * Wire the "select all" header checkbox and per-row checkboxes.
 * Connects the existing (previously inert) selection UI.
 */
function bindPageSelection() {
    const selectAll = document.getElementById('selectAllPages');
    const rowCheckboxes = document.querySelectorAll('.page-checkbox');

    if (selectAll) {
        // Reset header state on each render
        selectAll.checked = false;
        selectAll.indeterminate = false;

        selectAll.onchange = function () {
            document.querySelectorAll('.page-checkbox').forEach(cb => {
                cb.checked = selectAll.checked;
            });
        };
    }

    // Keep the header checkbox state in sync with individual rows
    rowCheckboxes.forEach(cb => {
        cb.onchange = function () {
            const all = document.querySelectorAll('.page-checkbox');
            const checked = document.querySelectorAll('.page-checkbox:checked');
            if (selectAll) {
                selectAll.checked = all.length > 0 && checked.length === all.length;
                selectAll.indeterminate = checked.length > 0 && checked.length < all.length;
            }
        };
    });
}

/**
 * Get the IDs of all currently selected pages.
 * Exposed for reuse by the audit toolbar (existing run_pages endpoint).
 */
function getSelectedPageIds() {
    return Array.from(document.querySelectorAll('.page-checkbox:checked'))
        .map(cb => parseInt(cb.getAttribute('data-page-id')))
        .filter(id => !isNaN(id));
}
window.getSelectedPageIds = getSelectedPageIds;

/**
 * Render pagination
 */
function renderPagesPagination(pagination) {
    if (!paginationContainer) return;
    
    if (pagination.total_pages <= 1) {
        paginationContainer.classList.add('hidden');
        return;
    }
    
    paginationContainer.classList.remove('hidden');
    
    let html = '';
    
    // Previous button
    if (pagination.current_page > 1) {
        html += `
            <button onclick="goToPageNumber(${pagination.current_page - 1})" class="btn btn-ghost">
                <i class="bi bi-chevron-left"></i>
            </button>
        `;
    }
    
    // Page numbers
    for (let i = 1; i <= pagination.total_pages; i++) {
        if (i === pagination.current_page) {
            html += `
                <button class="px-4 py-2 text-sm font-medium text-white bg-indigo-600 rounded-lg">
                    ${i}
                </button>
            `;
        } else if (i === 1 || i === pagination.total_pages || Math.abs(i - pagination.current_page) <= 2) {
            html += `
                <button onclick="goToPageNumber(${i})" class="btn btn-ghost">
                    ${i}
                </button>
            `;
        } else if (Math.abs(i - pagination.current_page) === 3) {
            html += `<span class="px-2 text-gray-500">...</span>`;
        }
    }
    
    // Next button
    if (pagination.current_page < pagination.total_pages) {
        html += `
            <button onclick="goToPageNumber(${pagination.current_page + 1})" class="btn btn-ghost">
                <i class="bi bi-chevron-right"></i>
            </button>
        `;
    }
    
    paginationContainer.innerHTML = html;
}

/**
 * Go to specific page
 */
function goToPageNumber(page) {
    currentPage = page;
    loadPages();
}

/**
 * Load page statistics
 */
async function loadPageStats() {
    if (!pageStatsContainer) return;
    
    try {
        const response = await fetch(`/api/pages?action=stats&project_id=${projectId}`);
        const data = await response.json();
        
        if (data.success && data.stats) {
            renderPageStats(data.stats);
        }
    } catch (error) {
        console.error('Error loading page stats:', error);
    }
}

/**
 * Render page statistics
 */
function renderPageStats(stats) {
    if (!pageStatsContainer) return;
    
    const n = v => Number(v || 0).toLocaleString();
    pageStatsContainer.innerHTML = `
        <p class="font-mono text-xs text-gray-600 flex flex-wrap gap-x-4 gap-y-1">
            <span><b class="text-gray-900 font-semibold">${n(stats.total_pages)}</b> URLs</span>
            <span><b class="text-gray-900 font-semibold">${n(stats.unique_pages)}</b> unique</span>
            <span><b class="text-gray-900 font-semibold">${n(stats.pending)}</b> waiting for an audit</span>
            <span><b class="text-gray-900 font-semibold">${n(stats.completed)}</b> audited</span>
        </p>
    `;

}

/**
 * Show loading state
 */
function showPagesLoading() {
    if (!pagesTableBody) return;
    
    pagesTableBody.innerHTML = `
        <tr>
            <td colspan="10" class="px-6 py-12 text-center">
                <div class="flex flex-col items-center justify-center">
                    <div class="animate-spin rounded-full h-12 w-12 border-b-2 border-indigo-600 mb-4"></div>
                    <p class="text-sm text-gray-600">Loading URLs...</p>
                </div>
            </td>
        </tr>
    `;
}

/**
 * Show empty state
 */
function showPagesEmpty() {
    if (!pagesTableBody) return;
    
    pagesTableBody.innerHTML = `
        <tr>
            <td colspan="10" class="px-6 py-12 text-center">
                <div class="flex flex-col items-center justify-center">
                    <div class="w-16 h-16 bg-gray-100 rounded-full flex items-center justify-center mb-4">
                        <i class="bi bi-link-45deg text-3xl text-gray-400"></i>
                    </div>
                    <h5 class="text-base font-semibold text-gray-800 mb-2">No URLs found</h5>
                    <p class="text-sm text-gray-600 mb-4">Import URLs from a sitemap to get started</p>
                </div>
            </td>
        </tr>
    `;
    
    if (paginationContainer) {
        paginationContainer.classList.add('hidden');
    }
}

/**
 * Show error state
 */
function showPagesError(message) {
    if (!pagesTableBody) return;
    
    pagesTableBody.innerHTML = `
        <tr>
            <td colspan="10" class="px-6 py-12 text-center">
                <div class="flex flex-col items-center justify-center">
                    <i class="bi bi-exclamation-triangle text-4xl text-red-500 mb-4"></i>
                    <p class="text-sm text-gray-800">${escapeHtml(message)}</p>
                </div>
            </td>
        </tr>
    `;
}

/**
 * View page details - opens detail drawer with all audit results.
 * Also fetches history, retry history, and manual overrides from the
 * existing pages endpoint (action=page_detail) and renders them.
 */
function viewPageDetails(pageId) {
    const page = (window.currentPages || []).find(p => String(p.id) === String(pageId));

    if (!page) {
        alert('Page details not available. Please reload the page.');
        return;
    }

    currentDetailPageId = pageId;

    // Render immediately with the data we already have (audit results),
    // then enrich with history/logs/overrides once fetched.
    renderPageDetailDrawer(page);

    fetch(`/api/pages?action=page_detail&page_id=${encodeURIComponent(pageId)}`)
        .then(r => r.json())
        .then(data => {
            if (data && data.success) {
                renderPageExtraDetails(data);
            } else {
                renderPageExtraDetails({ history: [], retry_history: [], overrides: [] });
            }
        })
        .catch(() => {
            renderPageExtraDetails({ history: [], retry_history: [], overrides: [] });
        });
}

/**
 * Render the History / Retry History / Manual Overrides sections
 * into the already-open detail drawer.
 */
function renderPageExtraDetails(detail) {
    const container = document.getElementById('pageDetailExtra');
    if (!container) return;

    const history = detail.history || [];
    const retryHistory = detail.retry_history || [];
    const overrides = detail.overrides || [];

    let html = '';

    // ── Audit History ──
    html += '<div class="border-t border-gray-200 pt-4">';
    html += '<h4 class="text-sm font-semibold text-gray-800 mb-3"><i class="bi bi-clock-history mr-1"></i>Audit history</h4>';
    if (history.length === 0) {
        html += '<p class="text-xs text-gray-400">No status changes recorded yet.</p>';
    } else {
        html += '<div class="space-y-2">';
        history.forEach(h => {
            const prev = h.previous_status || '—';
            const next = h.new_status || '—';
            const when = h.changed_at ? formatDate(h.changed_at) : '';
            const mod = (h.module_name || '').replace(/_/g, ' ');
            html += `<div class="text-xs bg-gray-50 border border-gray-100 rounded px-3 py-2">
                <div class="flex items-center justify-between">
                    <span class="font-medium text-gray-700">${escapeHtml(mod)}</span>
                    <span class="text-gray-400">${escapeHtml(when)}</span>
                </div>
                <div class="mt-1 text-gray-600">
                    <span class="text-gray-400">${escapeHtml(prev)}</span>
                    <i class="bi bi-arrow-right mx-1"></i>
                    <span class="font-medium">${escapeHtml(next)}</span>
                </div>
            </div>`;
        });
        html += '</div>';
    }
    html += '</div>';

    // ── Retry History / Error Logs ──
    html += '<div class="border-t border-gray-200 pt-4">';
    html += '<h4 class="text-sm font-semibold text-gray-800 mb-3"><i class="bi bi-arrow-repeat mr-1"></i>Retry History & Errors</h4>';
    if (retryHistory.length === 0) {
        html += '<p class="text-xs text-gray-400">No retries or errors recorded.</p>';
    } else {
        html += '<div class="space-y-2">';
        retryHistory.forEach(r => {
            const mod = (r.module_name || '').replace(/_/g, ' ');
            const status = r.status || '';
            const attempts = (typeof r.retry_count !== 'undefined') ? r.retry_count : (r.attempts || 0);
            const errType = r.error_type ? ` · ${escapeHtml(r.error_type)}` : '';
            const errMsg = r.last_error || r.error_message || '';
            html += `<div class="text-xs bg-red-50 border border-red-100 rounded px-3 py-2">
                <div class="flex items-center justify-between">
                    <span class="font-medium text-gray-700">${escapeHtml(mod)}</span>
                    <span class="text-gray-500">${escapeHtml(String(status))}${errType} · ${attempts} attempt(s)</span>
                </div>
                ${errMsg ? `<p class="mt-1 text-red-600 break-all">${escapeHtml(errMsg)}</p>` : ''}
            </div>`;
        });
        html += '</div>';
    }
    html += '</div>';

    // ── Manual Overrides ──
    html += '<div class="border-t border-gray-200 pt-4">';
    html += '<div class="flex items-center justify-between mb-3">';
    html += '<h4 class="text-sm font-semibold text-gray-800"><i class="bi bi-pencil-square mr-1"></i>Manual overrides</h4>';
    html += '</div>';
    if (overrides.length === 0) {
        html += '<p class="text-xs text-gray-400 mb-3">No manual overrides applied.</p>';
    } else {
        html += '<div class="space-y-2 mb-3">';
        overrides.forEach(o => {
            const mod = (o.module_name || '').replace(/_/g, ' ');
            const when = o.updated_at ? formatDate(o.updated_at) : '';
            const by = o.user_name ? ` · ${escapeHtml(o.user_name)}` : '';
            html += `<div class="text-xs bg-indigo-50 border border-indigo-100 rounded px-3 py-2">
                <div class="flex items-center justify-between">
                    <span class="font-medium text-gray-700">${escapeHtml(mod)}</span>
                    <span class="text-gray-400">${escapeHtml(when)}${by}</span>
                </div>
                <div class="mt-1 text-gray-600">
                    <span class="text-gray-400">${escapeHtml(o.original_status || '—')}</span>
                    <i class="bi bi-arrow-right mx-1"></i>
                    <span class="font-medium">${escapeHtml(o.override_status || '—')}</span>
                </div>
                ${o.notes ? `<p class="mt-1 text-gray-500 italic">"${escapeHtml(o.notes)}"</p>` : ''}
            </div>`;
        });
        html += '</div>';
    }

    // Per-module override management buttons (only when OverrideSystem is loaded).
    const opage = detail.page || {};
    const overrideByModule = {};
    overrides.forEach(o => { overrideByModule[o.module_name] = o; });

    if (window.OverrideSystem && opage.id) {
        const modules = [
            { key: 'h1_audit', label: 'H1', status: opage.h1_status },
            { key: 'meta_audit', label: 'Meta', status: opage.meta_status },
            { key: 'noindex_audit', label: 'Noindex', status: opage.noindex_status },
            { key: 'faq_schema_audit', label: 'FAQ', status: opage.faq_status },
            { key: 'lorem_audit', label: 'Lorem', status: opage.lorem_status },
            { key: 'staging_audit', label: 'Staging', status: opage.staging_status },
            { key: 'word_occurrence_audit', label: 'Word', status: opage.word_status }
        ];

        html += '<div class="flex flex-wrap gap-1.5">';
        let anyModule = false;
        modules.forEach(m => {
            // Overrides require an original automated status; skip modules not yet run.
            if (!m.status && !overrideByModule[m.key]) return;
            anyModule = true;
            const existing = overrideByModule[m.key];
            const cls = existing
                ? 'border-indigo-300 text-indigo-700 bg-indigo-50'
                : 'border-gray-200 text-gray-600 hover:border-gray-300';
            const icon = existing ? 'bi-pencil' : 'bi-plus-lg';
            html += `<button class="override-manage-btn inline-flex items-center gap-1 px-2 py-1 text-[11px] font-medium rounded-lg border transition ${cls}"
                data-module="${m.key}" data-status="${escapeHtml(m.status || '')}"><i class="bi ${icon}"></i>${m.label}</button>`;
        });
        if (!anyModule) {
            html += '<p class="text-xs text-gray-400">Run an audit to enable manual overrides.</p>';
        }
        html += '</div>';
    }
    html += '</div>';

    container.innerHTML = html;

    // Bind override management buttons -> open the existing OverrideSystem popup.
    if (window.OverrideSystem && opage.id) {
        container.querySelectorAll('.override-manage-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                const moduleName = btn.dataset.module;
                const status = btn.dataset.status || null;
                window.OverrideSystem.openPopup(opage.id, moduleName, status, overrideByModule[moduleName] || null);
            });
        });
    }
}

/**
 * Build a section of module results for the detail drawer
 */
function buildModuleResultSection(label, icon, status, dataJson, key) {
    const badge = getAuditResultBadge(status, dataJson, key);
    let detailHtml = '<p class="text-xs text-gray-500">Not run yet</p>';

    if (dataJson) {
        try {
            const data = typeof dataJson === 'string' ? JSON.parse(dataJson) : dataJson;
            detailHtml = renderModuleDetail(label, data, key, status);
        } catch (e) {
            detailHtml = '<p class="text-xs text-red-500">Unable to parse result data</p>';
        }
    }

    return `
        <div class="border border-gray-200 rounded-lg p-4">
            <div class="flex items-center justify-between mb-2">
                <h4 class="text-sm font-semibold text-gray-800">
                    <i class="bi ${icon} mr-1"></i>${label}
                </h4>
                ${badge}
            </div>
            <div class="mt-2">${detailHtml}</div>
        </div>
    `;
}

/**
 * Render module-specific detail content
 */
function renderModuleDetail(label, data, key, status) {
    const info = explainResult(key, status, data);
    const reason = `<p class="text-xs text-gray-700">${escapeHtml(info.summary)}</p>`;

    if (key === 'meta' && !data.error) {
        const row = (label, value, extra) => `<div class="mt-2"><p class="eyebrow">${label}</p>` +
            (value ? `<p class="text-xs text-gray-800 mt-0.5 break-words">${escapeHtml(value)}${extra || ''}</p>`
                   : '<p class="text-xs text-red-700 mt-0.5">Not available</p>') + '</div>';
        let html = reason;
        html += row('Title', data.title, data.title ? ` <span class="text-gray-500">(${Number(data.title_length || 0)} characters)</span>` : '');
        html += row('Description', data.meta_description, data.meta_description ? ` <span class="text-gray-500">(${Number(data.description_length || 0)} characters)</span>` : '');
        html += row('Share image', data.og_image, '');
        if (data.og_image && /^https?:\/\//i.test(data.og_image)) {
            html += `<img src="${escapeHtml(data.og_image)}" alt="Share image" loading="lazy" referrerpolicy="no-referrer" class="mt-2 max-h-32 rounded border border-gray-200" onerror="this.remove()">`;
        }
        return html;
    }
    if (key === 'faq' && !data.error) {
        return reason + (info.lines.length ? '<ul class="mt-2 space-y-1">' + info.lines.map(l => `<li class="text-xs text-gray-600">${escapeHtml(l)}</li>`).join('') + '</ul>' : '');
    }

    if (data.error) {
        return `<p class="text-xs text-red-600"><strong>Error:</strong> ${escapeHtml(data.error)}</p>`;
    }

    // Word Occurrence audit (has keyword_results array)
    if (data.keyword_results && Array.isArray(data.keyword_results)) {
        const kw = data.keywords ? data.keywords.join(', ') : '';
        let html = `<p class="text-xs text-gray-700 mb-1"><strong>Keywords:</strong> ${escapeHtml(kw)}</p>`;
        html += `<p class="text-xs text-gray-700 mb-2"><strong>Total occurrences:</strong> ${data.total_occurrences || 0}</p>`;

        if (data.keyword_results.length > 0) {
            html += '<div class="space-y-1 mb-2">';
            data.keyword_results.forEach(kr => {
                const foundClass = kr.found ? 'text-green-600' : 'text-red-500';
                const locs = kr.locations && Object.keys(kr.locations).length > 0
                    ? ' (' + Object.entries(kr.locations).map(([k, v]) => `${k}: ${v}`).join(', ') + ')'
                    : '';
                html += `<div class="text-xs ${foundClass}">
                    <strong>${escapeHtml(kr.keyword)}:</strong> ${kr.occurrences} occurrence(s)${escapeHtml(locs)}
                </div>`;
            });
            html += '</div>';
        }

        if (data.snippets && data.snippets.length > 0) {
            html += '<div class="space-y-1">';
            data.snippets.slice(0, 5).forEach(s => {
                html += `<div class="text-xs bg-gray-50 border border-gray-100 rounded px-2 py-1">
                    <span class="text-indigo-600 font-medium">${escapeHtml(s.keyword)}:</span>
                    <span class="text-gray-600">${escapeHtml(s.snippet)}</span>
                </div>`;
            });
            html += '</div>';
        }

        return html;
    }

    // Lorem Ipsum audit
    if (typeof data.total_occurrences !== 'undefined' && data.keywords_found) {
        if (data.total_occurrences === 0) {
            return '<p class="text-xs text-green-600">No placeholder content detected</p>';
        }
        let html = `<p class="text-xs text-gray-700 mb-1"><strong>Keywords found:</strong> ${escapeHtml((data.keywords_found || []).join(', '))}</p>`;
        html += `<p class="text-xs text-gray-700 mb-2"><strong>Occurrences:</strong> ${data.total_occurrences}</p>`;
        if (data.snippets && data.snippets.length > 0) {
            html += '<div class="space-y-1">';
            data.snippets.slice(0, 5).forEach(s => {
                html += `<div class="text-xs bg-gray-50 border border-gray-100 rounded px-2 py-1">
                    <span class="text-indigo-600 font-medium">${escapeHtml(s.keyword)}:</span>
                    <span class="text-gray-600">${escapeHtml(s.snippet)}</span>
                </div>`;
            });
            html += '</div>';
        }
        return html;
    }

    // Staging audit
    if (typeof data.total_occurrences !== 'undefined' && data.staging_urls) {
        if (data.total_occurrences === 0) {
            return '<p class="text-xs text-green-600">No staging references detected</p>';
        }
        let html = `<p class="text-xs text-gray-700 mb-1"><strong>Staging references:</strong> ${data.total_occurrences}</p>`;
        if (data.source_locations && Object.keys(data.source_locations).length > 0) {
            const locs = Object.entries(data.source_locations).map(([k, v]) => `${k} (${v})`).join(', ');
            html += `<p class="text-xs text-gray-700 mb-2"><strong>Locations:</strong> ${escapeHtml(locs)}</p>`;
        }
        if (data.staging_urls && data.staging_urls.length > 0) {
            html += '<div class="space-y-1">';
            data.staging_urls.slice(0, 8).forEach(url => {
                html += `<div class="text-xs bg-gray-50 border border-gray-100 rounded px-2 py-1 break-all text-gray-600">${escapeHtml(url)}</div>`;
            });
            html += '</div>';
        }
        return html;
    }

    // H1 audit
    if (typeof data.h1_count !== 'undefined') {
        let html = `<p class="text-xs text-gray-700"><strong>H1 count:</strong> ${data.h1_count}</p>`;
        if (data.h1_text) {
            html += `<p class="text-xs text-gray-700 mt-1"><strong>H1 text:</strong> ${escapeHtml(data.h1_text)}</p>`;
        }
        return html;
    }

    // Meta audit
    if (typeof data.title !== 'undefined' || typeof data.meta_description !== 'undefined') {
        let html = '';
        if (data.title) {
            html += `<p class="text-xs text-gray-700"><strong>Title:</strong> ${escapeHtml(data.title)} (${data.title_length || 0} chars)</p>`;
        }
        if (data.meta_description) {
            html += `<p class="text-xs text-gray-700 mt-1"><strong>Description:</strong> ${escapeHtml(data.meta_description)} (${data.description_length || 0} chars)</p>`;
        }
        if (data.og_image) {
            html += `<p class="text-xs text-gray-700 mt-1 break-all"><strong>OG Image:</strong> ${escapeHtml(data.og_image)}</p>`;
        }
        return html || '<p class="text-xs text-gray-500">No meta data found</p>';
    }

    // Noindex audit
    if (typeof data.index_status !== 'undefined') {
        let html = `<p class="text-xs text-gray-700"><strong>Index:</strong> ${escapeHtml(data.index_status)}</p>`;
        html += `<p class="text-xs text-gray-700 mt-1"><strong>Follow:</strong> ${escapeHtml(data.follow_status || 'n/a')}</p>`;
        if (data.robots_content) {
            html += `<p class="text-xs text-gray-700 mt-1"><strong>Robots:</strong> ${escapeHtml(data.robots_content)}</p>`;
        }
        return html;
    }

    // FAQ schema audit
    if (typeof data.schema_found !== 'undefined') {
        let html = `<p class="text-xs text-gray-700"><strong>Schema found:</strong> ${data.schema_found ? 'Yes' : 'No'}</p>`;
        if (data.schema_type) {
            html += `<p class="text-xs text-gray-700 mt-1"><strong>Type:</strong> ${escapeHtml(data.schema_type)}</p>`;
        }
        if (typeof data.content_found !== 'undefined') {
            html += `<p class="text-xs text-gray-700 mt-1"><strong>FAQ content:</strong> ${data.content_found ? 'Detected' : 'Not detected'}</p>`;
        }
        return html;
    }

    return '<p class="text-xs text-gray-500">No additional detail available</p>';
}

/**
 * Render the page detail drawer
 */
function renderPageDetailDrawer(page) {
    let drawer = document.getElementById('pageDetailDrawer');

    if (!drawer) {
        drawer = document.createElement('div');
        drawer.id = 'pageDetailDrawer';
        document.body.appendChild(drawer);
    }

    const modulesHtml = [
        buildModuleResultSection('H1 heading', 'bi-tag', page.h1_status, page.h1_data, 'h1'),
        buildModuleResultSection('Meta tags', 'bi-card-text', page.meta_status, page.meta_data, 'meta'),
        buildModuleResultSection('Indexing', 'bi-eye-slash', page.noindex_status, page.noindex_data, 'noindex'),
        buildModuleResultSection('FAQ schema', 'bi-question-circle', page.faq_status, page.faq_data, 'faq'),
        buildModuleResultSection('Placeholder text', 'bi-file-text', page.lorem_status, page.lorem_data, 'lorem'),
        buildModuleResultSection('Staging links', 'bi-hdd-network', page.staging_status, page.staging_data, 'staging'),
        buildModuleResultSection('Keywords', 'bi-search', page.word_status, page.word_data, 'word')
    ].join('');

    drawer.innerHTML = `
        <div class="fixed inset-0 bg-black bg-opacity-50 z-50" onclick="closePageDetailDrawer()"></div>
        <div class="fixed inset-y-0 right-0 z-50 w-full max-w-xl bg-white shadow-2xl overflow-y-auto">
            <div class="sticky top-0 bg-white border-b border-gray-200 px-6 py-4 flex items-center justify-between">
                <div>
                    <p class="eyebrow">Page audit</p>
                    <h3 class="text-lg font-bold text-gray-800 mt-0.5">${escapeHtml(pageName(page))}</h3>
                    <a href="${escapeHtml(page.original_url)}" target="_blank" rel="noopener" class="text-xs text-gray-500 hover:text-indigo-700 hover:underline break-all mt-1 inline-block">${escapeHtml(simpleUrl(page.original_url))}</a>
                </div>
                <button onclick="closePageDetailDrawer()" class="text-gray-400 hover:text-gray-600">
                    <i class="bi bi-x-lg text-xl"></i>
                </button>
            </div>
            <div class="px-6 py-4 space-y-4">
                <!-- URL Info -->
                <div class="bg-gray-50 rounded-lg p-4">
                    <h4 class="text-sm font-semibold text-gray-800 mb-2">About this URL</h4>
                    <p class="text-xs text-gray-700 break-all"><strong>URL:</strong> ${escapeHtml(page.original_url)}</p>
                    ${page.sitemap_url ? `<p class="text-xs text-gray-700 break-all mt-1"><strong>Sitemap:</strong> ${escapeHtml(page.sitemap_url)}</p>` : ''}
                    <p class="text-xs text-gray-700 mt-1"><strong>Status:</strong> ${escapeHtml(page.url_status || 'active')}</p>
                </div>

                <!-- Module Results -->
                <div>
                    <h4 class="text-sm font-semibold text-gray-800 mb-3">Module results</h4>
                    <div class="space-y-3">
                        ${modulesHtml}
                    </div>
                </div>

                <!-- History / Retry / Overrides (loaded dynamically) -->
                <div id="pageDetailExtra" class="space-y-4">
                    <div class="border-t border-gray-200 pt-4">
                        <p class="text-xs text-gray-400"><i class="bi bi-arrow-repeat animate-spin mr-1"></i>Loading history, logs and overrides...</p>
                    </div>
                </div>
            </div>
        </div>
    `;

    drawer.classList.remove('hidden');
}

/**
 * Close the page detail drawer
 */
function closePageDetailDrawer() {
    const drawer = document.getElementById('pageDetailDrawer');
    if (drawer) {
        drawer.classList.add('hidden');
        drawer.innerHTML = '';
    }
    currentDetailPageId = null;
}

/**
 * Utility functions
 */

/**
 * A readable name for a page: its meta title (without the " | Site name"
 * suffix), else its H1, else words from the URL path.
 */
function pageName(page) {
    const meta = parseResult(page.meta_data);
    const h1 = parseResult(page.h1_data);
    let title = (meta && meta.title) || '';
    if (title) {
        const parts = title.split(/\s+[|–—-]\s+/);
        if (parts.length > 1 && parts[0].trim().length >= 3) title = parts[0];
        return title.trim();
    }
    if (h1 && h1.h1_text) return String(h1.h1_text).trim();
    try {
        const path = new URL(page.original_url).pathname.replace(/\/+$/, '');
        if (!path) return 'Home page';
        const last = decodeURIComponent(path.split('/').pop()).replace(/\.[a-z0-9]+$/i, '').replace(/[-_]+/g, ' ').trim();
        return last ? last.charAt(0).toUpperCase() + last.slice(1) : 'Home page';
    } catch (e) {
        return page.original_url;
    }
}

/** URL without the scheme, e.g. codezyners.in/about/ */
function simpleUrl(url) {
    return String(url || '').replace(/^https?:\/\//i, '');
}

const META_LIMITS = { titleMin: 30, titleMax: 60, descMin: 120, descMax: 160 };

function parseResult(dataJson) {
    if (!dataJson) return null;
    try { return typeof dataJson === 'string' ? JSON.parse(dataJson) : dataJson; } catch (e) { return null; }
}

function q(text, max) {
    text = String(text || '');
    max = max || 60;
    return '"' + (text.length > max ? text.slice(0, max - 1) + '…' : text) + '"';
}

/**
 * One-line reason for a result, plus optional detail lines.
 * Used by the badge tooltip and the page detail drawer.
 */
function explainResult(key, status, d) {
    if (!status) return { summary: 'This check has not run on this page yet.', lines: [] };
    if (status === 'ERROR' || (d && d.error)) {
        return { summary: "Couldn't check: " + ((d && d.error) || 'the page could not be read') + '.', lines: [] };
    }
    d = d || {};
    const n = v => Number(v || 0);
    switch (key) {
        case 'h1': {
            if (n(d.h1_count) === 0) return { summary: 'No H1 heading on the page.', lines: [] };
            if (n(d.h1_count) > 1) return { summary: n(d.h1_count) + ' H1 headings; a page should have one. First: ' + q(d.h1_text) + '.', lines: (d.h1_tags || []).slice(0, 5).map(t => 'H1: ' + q(t, 80)) };
            return { summary: 'One H1: ' + q(d.h1_text) + '.', lines: [] };
        }
        case 'meta': {
            const L = META_LIMITS;
            const part = (label, text, len, st, min, max) => {
                if (!text) return label + ': not available';
                if (st === 'too_short') return label + ': too short (' + n(len) + ' characters, aim for ' + min + '–' + max + ')';
                if (st === 'too_long') return label + ': too long (' + n(len) + ' characters, aim for ' + min + '–' + max + ')';
                return label + ': OK (' + n(len) + ' characters)';
            };
            const t = part('Title', d.title, d.title_length, d.title_status, L.titleMin, L.titleMax);
            const ds = part('Description', d.meta_description, d.description_length, d.description_status, L.descMin, L.descMax);
            const im = 'Share image: ' + (d.og_image ? 'found' : 'not available');
            const problems = [t, ds, im].filter(x => !/: OK|: found/.test(x));
            return {
                summary: problems.length ? problems.join(' · ') + '.' : 'Title, description and share image are all in place.',
                lines: [t, ds, im]
            };
        }
        case 'noindex': {
            const robots = d.robots_content ? ' (robots: ' + d.robots_content + ')' : '';
            if (d.has_noindex) return { summary: 'Search engines are told not to index this page' + robots + '.', lines: [] };
            if (d.has_nofollow) return { summary: 'Indexable, but links are set to nofollow' + robots + '.', lines: [] };
            return { summary: 'Indexable: no noindex instruction found.', lines: [] };
        }
        case 'faq': {
            if (d.has_faq_schema) return { summary: 'FAQ schema found with ' + n(d.question_count) + ' question' + (n(d.question_count) === 1 ? '' : 's') + '.', lines: (d.schema_snippets || []).map(x => 'Q: ' + q(x, 80)) };
            if (d.has_faq_content) return { summary: 'FAQ content on the page but no FAQ schema, so search engines can\'t show it as an FAQ.', lines: [] };
            return { summary: 'No FAQ on this page, so no FAQ schema is needed.', lines: [] };
        }
        case 'lorem': {
            if (n(d.total_occurrences) > 0) return { summary: 'Placeholder text found ' + n(d.total_occurrences) + '×: ' + (d.keywords_found || []).join(', ') + '.', lines: (d.snippets || []).slice(0, 3).map(x => q(x.snippet || x, 90)) };
            return { summary: 'No placeholder text (lorem ipsum) found.', lines: [] };
        }
        case 'staging': {
            const hosts = (d.staging_hosts || []).join(', ') || 'the staging site';
            if (n(d.total_occurrences) > 0) return { summary: n(d.total_occurrences) + ' reference' + (n(d.total_occurrences) === 1 ? '' : 's') + ' to ' + hosts + ' on this page.', lines: (d.staging_urls || []).slice(0, 5) };
            return { summary: 'No links to ' + hosts + '.', lines: [] };
        }
        case 'word': {
            const kws = (d.keyword_results || []);
            const lines = kws.map(k => q(k.keyword, 40) + ': ' + (k.found ? n(k.occurrences) + '×' : 'not found'));
            if (status === 'PASS') return { summary: 'Keywords found ' + n(d.total_occurrences) + '× in total.', lines };
            return { summary: 'None of the keywords were found: ' + (d.keywords || []).join(', ') + '.', lines };
        }
    }
    return { summary: status, lines: [] };
}

function getAuditResultBadge(status, dataJson, key) {
    const badges = {
        'PASS': '<span class="status-badge badge-success text-xs"><i class="bi bi-check-circle mr-1"></i>Pass</span>',
        'WARNING': '<span class="status-badge badge-warning text-xs"><i class="bi bi-exclamation-triangle mr-1"></i>Warning</span>',
        'FAIL': '<span class="status-badge badge-danger text-xs"><i class="bi bi-x-circle mr-1"></i>Fail</span>',
        'ERROR': '<span class="status-badge badge-danger text-xs"><i class="bi bi-exclamation-octagon mr-1"></i>Error</span>'
    };
    const info = explainResult(key, status, parseResult(dataJson));
    // Meta lists title, description and image on their own lines; others give one line
    const tip = key === 'meta' && status && status !== 'ERROR' && info.lines.length ? info.lines.join('\n') : info.summary;
    const badge = status ? (badges[status] || badges.ERROR)
        : '<span class="status-badge badge-secondary text-xs"><i class="bi bi-dash mr-1"></i>Not run</span>';
    return `<span tabindex="0" data-tip="${escapeHtml(tip)}" aria-label="${escapeHtml(tip)}">${badge}</span>`;
}

function getUrlStatusBadge(status) {
    const badges = {
        'active': '<span class="status-badge badge-success"><i class="bi bi-check-circle mr-1"></i>Active</span>',
        'disabled': '<span class="status-badge badge-secondary"><i class="bi bi-dash-circle mr-1"></i>Disabled</span>',
        'removed': '<span class="status-badge badge-danger"><i class="bi bi-x-circle mr-1"></i>Removed</span>',
        'pending_audit': '<span class="status-badge badge-info"><i class="bi bi-clock mr-1"></i>Pending audit</span>'
    };
    return badges[status] || badges.active;
}

function formatDate(dateString) {
    const date = new Date(dateString);
    const now = new Date();
    const diffMs = now - date;
    const diffMins = Math.floor(diffMs / 60000);
    const diffHours = Math.floor(diffMs / 3600000);
    const diffDays = Math.floor(diffMs / 86400000);
    
    if (diffMins < 1) return 'just now';
    if (diffMins < 60) return `${diffMins}m ago`;
    if (diffHours < 24) return `${diffHours}h ago`;
    if (diffDays < 7) return `${diffDays}d ago`;
    
    return date.toLocaleDateString();
}

function escapeHtml(text) {
    const map = {
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;'
    };
    return text.replace(/[&<>"']/g, m => map[m]);
}
