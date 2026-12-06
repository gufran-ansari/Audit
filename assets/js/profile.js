/**
 * Profile page: AJAX save of personal details (live initials avatar) and
 * password change confirmed by a 7-digit emailed code. API: /api/profile
 */
(function () {
    'use strict';

    var API = '/api/profile';

    // ---------- personal details ----------
    var form = document.getElementById('detailsForm');
    var saveBtn = document.getElementById('saveDetailsBtn');
    var status = document.getElementById('detailsStatus');
    var fields = ['name', 'email', 'phone'];
    var saved = snapshot();

    function snapshot() {
        var o = {};
        fields.forEach(function (f) { o[f] = form.elements[f].value.trim(); });
        return o;
    }
    function dirty() {
        var now = snapshot();
        return fields.some(function (f) { return now[f] !== saved[f]; });
    }
    function refresh() {
        var d = dirty();
        saveBtn.disabled = !d;
        status.textContent = d ? 'Unsaved changes' : 'No changes';
    }

    form.addEventListener('input', function (e) {
        if (e.target.name === 'name') {
            var initials = UI.initials(e.target.value);
            document.getElementById('profileAvatar').textContent = initials;
        }
        refresh();
    });

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (!dirty()) return;
        UI.clearErrors(form);
        UI.busy(saveBtn, true, 'Saving');
        status.textContent = 'Saving…';
        var data = snapshot();
        data.action = 'update';
        UI.api(API, data, 'POST').then(function (res) {
            UI.busy(saveBtn, false);
            if (res.success) {
                var p = res.profile;
                saved = { name: p.name, email: p.email, phone: p.phone || '' };
                fields.forEach(function (f) { form.elements[f].value = saved[f]; });
                document.getElementById('profileName').textContent = p.name;
                document.getElementById('profileAvatar').textContent = p.initials;
                document.getElementById('codeEmail').textContent = p.email;
                document.querySelectorAll('[data-avatar]').forEach(function (a) { a.textContent = p.initials; });
                document.querySelectorAll('[data-user-name]').forEach(function (a) { a.textContent = p.name; });
                refresh();
                status.textContent = 'Saved';
                UI.toast('Profile saved');
            } else {
                refresh();
                status.textContent = 'Not saved';
                if (res.errors) UI.showErrors(form, res.errors);
                else UI.toast(res.error || 'Could not save your profile', 'error');
            }
        });
    });

    // ---------- password change with emailed code ----------
    var pwForm = document.getElementById('passwordForm');
    var sendBtn = document.getElementById('sendCodeBtn');
    var resendBtn = document.getElementById('resendBtn');
    var boxes = Array.prototype.slice.call(document.querySelectorAll('#otpBoxes input'));
    var timer = null;

    UI.bindStrength(document.getElementById('new_password'), document.getElementById('newPwBar'), document.getElementById('newPwLabel'));

    function countdown(seconds) {
        clearInterval(timer);
        var left = seconds;
        resendBtn.disabled = true;
        resendBtn.textContent = 'Resend code in ' + left + 's';
        timer = setInterval(function () {
            left--;
            if (left <= 0) {
                clearInterval(timer);
                resendBtn.disabled = false;
                resendBtn.textContent = 'Resend code';
            } else {
                resendBtn.textContent = 'Resend code in ' + left + 's';
            }
        }, 1000);
    }

    function requestCode(btn) {
        UI.clearErrors(pwForm);
        UI.busy(btn, true, 'Sending');
        UI.api(API, { action: 'request_password_code' }, 'POST').then(function (res) {
            UI.busy(btn, false);
            if (!res.success) {
                UI.showErrors(pwForm, { _send: res.error || 'Could not send the code' });
                if (res.retry_after) countdown(res.retry_after);
                if (!document.getElementById('pwStep2').hidden) UI.toast(res.error || 'Could not send the code', 'error');
                return;
            }
            document.getElementById('pwStep1').hidden = true;
            document.getElementById('pwStep2').hidden = false;
            document.getElementById('codeHint').textContent = res.message + '. It expires in ' + Math.round(res.expires_in / 60) + ' minutes.';
            boxes.forEach(function (b) { b.value = ''; });
            boxes[0].focus();
            countdown(res.retry_after || 60);
            UI.toast('Code sent');
        });
    }

    sendBtn.addEventListener('click', function () { requestCode(sendBtn); });
    resendBtn.addEventListener('click', function () { requestCode(resendBtn); });

    // OTP boxes: auto-advance, backspace, paste of the whole code
    boxes.forEach(function (box, i) {
        box.addEventListener('input', function () {
            box.value = box.value.replace(/\D/g, '').slice(-1);
            if (box.value && boxes[i + 1]) boxes[i + 1].focus();
        });
        box.addEventListener('keydown', function (e) {
            if (e.key === 'Backspace' && !box.value && boxes[i - 1]) boxes[i - 1].focus();
            if (e.key === 'ArrowLeft' && boxes[i - 1]) boxes[i - 1].focus();
            if (e.key === 'ArrowRight' && boxes[i + 1]) boxes[i + 1].focus();
        });
        box.addEventListener('paste', function (e) {
            var digits = (e.clipboardData || window.clipboardData).getData('text').replace(/\D/g, '').slice(0, boxes.length);
            if (!digits) return;
            e.preventDefault();
            digits.split('').forEach(function (d, j) { if (boxes[j]) boxes[j].value = d; });
            (boxes[digits.length] || boxes[boxes.length - 1]).focus();
        });
    });

    pwForm.addEventListener('submit', function (e) {
        e.preventDefault();
        var code = boxes.map(function (b) { return b.value; }).join('');
        pwForm.elements['code'].value = code;
        UI.clearErrors(pwForm);
        if (code.length !== boxes.length) {
            UI.showErrors(pwForm, { code: 'Enter all 7 digits from the email' });
            boxes[code.length] && boxes[code.length].focus();
            return;
        }
        var btn = document.getElementById('changePwBtn');
        UI.busy(btn, true, 'Changing');
        UI.api(API, {
            action: 'change_password',
            code: code,
            current_password: pwForm.elements['current_password'].value,
            password: pwForm.elements['password'].value,
            password_confirmation: pwForm.elements['password_confirmation'].value
        }, 'POST').then(function (res) {
            UI.busy(btn, false);
            if (res.success) {
                if (res.csrf_token) {
                    var meta = document.querySelector('meta[name="csrf-token"]');
                    if (meta) meta.setAttribute('content', res.csrf_token);
                    document.querySelectorAll('input[name="csrf_token"]').forEach(function (i) { i.value = res.csrf_token; });
                }
                pwForm.reset();
                boxes.forEach(function (b) { b.value = ''; });
                document.getElementById('newPwBar').style.width = '0';
                document.getElementById('newPwLabel').textContent = '';
                document.getElementById('pwStep2').hidden = true;
                document.getElementById('pwStep1').hidden = false;
                clearInterval(timer);
                UI.toast('Password changed');
            } else if (res.errors) {
                UI.showErrors(pwForm, res.errors);
                if (res.errors.code) boxes[0].classList.add('is-invalid');
            } else {
                UI.toast(res.error || 'Could not change your password', 'error');
            }
        });
    });
})();
