/**
 * Settings Module — Dashboard Integration
 * 
 * Provides:
 * - Settings page rendering (grouped by category)
 * - Admin management CRUD
 * - System info display
 * - Form handling and validation
 * 
 * Super Admin only.
 */
(function () {
    'use strict';

    const API = '/api/settings';

    const CATEGORIES = {
        general: { label: 'General', icon: 'bi-gear', description: 'Name, timezone and how dates are shown.' },
        audit: { label: 'Audits', icon: 'bi-cpu', description: 'How many pages each batch checks, how long to wait for a page, and how often to retry.' },
        reports: { label: 'Reports', icon: 'bi-file-earmark-text', description: 'What new client reports look like and which downloads they offer.' },
        security: { label: 'Sign-in', icon: 'bi-shield-lock', description: 'Session length and sign-in limits. Alert thresholds are on the Security page.' },
        mail: { label: 'Email', icon: 'bi-envelope', description: 'SMTP server for password reset links and verification codes. Blank fields fall back to MAIL_* in .env.' },
        system: { label: 'System', icon: 'bi-hdd-rack', description: 'Maintenance mode and version.' }
    };

    // Plain names for setting keys; anything else falls back to sentence case
    const LABELS = {
        app_name: 'App name', app_timezone: 'Timezone', company_name: 'Company name',
        default_theme: 'Default theme', date_format: 'Date format', time_format: 'Time format',
        audit_batch_size: 'Pages per batch', audit_max_retries: 'Retries per failed page',
        audit_request_timeout: 'Page timeout (seconds)', audit_user_agent: 'Crawler user agent',
        audit_default_modules: 'Checks selected by default',
        report_default_visibility: 'New reports are', report_default_title: 'Report title',
        report_branding_text: 'Header text', report_footer_text: 'Footer text',
        report_enable_pdf: 'Offer PDF download', report_enable_csv: 'Offer CSV download',
        session_timeout: 'Session length (seconds)', max_login_attempts: 'Failed sign-ins before lockout',
        password_min_length: 'Minimum password length', force_https: 'Require HTTPS',
        maintenance_mode: 'Maintenance mode', system_version: 'Version',
        mail_host: 'SMTP server', mail_port: 'Port', mail_encryption: 'Encryption',
        mail_username: 'Username', mail_password: 'Password',
        mail_from_address: 'Sender address', mail_from_name: 'Sender name'
    };

    function sentenceCase(key) {
        var s = key.replace(/_/g, ' ').replace(/\b(url|smtp|pdf|csv|siem|https|ip|id)\b/g, function (w) { return w.toUpperCase(); });
        return s.charAt(0).toUpperCase() + s.slice(1);
    }

    // --- Public API ---
    window.SettingsModule = {
        loadSettings: loadSettings,
        loadCategory: loadCategory,
        saveCategory: saveCategory,
        loadAdmins: loadAdmins,
        createAdmin: createAdmin,
        updateAdmin: updateAdmin,
        deactivateAdmin: deactivateAdmin,
        activateAdmin: activateAdmin,
        resetPassword: resetPassword,
        loadSystemInfo: loadSystemInfo,
        renderSettingsPage: renderSettingsPage
    };

    // --- Load all settings ---
    function loadSettings(callback) {
        fetch(API + '?action=list')
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data.success && callback) callback(data.settings);
            })
            .catch(function () { if (callback) callback(null); });
    }

    // --- Load a category ---
    function loadCategory(category, callback) {
        fetch(API + '?action=category&category=' + encodeURIComponent(category))
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data.success && callback) callback(data.settings);
            })
            .catch(function () { if (callback) callback(null); });
    }

    // --- Save category settings ---
    function saveCategory(category, values, callback) {
        fetch(API, {
            method: 'POST',
            headers: { 
                'Content-Type': 'application/json',
                'X-CSRF-Token': getCsrfToken()
            },
            body: JSON.stringify({ action: 'update', category: category, values: values })
        })
        .then(function (r) { return r.json(); })
        .then(function (data) { if (callback) callback(data); })
        .catch(function () { if (callback) callback({ success: false, error: 'Network error' }); });
    }

    // --- Admin Management ---
    function loadAdmins(callback) {
        fetch(API + '?action=admins')
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data.success && callback) callback(data.admins);
            })
            .catch(function () { if (callback) callback(null); });
    }

    function createAdmin(data, callback) {
        fetch(API, {
            method: 'POST',
            headers: { 
                'Content-Type': 'application/json',
                'X-CSRF-Token': getCsrfToken()
            },
            body: JSON.stringify(Object.assign({ action: 'admin_create' }, data))
        })
        .then(function (r) { return r.json(); })
        .then(function (res) { if (callback) callback(res); })
        .catch(function () { if (callback) callback({ success: false }); });
    }

    function updateAdmin(userId, data, callback) {
        fetch(API, {
            method: 'POST',
            headers: { 
                'Content-Type': 'application/json',
                'X-CSRF-Token': getCsrfToken()
            },
            body: JSON.stringify(Object.assign({ action: 'admin_update', user_id: userId }, data))
        })
        .then(function (r) { return r.json(); })
        .then(function (res) { if (callback) callback(res); })
        .catch(function () { if (callback) callback({ success: false }); });
    }

    function deactivateAdmin(userId, callback) {
        fetch(API, {
            method: 'POST',
            headers: { 
                'Content-Type': 'application/json',
                'X-CSRF-Token': getCsrfToken()
            },
            body: JSON.stringify({ action: 'admin_deactivate', user_id: userId })
        })
        .then(function (r) { return r.json(); })
        .then(function (res) { if (callback) callback(res); })
        .catch(function () { if (callback) callback({ success: false }); });
    }

    function activateAdmin(userId, callback) {
        fetch(API, {
            method: 'POST',
            headers: { 
                'Content-Type': 'application/json',
                'X-CSRF-Token': getCsrfToken()
            },
            body: JSON.stringify({ action: 'admin_activate', user_id: userId })
        })
        .then(function (r) { return r.json(); })
        .then(function (res) { if (callback) callback(res); })
        .catch(function () { if (callback) callback({ success: false }); });
    }

    function resetPassword(userId, password, callback) {
        fetch(API, {
            method: 'POST',
            headers: { 
                'Content-Type': 'application/json',
                'X-CSRF-Token': getCsrfToken()
            },
            body: JSON.stringify({ action: 'admin_reset_password', user_id: userId, password: password })
        })
        .then(function (r) { return r.json(); })
        .then(function (res) { if (callback) callback(res); })
        .catch(function () { if (callback) callback({ success: false }); });
    }

    // --- System Info ---
    function loadSystemInfo(callback) {
        fetch(API + '?action=system_info')
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data.success && callback) callback(data.info);
            })
            .catch(function () { if (callback) callback(null); });
    }

    // --- Render Settings Page ---
    function renderSettingsPage(container) {
        if (!container) return;

        var html = '<div class="space-y-6">';

        html += '<p class="text-gray-600 dark:text-gray-400">Application-wide configuration. User accounts are managed on the <a class="text-indigo-700 hover:underline" href="/users/">Users</a> page.</p>';

        // Tab navigation
        html += '<nav class="tabs" role="tablist" aria-label="Settings sections" id="settingsTabs">';
        var cats = Object.keys(CATEGORIES);
        for (var i = 0; i < cats.length; i++) {
            var c = CATEGORIES[cats[i]];
            html += '<button class="tab settings-tab" role="tab" aria-selected="' + (i === 0) + '" data-cat="' + cats[i] + '">';
            html += '<i class="bi ' + c.icon + '"></i>' + c.label + '</button>';
        }
        html += '<button class="tab settings-tab" role="tab" aria-selected="false" data-cat="sysinfo"><i class="bi bi-info-circle"></i>System info</button>';
        html += '</nav>';

        // Content area
        html += '<div id="settingsContent" class="min-h-[300px]"><div class="text-center py-12 text-gray-400"><i class="bi bi-arrow-repeat animate-spin text-2xl"></i></div></div>';

        html += '</div>';
        container.innerHTML = html;

        // Bind tab clicks
        container.querySelectorAll('.settings-tab').forEach(function (tab) {
            tab.addEventListener('click', function () {
                var clicked = this;
                container.querySelectorAll('.settings-tab').forEach(function (t) {
                    t.setAttribute('aria-selected', String(t === clicked));
                });
                loadTabContent(this.dataset.cat);
            });
        });

        // Load first tab
        loadTabContent(cats[0]);
    }

    function loadTabContent(category) {
        var content = document.getElementById('settingsContent');
        if (!content) return;

        content.innerHTML = '<div class="text-center py-12 text-gray-400"><i class="bi bi-arrow-repeat animate-spin text-2xl"></i></div>';

        if (category === 'admins') {
            loadAdmins(function (admins) { renderAdminsTab(content, admins); });
        } else if (category === 'sysinfo') {
            loadSystemInfo(function (info) { renderSystemInfoTab(content, info); });
        } else {
            loadCategory(category, function (settings) { renderCategoryTab(content, category, settings); });
        }
    }

    function renderCategoryTab(container, category, settings) {
        var meta = CATEGORIES[category] || { label: category, description: '' };
        var html = '<div class="sheet">';
        html += '<div class="px-6 py-4 border-b border-gray-200">';
        html += '<h2 class="text-base font-bold">' + meta.label + '</h2>';
        html += '<p class="text-sm text-gray-600 mt-0.5">' + meta.description + '</p>';
        html += '</div>';
        html += '<div class="p-6 space-y-5" id="settingsForm_' + category + '">';

        if (!settings || settings.length === 0) {
            html += '<p class="text-sm text-gray-400">No settings available.</p>';
        } else {
            for (var i = 0; i < settings.length; i++) {
                html += renderSettingField(settings[i]);
            }
        }

        html += '</div>';
        html += '<div class="px-6 py-4 border-t border-gray-100 flex flex-wrap items-center justify-end gap-2">';
        if (category === 'mail') {
            html += '<span class="text-sm text-gray-500 mr-auto" id="mailTestStatus" aria-live="polite">Save first, then send a test to your own address.</span>';
            html += '<button type="button" class="btn btn-ghost" id="mailTestBtn"><i class="bi bi-send"></i>Send test email</button>';
        }
        html += '<button class="save-settings-btn btn btn-primary" data-cat="' + category + '">Save changes</button>';
        html += '</div></div>';

        container.innerHTML = html;

        var testBtn = document.getElementById('mailTestBtn');
        if (testBtn) {
            testBtn.addEventListener('click', function () {
                var status = document.getElementById('mailTestStatus');
                testBtn.disabled = true;
                status.textContent = 'Sending…';
                fetch(API, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': getCsrfToken() },
                    body: JSON.stringify({ action: 'mail_test' })
                }).then(function (r) { return r.json(); }).then(function (res) {
                    testBtn.disabled = false;
                    status.textContent = res.success ? res.message : (res.error || 'Sending failed');
                    status.className = 'text-sm mr-auto ' + (res.success ? 'text-green-700' : 'text-red-700');
                }).catch(function () {
                    testBtn.disabled = false;
                    status.textContent = 'Network error';
                });
            });
        }

        // Bind save
        container.querySelector('.save-settings-btn').addEventListener('click', function () {
            saveCategoryForm(category, this);
        });
    }

    function renderSettingField(setting) {
        var key = setting.setting_key;
        var value = setting.setting_value || '';
        var type = setting.setting_type || 'text';
        var desc = setting.description || '';
        var label = LABELS[key] || sentenceCase(key);
        var id = 'set_' + key;

        var html = '<div class="field">';
        html += '<label for="' + id + '">' + escHtml(label) + '</label>';

        switch (type) {
            case 'boolean':
                var checked = value === '1' ? ' checked' : '';
                html += '<label class="relative inline-flex items-center cursor-pointer">';
                html += '<input type="checkbox" id="' + id + '" class="sr-only peer setting-input" data-key="' + key + '"' + checked + '>';
                html += '<div class="w-9 h-5 bg-gray-300 dark:bg-gray-700 peer-focus:ring-2 peer-focus:ring-brand-300 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[\'\'] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-brand-600"></div>';
                html += '</label>';
                break;
            case 'number':
                html += '<input type="number" id="' + id + '" class="setting-input input max-w-xs" data-key="' + key + '" value="' + escHtml(value) + '">';
                break;
            case 'select':
                var OPTIONS = { mail_encryption: ['tls', 'ssl', 'none'], default_theme: ['light', 'dark'], report_default_visibility: ['private', 'public'] };
                if (OPTIONS[key]) {
                    html += '<select id="' + id + '" class="setting-input input max-w-xs" data-key="' + key + '">' +
                        OPTIONS[key].map(function (o) { return '<option value="' + o + '"' + (value === o ? ' selected' : '') + '>' + (key === 'mail_encryption' ? o.toUpperCase() : o.charAt(0).toUpperCase() + o.slice(1)) + '</option>'; }).join('') +
                        '</select>';
                } else if (key === 'mail_encryption') {
                    html += '<select id="' + id + '" class="setting-input input max-w-xs" data-key="' + key + '">' +
                        ['tls', 'ssl', 'none'].map(function (o) { return '<option value="' + o + '"' + (value === o ? ' selected' : '') + '>' + o.toUpperCase() + '</option>'; }).join('') +
                        '</select>';
                } else {
                    html += '<input type="text" id="' + id + '" class="setting-input input max-w-xs" data-key="' + key + '" value="' + escHtml(value) + '">';
                }
                break;
            case 'password':
                html += '<input type="password" id="' + id + '" autocomplete="new-password" class="setting-input input max-w-md" data-key="' + key + '" value="" placeholder="' +
                    (setting.has_value ? 'Saved. Leave blank to keep it' : 'Not set') + '">';
                break;
            default:
                html += '<input type="text" id="' + id + '" class="setting-input input max-w-md" data-key="' + key + '" value="' + escHtml(value) + '">';
        }

        if (desc) html += '<p class="hint">' + escHtml(desc) + '</p>';
        html += '</div>';
        return html;
    }

    function saveCategoryForm(category, btn) {
        var form = document.getElementById('settingsForm_' + category);
        if (!form) return;

        var values = {};
        form.querySelectorAll('.setting-input').forEach(function (input) {
            var key = input.dataset.key;
            if (input.type === 'checkbox') {
                values[key] = input.checked ? '1' : '0';
            } else {
                values[key] = input.value;
            }
        });

        btn.textContent = 'Saving...';
        btn.disabled = true;

        saveCategory(category, values, function (res) {
            btn.textContent = 'Save changes';
            btn.disabled = false;
            if (res.success) {
                btn.textContent = '✓ Saved';
                setTimeout(function () { btn.textContent = 'Save changes'; }, 2000);
            } else {
                var errMsg = res.errors ? Object.values(res.errors).join(', ') : (res.error || 'Save failed');
                UI.alert(errMsg, { type: 'error' });
            }
        });
    }

    // --- Admins Tab ---
    function renderAdminsTab(container, admins) {
        var html = '<div class="sheet">';
        html += '<div class="px-6 py-4 border-b border-gray-200 flex items-center justify-between">';
        html += '<div><h3 class="text-base font-semibold text-gray-800">Admin users</h3>';
        html += '<p class="text-xs text-gray-500 mt-0.5">Manage administrator accounts</p></div>';
        html += '<button id="addAdminBtn" class="btn btn-primary"><i class="bi bi-plus-lg mr-1"></i>Add admin</button>';
        html += '</div>';

        if (!admins || admins.length === 0) {
            html += '<div class="p-6 text-center text-gray-400"><p>No admin users found.</p></div>';
        } else {
            html += '<div class="divide-y divide-gray-100">';
            for (var i = 0; i < admins.length; i++) {
                var u = admins[i];
                var statusBadge = u.status === 'active'
                    ? '<span class="px-2 py-0.5 text-[10px] font-semibold rounded-full bg-green-100 text-green-700">Active</span>'
                    : '<span class="px-2 py-0.5 text-[10px] font-semibold rounded-full bg-gray-100 text-gray-600">Inactive</span>';
                var roleBadge = u.role === 'super_admin'
                    ? '<span class="px-2 py-0.5 text-[10px] font-semibold rounded-full bg-purple-100 text-purple-700">Super Admin</span>'
                    : '<span class="px-2 py-0.5 text-[10px] font-semibold rounded-full bg-blue-100 text-blue-700">Admin</span>';

                html += '<div class="px-6 py-4 flex items-center justify-between gap-4">';
                html += '<div class="flex items-center gap-3 min-w-0">';
                html += '<div class="w-9 h-9 bg-gray-100 rounded-full flex items-center justify-center flex-shrink-0"><i class="bi bi-person text-gray-500"></i></div>';
                html += '<div class="min-w-0">';
                html += '<p class="text-sm font-medium text-gray-800 truncate">' + escHtml(u.name) + '</p>';
                html += '<p class="text-xs text-gray-500 truncate">' + escHtml(u.email) + '</p>';
                html += '</div>';
                html += '<div class="flex gap-1.5 ml-2">' + roleBadge + statusBadge + '</div>';
                html += '</div>';

                // Actions (not for super_admin editing themselves or other super_admins)
                html += '<div class="flex gap-1 flex-shrink-0">';
                if (u.role !== 'super_admin') {
                    if (u.status === 'active') {
                        html += '<button class="admin-action px-2 py-1 text-xs text-gray-600 hover:text-red-600 rounded border border-gray-200 hover:border-red-200 transition" data-action="deactivate" data-id="' + u.id + '" title="Deactivate"><i class="bi bi-pause-circle"></i></button>';
                    } else {
                        html += '<button class="admin-action px-2 py-1 text-xs text-green-600 hover:text-green-700 rounded border border-gray-200 hover:border-green-200 transition" data-action="activate" data-id="' + u.id + '" title="Activate"><i class="bi bi-play-circle"></i></button>';
                    }
                    html += '<button class="admin-action px-2 py-1 text-xs text-gray-600 hover:text-brand-600 rounded border border-gray-200 hover:border-brand-200 transition" data-action="reset_pw" data-id="' + u.id + '" data-name="' + escHtml(u.name) + '" title="Reset Password"><i class="bi bi-key"></i></button>';
                }
                html += '</div>';
                html += '</div>';
            }
            html += '</div>';
        }

        html += '</div>';
        container.innerHTML = html;

        // Bind actions
        container.querySelectorAll('.admin-action').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var action = this.dataset.action;
                var id = parseInt(this.dataset.id);
                if (action === 'deactivate') {
                    UI.confirm('They can no longer sign in until reactivated.', { title: 'Deactivate this user?', confirmText: 'Deactivate', danger: true })
                        .then(function (ok) { if (ok) deactivateAdmin(id, function () { loadTabContent('admins'); }); });
                } else if (action === 'activate') {
                    activateAdmin(id, function () { loadTabContent('admins'); });
                } else if (action === 'reset_pw') {
                    UI.prompt('Set a new password for ' + (btn.dataset.name || 'this user') + '. Use at least 8 characters.', { title: 'Reset password', type: 'password', minLength: 8, confirmText: 'Reset password' })
                        .then(function (pw) {
                            if (!pw) return;
                            resetPassword(id, pw, function (res) {
                                if (res.success) UI.toast('Password reset', 'success');
                                else UI.alert(res.error || 'Could not reset the password', { type: 'error' });
                            });
                        });
                }
            });
        });

        // Add admin button
        var addBtn = document.getElementById('addAdminBtn');
        if (addBtn) {
            addBtn.addEventListener('click', function () { showAddAdminForm(container); });
        }
    }

    function showAddAdminForm(container) {
        var html = '<div class="sheet p-6">';
        html += '<h3 class="text-base font-semibold text-gray-800 mb-4">Create new admin</h3>';
        html += '<div class="space-y-4 max-w-md">';
        html += '<div><label class="block text-sm font-medium text-gray-700 mb-1">Name</label><input type="text" id="newAdminName" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-brand-500"></div>';
        html += '<div><label class="block text-sm font-medium text-gray-700 mb-1">Email</label><input type="email" id="newAdminEmail" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-brand-500"></div>';
        html += '<div><label class="block text-sm font-medium text-gray-700 mb-1">Password</label><input type="password" id="newAdminPassword" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-brand-500" placeholder="Min 8 characters"></div>';
        html += '<div><label class="block text-sm font-medium text-gray-700 mb-1">Role</label>';
        html += '<select id="newAdminRole" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-brand-500"><option value="admin">Admin</option></select></div>';
        html += '</div>';
        html += '<div class="flex gap-3 mt-6">';
        html += '<button id="saveNewAdmin" class="btn btn-primary">Create admin</button>';
        html += '<button id="cancelNewAdmin" class="btn btn-ghost">Cancel</button>';
        html += '</div></div>';

        container.innerHTML = html;

        document.getElementById('cancelNewAdmin').addEventListener('click', function () { loadTabContent('admins'); });
        document.getElementById('saveNewAdmin').addEventListener('click', function () {
            var data = {
                name: document.getElementById('newAdminName').value,
                email: document.getElementById('newAdminEmail').value,
                password: document.getElementById('newAdminPassword').value,
                role: document.getElementById('newAdminRole').value
            };
            createAdmin(data, function (res) {
                if (res.success) { loadTabContent('admins'); }
                else { UI.alert(res.errors ? Object.values(res.errors).join('\n') : 'Could not save', { type: 'error' }); }
            });
        });
    }

    // --- System Info Tab ---
    function renderSystemInfoTab(container, info) {
        if (!info) {
            container.innerHTML = '<p class="text-sm text-gray-400 p-6">Failed to load system information.</p>';
            return;
        }

        var html = '<div class="grid grid-cols-1 md:grid-cols-2 gap-4">';

        // Server Info
        html += '<div class="sheet p-5">';
        html += '<h3 class="eyebrow mb-3">Server</h3>';
        html += infoRow('PHP Version', info.php_version);
        html += infoRow('Database', info.db_version);
        html += infoRow('Server', info.server_software);
        html += infoRow('OS', info.os);
        html += infoRow('Memory limit', info.memory_limit);
        html += infoRow('Max upload', info.max_upload_size);
        html += infoRow('Timezone', info.timezone);
        html += '</div>';

        // Application Info
        html += '<div class="sheet p-5">';
        html += '<h3 class="eyebrow mb-3">Application</h3>';
        html += infoRow('Version', info.system_version);
        html += infoRow('Total projects', info.total_projects);
        html += infoRow('Total URLs', info.total_urls);
        html += infoRow('Total audits', info.total_audits);
        html += infoRow('Storage used', info.storage_used);
        html += '</div>';

        html += '</div>';

        // Backup preparation note
        html += '<div class="mt-4 bg-gray-50 rounded-xl border border-gray-200 p-5">';
        html += '<div class="flex items-start gap-3">';
        html += '<i class="bi bi-info-circle text-brand-600 text-lg flex-shrink-0 mt-0.5"></i>';
        html += '<div>';
        html += '<h4 class="text-sm font-medium text-gray-700">Backup & Restore</h4>';
        html += '<p class="text-xs text-gray-500 mt-1">Database backup, restore, and settings import/export will be available in a future update.</p>';
        html += '</div></div></div>';

        container.innerHTML = html;
    }

    function infoRow(label, value) {
        return '<div class="flex justify-between py-1.5 border-b border-gray-50 last:border-0">' +
            '<span class="text-xs text-gray-500">' + label + '</span>' +
            '<span class="text-xs font-medium text-gray-800">' + escHtml(String(value || '—')) + '</span></div>';
    }

    // --- Utilities ---
    function escHtml(str) {
        if (!str) return '';
        var div = document.createElement('div');
        div.appendChild(document.createTextNode(str));
        return div.innerHTML;
    }

    /**
     * Get CSRF token from meta tag
     */
    function getCsrfToken() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

})();
