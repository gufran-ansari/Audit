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

    window.UI = { api: api, toast: toast, initials: initials, esc: esc, showErrors: showErrors,
                  clearErrors: clearErrors, busy: busy, generatePassword: generatePassword,
                  strength: strength, bindStrength: bindStrength, csrf: csrf };
})();
