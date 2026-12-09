/**
 * Project Audits JavaScript
 * 
 * Handles audit execution and result display
 */

// Audit state
let isAuditRunning = false;

/**
 * Initialize audit controls
 */
function initializeAuditControls() {
    const runAuditsBtn = document.getElementById('runAuditsBtn');
    
    if (runAuditsBtn) {
        runAuditsBtn.addEventListener('click', runSelectedAudits);
    }

    const runSelectedPagesBtn = document.getElementById('runSelectedPagesBtn');
    if (runSelectedPagesBtn) {
        runSelectedPagesBtn.addEventListener('click', runSelectedPages);
    }
    
    // Toggle Word Occurrence keyword input visibility
    // Staging check needs the site's staging address; remembered per project
    const stagingCheckbox = document.getElementById('stagingAuditCheckbox');
    const stagingArea = document.getElementById('stagingInputArea');
    const stagingInput = document.getElementById('stagingUrlInput');
    const stagingKey = 'staging_urls_' + (typeof projectId !== 'undefined' ? projectId : '');
    if (stagingCheckbox && stagingArea && stagingInput) {
        const saved = localStorage.getItem(stagingKey) || '';
        if (saved) {
            stagingInput.value = saved;
            stagingCheckbox.checked = true;
            stagingArea.classList.remove('hidden');
        }
        stagingCheckbox.addEventListener('change', function () {
            stagingArea.classList.toggle('hidden', !this.checked);
            if (this.checked) stagingInput.focus();
        });
        stagingInput.addEventListener('change', function () {
            localStorage.setItem(stagingKey, this.value.trim());
        });
    }

    const wordCheckbox = document.getElementById('wordAuditCheckbox');
    const wordInputArea = document.getElementById('wordOccurrenceInputArea');
    
    if (wordCheckbox && wordInputArea) {
        wordCheckbox.addEventListener('change', function() {
            if (this.checked) {
                wordInputArea.classList.remove('hidden');
                loadWordSearchHistory();
                document.getElementById('wordKeywordInput')?.focus();
            } else {
                wordInputArea.classList.add('hidden');
            }
        });
    }
}

/**
 * Load and render word occurrence search history as clickable chips
 */
async function loadWordSearchHistory() {
    const container = document.getElementById('wordSearchHistory');
    if (!container || typeof projectId === 'undefined') return;
    
    try {
        const response = await fetch(`/api/word_occurrence_audit?action=keywords&project_id=${projectId}`);
        const data = await response.json();
        
        if (data.success && data.keywords && data.keywords.length > 0) {
            let html = '<span class="text-xs text-gray-500 mr-1">Recent:</span>';
            data.keywords.slice(0, 10).forEach(item => {
                const kw = item.keyword;
                html += `<button type="button" class="word-history-chip text-xs px-2 py-1 bg-gray-100 hover:bg-indigo-100 text-gray-700 rounded-full transition-colors" data-keyword="${escapeHtmlAttr(kw)}">${escapeHtmlAttr(kw)}</button>`;
            });
            container.innerHTML = html;
            
            // Attach click handlers to chips
            container.querySelectorAll('.word-history-chip').forEach(chip => {
                chip.addEventListener('click', function() {
                    const input = document.getElementById('wordKeywordInput');
                    if (input) {
                        input.value = this.getAttribute('data-keyword');
                        input.focus();
                    }
                });
            });
        } else {
            container.innerHTML = '';
        }
    } catch (error) {
        console.error('Error loading word search history:', error);
    }
}

/**
 * Escape HTML for use in attributes
 */
function escapeHtmlAttr(text) {
    if (text === null || typeof text === 'undefined') return '';
    return String(text)
        .replace(/&/g, '&amp;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;');
}

/**
 * Run selected audits for the entire project
 */
/**
 * Inline message under the audit controls (replaces alert/confirm popups).
 */
function showAuditMessage(text, tone) {
    const el = document.getElementById('auditFormMessage');
    if (!el) return;
    if (!text) { el.classList.add('hidden'); return; }
    el.textContent = text;
    el.className = 'mt-3 text-sm ' + (tone === 'ok' ? 'text-green-700' : 'text-red-700');
    el.setAttribute('role', tone === 'ok' ? 'status' : 'alert');
}

/**
 * Read the selected checks and their inputs. Returns null (and shows why)
 * when something required is missing.
 */
function collectAuditSelection() {
    const checked = id => document.getElementById(id)?.checked;
    const moduleKeys = [];
    if (checked('h1AuditCheckbox')) moduleKeys.push('h1');
    if (checked('metaAuditCheckbox')) moduleKeys.push('meta');
    if (checked('noindexAuditCheckbox')) moduleKeys.push('noindex');
    if (checked('faqAuditCheckbox')) moduleKeys.push('faq');
    if (checked('loremAuditCheckbox')) moduleKeys.push('lorem');
    if (checked('stagingAuditCheckbox')) moduleKeys.push('staging');
    if (checked('wordAuditCheckbox')) moduleKeys.push('word');

    if (!moduleKeys.length) {
        showAuditMessage('Tick at least one check to run.');
        return null;
    }
    const keyword = (document.getElementById('wordKeywordInput')?.value || '').trim();
    if (moduleKeys.includes('word') && !keyword) {
        showAuditMessage('Enter at least one keyword for the Keywords check.');
        document.getElementById('wordKeywordInput')?.focus();
        return null;
    }
    const stagingUrls = (document.getElementById('stagingUrlInput')?.value || '').trim();
    if (moduleKeys.includes('staging') && !stagingUrls) {
        showAuditMessage('Enter your staging site address for the Staging check.');
        document.getElementById('stagingUrlInput')?.focus();
        return null;
    }
    if (stagingUrls) localStorage.setItem('staging_urls_' + projectId, stagingUrls);
    showAuditMessage('');
    return { moduleKeys, keyword, stagingUrls };
}

async function runSelectedAudits() {
    if (isAuditRunning) return;
    const sel = collectAuditSelection();
    if (!sel) return;

    isAuditRunning = true;
    const runBtn = document.getElementById('runAuditsBtn');
    const originalHtml = runBtn.innerHTML;
    runBtn.disabled = true;
    runBtn.innerHTML = '<i class="bi bi-arrow-repeat animate-spin"></i>Starting…';

    try {
        await submitBackgroundJob(sel.moduleKeys, sel.keyword, sel.stagingUrls);
        if (sel.moduleKeys.includes('word') && typeof loadWordSearchHistory === 'function') {
            loadWordSearchHistory();
        }
        // Progress shows live in the sticky bar and the jobs table
        loadJobStatusPanel();
        triggerJobProcessing();
        startJobPolling();
        if (window.AuditActivity) window.AuditActivity.refresh();
    } catch (error) {
        showAuditMessage("Couldn't start the audit: " + error.message);
    } finally {
        isAuditRunning = false;
        runBtn.disabled = false;
        runBtn.innerHTML = originalHtml;
    }
}

/**
 * Audit only the ticked pages (runs now, no job queue).
 */
async function runSelectedPages() {
    if (isAuditRunning) return;
    const pageIds = (typeof getSelectedPageIds === 'function') ? getSelectedPageIds() : [];
    if (pageIds.length === 0) {
        showAuditMessage('Tick one or more pages in the table first.');
        return;
    }
    const sel = collectAuditSelection();
    if (!sel) return;

    isAuditRunning = true;
    const btn = document.getElementById('runSelectedPagesBtn');
    const originalHtml = btn ? btn.innerHTML : '';
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<i class="bi bi-arrow-repeat animate-spin"></i>Auditing ' + pageIds.length + ' page' + (pageIds.length === 1 ? '' : 's') + '…';
    }

    try {
        const formData = new FormData();
        formData.append('action', 'run_pages');
        formData.append('project_id', projectId);
        formData.append('page_ids', pageIds.join(','));
        formData.append('modules', sel.moduleKeys.join(','));
        if (sel.keyword) formData.append('keyword', sel.keyword);
        if (sel.stagingUrls) formData.append('staging_urls', sel.stagingUrls);

        const response = await fetch('/api/audit_engine', { method: 'POST', headers: csrfHeaders(), body: formData });
        const data = await response.json();
        if (!data.success) throw new Error(data.error || 'Audit failed');

        showAuditMessage(`Audited ${data.total_pages} page${data.total_pages === 1 ? '' : 's'}: ${data.success_pages} without errors, ${data.failed_pages} with errors.`, 'ok');
        if (typeof loadPages === 'function') loadPages();
        if (typeof loadPageStats === 'function') loadPageStats();
        if (typeof loadAuditSummary === 'function') loadAuditSummary();
    } catch (error) {
        showAuditMessage("Couldn't audit the ticked pages: " + error.message);
    } finally {
        isAuditRunning = false;
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = originalHtml;
        }
    }
}

/**
 * Run audit for entire project
 */
async function runProjectAudit(type, extraParams = {}) {
    let endpoint;
    
    switch(type) {
        case 'h1':
            endpoint = '/api/h1_audit';
            break;
        case 'meta':
            endpoint = '/api/meta_audit';
            break;
        case 'noindex':
            endpoint = '/api/noindex_audit';
            break;
        case 'faq':
            endpoint = '/api/faq_schema_audit';
            break;
        case 'lorem':
            endpoint = '/api/lorem_audit';
            break;
        case 'staging':
            endpoint = '/api/staging_audit';
            break;
        case 'word':
            endpoint = '/api/word_occurrence_audit';
            break;
        default:
            throw new Error('Invalid audit type: ' + type);
    }
    
    const formData = new FormData();
    formData.append('action', 'audit_project');
    formData.append('project_id', projectId);
    
    // Append any extra parameters (e.g. keyword for word occurrence)
    Object.keys(extraParams).forEach(key => {
        formData.append(key, extraParams[key]);
    });
    
    const response = await fetch(endpoint, {
        method: 'POST',
        headers: csrfHeaders(),
        body: formData
    });
    
    const data = await response.json();
    
    if (!data.success) {
        throw new Error(data.error || 'Audit failed');
    }
    
    return data;
}

/**
 * Run audit for a single page
 */
async function runPageAudit(pageId, type, extraParams = {}) {
    let endpoint;
    
    switch(type) {
        case 'h1':
            endpoint = '/api/h1_audit';
            break;
        case 'meta':
            endpoint = '/api/meta_audit';
            break;
        case 'noindex':
            endpoint = '/api/noindex_audit';
            break;
        case 'faq':
            endpoint = '/api/faq_schema_audit';
            break;
        case 'lorem':
            endpoint = '/api/lorem_audit';
            break;
        case 'staging':
            endpoint = '/api/staging_audit';
            break;
        case 'word':
            endpoint = '/api/word_occurrence_audit';
            break;
        default:
            throw new Error('Invalid audit type: ' + type);
    }
    
    const formData = new FormData();
    formData.append('action', 'audit_page');
    formData.append('page_id', pageId);
    
    // Append any extra parameters (e.g. keyword for word occurrence)
    Object.keys(extraParams).forEach(key => {
        formData.append(key, extraParams[key]);
    });
    
    const response = await fetch(endpoint, {
        method: 'POST',
        headers: csrfHeaders(),
        body: formData
    });
    
    const data = await response.json();
    
    if (!data.success) {
        throw new Error(data.error || 'Audit failed');
    }
    
    return data;
}

/**
 * Get audit status badge HTML
 */
function getAuditStatusBadge(status, moduleName = '') {
    if (!status) {
        return '<span class="status-badge badge-secondary text-xs"><i class="bi bi-dash mr-1"></i>Not audited</span>';
    }
    
    const badges = {
        'PASS': '<span class="status-badge badge-success text-xs"><i class="bi bi-check-circle mr-1"></i>Pass</span>',
        'WARNING': '<span class="status-badge badge-warning text-xs"><i class="bi bi-exclamation-triangle mr-1"></i>Warning</span>',
        'FAIL': '<span class="status-badge badge-danger text-xs"><i class="bi bi-x-circle mr-1"></i>Fail</span>',
        'ERROR': '<span class="status-badge badge-danger text-xs"><i class="bi bi-exclamation-octagon mr-1"></i>Error</span>'
    };
    
    return badges[status] || badges.ERROR;
}

/**
 * Format audit result for tooltip
 */
function formatAuditTooltip(result, type) {
    if (!result || !result.raw_data) {
        return 'Not audited yet';
    }
    
    const data = result.raw_data;
    
    if (type === 'h1') {
        if (data.error) {
            return `Error: ${data.error}`;
        }
        if (data.h1_count === 0) {
            return 'No H1 tag found';
        }
        if (data.h1_count === 1) {
            return `H1: ${data.h1_text}`;
        }
        return `Multiple H1 tags (${data.h1_count})`;
    }
    
    if (type === 'meta') {
        if (data.error) {
            return `Error: ${data.error}`;
        }
        let tooltip = '';
        if (data.title) {
            tooltip += `Title: ${data.title} (${data.title_length} chars)\n`;
        }
        if (data.meta_description) {
            tooltip += `Description: ${data.meta_description.substring(0, 100)}... (${data.description_length} chars)`;
        }
        return tooltip || 'No meta data found';
    }
    
    if (type === 'noindex') {
        if (data.error) {
            return `Error: ${data.error}`;
        }
        if (data.robots_content) {
            return `Robots: ${data.robots_content}\nIndex: ${data.index_status}\nFollow: ${data.follow_status}`;
        }
        return 'No robots meta tag found';
    }
    
    if (type === 'faq') {
        if (data.error) {
            return `Error: ${data.error}`;
        }
        let tooltip = '';
        if (data.schema_found) {
            tooltip += `FAQ Schema found (${data.schema_count || 0} items)\n`;
        }
        if (data.content_found) {
            tooltip += 'FAQ content patterns detected\n';
        }
        if (!data.schema_found && !data.content_found) {
            tooltip = 'No FAQ schema or content found';
        }
        return tooltip.trim();
    }
    
    if (type === 'lorem') {
        if (data.error) {
            return `Error: ${data.error}`;
        }
        if (data.matches_found > 0) {
            return `Found ${data.matches_found} placeholder keyword(s), ${data.total_occurrences} occurrence(s)`;
        }
        return 'No placeholder content found';
    }
    
    if (type === 'staging') {
        if (data.error) {
            return `Error: ${data.error}`;
        }
        if (data.matches_found > 0) {
            return `Found ${data.matches_found} staging URL(s), ${data.total_occurrences} occurrence(s)`;
        }
        return 'No staging URLs found';
    }
    
    return 'Audit data unavailable';
}

/**
 * Load and display audit summary for the project dashboard
 */
async function loadAuditSummary() {
    if (typeof projectId === 'undefined') return;
    
    try {
        const response = await fetch(`/api/audit_engine?action=summary&project_id=${projectId}`);
        const data = await response.json();
        
        if (!data.success || !data.summary) return;
        
        const project = data.summary.project;
        
        // Update the page stats section if it exists
        // Own container: #pagesStats belongs to project-pages.js (URL stats)
        const statsContainer = document.getElementById('auditSummaryStats');
        if (statsContainer && project) {
            const n = v => Number(v || 0).toLocaleString();
            statsContainer.innerHTML = `
                <p class="font-mono text-xs text-gray-600 flex flex-wrap gap-x-4 gap-y-1">
                    <span class="eyebrow !text-[11px] mr-1">Results</span>
                    <span><b class="text-green-700 font-semibold">${n(project.passed)}</b> pass</span>
                    <span><b class="text-amber-700 font-semibold">${n(project.warnings)}</b> warning</span>
                    <span><b class="text-red-700 font-semibold">${n(project.failed)}</b> fail</span>
                    <span><b class="text-gray-900 font-semibold">${n(project.errors)}</b> couldn't check</span>
                    <span><b class="text-gray-900 font-semibold">${n(project.not_audited_pages)}</b> pages not audited</span>
                    ${project.last_audit_date ? `<span>last audit ${escapeHtmlAttr(project.last_audit_date)}</span>` : ''}
                </p>
            `;

        }
    } catch (error) {
        console.error('Error loading audit summary:', error);
    }
}

// ─── BACKGROUND JOB SYSTEM ─────────────────────────────────────

let jobPollInterval = null;

/**
 * Submit audit as a background job (returns immediately to UI).
 */
async function submitBackgroundJob(moduleKeys, wordKeyword, stagingUrls) {
    const formData = new FormData();
    formData.append('action', 'create');
    formData.append('project_id', projectId);
    formData.append('modules', moduleKeys.join(','));
    if (moduleKeys.includes('word') && wordKeyword) {
        formData.append('keyword', wordKeyword);
    }
    if (moduleKeys.includes('staging') && stagingUrls) {
        formData.append('staging_urls', stagingUrls);
    }
    const response = await fetch('/api/jobs', { method: 'POST', headers: csrfHeaders(), body: formData });
    const data = await response.json();
    if (!data.success) throw new Error(data.error || 'Failed to create job');
    return data.job;
}

/**
 * Headers for state-changing API calls (CSRF is required on every POST).
 */
function csrfHeaders() {
    const token = getCsrfToken();
    return token ? { 'X-CSRF-Token': token } : {};
}

/**
 * Get CSRF token from meta tag
 */
function getCsrfToken() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.getAttribute('content') : '';
}

/**
 * Trigger background processing of the next queued job.
 */
let jobProcessingInFlight = false;

async function triggerJobProcessing() {
    // One worker request at a time: each can run ~55s, while polling fires every 5s.
    if (jobProcessingInFlight) return null;
    jobProcessingInFlight = true;
    try {
        const csrfToken = getCsrfToken();
        const formData = new FormData();
        formData.append('action', 'process');
        if (csrfToken) {
            formData.append('csrf_token', csrfToken);
        }
        const response = await fetch('/api/jobs', {
            method: 'POST',
            body: formData
        });
        return await response.json();
    } catch (e) {
        return null;
    } finally {
        jobProcessingInFlight = false;
    }
}

/**
 * Load and render the job status panel.
 */
const CHECK_NAMES = { h1: 'H1', meta: 'Meta', noindex: 'Indexing', faq: 'FAQ', lorem: 'Placeholder', staging: 'Staging', word: 'Keywords' };

function jobWhen(job) {
    const t = job.completed_at || job.started_at || job.created_at;
    if (!t) return '–';
    const d = new Date(String(t).replace(' ', 'T') + 'Z');
    return isNaN(d) ? escapeHtmlAttr(t) : d.toLocaleString(undefined, { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
}

/**
 * Update the sticky live bar from the active job (if any).
 */
function renderLiveJobBar(job) {
    const bar = document.getElementById('liveJobBar');
    if (!bar) return;
    // The table header sticks just below this bar while it is showing
    const setOffset = () => document.documentElement.style.setProperty('--sticky-offset', bar.classList.contains('hidden') ? '0px' : bar.offsetHeight + 'px');
    if (!job) { bar.classList.add('hidden'); setOffset(); return; }
    const pct = Math.round(Number(job.progress_percent || 0));
    const queued = job.status === 'queued';
    document.getElementById('liveJobText').textContent = queued
        ? `Audit waiting to start: ${Number(job.total_pages || 0).toLocaleString()} pages`
        : `Auditing ${Number(job.processed_pages || 0).toLocaleString()} of ${Number(job.total_pages || 0).toLocaleString()} pages · ${(job.selected_modules || []).map(k => CHECK_NAMES[k] || k).join(', ')}`;
    document.getElementById('liveJobPct').textContent = pct + '%';
    document.getElementById('liveJobProgress').style.width = pct + '%';
    const pause = document.getElementById('liveJobPause');
    pause.textContent = queued ? 'Cancel' : 'Pause';
    pause.onclick = () => queued ? cancelJob(job.id) : pauseJob(job.id);
    bar.classList.remove('hidden');
    setOffset();
}

/**
 * Load and render the jobs table (and the live bar).
 */
async function loadJobStatusPanel() {
    if (typeof projectId === 'undefined') return;
    const panel = document.getElementById('jobStatusPanel');
    if (!panel) return;

    try {
        const response = await fetch(`/api/jobs?action=list&project_id=${projectId}`);
        const data = await response.json();
        if (!data.success) return;

        const all = data.jobs || [];
        const active = all.find(j => j.status === 'processing') || all.find(j => j.status === 'queued');
        renderLiveJobBar(active);

        const jobs = all.slice(0, 8);
        if (jobs.length === 0) {
            panel.innerHTML = '<p class="text-sm text-gray-500 py-2">No audits yet. Tick the checks above and choose Audit all pages.</p>';
        } else {
            panel.innerHTML = `
            <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr class="text-left border-b border-gray-200">
                    <th scope="col" class="py-2 pr-3 font-semibold">Status</th>
                    <th scope="col" class="py-2 pr-3 font-semibold">Checks</th>
                    <th scope="col" class="py-2 pr-3 font-semibold min-w-[12rem]">Progress</th>
                    <th scope="col" class="py-2 pr-3 font-semibold">Result</th>
                    <th scope="col" class="py-2 pr-3 font-semibold">When</th>
                    <th scope="col" class="py-2"><span class="sr-only">Actions</span></th>
                </tr></thead>
                <tbody>${jobs.map(job => {
                    const pct = Math.round(Number(job.progress_percent || 0));
                    const running = job.status === 'processing';
                    const checks = (job.selected_modules || []).map(k => CHECK_NAMES[k] || k).join(', ');
                    let result = '–';
                    if (job.status === 'completed') result = `${Number(job.success_count || 0).toLocaleString()} ok · ${Number(job.failed_count || 0).toLocaleString()} with errors`;
                    if (job.status === 'failed') result = `<span class="text-red-700" data-tip="${escapeHtmlAttr(job.error_message || 'Error')}">${escapeHtmlAttr((job.error_message || 'Error').slice(0, 60))}</span>`;
                    let action = '';
                    if (running) action = `<button onclick="pauseJob(${Number(job.id)})" class="write-only btn btn-ghost !py-1 !px-2 !text-xs">Pause</button>`;
                    if (job.status === 'queued') action = `<button onclick="cancelJob(${Number(job.id)})" class="write-only btn btn-ghost !py-1 !px-2 !text-xs">Cancel</button>`;
                    if (job.status === 'interrupted' || job.status === 'paused') action = `<button onclick="resumeJob(${Number(job.id)})" class="write-only btn btn-ghost !py-1 !px-2 !text-xs">Resume</button>`;
                    return `<tr class="border-b border-gray-100 last:border-0">
                        <td class="py-2.5 pr-3 whitespace-nowrap">${running ? '<span class="bg-ring inline-block align-middle mr-1.5" aria-hidden="true"></span>' : ''}${getJobStatusBadge(job.status)}</td>
                        <td class="py-2.5 pr-3 text-gray-700">${escapeHtmlAttr(checks)}</td>
                        <td class="py-2.5 pr-3">
                            <div class="flex items-center gap-2">
                                <div class="flex-1 h-1.5 rounded-full bg-gray-200 overflow-hidden"><div class="h-full ${job.status === 'failed' ? 'bg-red-600' : 'bg-indigo-600'}" style="width:${pct}%"></div></div>
                                <span class="font-mono text-xs text-gray-600 tabular-nums whitespace-nowrap">${Number(job.processed_pages || 0).toLocaleString()}/${Number(job.total_pages || 0).toLocaleString()}</span>
                            </div>
                        </td>
                        <td class="py-2.5 pr-3 text-gray-700 whitespace-nowrap">${result}</td>
                        <td class="py-2.5 pr-3 text-gray-500 whitespace-nowrap">${jobWhen(job)}</td>
                        <td class="py-2.5 text-right">${action}</td>
                    </tr>`;
                }).join('')}</tbody>
            </table></div>`;
        }

        if (active && !jobPollInterval) startJobPolling();
        else if (!active && jobPollInterval) stopJobPolling();
    } catch (error) {
        console.error('Error loading job status:', error);
    }
}

function getJobStatusBadge(status) {
    const m = {
        'queued': '<span class="text-xs px-1.5 py-0.5 bg-gray-100 text-gray-600 rounded">Queued</span>',
        'processing': '<span class="text-xs px-1.5 py-0.5 bg-blue-100 text-blue-700 rounded">Running</span>',
        'paused': '<span class="text-xs px-1.5 py-0.5 bg-yellow-100 text-yellow-700 rounded">Paused</span>',
        'interrupted': '<span class="text-xs px-1.5 py-0.5 bg-orange-100 text-orange-700 rounded">Interrupted</span>',
        'completed': '<span class="text-xs px-1.5 py-0.5 bg-green-100 text-green-700 rounded">Done</span>',
        'failed': '<span class="text-xs px-1.5 py-0.5 bg-red-100 text-red-700 rounded">Failed</span>',
    };
    return m[status] || m['queued'];
}

function startJobPolling() {
    if (jobPollInterval) return;
    window.__projectJobLoop = true;
    jobPollInterval = setInterval(async () => {
        await loadJobStatusPanel();
        triggerJobProcessing(); // not awaited: progress keeps refreshing while a batch runs
        // Live workspace updates while a job is active (Step 5):
        // refresh status badges/results and summary cards without a page refresh.
        if (typeof loadPages === 'function') loadPages();
        if (typeof loadPageStats === 'function') loadPageStats();
        if (typeof loadAuditSummary === 'function') loadAuditSummary();
        if (typeof loadRetryInfo === 'function') loadRetryInfo();
    }, 5000);
}

function stopJobPolling() {
    if (jobPollInterval) { clearInterval(jobPollInterval); jobPollInterval = null; }
    window.__projectJobLoop = false;
    if (window.AuditActivity) window.AuditActivity.refresh();
    // Final refresh once processing has stopped so the workspace shows the completed state.
    if (typeof loadPages === 'function') loadPages();
    if (typeof loadPageStats === 'function') loadPageStats();
    if (typeof loadAuditSummary === 'function') loadAuditSummary();
}

async function pauseJob(jobId) {
    const fd = new FormData(); fd.append('action', 'pause'); fd.append('job_id', jobId);
    const r = await fetch('/api/jobs', { method: 'POST', headers: csrfHeaders(), body: fd });
    const d = await r.json();
    if (d.success) { loadJobStatusPanel(); }
    else showNotification(d.error || d.message || 'Could not pause', 'error');
}

async function cancelJob(jobId) {
    if (!await UI.confirm('Pages already checked keep their results. The rest of the job stops.', { title: 'Cancel this audit job?', confirmText: 'Cancel job', cancelText: 'Keep running', danger: true })) return;
    const fd = new FormData(); fd.append('action', 'cancel'); fd.append('job_id', jobId);
    const r = await fetch('/api/jobs', { method: 'POST', headers: csrfHeaders(), body: fd });
    const d = await r.json();
    if (d.success) { loadJobStatusPanel(); }
    else showNotification(d.error || d.message || 'Could not cancel', 'error');
}

/**
 * Resume an interrupted/paused job.
 */
async function resumeJob(jobId) {
    const fd = new FormData();
    fd.append('action', 'resume');
    fd.append('job_id', jobId);
    const r = await fetch('/api/jobs', { method: 'POST', headers: csrfHeaders(), body: fd });
    const d = await r.json();
    if (d.success) {
        loadJobStatusPanel();
        startJobPolling();
    } else {
        showNotification(d.error || d.message || 'Could not resume', 'error');
    }
}

/**
 * Resume all interrupted jobs for the current project.
 */
async function resumeAllJobs() {
    const fd = new FormData();
    fd.append('action', 'resume_all');
    fd.append('project_id', projectId);
    const r = await fetch('/api/jobs', { method: 'POST', headers: csrfHeaders(), body: fd });
    const d = await r.json();
    if (d.success) {
        showNotification(`${d.resumed_count} job(s) resumed`, 'success');
        loadJobStatusPanel();
        startJobPolling();
    } else {
        showNotification(d.error || d.message || 'Could not resume', 'error');
    }
}

/**
 * Retry failed pages for the current project.
 */
async function retryFailedPages() {
    // Gather currently selected module keys
    const moduleKeys = [];
    if (document.getElementById('h1AuditCheckbox')?.checked) moduleKeys.push('h1');
    if (document.getElementById('metaAuditCheckbox')?.checked) moduleKeys.push('meta');
    if (document.getElementById('noindexAuditCheckbox')?.checked) moduleKeys.push('noindex');
    if (document.getElementById('faqAuditCheckbox')?.checked) moduleKeys.push('faq');
    if (document.getElementById('loremAuditCheckbox')?.checked) moduleKeys.push('lorem');
    if (document.getElementById('stagingAuditCheckbox')?.checked) moduleKeys.push('staging');
    if (document.getElementById('wordAuditCheckbox')?.checked) moduleKeys.push('word');

    if (moduleKeys.length === 0) {
        UI.alert('Select at least one check to retry.');
        return;
    }

    if (!await UI.confirm('Every page that failed in the selected checks is queued again.', { title: 'Retry failed pages?', confirmText: 'Retry' })) return;

    const fd = new FormData();
    fd.append('action', 'retry');
    fd.append('project_id', projectId);
    fd.append('modules', moduleKeys.join(','));

    // Include keyword if word module is selected
    if (moduleKeys.includes('word')) {
        const kw = (document.getElementById('wordKeywordInput')?.value || '').trim();
        if (kw) fd.append('keyword', kw);
    }

    const r = await fetch('/api/jobs', { method: 'POST', headers: csrfHeaders(), body: fd });
    const d = await r.json();

    if (d.success) {
        if (d.job) {
            showNotification('Retry job created', 'success');
            loadJobStatusPanel();
            startJobPolling();
        } else {
            showNotification(d.error || d.message || 'No pages need retrying', 'info');
        }
    } else {
        showNotification(d.error || 'Retry failed', 'error');
    }
}

/**
 * Load retry statistics and show recovery controls if needed.
 */
async function loadRetryInfo() {
    if (typeof projectId === 'undefined') return;

    const retryPanel = document.getElementById('retryInfoPanel');
    if (!retryPanel) return;

    try {
        const response = await fetch(`/api/jobs?action=recoverable&project_id=${projectId}`);
        const data = await response.json();
        if (!data.success) return;

        const info = data.recoverable;
        const hasWork = info.has_resumable_jobs || info.has_retryable_pages;

        if (!hasWork) {
            retryPanel.innerHTML = '';
            retryPanel.classList.add('hidden');
            return;
        }

        retryPanel.classList.remove('hidden');
        let html = '<div class="flex flex-wrap items-center gap-3">';

        if (info.has_resumable_jobs) {
            html += `<div class="flex items-center gap-2">
                <span class="text-xs text-orange-600"><i class="bi bi-exclamation-triangle mr-1"></i>${info.resumable_count} interrupted job(s)</span>
                <button onclick="resumeAllJobs()" class="write-only text-xs px-2 py-1 bg-orange-100 hover:bg-orange-200 text-orange-700 rounded transition-colors">
                    <i class="bi bi-play-circle mr-1"></i>Resume all
                </button>
            </div>`;
        }

        if (info.has_retryable_pages) {
            html += `<div class="flex items-center gap-2">
                <span class="text-xs text-red-600"><i class="bi bi-arrow-repeat mr-1"></i>${info.retryable_count} page(s) need retry</span>
                <button onclick="retryFailedPages()" class="write-only text-xs px-2 py-1 bg-red-100 hover:bg-red-200 text-red-700 rounded transition-colors">
                    <i class="bi bi-arrow-clockwise mr-1"></i>Retry failed
                </button>
            </div>`;
        }

        if (info.exhausted_count > 0) {
            html += `<span class="text-xs text-gray-500"><i class="bi bi-dash-circle mr-1"></i>${info.exhausted_count} exhausted</span>`;
        }

        html += '</div>';
        retryPanel.innerHTML = html;
    } catch (e) {
        console.error('Error loading retry info:', e);
    }
}

/**
 * Load processing health overview for the workspace.
 */
async function loadHealthPanel() {
    if (typeof projectId === 'undefined') return;

    const panel = document.getElementById('healthPanel');
    if (!panel) return;

    try {
        const response = await fetch(`/api/health?action=project&project_id=${projectId}`);
        const data = await response.json();
        if (!data.success) return;

        const h = data.health;
        const statusColor = h.status === 'healthy' ? 'green' : h.status === 'needs_attention' ? 'yellow' : 'red';
        const statusIcon = h.status === 'healthy' ? 'bi-check-circle' : 'bi-exclamation-triangle';

        let html = `
            <div class="flex items-center gap-4 text-xs">
                <span class="text-${statusColor}-700"><i class="bi ${statusIcon} mr-1"></i>${h.status === 'healthy' ? 'Processing normally' : h.status.replace('_', ' ')}</span>
                <span class="text-gray-500">${Number(h.active_jobs || 0)} active ${Number(h.active_jobs) === 1 ? 'job' : 'jobs'}</span>
                <span class="text-gray-500">${Number(h.retry_queue || 0)} pages waiting to retry</span>
                ${h.processing_rate ? `<span class="text-gray-500">${h.processing_rate} pages/min</span>` : ''}
            </div>
        `;
        panel.innerHTML = html;
    } catch (e) {
        // Health panel is informational, don't error loudly
    }
}

// Initialize when page loads
document.addEventListener('DOMContentLoaded', function() {
    initializeAuditControls();
    loadAuditSummary();
    loadJobStatusPanel();
    loadRetryInfo();
    loadHealthPanel();
});
