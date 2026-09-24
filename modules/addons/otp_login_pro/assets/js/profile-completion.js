/**
 * Keeps WHMCS-required temporary registration values out of the profile form.
 * It runs only for accounts that SMS OTP Login Pro has marked as pending.
 */
(function () {
    'use strict';
    var config = window.otpLoginProProfileConfig || null;
    if (!config || !config.pending) { return; }

    function byName(name) {
        return document.querySelector('[name="' + name.replace(/"/g, '\\"') + '"]');
    }
    function clearIf(input, predicate) {
        if (!input) { return; }
        var value = String(input.value || '');
        if (predicate(value)) {
            input.value = '';
            input.setAttribute('value', '');
        }
    }
    function markLtr(input) {
        if (!input) { return; }
        input.setAttribute('dir', 'ltr');
        input.style.direction = 'ltr';
        input.style.textAlign = 'left';
    }

    clearIf(byName('firstname'), function (value) { return value.trim().toLowerCase() === 'otp'; });
    clearIf(byName('lastname'), function (value) { return value.trim().toLowerCase() === 'user'; });
    clearIf(byName('email'), function (value) { return /@otp\.invalid$/i.test(value.trim()); });

    var phone = byName('phonenumber');
    if (config.mobileSource === 'custom_field') {
        // The standard phone number is only a WHMCS registration bridge in this
        // configuration; the configured mobile custom field remains populated.
        if (phone) { phone.value = ''; phone.setAttribute('value', ''); }
    } else {
        markLtr(phone);
    }

    if (config.mobileSource === 'custom_field' && config.mobileFieldId) {
        var customMobile = document.querySelector('[name="customfield[' + String(config.mobileFieldId).replace(/[^0-9]/g, '') + ']"]');
        markLtr(customMobile);
    }
})();
