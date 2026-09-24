<?php
namespace OtpLoginPro\WhmcsOtp\Support;

if (!defined('WHMCS')) {
    http_response_code(403);
    exit;
}

/**
 * Immutable product metadata shared by runtime, diagnostics, and release UI.
 */
final class Product
{
    const MODULE_ID = 'otp_login_pro';
    const VERSION = '1.2.0';
    const NAME_EN = 'SMS OTP Login Pro for WHMCS';
    const NAME_FA = 'ورود پیامکی حرفه‌ای WHMCS';
    const AUTHOR = 'Arsam Net';
    const SUPPORT_EMAIL = 'support@arsamnet.com';
    const ADMIN_FONT_STYLESHEET = 'https://cdn.jsdelivr.net/gh/rastikerdar/vazirmatn@v33.003/Vazirmatn-font-face.css';
    const ASSET_VERSION = '1.2.0-20260924';
    const REPOSITORY_URL = 'https://github.com/Arsamnet/sms-otp-login-pro-whmcs';
    const UPDATE_MANIFEST_URL = 'https://raw.githubusercontent.com/Arsamnet/sms-otp-login-pro-whmcs/main/updates/stable.json';
    const CHANGELOG_URL = 'https://github.com/Arsamnet/sms-otp-login-pro-whmcs/blob/main/CHANGELOG.md';
    const DEVELOPER_DOMAIN = 'arsamnet.com';
}
