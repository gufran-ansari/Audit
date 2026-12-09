/**
 * Small shared UI helpers: AJAX with CSRF, toasts, initials, form errors.
 * Exposed as window.UI.
 */
(function () {
    'use strict';

    function csrf() {
        var m = document.querySelector('meta[name="csrf-token"]');
        return m ? m.getAttribute('content') : '';
    }

    /**
     * api('/api/users', { action: 'list', tab: 'all' })             -> GET
     * api('/api/users', { action: 'create', ... }, 'POST')          -> POST JSON
     * Resolves with the parsed JSON (including error responses).
     */
    function api(url, params, method) {
        method = (method || 'GET').toUpperCase();
        var opts = { method: method, headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } };
        if (method === 'GET') {
            var qs = new URLSearchParams(params || {}).toString();
            if (qs) url += (url.indexOf('?') === -1 ? '?' : '&') + qs;
        } else {
            opts.headers['Content-Type'] = 'application/json';
            opts.headers['X-CSRF-Token'] = csrf();
            opts.body = JSON.stringify(params || {});
        }
        return fetch(url, opts).then(function (r) {
            return r.json().catch(function () { return { success: false, error: 'Unexpected server response (' + r.status + ')' }; })
                .then(function (data) { data._status = r.status; return data; });
        }, function () {
            return { success: false, error: 'Network error. Check your connection and try again.' };
        });
    }

    function toast(message, type) {
        var stack = document.getElementById('toastStack');
        if (!stack) {
            stack = document.createElement('div');
            stack.id = 'toastStack';
            stack.className = 'toast-stack';
            document.body.appendChild(stack);
        }
        var el = document.createElement('div');
        el.className = 'toast' + (type === 'error' ? ' is-error' : '');
        el.setAttribute('role', type === 'error' ? 'alert' : 'status');
        el.innerHTML = '<i class="bi ' + (type === 'error' ? 'bi-exclamation-octagon' : 'bi-check2-circle') + '"></i><span></span>';
        el.querySelector('span').textContent = message;
        stack.appendChild(el);
        setTimeout(function () { el.remove(); }, type === 'error' ? 6000 : 3500);
    }

    function initials(name) {
        var words = String(name || '').trim().split(/\s+/).filter(Boolean);
        if (!words.length) return '?';
        var s = words.length === 1 ? words[0].slice(0, 2) : words[0][0] + words[words.length - 1][0];
        return s.toUpperCase();
    }

    function esc(v) {
        return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[c];
        });
    }

    /** Show field errors {field: message} under [data-error-for="field"] and mark inputs. */
    function showErrors(form, errors) {
        clearErrors(form);
        Object.keys(errors || {}).forEach(function (field) {
            var slot = form.querySelector('[data-error-for="' + field + '"]');
            if (slot) { slot.textContent = errors[field]; slot.hidden = false; }
            var input = form.querySelector('[name="' + field + '"]');
            if (input) { input.classList.add('is-invalid'); input.setAttribute('aria-invalid', 'true'); }
        });
        var first = form.querySelector('.is-invalid');
        if (first) first.focus();
    }

    function clearErrors(form) {
        form.querySelectorAll('[data-error-for]').forEach(function (s) { s.textContent = ''; s.hidden = true; });
        form.querySelectorAll('.is-invalid').forEach(function (i) { i.classList.remove('is-invalid'); i.removeAttribute('aria-invalid'); });
    }

    function busy(btn, on, label) {
        if (!btn) return;
        if (on) {
            btn.dataset.label = btn.innerHTML;
            btn.classList.add('is-busy');
            btn.innerHTML = '<i class="bi bi-arrow-repeat animate-spin"></i>' + (label ? '<span>' + esc(label) + '</span>' : '');
        } else {
            btn.classList.remove('is-busy');
            if (btn.dataset.label) btn.innerHTML = btn.dataset.label;
        }
    }

    /** WordPress-style strong password: 20 chars from a mixed alphabet. */
    function generatePassword(len) {
        len = len || 20;
        var chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789!@#$%^&*()-_=+';
        var out = '', buf = new Uint32Array(len);
        crypto.getRandomValues(buf);
        for (var i = 0; i < len; i++) out += chars[buf[i] % chars.length];
        return out;
    }

    /** 0-4 score with label, for the strength meter. */
    function strength(pw) {
        pw = pw || '';
        var score = 0;
        if (pw.length >= 8) score++;
        if (pw.length >= 12) score++;
        if (/[a-z]/.test(pw) && /[A-Z]/.test(pw)) score++;
        if (/\d/.test(pw) && /[^A-Za-z0-9]/.test(pw)) score++;
        if (pw.length < 8) score = Math.min(score, 1);
        return { score: score, label: ['Very weak', 'Weak', 'Medium', 'Strong', 'Very strong'][score],
                 color: ['#C93636', '#C93636', '#B7790A', '#1F8A5B', '#1F8A5B'][score] };
    }

    function bindStrength(input, bar, label) {
        if (!input || !bar) return;
        var paint = function () {
            var s = strength(input.value);
            bar.style.width = input.value ? ((s.score + 1) * 20) + '%' : '0';
            bar.style.background = s.color;
            if (label) label.textContent = input.value ? s.label : '';
        };
        input.addEventListener('input', paint);
        paint();
    }

    // ---------- Floating tooltip for [data-tip] (not clipped by scrolling tables) ----------
    var tipEl = null;
    function showTip(target) {
        var text = target.getAttribute('data-tip');
        if (!text) return;
        if (!tipEl) {
            tipEl = document.createElement('div');
            tipEl.className = 'ui-tip';
            tipEl.setAttribute('role', 'tooltip');
            document.body.appendChild(tipEl);
        }
        tipEl.textContent = text;
        tipEl.style.display = 'block';
        var r = target.getBoundingClientRect();
        var w = tipEl.offsetWidth, h = tipEl.offsetHeight;
        var left = Math.min(Math.max(8, r.left + r.width / 2 - w / 2), window.innerWidth - w - 8);
        var top = r.top - h - 8;
        if (top < 8) top = r.bottom + 8; // flip below when there's no room above
        tipEl.style.left = left + 'px';
        tipEl.style.top = top + 'px';
    }
    function hideTip() { if (tipEl) tipEl.style.display = 'none'; }
    document.addEventListener('mouseover', function (e) { var t = e.target.closest && e.target.closest('[data-tip]'); if (t) showTip(t); });
    document.addEventListener('mouseout', function (e) { var t = e.target.closest && e.target.closest('[data-tip]'); if (t && !t.contains(e.relatedTarget)) hideTip(); });
    document.addEventListener('focusin', function (e) { var t = e.target.closest && e.target.closest('[data-tip]'); if (t) showTip(t); });
    document.addEventListener('focusout', hideTip);
    window.addEventListener('scroll', hideTip, true);

    // ---------- Dates: the server sends UTC without a zone marker ----------
    /** Parse "2026-12-09 14:32:00" (UTC from the database) or any ISO string. */
    function parseDate(value) {
        if (!value) return null;
        if (value instanceof Date) return value;
        var s = String(value).trim();
        if (/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}(:\d{2}(\.\d+)?)?$/.test(s)) s = s.replace(' ', 'T') + 'Z';
        var d = new Date(s);
        return isNaN(d) ? null : d;
    }

    /** "just now", "12 seconds ago", "1 min ago", "3 hours ago", "2 days ago", then a date. */
    function timeAgo(value) {
        var d = parseDate(value);
        if (!d) return '';
        var s = Math.round((Date.now() - d.getTime()) / 1000);
        if (s < -60) return d.toLocaleString(undefined, { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
        if (s < 5) return 'just now';
        if (s < 60) return s + ' seconds ago';
        var m = Math.floor(s / 60);
        if (m < 60) return m + (m === 1 ? ' min ago' : ' mins ago');
        var h = Math.floor(m / 60);
        if (h < 24) return h + (h === 1 ? ' hour ago' : ' hours ago');
        var days = Math.floor(h / 24);
        if (days < 7) return days + (days === 1 ? ' day ago' : ' days ago');
        return d.toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' });
    }

    /** Markup for a self-updating relative time. */
    function liveTime(value, prefix) {
        var d = parseDate(value);
        if (!d) return '';
        return '<time data-live datetime="' + d.toISOString() + '"' + (prefix ? ' data-prefix="' + esc(prefix) + '"' : '') +
            ' title="' + esc(d.toLocaleString()) + '">' + esc((prefix || '') + timeAgo(d)) + '</time>';
    }

    // Keep every <time data-live> current
    function tickTimes() {
        document.querySelectorAll('time[data-live]').forEach(function (t) {
            var text = (t.getAttribute('data-prefix') || '') + timeAgo(t.getAttribute('datetime'));
            if (t.textContent !== text) t.textContent = text;
        });
    }
    setInterval(tickTimes, 5000);
    document.addEventListener('visibilitychange', function () { if (!document.hidden) tickTimes(); });
    document.addEventListener('DOMContentLoaded', tickTimes);

    /* ---------- Themed dialogs (replace window.alert / confirm / prompt) ----------
     * UI.confirm(message, {title, confirmText, cancelText, danger}) -> Promise<boolean>
     * UI.alert(message, {title, type: 'info'|'error'|'success'})    -> Promise<void>
     * UI.prompt(message, {title, type, placeholder, minLength, confirmText}) -> Promise<string|null>
     */
    var dialogOpen = null;
    function dialog(kind, message, o) {
        o = o || {};
        if (dialogOpen) dialogOpen(kind === 'confirm' ? false : null); // only one at a time
        return new Promise(function (resolve) {
            var last = document.activeElement;
            var tone = o.danger ? 'danger' : (o.type === 'error' ? 'danger' : (o.type === 'success' ? 'success' : 'info'));
            var icon = { danger: 'bi-exclamation-triangle', success: 'bi-check2-circle', info: kind === 'confirm' ? 'bi-question-circle' : 'bi-info-circle' }[tone];
            var title = o.title || (kind === 'confirm' ? 'Are you sure?' : (kind === 'prompt' ? 'Enter a value' : (tone === 'danger' ? 'Something went wrong' : (tone === 'success' ? 'Done' : 'Note'))));
            var okText = o.confirmText || (kind === 'alert' ? 'OK' : (kind === 'prompt' ? 'Save' : 'Confirm'));

            var wrap = document.createElement('div');
            wrap.className = 'ui-dialog-backdrop';
            wrap.innerHTML =
                '<div class="ui-dialog sheet" role="' + (kind === 'alert' ? 'alertdialog' : 'dialog') + '" aria-modal="true" aria-labelledby="uiDlgTitle" aria-describedby="uiDlgMsg">' +
                  '<div class="ui-dialog-icon tone-' + tone + '"><i class="bi ' + icon + '" aria-hidden="true"></i></div>' +
                  '<h2 id="uiDlgTitle" class="ui-dialog-title">' + esc(title) + '</h2>' +
                  '<p id="uiDlgMsg" class="ui-dialog-msg">' + esc(message) + '</p>' +
                  (kind === 'prompt' ? '<input class="input ui-dialog-input" type="' + (o.type === 'password' ? 'password' : 'text') + '" placeholder="' + esc(o.placeholder || '') + '" autocomplete="off"><p class="ui-dialog-err" hidden></p>' : '') +
                  '<div class="ui-dialog-actions">' +
                    (kind !== 'alert' ? '<button type="button" class="btn btn-ghost" data-act="cancel">' + esc(o.cancelText || 'Cancel') + '</button>' : '') +
                    '<button type="button" class="btn ' + (o.danger ? 'btn-danger-solid' : 'btn-primary') + '" data-act="ok">' + esc(okText) + '</button>' +
                  '</div>' +
                '</div>';
            document.body.appendChild(wrap);
            document.documentElement.classList.add('ui-dialog-lock');
            requestAnimationFrame(function () { wrap.classList.add('is-open'); });

            var input = wrap.querySelector('.ui-dialog-input');
            var okBtn = wrap.querySelector('[data-act="ok"]');
            var cancelBtn = wrap.querySelector('[data-act="cancel"]');
            // Destructive actions start on Cancel so Enter never deletes by accident
            (input || (o.danger && cancelBtn) || okBtn).focus();

            function close(value) {
                dialogOpen = null;
                document.removeEventListener('keydown', onKey, true);
                wrap.classList.remove('is-open');
                document.documentElement.classList.remove('ui-dialog-lock');
                setTimeout(function () { wrap.remove(); }, 180);
                if (last && last.focus) try { last.focus(); } catch (e) {}
                resolve(value);
            }
            function cancelValue() { return kind === 'confirm' ? false : (kind === 'prompt' ? null : undefined); }
            function accept() {
                if (kind === 'prompt') {
                    var v = input.value;
                    if (o.minLength && v.length < o.minLength) {
                        var err = wrap.querySelector('.ui-dialog-err');
                        err.textContent = 'Use at least ' + o.minLength + ' characters.';
                        err.hidden = false; input.focus(); return;
                    }
                    close(v);
                } else close(kind === 'confirm' ? true : undefined);
            }
            function onKey(e) {
                if (e.key === 'Escape') { e.preventDefault(); close(cancelValue()); }
                else if (e.key === 'Enter' && (input ? document.activeElement === input : document.activeElement === okBtn)) { e.preventDefault(); accept(); }
                else if (e.key === 'Enter' && document.activeElement === cancelBtn) { e.preventDefault(); close(cancelValue()); }
                else if (e.key === 'Tab') { // keep focus inside the dialog
                    var f = wrap.querySelectorAll('button, input');
                    var first = f[0], lastF = f[f.length - 1];
                    if (e.shiftKey && document.activeElement === first) { e.preventDefault(); lastF.focus(); }
                    else if (!e.shiftKey && document.activeElement === lastF) { e.preventDefault(); first.focus(); }
                }
            }
            document.addEventListener('keydown', onKey, true);
            okBtn.addEventListener('click', accept);
            if (cancelBtn) cancelBtn.addEventListener('click', function () { close(cancelValue()); });
            wrap.addEventListener('mousedown', function (e) { if (e.target === wrap) close(cancelValue()); });
            dialogOpen = function (v) { close(v); };
        });
    }
    function confirmDialog(message, o) { return dialog('confirm', message, o); }
    function alertDialog(message, o) { return dialog('alert', message, o); }
    function promptDialog(message, o) { return dialog('prompt', message, o); }

    window.UI = { api: api, toast: toast, initials: initials, esc: esc, showErrors: showErrors,
                  clearErrors: clearErrors, busy: busy, generatePassword: generatePassword,
                  strength: strength, bindStrength: bindStrength, csrf: csrf,
                  parseDate: parseDate, timeAgo: timeAgo, liveTime: liveTime, tickTimes: tickTimes,
                  confirm: confirmDialog, alert: alertDialog, prompt: promptDialog };
})();
