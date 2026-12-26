(function () {
    'use strict';

    var root = document.querySelector('.otp_login_pro-admin');
    if (!root) { return; }
    var form = document.getElementById('otp_login_pro-settings-form');

    var isPersianUi = root.getAttribute('data-locale') === 'fa';
    function toPersianDigits(text) {
        return String(text || '').replace(/[0-9]/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'.charAt(parseInt(d,10)); });
    }
    function localizeDisplayDigits(scope) {
        if (!isPersianUi || !scope || !document.createTreeWalker) { return; }
        var walker = document.createTreeWalker(scope, NodeFilter.SHOW_TEXT, null, false), nodes=[], node;
        while ((node=walker.nextNode())) { nodes.push(node); }
        nodes.forEach(function (textNode) {
            var parent=textNode.parentElement;
            if (!parent || parent.closest('input,textarea,select,option,script,style,code,pre,[data-no-persian-digits]')) { return; }
            if (/[0-9]/.test(textNode.nodeValue || '')) { textNode.nodeValue=toPersianDigits(textNode.nodeValue); }
        });
    }
    if (isPersianUi) {
        localizeDisplayDigits(root);
        if (window.MutationObserver) {
            new MutationObserver(function (mutations) { mutations.forEach(function (m) { Array.prototype.forEach.call(m.addedNodes||[], function(n){ if(n.nodeType===1){localizeDisplayDigits(n);} else if(n.nodeType===3 && /[0-9]/.test(n.nodeValue||'')){ n.nodeValue=toPersianDigits(n.nodeValue); } }); }); }).observe(root,{childList:true,subtree:true});
        }
    }

    function value(name) {
        if (!form || !form.elements[name]) { return ''; }
        return String(form.elements[name].value || '');
    }

    function setRequired(name, required) {
        if (!form || !form.elements[name]) { return; }
        form.elements[name].required = !!required;
    }

    function matchesList(actual, expected) {
        return String(expected || '').split(/\s+/).indexOf(actual) !== -1;
    }

    function refreshConditionalFields() {
        if (!form) { return; }
        var mobileSource = value('mobile_source');
        var provider = value('provider');
        var smsMode = value('sms_mode');

        Array.prototype.forEach.call(root.querySelectorAll('[data-show-mobile-source]'), function (node) {
            node.hidden = !matchesList(mobileSource, node.getAttribute('data-show-mobile-source'));
        });
        Array.prototype.forEach.call(root.querySelectorAll('[data-show-provider]'), function (node) {
            node.hidden = !matchesList(provider, node.getAttribute('data-show-provider'));
        });
        Array.prototype.forEach.call(root.querySelectorAll('[data-show-sms-mode]'), function (node) {
            node.hidden = !matchesList(smsMode, node.getAttribute('data-show-sms-mode'));
        });

        setRequired('mobile_field_id', mobileSource === 'custom_field');

        var apiKey = form.elements.api_key;
        if (apiKey) {
            var secretProviders = apiKey.getAttribute('data-secret-providers') || '';
            var hasMatchingSecret = matchesList(provider, secretProviders);
            setRequired('api_key', provider !== '' && !hasMatchingSecret);
        }

        setRequired('sender', provider === 'ippanel');
        setRequired('sms_mode', provider !== '');
        setRequired('pattern_id', provider !== '' && smsMode === 'pattern');
        setRequired('text_message', provider !== '' && smsMode === 'text');
        setRequired('generic_url', provider === 'generic');
        setRequired('generic_method', provider === 'generic');
        setRequired('generic_headers_json', provider === 'generic');
        setRequired('generic_body_template', provider === 'generic');
        setRequired('generic_message_id_path', provider === 'generic');

        var genericBalanceUrl = value('generic_balance_url');
        var genericBalancePath = value('generic_balance_path');
        setRequired('generic_balance_url', provider === 'generic' && genericBalancePath !== '');
        setRequired('generic_balance_path', provider === 'generic' && genericBalanceUrl !== '');

        var genericStatusUrl = value('generic_status_url');
        var genericStatusPath = value('generic_status_path');
        setRequired('generic_status_url', provider === 'generic' && genericStatusPath !== '');
        setRequired('generic_status_path', provider === 'generic' && genericStatusUrl !== '');

        if (provider === 'farazsms') {
            Array.prototype.forEach.call(root.querySelectorAll('[data-show-provider]'), function (node) {
                if (node.querySelector('[name="api_key"]') || node.querySelector('[name="sender"]') || node.id === 'na-delivery') {
                    node.hidden = false;
                }
                if (node.classList.contains('otp_login_pro-pattern-builder')) {
                    node.hidden = smsMode !== 'pattern';
                }
            });
            setRequired('sender', true);
        }
    }

    function patternRows() {
        return root.querySelectorAll('[data-pattern-row]');
    }

    function serializePatternRows(showErrors) {
        if (!form) { return true; }
        var hidden = form.querySelector('[data-pattern-json]');
        var rows = patternRows();

        // Kavenegar VerifyLookup has a fixed token contract and is rendered
        // with dedicated token fields. Do not validate the generic builder.
        if (value('sms_mode') === 'pattern' && value('provider') === 'kavenegar') {
            Array.prototype.forEach.call(rows, function (row) {
                Array.prototype.forEach.call(row.querySelectorAll('input'), function (input) {
                    input.setCustomValidity('');
                });
            });
            return true;
        }
        var map = {};
        var seen = {};
        var hasAny = false;
        var hasOtp = false;
        var firstInvalid = null;

        Array.prototype.forEach.call(rows, function (row) {
            var key = row.querySelector('input[name="pattern_variable_keys[]"]');
            var val = row.querySelector('input[name="pattern_variable_values[]"]');
            if (!key || !val) { return; }
            key.setCustomValidity('');
            val.setCustomValidity('');
            var k = String(key.value || '').trim();
            var v = String(val.value || '').trim();
            if (k === '' && v === '') { return; }
            hasAny = true;
            if (k === '') {
                key.setCustomValidity(root.getAttribute('data-pattern-required') || 'Required');
                firstInvalid = firstInvalid || key;
                return;
            }
            if (Object.prototype.hasOwnProperty.call(seen, k)) {
                key.setCustomValidity(root.getAttribute('data-pattern-duplicate') || 'Duplicate variable name');
                firstInvalid = firstInvalid || key;
                return;
            }
            seen[k] = true;
            map[k] = v;
            if (v.indexOf('{otp}') !== -1) { hasOtp = true; }
        });

        if (value('sms_mode') === 'pattern') {
            if (!hasAny && rows.length) {
                var firstKey = rows[0].querySelector('input[name="pattern_variable_keys[]"]');
                if (firstKey) {
                    firstKey.setCustomValidity(root.getAttribute('data-pattern-required') || 'Required');
                    firstInvalid = firstInvalid || firstKey;
                }
            } else if (hasAny && !hasOtp && rows.length) {
                var firstValue = rows[0].querySelector('input[name="pattern_variable_values[]"]');
                if (firstValue) {
                    firstValue.setCustomValidity(root.getAttribute('data-pattern-otp-required') || 'OTP placeholder required');
                    firstInvalid = firstInvalid || firstValue;
                }
            }
        }

        if (hidden) { hidden.value = JSON.stringify(map); }
        if (showErrors && firstInvalid && typeof firstInvalid.reportValidity === 'function') {
            firstInvalid.reportValidity();
        }
        return !firstInvalid;
    }

    function addPatternRow() {
        var holder = root.querySelector('[data-pattern-rows]');
        if (!holder) { return; }
        var existing = holder.querySelector('[data-pattern-row]');
        if (!existing) { return; }
        var row = existing.cloneNode(true);
        Array.prototype.forEach.call(row.querySelectorAll('input'), function (input) {
            input.value = '';
            input.setCustomValidity('');
        });
        holder.appendChild(row);
        var first = row.querySelector('input');
        if (first) { first.focus(); }
    }

    if (form) {
        Array.prototype.forEach.call(form.querySelectorAll('[data-controller]'), function (controller) {
            controller.addEventListener('change', refreshConditionalFields);
        });

        form.addEventListener('input', function (event) {
            if (event.target && (event.target.name === 'pattern_variable_keys[]' || event.target.name === 'pattern_variable_values[]')) {
                event.target.setCustomValidity('');
                serializePatternRows(false);
            }
        });

        form.addEventListener('submit', function (event) {
            refreshConditionalFields();
            var patternValid = serializePatternRows(true);
            if (!patternValid || !form.checkValidity()) {
                event.preventDefault();
                if (patternValid) { form.reportValidity(); }
            }
        });

        refreshConditionalFields();
        serializePatternRows(false);
    }

    function postAjax(action, extra) {
        var endpoint = root.getAttribute(action === 'refresh_balance' ? 'data-balance-endpoint' : 'data-delivery-endpoint') || root.getAttribute('data-module-url') || window.location.href;
        var body = new URLSearchParams();
        body.set('otp_login_pro_admin_action', action);
        body.set('otp_login_pro_admin_csrf', root.getAttribute('data-admin-csrf') || '');
        body.set('otp_login_pro_ajax', '1');
        Object.keys(extra || {}).forEach(function (key) { body.set(key, extra[key]); });
        return fetch(endpoint, {
            method: 'POST', credentials: 'same-origin',
            headers: {'Content-Type':'application/x-www-form-urlencoded; charset=UTF-8','X-Requested-With':'XMLHttpRequest'},
            body: body.toString()
        }).then(function (response) {
            return response.json().then(function (data) {
                if (!response.ok || !data.ok) { throw new Error(data && data.message ? data.message : 'Request failed'); }
                return data;
            });
        });
    }

    function refreshBalance(button) {
        if (!button || button.disabled || button.classList.contains('is-loading')) { return; }
        var state = root.querySelector('[data-otp_login_pro-balance-state]');
        var valueNode = root.querySelector('[data-otp_login_pro-balance-value]');
        var unitNode = root.querySelector('[data-otp_login_pro-balance-unit]');
        var updatedNode = root.querySelector('[data-otp_login_pro-balance-updated]');
        button.classList.add('is-loading'); button.disabled = true; button.setAttribute('aria-busy','true');
        postAjax('refresh_balance').then(function (data) {
            if (valueNode) { valueNode.textContent = data.value || '—'; }
            if (unitNode) { unitNode.textContent = data.unit || ''; }
            if (updatedNode) { updatedNode.textContent = data.updated_label || data.updated_at || ''; }
            if (state) { state.textContent = data.message || root.getAttribute('data-refresh-success') || ''; state.classList.remove('is-error'); state.classList.add('is-success'); }
        }).catch(function (error) {
            if (state) { state.textContent = error.message || root.getAttribute('data-refresh-failed') || ''; state.classList.remove('is-success'); state.classList.add('is-error'); }
        }).finally(function () { button.classList.remove('is-loading'); button.disabled = false; button.removeAttribute('aria-busy'); });
    }

    function refreshDelivery(button) {
        if (!button || button.disabled || button.classList.contains('is-loading')) { return; }
        var row = button.closest('[data-message-row]');
        if (!row) { return; }
        var badge = row.querySelector('[data-delivery-badge]');
        var checked = row.querySelector('[data-delivery-checked]');
        var messageId = button.getAttribute('data-message-id') || '';
        var detailRow = root.querySelector('[data-message-details="' + messageId + '"]');
        var providerLabel = detailRow ? detailRow.querySelector('[data-delivery-provider-label]') : null;
        button.classList.add('is-loading'); button.disabled = true; button.setAttribute('aria-busy','true');
        postAjax('check_delivery', {message_id: messageId}).then(function (data) {
            if (badge) {
                badge.textContent = data.status_label || data.provider_label || '';
                badge.classList.remove('is-success','is-failure','is-warning','is-muted');
                if (data.status === 'delivered') { badge.classList.add('is-success'); }
                else if (['not_delivered','blacklisted','cancelled'].indexOf(data.status) !== -1) { badge.classList.add('is-failure'); }
                else if (['queued','scheduled','sent_to_operator','operator_received','pending'].indexOf(data.status) !== -1) { badge.classList.add('is-warning'); }
                else { badge.classList.add('is-muted'); }
            }
            if (checked) { checked.textContent = data.checked_label || data.checked_at || ''; }
            if (providerLabel && data.provider_label) { providerLabel.textContent = data.provider_label; }
        }).catch(function (error) {
            window.alert(error.message || root.getAttribute('data-delivery-failed') || 'Unable to update delivery status.');
        }).finally(function () { button.classList.remove('is-loading'); button.disabled = false; button.removeAttribute('aria-busy'); });
    }

    if (form) {
        form.addEventListener('invalid', function (event) {
            var details = event.target && event.target.closest ? event.target.closest('details') : null;
            if (details) { details.open = true; }
        }, true);
    }

    root.addEventListener('click', function (event) {
        var add = event.target.closest('[data-pattern-add]');
        if (add) { event.preventDefault(); addPatternRow(); return; }

        var remove = event.target.closest('[data-pattern-remove]');
        if (remove) {
            event.preventDefault();
            var row = remove.closest('[data-pattern-row]');
            var rows = patternRows();
            if (row && rows.length > 1) { row.parentNode.removeChild(row); }
            else if (row) { Array.prototype.forEach.call(row.querySelectorAll('input'), function (i) { i.value=''; i.setCustomValidity(''); }); }
            serializePatternRows(false);
            return;
        }

        var balance = event.target.closest('[data-otp_login_pro-balance-refresh]');
        if (balance) { event.preventDefault(); refreshBalance(balance); return; }

        var delivery = event.target.closest('[data-delivery-refresh]');
        if (delivery) { event.preventDefault(); refreshDelivery(delivery); return; }

        var details = event.target.closest('[data-message-details-toggle]');
        if (details) {
            event.preventDefault();
            var id = details.getAttribute('data-message-details-toggle');
            var detailRow = root.querySelector('[data-message-details="' + id + '"]');
            if (detailRow) { detailRow.hidden = !detailRow.hidden; details.setAttribute('aria-expanded', detailRow.hidden ? 'false' : 'true'); }
        }
    });
})();
