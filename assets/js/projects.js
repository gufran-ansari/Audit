/**
 * Projects Page JavaScript
 * 
 * Handles project listing, creation, and management
 */

// State management
let currentPage = 1;
let currentFilters = {
    status: 'active',
    search: ''
};

// DOM Elements
const projectsGrid = document.getElementById('projectsGrid');
const emptyState = document.getElementById('emptyState');
const loadingState = document.getElementById('loadingState');
const searchInput = document.getElementById('searchInput');
const statusFilter = document.getElementById('statusFilter');
const paginationContainer = document.getElementById('paginationContainer');

// Modal Elements
const createProjectModal = document.getElementById('createProjectModal');
const createProjectBtn = document.getElementById('createProjectBtn');
const closeModalBtn = document.getElementById('closeModalBtn');
const cancelModalBtn = document.getElementById('cancelModalBtn');
const createProjectForm = document.getElementById('createProjectForm');
const createProjectSubmitBtn = document.getElementById('createProjectSubmitBtn');

// Form Elements
const projectNameInput = document.getElementById('projectNameInput');
const domainInput = document.getElementById('domainInput');
const projectNameError = document.getElementById('projectNameError');
const domainError = document.getElementById('domainError');
const validationMessage = document.getElementById('validationMessage');
const validationText = document.getElementById('validationText');
const successMessage = document.getElementById('successMessage');

// Initialize
document.addEventListener('DOMContentLoaded', function() {
    loadProjects();
    initializeEventListeners();
    // Dashboard "Create project" quick action links here with ?create=1
    if (createProjectModal && new URLSearchParams(window.location.search).get('create') === '1') {
        openCreateModal();
    }
});

/**
 * Initialize event listeners
 */
function initializeEventListeners() {
    // Creating projects is Super Admin only; the modal isn't rendered for users
    if (createProjectBtn && createProjectModal) {
        createProjectBtn.addEventListener('click', openCreateModal);
        closeModalBtn.addEventListener('click', closeCreateModal);
        cancelModalBtn.addEventListener('click', closeCreateModal);
        createProjectModal.addEventListener('click', function(e) {
            if (e.target === createProjectModal) {
                closeCreateModal();
            }
        });
        createProjectForm.addEventListener('submit', handleCreateProject);
    }


    
    // Search with debounce
    let searchTimeout;
    searchInput.addEventListener('input', function() {
        clearTimeout(searchTimeout);
        searchTimeout = setTimeout(() => {
            currentFilters.search = this.value.trim();
            currentPage = 1;
            loadProjects();
        }, 500);
    });
    
    // Status filter
    statusFilter.addEventListener('change', function() {
        currentFilters.status = this.value;
        currentPage = 1;
        loadProjects();
    });
}

/**
 * Load projects from API
 */
async function loadProjects() {
    showLoading();
    
    try {
        const params = new URLSearchParams({
            action: 'list',
            page: currentPage,
            per_page: 9,
            status: currentFilters.status,
            search: currentFilters.search
        });
        
        const response = await fetch(`/api/projects?${params}`);
        const data = await response.json();
        
        if (data.success) {
            renderProjects(data.data);
            renderPagination(data.pagination);
        } else {
            showError('Failed to load projects');
        }
    } catch (error) {
        console.error('Error loading projects:', error);
        showError('Failed to load projects');
    }
}

/**
 * Render projects grid
 */
function renderProjects(projects) {
    hideLoading();
    
    if (projects.length === 0) {
        projectsGrid.innerHTML = '';
        emptyState.classList.remove('hidden');
        paginationContainer.classList.add('hidden');
        return;
    }
    
    emptyState.classList.add('hidden');
    
    window.__projectsById = {};
    projects.forEach(p => { window.__projectsById[p.id] = p; });
    projectsGrid.innerHTML = projects.map(renderProjectCard).join('');
}

/**
 * One project card
 */
function renderProjectCard(project) {
        const isSuper = !!(window.APP && window.APP.isSuperAdmin);
        const st = project.stats || {};
        const audited = (st.passed || 0) + (st.warnings || 0) + (st.failed || 0);
        const pct = n => audited ? Math.round((n / audited) * 1000) / 10 : 0;
        const inactive = project.project_status !== 'active';
        const siteUrl = withScheme(project.primary_domain);
        const menu = isSuper ? `
            <div class="relative">
                <button onclick="toggleProjectMenu(${Number(project.id)})" class="top-btn -mr-2 -mt-1" aria-label="Actions for ${escapeHtml(project.project_name)}" aria-haspopup="true">
                    <i class="bi bi-three-dots"></i>
                </button>
                <div id="menu-${Number(project.id)}" class="hidden absolute right-0 mt-1 w-52 sheet shadow-lg z-10 py-1 text-sm">
                    <a href="/project/${encodeURIComponent(project.uuid)}/#access" class="flex items-center gap-2 px-3 py-2 hover:bg-gray-50 dark:hover:bg-gray-800">
                        <i class="bi bi-people"></i>Manage access
                    </a>
                    ${inactive
                        ? `<button onclick="setProjectStatus(${Number(project.id)}, 'active', this)" class="w-full flex items-center gap-2 px-3 py-2 text-left hover:bg-gray-50 dark:hover:bg-gray-800"><i class="bi bi-toggle-on"></i>Activate project</button>`
                        : `<button onclick="setProjectStatus(${Number(project.id)}, 'inactive', this)" class="w-full flex items-center gap-2 px-3 py-2 text-left text-red-700 hover:bg-red-50 dark:hover:bg-red-950"><i class="bi bi-toggle-off"></i>Deactivate project</button>`}
                </div>
            </div>` : '';

        return `
        <article class="sheet card-hover flex flex-col ${inactive ? 'opacity-75' : ''}" data-project-card="${Number(project.id)}">
            <div class="p-5 flex-1">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h3 class="font-display text-lg font-bold leading-snug truncate">
                            <a href="/project/${encodeURIComponent(project.uuid)}/" class="hover:underline">${escapeHtml(project.project_name)}</a>
                        </h3>
                        <a href="${escapeHtml(siteUrl)}" target="_blank" rel="noopener" class="card-domain block text-xs truncate mt-0.5" title="Open ${escapeHtml(siteUrl)} in a new tab">${escapeHtml(siteUrl)}</a>
                    </div>
                    ${menu}
                </div>

                <div class="flex items-baseline justify-between mt-5">
                    <p><span class="font-display text-2xl font-bold">${Number(st.total_urls || 0).toLocaleString()}</span> <span class="text-xs text-gray-500">URLs</span></p>
                    ${getStatusBadge(project.project_status)}
                </div>

                <div class="mt-3 h-2 rounded-full bg-gray-100 dark:bg-gray-800 overflow-hidden flex" role="img"
                     aria-label="${audited ? `${st.passed || 0} passing, ${st.warnings || 0} with warnings, ${st.failed || 0} failing` : 'Not audited yet'}">
                    <span class="bg-green-600" style="width:${pct(st.passed || 0)}%"></span>
                    <span class="bg-amber-500" style="width:${pct(st.warnings || 0)}%"></span>
                    <span class="bg-red-600" style="width:${pct(st.failed || 0)}%"></span>
                </div>
                <p class="mt-2 text-xs text-gray-600 dark:text-gray-400 font-mono">
                    ${audited
                        ? `<span class="font-semibold text-green-600 dark:text-green-400">${st.passed || 0} pass</span> · <span class="font-semibold text-amber-600 dark:text-amber-400">${st.warnings || 0} warn</span> · <span class="font-semibold text-red-600 dark:text-red-400">${st.failed || 0} fail</span>`
                        : 'Not audited yet'}
                </p>
            </div>
            <div class="px-5 py-3 border-t border-gray-100 dark:border-gray-800 flex items-center justify-between gap-3">
                <p class="text-xs text-gray-500 truncate">
                    ${st.last_audit ? UI.liveTime(st.last_audit, 'Audited ') : UI.liveTime(project.updated_at || project.created_at, 'Updated ')}
                    ${isSuper ? ` · <i class="bi bi-people"></i> ${Number(project.member_count || 0)}` : ''}
                </p>
                <div class="flex gap-1.5 flex-shrink-0">
                    ${inactive && !isSuper ? '' : `<button onclick="viewReport(${Number(project.id)}, this)" class="btn btn-ghost !px-2.5 !py-1.5 !text-xs" title="Open client report"><i class="bi bi-file-earmark-text"></i>Report</button>`}
                    <a href="/project/${encodeURIComponent(project.uuid)}/" class="btn btn-primary !px-2.5 !py-1.5 !text-xs">Open</a>
                </div>
            </div>
        </article>`;
}

/**
 * Render pagination
 */
function renderPagination(pagination) {
    if (pagination.total_pages <= 1) {
        paginationContainer.classList.add('hidden');
        return;
    }
    
    paginationContainer.classList.remove('hidden');
    
    let paginationHTML = '';
    
    // Previous button
    if (pagination.current_page > 1) {
        paginationHTML += `
            <button onclick="goToPage(${pagination.current_page - 1})" class="px-3 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50">
                <i class="bi bi-chevron-left"></i>
            </button>
        `;
    }
    
    // Page numbers
    for (let i = 1; i <= pagination.total_pages; i++) {
        if (i === pagination.current_page) {
            paginationHTML += `
                <button class="px-4 py-2 text-sm font-medium text-white bg-indigo-600 rounded-lg">
                    ${i}
                </button>
            `;
        } else if (i === 1 || i === pagination.total_pages || Math.abs(i - pagination.current_page) <= 2) {
            paginationHTML += `
                <button onclick="goToPage(${i})" class="px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50">
                    ${i}
                </button>
            `;
        } else if (Math.abs(i - pagination.current_page) === 3) {
            paginationHTML += `<span class="px-2">...</span>`;
        }
    }
    
    // Next button
    if (pagination.current_page < pagination.total_pages) {
        paginationHTML += `
            <button onclick="goToPage(${pagination.current_page + 1})" class="px-3 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50">
                <i class="bi bi-chevron-right"></i>
            </button>
        `;
    }
    
    paginationContainer.innerHTML = paginationHTML;
}

/**
 * Go to specific page
 */
function goToPage(page) {
    currentPage = page;
    loadProjects();
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

/**
 * Open create project modal
 */
function openCreateModal() {
    createProjectModal.classList.remove('hidden');
    resetForm();
}

/**
 * Close create project modal
 */
function closeCreateModal() {
    createProjectModal.classList.add('hidden');
    resetForm();
}

/**
 * Reset form
 */
function resetForm() {
    createProjectForm.reset();
    hideFormErrors();
    successMessage.classList.add('hidden');
    createProjectSubmitBtn.disabled = false;
}

/**
 * Hide form errors
 */
function hideFormErrors() {
    projectNameError.classList.add('hidden');
    domainError.classList.add('hidden');
    validationMessage.classList.add('hidden');
}

/**
 * Handle create project form submission
 */
async function handleCreateProject(e) {
    e.preventDefault();
    
    hideFormErrors();
    createProjectSubmitBtn.disabled = true;
    createProjectSubmitBtn.innerHTML = '<i class="bi bi-arrow-repeat animate-spin mr-2"></i>Creating...';
    
    const formData = new FormData(createProjectForm);
    formData.append('action', 'create');
    formData.append('csrf_token', getCsrfToken());
    
    try {
        const response = await fetch('/api/projects', {
            method: 'POST',
            body: formData
        });
        
        const data = await response.json();
        
        if (data.success) {
            successMessage.classList.remove('hidden');
            
            setTimeout(() => {
                closeCreateModal();
                loadProjects();
            }, 1500);
        } else {
            // Show validation errors
            if (data.errors) {
                if (data.errors.project_name) {
                    projectNameError.textContent = data.errors.project_name;
                    projectNameError.classList.remove('hidden');
                }
                if (data.errors.primary_domain) {
                    domainError.textContent = data.errors.primary_domain;
                    domainError.classList.remove('hidden');
                }
                if (data.errors.general) {
                    validationText.textContent = data.errors.general;
                    validationMessage.classList.remove('hidden');
                }
            }
            
            createProjectSubmitBtn.disabled = false;
            createProjectSubmitBtn.innerHTML = '<i class="bi bi-plus-lg mr-2"></i>Create Project';
        }
    } catch (error) {
        console.error('Error creating project:', error);
        validationText.textContent = 'An error occurred. Please try again.';
        validationMessage.classList.remove('hidden');
        
        createProjectSubmitBtn.disabled = false;
        createProjectSubmitBtn.innerHTML = '<i class="bi bi-plus-lg mr-2"></i>Create Project';
    }
}

/**
 * Toggle project menu
 */
function toggleProjectMenu(projectId) {
    const menu = document.getElementById(`menu-${projectId}`);
    const allMenus = document.querySelectorAll('[id^="menu-"]');
    
    // Close all other menus
    allMenus.forEach(m => {
        if (m.id !== `menu-${projectId}`) {
            m.classList.add('hidden');
        }
    });
    
    // Toggle current menu
    menu.classList.toggle('hidden');
}

// Close menus when clicking outside
document.addEventListener('click', function(e) {
    if (!e.target.closest('[id^="menu-"]') && !e.target.closest('button')) {
        document.querySelectorAll('[id^="menu-"]').forEach(menu => {
            menu.classList.add('hidden');
        });
    }
});

/**
 * Open project
 */
function openProject(uuid) {
    window.location.href = `/project/${encodeURIComponent(uuid)}/`;
}

/**
 * View report
 */
async function viewReport(projectId, btn) {
    // Opening a new tab after an await gets popup-blocked; open it first.
    const tab = window.open('about:blank', '_blank');
    if (btn) btn.disabled = true;
    try {
        const fd = new FormData();
        fd.append('action', 'create');
        fd.append('project_id', projectId);
        const res = await fetch('/api/reports', {
            method: 'POST',
            headers: { 'X-CSRF-Token': getCsrfToken() },
            body: fd
        });
        const data = await res.json();
        if (!data.success || !data.report || !data.report.report_slug) {
            throw new Error(data.error || 'Could not open report');
        }
        const url = '/report/' + encodeURIComponent(data.report.report_slug) + '/';
        if (tab) tab.location.href = url; else window.location.href = url;
    } catch (e) {
        if (tab) tab.close();
        UI.alert(e.message || 'Could not open report', { type: 'error' });
    } finally {
        if (btn) btn.disabled = false;
    }
}

/**
 * Edit project (placeholder)
 */
function editProject(projectId) {
    UI.alert('Editing projects is coming soon.');
}

/**
 * Utility functions
 */

function showLoading() {
    loadingState.classList.remove('hidden');
    projectsGrid.classList.add('hidden');
    emptyState.classList.add('hidden');
}

function hideLoading() {
    loadingState.classList.add('hidden');
    projectsGrid.classList.remove('hidden');
}

function showError(message) {
    hideLoading();
    UI.alert(message, { type: 'error' });
}

function getStatusBadge(status) {
    return status === 'active'
        ? '<span class="pill pill-active">Active</span>'
        : '<span class="pill pill-inactive">Inactive</span>';
}

/**
 * Show a domain as a full URL: add https:// unless the stored value already has a scheme
 */
function withScheme(domain) {
    const d = String(domain || '').trim();
    if (!d) return '';
    return /^[a-z][a-z0-9+.-]*:\/\//i.test(d) ? d : 'https://' + d.replace(/^\/+/, '');
}

/**
 * Activate or deactivate a project (Super Admin), without reloading the page
 */
async function setProjectStatus(projectId, status, btn) {
    const menu = document.getElementById(`menu-${projectId}`);
    if (menu) menu.classList.add('hidden');

    if (status === 'inactive') {
        const name = ((window.__projectsById || {})[projectId] || {}).project_name || 'this project';
        const ok = await UI.confirm(`Assigned users lose access to ${name} and it leaves the dashboard stats. Nothing is deleted, and you can activate it again at any time.`, {
            title: 'Deactivate project?', confirmText: 'Deactivate', danger: true
        });
        if (!ok) return;
    }
    if (btn) btn.disabled = true;

    const res = await UI.api('/api/projects', { action: 'set_status', project_id: projectId, status: status }, 'POST');
    if (btn) btn.disabled = false;
    if (!res.success) {
        UI.toast(res.error || 'Could not update the project status', 'error');
        return;
    }

    UI.toast(res.message || 'Status updated', 'success');
    const shown = currentFilters.status;
    const stored = res.status === 'active' ? 'active' : 'archived';
    const card = document.querySelector(`[data-project-card="${projectId}"]`);

    // The card no longer matches the filter in view: fade it out instead of reloading
    if (card && shown && shown !== stored) {
        card.style.transition = 'opacity 200ms, transform 200ms';
        card.style.opacity = '0';
        card.style.transform = 'scale(0.98)';
        setTimeout(() => {
            card.remove();
            if (!projectsGrid.querySelector('[data-project-card]')) loadProjects();
        }, 200);
        return;
    }
    // Otherwise redraw this card in place with the new status
    const project = (window.__projectsById || {})[projectId];
    if (project && card) {
        project.project_status = stored;
        const tmp = document.createElement('div');
        tmp.innerHTML = renderProjectCard(project);
        card.replaceWith(tmp.firstElementChild);
    } else {
        loadProjects();
    }
}

function formatDate(dateString) {
    // Database times are UTC; UI.timeAgo reads them correctly
    return UI.timeAgo(dateString);
}

function escapeHtml(text) {
    const map = {
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;'
    };
    return String(text ?? '').replace(/[&<>"']/g, m => map[m]);
}

/**
 * Get CSRF token from meta tag
 */
function getCsrfToken() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.getAttribute('content') : '';
}
