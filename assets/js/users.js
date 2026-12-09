/**
 * Users page: AJAX filter tabs, search, create / edit / delete, reset links.
 * Talks to /api/users (Super Admin only).
 */
(function () {
    'use strict';

    var API = '/api/users';
    var state = { tab: 'all', search: '', users: [], projects: null, deleting: null };

    var body = document.getElementById('usersBody');
    var modal = document.getElementById('userModal');
    var form = document.getElementById('userForm');
    var delModal = document.getElementById('deleteModal');
    var esc = UI.esc;

    // ---------- list ----------
    function load() {
        body.setAttribute('aria-busy', 'true');
        UI.api(API, { action: 'list', tab: state.tab, search: state.search }).then(function (res) {
            body.removeAttribute('aria-busy');
            if (!res.success) {
                body.innerHTML = row('<td colspan="7" class="px-4 py-10 text-center text-red-700">' + esc(res.error || 'Could not load users.') + '</td>');
                return;
            }
            state.users = res.users;
            paintCounts(res.counts);
            paint();
        });
    }

    function paintCounts(counts) {
        document.querySelectorAll('[data-count]').forEach(function (el) {
            el.textContent = counts[el.dataset.count] != null ? counts[el.dataset.count] : 0;
        });
    }

    function row(inner) { return '<tr>' + inner + '</tr>'; }

    function paint() {
        if (!state.users.length) {
            var msg = state.search ? 'No users match "' + esc(state.search) + '".' : 'No users in this view.';
            body.innerHTML = row('<td colspan="7" class="px-4 py-14 text-center">' +
                '<p class="text-gray-500">' + msg + '</p>' +
                '<button type="button" class="btn btn-ghost mt-4" data-add>Add user</button></td>');
            return;
        }
        body.innerHTML = state.users.map(function (u) {
            var isSelf = Number(u.id) === Number(window.CURRENT_USER_ID);
            var role = u.role === 'super_admin'
                ? '<span class="pill pill-super">Super Admin</span>'
                : '<span class="pill pill-user">User</span>';
            var status = u.status === 'active'
                ? '<span class="pill pill-active">Active</span>'
                : '<span class="pill pill-inactive">Inactive</span>';
            var projects = u.role === 'super_admin'
                ? '<span class="text-gray-400">All</span>'
                : '<span class="font-mono">' + Number(u.project_count || 0) + '</span>';
            return '<tr class="border-b border-gray-100 last:border-0">' +
                '<td class="px-4 py-3"><div class="flex items-center gap-3">' +
                    '<span class="avatar ' + (u.role === 'super_admin' ? '' : 'alt') + '">' + esc(u.initials) + '</span>' +
                    '<div class="min-w-0"><p class="font-semibold text-ink dark:text-white truncate">' + esc(u.name) + (isSelf ? ' <span class="text-xs font-normal text-gray-400">(you)</span>' : '') + '</p>' +
                    '<p class="font-mono text-xs text-gray-500 truncate">@' + esc(u.username) + '</p></div></div></td>' +
                '<td class="px-4 py-3 hidden md:table-cell"><a class="hover:underline" href="mailto:' + esc(u.email) + '">' + esc(u.email) + '</a></td>' +
                '<td class="px-4 py-3 hidden lg:table-cell font-mono text-xs">' + esc(u.phone || '—') + '</td>' +
                '<td class="px-4 py-3">' + role + '</td>' +
                '<td class="px-4 py-3 hidden sm:table-cell">' + status + '</td>' +
                '<td class="px-4 py-3 hidden lg:table-cell">' + projects + '</td>' +
                '<td class="px-4 py-3"><div class="flex justify-end gap-1">' +
                    '<button type="button" class="top-btn" data-edit="' + u.id + '" title="Edit ' + esc(u.name) + '" aria-label="Edit ' + esc(u.name) + '"><i class="bi bi-pencil"></i></button>' +
                    '<button type="button" class="top-btn" data-reset="' + u.id + '" title="Email a password reset link" aria-label="Email ' + esc(u.name) + ' a password reset link"><i class="bi bi-key"></i></button>' +
                    (isSelf ? '' : '<button type="button" class="top-btn hover:!text-red-600" data-delete="' + u.id + '" title="Delete ' + esc(u.name) + '" aria-label="Delete ' + esc(u.name) + '"><i class="bi bi-trash3"></i></button>') +
                '</div></td></tr>';
        }).join('');
    }

    // ---------- tabs & search ----------
    document.getElementById('userTabs').addEventListener('click', function (e) {
        var tab = e.target.closest('[data-tab]');
        if (!tab) return;
        state.tab = tab.dataset.tab;
        this.querySelectorAll('[data-tab]').forEach(function (t) { t.setAttribute('aria-selected', String(t === tab)); });
        load();
    });

    var searchTimer;
    document.getElementById('userSearch').addEventListener('input', function () {
        clearTimeout(searchTimer);
        var v = this.value.trim();
        searchTimer = setTimeout(function () { state.search = v; load(); }, 250);
    });

    // ---------- modal helpers ----------
    function open(m) {
        m.classList.add('is-open');
        // Focus the first field (or, for confirmations, the safe Cancel button)
        var f = m.querySelector('input:not([type=hidden])') || m.querySelector('[data-close].btn') || m.querySelector('button');
        if (f) setTimeout(function () { f.focus(); }, 30);
    }
    function close(m) { m.classList.remove('is-open'); }
    [modal, delModal].forEach(function (m) {
        m.addEventListener('click', function (e) { if (e.target === m || e.target.closest('[data-close]')) close(m); });
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') { close(modal); close(delModal); }
    });

    // ---------- password helpers ----------
    var pw = document.getElementById('f_password');
    UI.bindStrength(pw, document.getElementById('pwStrengthBar'), document.getElementById('pwStrengthLabel'));
    document.getElementById('genPwBtn').addEventListener('click', function () {
        pw.type = 'text';
        pw.value = UI.generatePassword(20);
        pw.dispatchEvent(new Event('input'));
    });
    document.getElementById('togglePwBtn').addEventListener('click', function () {
        var show = pw.type === 'password';
        pw.type = show ? 'text' : 'password';
        this.innerHTML = '<i class="bi ' + (show ? 'bi-eye-slash' : 'bi-eye') + '"></i>';
        this.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    });

    // ---------- project checklist ----------
    function loadProjects() {
        if (state.projects) return Promise.resolve(state.projects);
        return UI.api(API, { action: 'projects' }).then(function (res) {
            state.projects = res.success ? res.projects : [];
            return state.projects;
        });
    }

    function paintProjects(selectedIds) {
        var list = document.getElementById('projectChecklist');
        var selected = {};
        (selectedIds || []).forEach(function (id) { selected[Number(id)] = true; });
        if (!state.projects.length) {
            list.innerHTML = '<p class="px-3 py-2 text-gray-400">No projects yet.</p>';
            return;
        }
        list.innerHTML = state.projects.map(function (p) {
            return '<label class="flex items-center gap-3 px-3 py-2 hover:bg-gray-50 cursor-pointer">' +
                '<input type="checkbox" name="project_ids" value="' + p.id + '" class="w-4 h-4 rounded text-indigo-600"' + (selected[Number(p.id)] ? ' checked' : '') + '>' +
                '<span class="flex-1 min-w-0"><span class="block truncate">' + esc(p.project_name) + '</span>' +
                '<span class="block font-mono text-xs text-gray-500 truncate">' + esc(p.primary_domain) + '</span></span>' +
                (p.project_status === 'archived' ? '<span class="pill pill-inactive">Inactive</span>' : '') +
                '</label>';
        }).join('');
    }

    function syncRole() {
        var isUser = form.querySelector('[name=role]:checked').value === 'user';
        document.getElementById('projectAccessField').hidden = !isUser;
    }
    form.querySelectorAll('[name=role]').forEach(function (r) { r.addEventListener('change', syncRole); });

    // ---------- open create / edit ----------
    function openCreate() {
        form.reset();
        UI.clearErrors(form);
        form.elements['id'].value = '';
        document.getElementById('userModalEyebrow').textContent = 'New account';
        document.getElementById('userModalTitle').textContent = 'Add user';
        document.getElementById('userSubmitBtn').textContent = 'Add user';
        document.getElementById('pwHint').textContent = 'At least 8 characters. Use Generate for a strong one.';
        document.getElementById('notifyRow').hidden = false;
        pw.required = true;
        pw.value = UI.generatePassword(20);
        pw.type = 'text';
        pw.dispatchEvent(new Event('input'));
        syncRole();
        open(modal);
        loadProjects().then(function () { paintProjects([]); });
    }

    function openEdit(id) {
        UI.api(API, { action: 'get', id: id }).then(function (res) {
            if (!res.success) { UI.toast(res.error || 'Could not load user', 'error'); return; }
            var u = res.user;
            form.reset();
            UI.clearErrors(form);
            form.elements['id'].value = u.id;
            form.elements['name'].value = u.name;
            form.elements['username'].value = u.username;
            form.elements['email'].value = u.email;
            form.elements['phone'].value = u.phone || '';
            pw.value = '';
            pw.type = 'password';
            pw.required = false;
            pw.dispatchEvent(new Event('input'));
            form.querySelector('[name=role][value="' + u.role + '"]').checked = true;
            form.elements['status_active'].checked = u.status === 'active';
            document.getElementById('userModalEyebrow').textContent = '@' + u.username;
            document.getElementById('userModalTitle').textContent = 'Edit ' + u.name;
            document.getElementById('userSubmitBtn').textContent = 'Save changes';
            document.getElementById('pwHint').textContent = 'Leave blank to keep the current password.';
            document.getElementById('notifyRow').hidden = true;
            syncRole();
            open(modal);
            loadProjects().then(function () { paintProjects((u.projects || []).map(function (p) { return p.id; })); });
        });
    }

    // ---------- submit ----------
    form.addEventListener('submit', function (e) {
        e.preventDefault();
        var id = form.elements['id'].value;
        var data = {
            action: id ? 'update' : 'create',
            name: form.elements['name'].value,
            username: form.elements['username'].value,
            email: form.elements['email'].value,
            phone: form.elements['phone'].value,
            password: pw.value,
            role: form.querySelector('[name=role]:checked').value,
            status: form.elements['status_active'].checked ? 'active' : 'inactive',
            project_ids: Array.prototype.map.call(form.querySelectorAll('[name=project_ids]:checked'), function (c) { return Number(c.value); })
        };
        if (id) data.id = Number(id); else data.notify = form.elements['notify'].checked;

        var btn = document.getElementById('userSubmitBtn');
        UI.busy(btn, true, id ? 'Saving' : 'Adding');
        UI.api(API, data, 'POST').then(function (res) {
            UI.busy(btn, false);
            if (res.success) {
                close(modal);
                var verb = id ? 'Saved' : 'Added';
                var msg = verb + ' ' + res.user.name;
                if (res.mail && !res.mail.sent) {
                    UI.toast(msg + ', but the email could not be sent: ' + (res.mail.error || 'check Settings › Email'), 'error');
                } else {
                    UI.toast(msg + (res.mail ? '. Password link emailed.' : ''));
                }
                load();
            } else if (res.errors) {
                UI.showErrors(form, res.errors);
            } else {
                UI.showErrors(form, { _form: res.error || 'Could not save the user.' });
            }
        });
    });

    // ---------- row actions ----------
    document.addEventListener('click', function (e) {
        var t;
        if (e.target.closest('#addUserBtn') || e.target.closest('[data-add]')) { openCreate(); return; }
        if ((t = e.target.closest('[data-edit]'))) { openEdit(t.dataset.edit); return; }
        if ((t = e.target.closest('[data-reset]'))) { sendReset(t); return; }
        if ((t = e.target.closest('[data-delete]'))) { askDelete(t.dataset.delete); }
    });

    function sendReset(btn) {
        var u = find(btn.dataset.reset);
        UI.busy(btn, true);
        UI.api(API, { action: 'send_reset', id: Number(btn.dataset.reset) }, 'POST').then(function (res) {
            UI.busy(btn, false);
            UI.toast(res.success ? (res.message || 'Reset link sent to ' + (u ? u.email : 'the user')) : (res.error || 'Could not send the reset link'), res.success ? '' : 'error');
        });
    }

    function find(id) {
        return state.users.filter(function (u) { return Number(u.id) === Number(id); })[0];
    }

    function askDelete(id) {
        var u = find(id);
        if (!u) return;
        state.deleting = u;
        document.getElementById('deleteTitle').textContent = 'Delete ' + u.name + '?';
        document.getElementById('deleteBody').innerHTML =
            '<span class="font-mono">@' + esc(u.username) + '</span> will lose access immediately. ' +
            'Projects they own and overrides they made will be attributed to you. This can\'t be undone. ' +
            'To keep their history, deactivate the account instead.';
        open(delModal);
    }

    document.getElementById('confirmDeleteBtn').addEventListener('click', function () {
        var u = state.deleting, btn = this;
        if (!u) return;
        UI.busy(btn, true, 'Deleting');
        UI.api(API, { action: 'delete', id: Number(u.id) }, 'POST').then(function (res) {
            UI.busy(btn, false);
            close(delModal);
            UI.toast(res.success ? 'Deleted ' + u.name : (res.error || 'Could not delete the user'), res.success ? '' : 'error');
            if (res.success) load();
        });
    });

    load();
})();
