/**
 * SMS OTP Login Pro for WHMCS unified login enhancer.
 *
 * The script progressively enhances the native WHMCS login form. The original
 * email/password form stays intact and continues to submit directly to WHMCS.
 */
(function () {
    'use strict';

    var config = window.otpLoginProConfig || null;
    if (!config) { return; }

    var nativeForm = document.querySelector('form.login-form') ||
        document.querySelector('form[action*="login-validate"]') ||
        document.querySelector('#frmLogin');
    if (!nativeForm || nativeForm.getAttribute('data-otp-login-pro-bound') === '1') { return; }
    nativeForm.setAttribute('data-otp-login-pro-bound', '1');

    var nativeCard = nativeForm.querySelector('.card');
    var nativeBody = nativeCard ? nativeCard.querySelector('.card-body') : null;
    var nativeUsername = nativeForm.querySelector('input[name="username"]');
    var sourceGroup = nativeUsername && nativeUsername.closest ? nativeUsername.closest('.form-group') : null;
    var uiBusy = false;
    var activeOtpLength = Math.max(6, Math.min(8, parseInt(config.otpLength || 6, 10) || 6));

    function el(tag, className, text) {
        var node = document.createElement(tag);
        if (className) { node.className = className; }
        if (typeof text !== 'undefined') { node.textContent = text; }
        return node;
    }
    function label(name, fallback) {
        return config.labels && config.labels[name] ? config.labels[name] : (fallback || '');
    }
    function safeTheme(value) {
        return String(value || 'default').toLowerCase().replace(/[^a-z0-9_-]+/g, '-');
    }
    function normalizeOtpValue(value) {
        var map = {
            '\u06f0':'0','\u06f1':'1','\u06f2':'2','\u06f3':'3','\u06f4':'4',
            '\u06f5':'5','\u06f6':'6','\u06f7':'7','\u06f8':'8','\u06f9':'9',
            '\u0660':'0','\u0661':'1','\u0662':'2','\u0663':'3','\u0664':'4',
            '\u0665':'5','\u0666':'6','\u0667':'7','\u0668':'8','\u0669':'9'
        };
        return String(value || '').replace(/[\u06F0-\u06F9\u0660-\u0669]/g, function (digit) {
            return map[digit] || '';
        }).replace(/[^0-9]/g, '').slice(0, activeOtpLength);
    }
    function requestId(prefix) {
        var suffix = '';
        if (window.crypto && window.crypto.getRandomValues) {
            var bytes = new Uint32Array(4);
            window.crypto.getRandomValues(bytes);
            suffix = Array.prototype.map.call(bytes, function (item) { return item.toString(16); }).join('');
        } else {
            suffix = String(Date.now()) + String(Math.random()).slice(2);
        }
        return String(prefix || 'req') + '-' + suffix.slice(0, 48);
    }
    function wait(ms) {
        return new Promise(function (resolve) { window.setTimeout(resolve, ms); });
    }
    function codedMessage(message, code) {
        var text = String(message || '');
        if (!code) { return text; }
        return text + ' (' + label('errorCode', 'Error code') + ': ' + code + ')';
    }

    var wrapper = el('div', 'otp_login_pro-unified otp_login_pro-theme--' + safeTheme(config.themeName));
    wrapper.setAttribute('dir', config.isRtl ? 'rtl' : 'ltr');
    if (config.themeAutoAdapt) { wrapper.classList.add('otp_login_pro-auto-theme'); }

    var tabs = el('div', 'otp_login_pro-tabs');
    tabs.setAttribute('role', 'tablist');
    tabs.setAttribute('aria-label', label('title', 'Sign in'));

    var otpTab = el('button', 'otp_login_pro-tab', label('tabOtp', 'SMS code'));
    otpTab.type = 'button';
    otpTab.setAttribute('role', 'tab');
    otpTab.setAttribute('aria-controls', 'otp_login_pro-pane-otp');
    var passwordTab = el('button', 'otp_login_pro-tab', label('tabPassword', 'Email & password'));
    passwordTab.type = 'button';
    passwordTab.setAttribute('role', 'tab');
    passwordTab.setAttribute('aria-controls', 'otp_login_pro-pane-password');
    tabs.appendChild(otpTab);
    tabs.appendChild(passwordTab);

    var panes = el('div', 'otp_login_pro-panes');
    var otpPane = el('div', 'otp_login_pro-pane');
    otpPane.id = 'otp_login_pro-pane-otp';
    otpPane.setAttribute('role', 'tabpanel');
    var passwordPane = el('div', 'otp_login_pro-pane');
    passwordPane.id = 'otp_login_pro-pane-password';
    passwordPane.setAttribute('role', 'tabpanel');

    wrapper.appendChild(tabs);
    wrapper.appendChild(panes);
    panes.appendChild(otpPane);
    panes.appendChild(passwordPane);

    nativeForm.parentNode.insertBefore(wrapper, nativeForm);
    passwordPane.appendChild(nativeForm);

    function createCard() {
        var card;
        if (config.themeAutoAdapt && nativeCard) {
            card = nativeCard.cloneNode(false);
            card.removeAttribute('id');
        } else {
            card = el('div', 'card mw-540 mb-md-4 mt-md-4');
        }
        card.classList.add('otp_login_pro-otp-card');

        var body;
        if (config.themeAutoAdapt && nativeBody) {
            body = nativeBody.cloneNode(false);
            body.removeAttribute('id');
        } else {
            body = el('div', 'card-body px-sm-5 py-5');
        }
        body.classList.add('otp_login_pro-otp-card__body');
        card.appendChild(body);
        return {card: card, body: body};
    }

    function createHeading() {
        var box = el('div', 'mb-4 otp_login_pro-heading');
        var h = el('h6', 'h3', label('title', 'Sign in'));
        var p = el('p', 'text-muted mb-0', label('intro', 'Enter your mobile number to receive a one-time code.'));
        box.appendChild(h);
        box.appendChild(p);
        return box;
    }

    function createField(id, name, title, placeholder, type, iconClass) {
        var group;
        if (config.themeAutoAdapt && sourceGroup) {
            group = sourceGroup.cloneNode(true);
            group.removeAttribute('id');
            var input = group.querySelector('input');
            var fieldLabel = group.querySelector('label');
            if (fieldLabel) {
                fieldLabel.setAttribute('for', id);
                fieldLabel.textContent = title;
            }
            if (!input) {
                input = el('input', 'form-control');
                group.appendChild(input);
            }
            input.id = id;
            input.name = name;
            input.type = type;
            input.value = '';
            input.placeholder = placeholder || '';
            input.required = true;
            input.removeAttribute('autofocus');
            input.removeAttribute('aria-describedby');
            if (type === 'tel') {
                input.setAttribute('inputmode', 'tel');
                input.setAttribute('autocomplete', 'tel');
                input.setAttribute('dir', 'ltr');
            } else {
                input.setAttribute('inputmode', 'numeric');
                input.setAttribute('autocomplete', 'one-time-code');
            }
            var icon = group.querySelector('i');
            if (icon && iconClass) { icon.className = iconClass; }
            return {group: group, input: input};
        }

        group = el('div', 'form-group');
        var lbl = el('label', 'form-control-label', title);
        lbl.setAttribute('for', id);
        var inputGroup = el('div', 'input-group input-group-merge');
        var prepend = el('div', 'input-group-prepend');
        var span = el('span', 'input-group-text');
        var iconNode = el('i', iconClass || 'fas fa-mobile-alt');
        span.appendChild(iconNode);
        prepend.appendChild(span);
        var inputNode = el('input', 'form-control');
        inputNode.id = id;
        inputNode.name = name;
        inputNode.type = type;
        inputNode.placeholder = placeholder || '';
        inputNode.required = true;
        inputNode.setAttribute('inputmode', type === 'tel' ? 'tel' : 'numeric');
        inputNode.setAttribute('autocomplete', type === 'tel' ? 'tel' : 'one-time-code');
        if (type === 'tel') { inputNode.setAttribute('dir', 'ltr'); }
        inputGroup.appendChild(prepend);
        inputGroup.appendChild(inputNode);
        group.appendChild(lbl);
        group.appendChild(inputGroup);
        return {group: group, input: inputNode};
    }

    function createSubmit(text) {
        var button = el('button', 'btn btn-primary otp_login_pro-submit');
        button.type = 'submit';
        var caption = el('span', 'otp_login_pro-submit__label', text);
        var spinner = el('span', 'otp_login_pro-spinner');
        spinner.hidden = true;
        spinner.setAttribute('aria-hidden', 'true');
        button.appendChild(caption);
        button.appendChild(spinner);
        return button;
    }

    var otpCard = createCard();
    otpCard.body.appendChild(createHeading());
    var alertBox = el('div', 'alert otp_login_pro-alert');
    alertBox.hidden = true;
    alertBox.setAttribute('role', 'alert');
    otpCard.body.appendChild(alertBox);

    var requestForm = el('form', 'otp_login_pro-request-form');
    requestForm.noValidate = true;
    var mobileField = createField('otp_login_pro-mobile', 'mobile', label('mobile', 'Mobile number'), label('mobilePlaceholder', '0912xxxxxxx'), 'tel', 'fas fa-mobile-alt');
    requestForm.appendChild(mobileField.group);
    var requestButton = createSubmit(label('requestCode', 'Send code'));
    requestForm.appendChild(requestButton);
    otpCard.body.appendChild(requestForm);

    var verifyForm = el('form', 'otp_login_pro-verify-form');
    verifyForm.noValidate = true;
    verifyForm.hidden = true;
    var sentText = el('p', 'text-muted otp_login_pro-sent');
    verifyForm.appendChild(sentText);
    var codeField = createField('otp_login_pro-code', 'otp', label('verificationCode', 'Verification code'), '', 'text', 'fas fa-key');
    codeField.input.classList.add('otp_login_pro-code');
    codeField.input.type = 'text';
    codeField.input.setAttribute('inputmode', 'numeric');
    codeField.input.setAttribute('autocomplete', 'one-time-code');
    codeField.input.setAttribute('pattern', '[0-9]*');
    codeField.input.setAttribute('maxlength', String(activeOtpLength));
    codeField.input.setAttribute('enterkeyhint', 'done');
    verifyForm.appendChild(codeField.group);
    var verifyButton = createSubmit(label('verifyLogin', 'Verify and sign in'));
    verifyForm.appendChild(verifyButton);

    var actions = el('div', 'otp_login_pro-actions');
    var changeButton = el('button', 'btn btn-link otp_login_pro-link', label('changeMobile', 'Change mobile'));
    changeButton.type = 'button';
    var resendButton = el('button', 'btn btn-link otp_login_pro-link');
    resendButton.type = 'button';
    resendButton.disabled = true;
    var resendLabel = el('span', '', label('resend', 'Resend'));
    var timer = el('span', 'otp_login_pro-timer');
    resendButton.appendChild(resendLabel);
    resendButton.appendChild(document.createTextNode(' '));
    resendButton.appendChild(timer);
    actions.appendChild(changeButton);
    actions.appendChild(resendButton);
    verifyForm.appendChild(actions);
    otpCard.body.appendChild(verifyForm);
    otpPane.appendChild(otpCard.card);

    var challenge = '';
    var seconds = 0;
    var tickHandle = null;

    function activate(method) {
        if (uiBusy) { return; }
        var otpActive = method !== 'password';
        otpPane.hidden = !otpActive;
        passwordPane.hidden = otpActive;
        wrapper.classList.toggle('is-password-active', !otpActive);
        otpTab.classList.toggle('is-active', otpActive);
        passwordTab.classList.toggle('is-active', !otpActive);
        otpTab.setAttribute('aria-selected', otpActive ? 'true' : 'false');
        passwordTab.setAttribute('aria-selected', otpActive ? 'false' : 'true');
        otpTab.tabIndex = otpActive ? 0 : -1;
        passwordTab.tabIndex = otpActive ? -1 : 0;
        if (otpActive && !requestForm.hidden) {
            window.setTimeout(function () { mobileField.input.focus(); }, 0);
        }
    }

    function renderSentMobile(maskedMobile) {
        while (sentText.firstChild) { sentText.removeChild(sentText.firstChild); }
        var template = label('sentTo', 'Code sent to {mobile}');
        var parts = template.split('{mobile}');
        if (parts[0]) { sentText.appendChild(document.createTextNode(parts[0])); }
        var mobileNode = el('bdi', 'otp_login_pro-sent__mobile', maskedMobile || '');
        mobileNode.setAttribute('dir', 'ltr');
        mobileNode.setAttribute('lang', 'en');
        sentText.appendChild(mobileNode);
        if (parts.length > 1 && parts.slice(1).join('{mobile}')) {
            sentText.appendChild(document.createTextNode(parts.slice(1).join('{mobile}')));
        }
    }

    function showMessage(message, ok, code) {
        alertBox.hidden = false;
        alertBox.textContent = ok ? String(message || '') : codedMessage(message, code);
        alertBox.className = 'alert otp_login_pro-alert ' + (ok ? 'alert-success' : 'alert-danger');
    }
    function clearMessage() {
        alertBox.hidden = true;
        alertBox.textContent = '';
        alertBox.className = 'alert otp_login_pro-alert';
    }
    function loading(button, state) {
        if (!button) { return; }
        button.disabled = !!state;
        var spinner = button.querySelector('.otp_login_pro-spinner');
        if (spinner) { spinner.hidden = !state; }
    }
    function setUiBusy(state) {
        uiBusy = !!state;
        wrapper.classList.toggle('is-busy', uiBusy);
        var controls = wrapper.querySelectorAll('input, button, select, textarea');
        Array.prototype.forEach.call(controls, function (control) {
            if (state) {
                if (!control.hasAttribute('data-otp-prev-disabled')) {
                    control.setAttribute('data-otp-prev-disabled', control.disabled ? '1' : '0');
                }
                control.disabled = true;
            } else {
                var previous = control.getAttribute('data-otp-prev-disabled');
                if (previous !== null) {
                    control.disabled = previous === '1';
                    control.removeAttribute('data-otp-prev-disabled');
                }
            }
        });
        if (!state && seconds > 0) { resendButton.disabled = true; }
    }

    function post(data) {
        data.csrf = config.csrf || '';
        var maxAttempts = 3;
        var timeoutMs = 12000;
        var retryDelays = [650, 1600];

        function retryDelay(number) {
            var base = retryDelays[number - 1] || 1600;
            // Small jitter avoids retry bursts when multiple clients lose connectivity together.
            return base + Math.floor(Math.random() * 251);
        }

        function attempt(number) {
            var controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
            var timeoutHandle = window.setTimeout(function () {
                if (controller) { controller.abort(); }
            }, timeoutMs);

            var options = {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: new URLSearchParams(data).toString()
            };
            if (controller) { options.signal = controller.signal; }

            return fetch(config.moduleUrl, options).then(function (response) {
                window.clearTimeout(timeoutHandle);
                return response.text().then(function (raw) {
                    var body = null;
                    try { body = JSON.parse(raw); } catch (ignore) { body = null; }
                    if (!response.ok) {
                        var err = new Error(body && body.message ? body.message : ('HTTP ' + response.status));
                        err.code = body && body.code ? body.code : 'OTP-NET-' + response.status;
                        err.transient = [408, 500, 502, 503, 504].indexOf(response.status) !== -1;
                        throw err;
                    }
                    if (!body || typeof body !== 'object') {
                        var parseError = new Error(label('invalidResponse', 'Invalid server response.'));
                        parseError.code = 'OTP-NET-002';
                        parseError.transient = true;
                        throw parseError;
                    }
                    return body;
                });
            }).catch(function (error) {
                window.clearTimeout(timeoutHandle);
                if (!error.code) {
                    if (error && error.name === 'AbortError') {
                        error.code = 'OTP-NET-003';
                        error.message = label('timeoutError', 'The server response timed out.');
                    } else {
                        error.code = 'OTP-NET-001';
                        error.message = label('serverError', 'Could not connect to the server.');
                    }
                    error.transient = true;
                }
                if (error.transient && number < maxAttempts) {
                    return wait(retryDelay(number)).then(function () { return attempt(number + 1); });
                }
                throw error;
            });
        }

        return attempt(1);
    }

    function startTimer(value) {
        seconds = parseInt(value || 0, 10);
        if (tickHandle) { clearInterval(tickHandle); }
        function render() {
            if (seconds <= 0) {
                if (!uiBusy) { resendButton.disabled = false; }
                timer.textContent = '';
                if (tickHandle) { clearInterval(tickHandle); tickHandle = null; }
                return;
            }
            resendButton.disabled = true;
            timer.textContent = '(' + seconds + ' ' + label('seconds', 's') + ')';
            seconds -= 1;
        }
        render();
        tickHandle = window.setInterval(render, 1000);
    }

    function requestOtp() {
        if (!requestForm.checkValidity()) { requestForm.reportValidity(); return; }
        clearMessage();
        var opId = requestId('otp-request');
        setUiBusy(true);
        loading(requestButton, true);
        post({otp_login_pro_action:'request', mobile:mobileField.input.value, request_id:opId})
            .then(function (data) {
                if (!data.ok) {
                    loading(requestButton, false);
                    setUiBusy(false);
                    showMessage(data.message || label('smsFailed'), false, data.code || 'OTP-SMS-000');
                    if (data.resend_after) { startTimer(data.resend_after); }
                    return;
                }
                loading(requestButton, false);
                setUiBusy(false);
                challenge = data.challenge || '';
                activeOtpLength = Math.max(6, Math.min(8, parseInt(data.otp_length || activeOtpLength, 10) || activeOtpLength));
                codeField.input.setAttribute('maxlength', String(activeOtpLength));
                renderSentMobile(data.masked_mobile || '');
                requestForm.hidden = true;
                verifyForm.hidden = false;
                codeField.input.value = '';
                codeField.input.focus();
                startTimer(data.resend_after || 60);
                showMessage(data.message || '', true);
            })
            .catch(function (error) {
                loading(requestButton, false);
                setUiBusy(false);
                showMessage(error.message || label('serverError', 'Connection error.'), false, error.code || 'OTP-NET-001');
            });
    }

    function syncOtpInput() {
        var normalized = normalizeOtpValue(codeField.input.value);
        if (codeField.input.value !== normalized) { codeField.input.value = normalized; }
    }
    codeField.input.addEventListener('input', syncOtpInput);
    codeField.input.addEventListener('change', syncOtpInput);
    codeField.input.addEventListener('paste', function () { window.setTimeout(syncOtpInput, 0); });

    requestForm.addEventListener('submit', function (event) {
        event.preventDefault();
        if (!uiBusy) { requestOtp(); }
    });
    verifyForm.addEventListener('submit', function (event) {
        event.preventDefault();
        if (uiBusy) { return; }
        syncOtpInput();
        if (!verifyForm.checkValidity()) { verifyForm.reportValidity(); return; }
        clearMessage();
        var opId = requestId('otp-verify');
        setUiBusy(true);
        loading(verifyButton, true);
        post({otp_login_pro_action:'verify', challenge:challenge, otp:codeField.input.value, request_id:opId})
            .then(function (data) {
                if (!data.ok || !data.redirect) {
                    loading(verifyButton, false);
                    setUiBusy(false);
                    showMessage(data.message || label('verifyFailed'), false, data.code || 'OTP-VER-000');
                    return;
                }
                showMessage(data.message || label('verified'), true);
                // Keep all controls disabled while WHMCS completes the SSO redirect.
                verifyButton.disabled = true;
                codeField.input.disabled = true;
                changeButton.disabled = true;
                resendButton.disabled = true;
                otpTab.disabled = true;
                passwordTab.disabled = true;
                window.location.assign(data.redirect);
            })
            .catch(function (error) {
                loading(verifyButton, false);
                setUiBusy(false);
                showMessage(error.message || label('serverError', 'Connection error.'), false, error.code || 'OTP-NET-001');
            });
    });
    resendButton.addEventListener('click', function () {
        if (!uiBusy && !resendButton.disabled) { requestOtp(); }
    });
    changeButton.addEventListener('click', function () {
        if (uiBusy) { return; }
        challenge = '';
        verifyForm.hidden = true;
        requestForm.hidden = false;
        clearMessage();
        if (tickHandle) { clearInterval(tickHandle); tickHandle = null; }
        seconds = 0;
        mobileField.input.focus();
    });
    otpTab.addEventListener('click', function () { activate('otp'); });
    passwordTab.addEventListener('click', function () { activate('password'); });

    // Preserve native WHMCS password handling while preventing accidental double-submit.
    nativeForm.addEventListener('submit', function () {
        if (!nativeForm.checkValidity()) { return; }
        wrapper.classList.add('is-busy');
        otpTab.disabled = true;
        passwordTab.disabled = true;
        Array.prototype.forEach.call(nativeForm.querySelectorAll('input:not([type="hidden"]), textarea'), function (input) {
            // readonly keeps credentials successful controls for the native form POST.
            if ('readOnly' in input) { input.readOnly = true; }
        });
        // Disable submit/actions after the current event so the clicked submit
        // control can still participate in the browser's native form submission.
        window.setTimeout(function () {
            Array.prototype.forEach.call(nativeForm.querySelectorAll('button, input[type="submit"]'), function (button) {
                button.disabled = true;
            });
        }, 0);
    });

    activate(config.passwordError ? 'password' : (config.defaultMethod || 'otp'));
    wrapper.classList.add('is-ready');
    if (config.isRtl) {
        localizeOtpDisplayDigits(wrapper);
        if (window.MutationObserver) { new MutationObserver(function(ms){ms.forEach(function(m){Array.prototype.forEach.call(m.addedNodes||[],function(n){if(n.nodeType===1){localizeOtpDisplayDigits(n);}else if(n.nodeType===3&&/[0-9]/.test(n.nodeValue||'')){n.nodeValue=toPersianDisplayDigits(n.nodeValue);}});});}).observe(wrapper,{childList:true,subtree:true}); }
    }
})();
