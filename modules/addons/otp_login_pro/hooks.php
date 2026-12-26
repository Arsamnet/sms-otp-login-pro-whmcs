<?php
/**
 * WHMCS hooks for the unified client login UI and administrator dashboard widget.
 *
 * @package OtpLoginPro\WhmcsOtp
 */

if (!defined('WHMCS')) {
    die('This file cannot be accessed directly.');
}
require_once __DIR__ . '/lib/bootstrap.php';

use OtpLoginPro\WhmcsOtp\Support\AdminAccess;
use OtpLoginPro\WhmcsOtp\Support\Container;
use OtpLoginPro\WhmcsOtp\Support\Csrf;
use OtpLoginPro\WhmcsOtp\Support\Lang;
use OtpLoginPro\WhmcsOtp\Support\ModuleLogger;
use OtpLoginPro\WhmcsOtp\Support\Digits;
use OtpLoginPro\WhmcsOtp\Support\Product;
use OtpLoginPro\WhmcsOtp\Support\Installer;
use OtpLoginPro\WhmcsOtp\Support\Input;
use WHMCS\Database\Capsule;

/**
 * Mark the native WHMCS login page for progressive enhancement.
 *
 * The original WHMCS password form remains the source of truth and is never
 * rewritten on disk. JavaScript moves that native form into the password tab
 * and builds the OTP tab by cloning the active theme's card/input classes.
 */
add_hook('ClientAreaPageLogin', 1, function ($vars) {
    try {
        if (!headers_sent()) {
            header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
            header('Pragma: no-cache');
            header('Expires: 0');
            header('X-Content-Type-Options: nosniff');
            header('Referrer-Policy: no-referrer');
        }
        $settings = Container::settings();
        if ($settings->get('enabled','0') !== '1') {
            return array();
        }

        $systemUrl = rtrim((string) Capsule::table('tblconfiguration')->where('setting','SystemURL')->value('value'), '/');
        $themeName = (string) Capsule::table('tblconfiguration')->where('setting','Template')->value('value');
        if ($themeName === '') {
            $themeName = 'default';
        }
        $passwordError = !empty($vars['incorrect']);
        $defaultMethod = (string) $settings->get('default_login_method','otp');
        if (!in_array($defaultMethod, array('otp','password'), true)) {
            $defaultMethod = 'otp';
        }
        if ($passwordError) {
            $defaultMethod = 'password';
        }

        $GLOBALS['otp_login_pro_unified_login'] = array(
            'system_url'=>$systemUrl,
            'theme_name'=>$themeName,
            'theme_auto_adapt'=>$settings->get('theme_auto_adapt','1') === '1',
            'default_method'=>$defaultMethod,
            'password_error'=>$passwordError,
        );

        ModuleLogger::event('auth.login_page.render', array(
            'theme'=>$themeName,
            'default_method'=>$defaultMethod,
        ), array(
            'result'=>'unified_login_enabled',
            'password_error'=>$passwordError ? '1' : '0',
        ));
        return array();
    } catch (\Exception $e) {
        ModuleLogger::event('auth.login_page.exception', array(), array(
            'result'=>'fail_open',
            'message'=>$e->getMessage(),
        ));
        return array();
    } catch (\Throwable $e) {
        ModuleLogger::event('auth.login_page.throwable', array(), array(
            'result'=>'fail_open',
            'message'=>$e->getMessage(),
        ));
        return array();
    }
});

/**
 * Load only the small compatibility stylesheet on the WHMCS login page.
 */
add_hook('ClientAreaHeadOutput', 1, function ($vars) {
    if (empty($GLOBALS['otp_login_pro_unified_login'])) {
        return '';
    }
    $cfg = $GLOBALS['otp_login_pro_unified_login'];
    $url = rtrim((string) $cfg['system_url'], '/') . '/modules/addons/otp_login_pro/assets/css/login.css?v=' . Product::ASSET_VERSION;
    return '<link rel="stylesheet" href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">';
});

/**
 * Bootstrap the unified OTP/password UI after the native login markup exists.
 */
add_hook('ClientAreaFooterOutput', 1, function ($vars) {
    if (empty($GLOBALS['otp_login_pro_unified_login'])) {
        return '';
    }

    $cfg = $GLOBALS['otp_login_pro_unified_login'];
    $systemUrl = rtrim((string) $cfg['system_url'], '/');
    $lang = Lang::all();
    $settings = Container::settings();
    $payload = array(
        'moduleUrl'=>$systemUrl . '/index.php?m=otp_login_pro',
        'csrf'=>Csrf::token(),
        'otpLength'=>max(6, min(8, (int) $settings->get('otp_length','6'))),
        'defaultMethod'=>(string) $cfg['default_method'],
        'passwordError'=>!empty($cfg['password_error']),
        'themeAutoAdapt'=>!empty($cfg['theme_auto_adapt']),
        'themeName'=>(string) $cfg['theme_name'],
        'isRtl'=>Lang::isRtl(),
        'labels'=>array(
            'title'=>isset($lang['login_heading']) ? $lang['login_heading'] : 'Sign in',
            'intro'=>isset($lang['login_intro']) ? $lang['login_intro'] : '',
            'tabOtp'=>isset($lang['login_tab_otp']) ? $lang['login_tab_otp'] : 'SMS code',
            'tabPassword'=>isset($lang['login_tab_password']) ? $lang['login_tab_password'] : 'Email & password',
            'mobile'=>isset($lang['registered_mobile']) ? $lang['registered_mobile'] : 'Mobile number',
            'mobilePlaceholder'=>isset($lang['mobile_placeholder']) ? $lang['mobile_placeholder'] : '0912xxxxxxx',
            'requestCode'=>isset($lang['request_code']) ? $lang['request_code'] : 'Send code',
            'verificationCode'=>isset($lang['verification_code']) ? $lang['verification_code'] : 'Verification code',
            'verifyLogin'=>isset($lang['verify_login']) ? $lang['verify_login'] : 'Verify and sign in',
            'changeMobile'=>isset($lang['change_mobile']) ? $lang['change_mobile'] : 'Change mobile',
            'resend'=>isset($lang['resend']) ? $lang['resend'] : 'Resend',
            'seconds'=>isset($lang['seconds']) ? $lang['seconds'] : 's',
            'sentTo'=>isset($lang['sent_to']) ? $lang['sent_to'] : 'Code sent to {mobile}',
            'serverError'=>isset($lang['error_server_connection']) ? $lang['error_server_connection'] : 'Connection error.',
            'smsFailed'=>isset($lang['client_sms_failed']) ? $lang['client_sms_failed'] : 'Could not send the code.',
            'verifyFailed'=>isset($lang['client_verify_failed']) ? $lang['client_verify_failed'] : 'Verification failed.',
            'verified'=>isset($lang['client_verified']) ? $lang['client_verified'] : 'Verified.',
            'errorCode'=>isset($lang['error_code_label']) ? $lang['error_code_label'] : 'Error code',
            'timeoutError'=>isset($lang['error_request_timeout']) ? $lang['error_request_timeout'] : 'The server response timed out.',
            'invalidResponse'=>isset($lang['error_invalid_server_response']) ? $lang['error_invalid_server_response'] : 'Invalid server response.',
        ),
    );
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    $src = $systemUrl . '/modules/addons/otp_login_pro/assets/js/login.js?v=' . Product::ASSET_VERSION;
    return '<script>window.otpLoginProConfig=' . $json . ';</script><script src="' . htmlspecialchars($src, ENT_QUOTES, 'UTF-8') . '" defer></script>';
});


/**
 * Load small client-area compatibility styles without changing the active theme.
 * This includes the isolated mobile account-menu trigger and Persian display typography.
 */
add_hook('ClientAreaHeadOutput', 5, function ($vars) {
    try {
        if (Container::settings()->get('enabled','0') !== '1') { return ''; }
        $systemUrl = rtrim((string) Capsule::table('tblconfiguration')->where('setting','SystemURL')->value('value'), '/');
        $url = $systemUrl . '/modules/addons/otp_login_pro/assets/css/client.css?v=' . Product::ASSET_VERSION;
        return '<link rel="stylesheet" href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">';
    } catch (\Exception $e) { return ''; }
    catch (\Throwable $e) { return ''; }
});

/**
 * Mark an automatically-created profile page so temporary WHMCS bridge values
 * can be hidden from the client while the verified mobile remains visible.
 */
add_hook('ClientAreaPageProfile', 1, function ($vars) {
    try {
        $clientId = isset($_SESSION['uid']) ? (int) $_SESSION['uid'] : 0;
        $redirect = isset($_SESSION['otp_login_pro_profile_completed_redirect']) && is_array($_SESSION['otp_login_pro_profile_completed_redirect'])
            ? $_SESSION['otp_login_pro_profile_completed_redirect'] : array();
        if ($redirect) {
            $redirectClientId = isset($redirect['client_id']) ? (int) $redirect['client_id'] : 0;
            $createdAt = isset($redirect['created_at']) ? (int) $redirect['created_at'] : 0;
            unset($_SESSION['otp_login_pro_profile_completed_redirect']);
            if ($clientId > 0 && $redirectClientId === $clientId && $createdAt > 0 && (time() - $createdAt) <= 300 && !Container::profiles()->isPending($clientId)) {
                ModuleLogger::event('auth.profile_completion.redirect', array('client_id'=>$clientId), array('result'=>'dashboard'));
                if (!headers_sent()) {
                    header('Location: clientarea.php', true, 303);
                    exit;
                }
            }
        }
        if ($clientId <= 0 || !Container::profiles()->isPending($clientId)) {
            return array();
        }
        $settings = Container::settings();
        $GLOBALS['otp_login_pro_profile_completion'] = array(
            'pending'=>true,
            'client_id'=>$clientId,
            'mobile_source'=>(string) $settings->get('mobile_source','client_phone'),
            'mobile_field_id'=>(int) $settings->get('mobile_field_id','0'),
        );
        ModuleLogger::event('auth.profile_completion.render', array('client_id'=>$clientId), array('result'=>'pending_form_sanitized'));
    } catch (\Exception $e) {
        ModuleLogger::event('auth.profile_completion.render_exception', array(), array('result'=>'warning','message'=>$e->getMessage()));
    } catch (\Throwable $e) {
        ModuleLogger::event('auth.profile_completion.render_exception', array(), array('result'=>'warning','message'=>$e->getMessage()));
    }
    return array();
});

/**
 * Load the profile-completion helper only for pending OTP-created clients.
 */
add_hook('ClientAreaFooterOutput', 20, function ($vars) {
    if (empty($GLOBALS['otp_login_pro_profile_completion'])) {
        return '';
    }
    $cfg = $GLOBALS['otp_login_pro_profile_completion'];
    $systemUrl = rtrim((string) Capsule::table('tblconfiguration')->where('setting','SystemURL')->value('value'), '/');
    $payload = array(
        'pending'=>true,
        'mobileSource'=>(string) $cfg['mobile_source'],
        'mobileFieldId'=>(int) $cfg['mobile_field_id'],
    );
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    $src = $systemUrl . '/modules/addons/otp_login_pro/assets/js/profile-completion.js?v=' . Product::ASSET_VERSION;
    return '<script>window.otpLoginProProfileConfig=' . $json . ';</script><script src="' . htmlspecialchars($src, ENT_QUOTES, 'UTF-8') . '" defer></script>';
});

/**
 * Complete profiles created by the verified-mobile registration flow.
 *
 * WHMCS fires ClientEdit only after its own profile validation succeeds, so
 * the pending marker is cleared only after a real profile save.
 */
add_hook('ClientEdit', 20, function ($vars) {
    try {
        Container::profileCompletion()->handleClientEdit(is_array($vars) ? $vars : array());
    } catch (\Exception $e) {
        ModuleLogger::event('auth.profile_completion.exception', array(), array(
            'result'=>'warning',
            'message'=>$e->getMessage(),
        ));
    } catch (\Throwable $e) {
        ModuleLogger::event('auth.profile_completion.exception', array(), array(
            'result'=>'warning',
            'message'=>$e->getMessage(),
        ));
    }
});

if (class_exists('\\WHMCS\\Module\\AbstractWidget')) {
    /**
     * Compact provider-credit widget for the WHMCS administrator dashboard.
     *
     * The widget reads only the addon's persisted balance cache. It never calls
     * an external provider while the dashboard is rendering.
     */
    class OtpLoginProOtpBalanceWidget extends \WHMCS\Module\AbstractWidget
    {
        /** @var string */ protected $title = 'SMS OTP Login Pro for WHMCS';

        /** @return string */
        public function getTitle()
        {
            return Lang::t('module_name');
        }
        /** @var string */ protected $description = '';
        /** @var int */ protected $weight = 155;
        /** @var int */ protected $columns = 1;
        /** @var bool */ protected $cache = false;
        /** @var string */ protected $requiredPermission = 'Addon Modules';

        /**
         * Return the localized widget description.
         *
         * @return string
         */
        public function getDescription()
        {
            return Lang::t('widget_description');
        }

        /**
         * Read widget-safe module state from local storage only.
         *
         * @return array<string,mixed>
         */
        public function getData()
        {
            try {
                $settings = Container::settings();
                $provider = (string) $settings->get('provider','');
                $hasKey = $provider !== '' && ((string) $settings->get('api_key_' . $provider, '') !== '' || ($settings->get('api_key','') !== '' && $settings->get('api_key_provider','') === $provider));
                $balanceService = Container::balance();
                $snapshot = $balanceService->snapshot();
                $systemUrl = rtrim((string) Capsule::table('tblconfiguration')->where('setting','SystemURL')->value('value'), '/');
                $updateVersion = '';
                try {
                    $updateManifest = Container::updater()->checkCached();
                    if (!empty($updateManifest['update_available']) && !empty($updateManifest['version'])) {
                        $updateVersion = (string) $updateManifest['version'];
                    }
                } catch (\Exception $e) {} catch (\Throwable $e) {}
                return array(
                    'enabled'=>$settings->get('enabled','0') === '1',
                    'provider'=>$provider,
                    'balance_endpoint'=>$systemUrl . '/modules/addons/otp_login_pro/admin-ajax.php',
                    'has_key'=>$hasKey,
                    'can_refresh'=>$balanceService->canRefresh(),
                    'balance'=>isset($snapshot['result']) ? $snapshot['result'] : null,
                    'updated_at'=>isset($snapshot['updated_at']) ? (string) $snapshot['updated_at'] : '',
                    'checked_at'=>isset($snapshot['checked_at']) ? (string) $snapshot['checked_at'] : '',
                    'last_status'=>isset($snapshot['last_status']) ? (string) $snapshot['last_status'] : '',
                    'update_version'=>$updateVersion,
                );
            } catch (\Exception $e) {
                return array('enabled'=>false,'provider'=>'','has_key'=>false,'can_refresh'=>false,'balance_endpoint'=>'','balance'=>null,'updated_at'=>'','checked_at'=>'','last_status'=>'','update_version'=>'');
            }
        }

        /**
         * Render dashboard widget HTML.
         *
         * @param array<string,mixed> $data Widget data.
         * @return string
         */
        public function generateOutput($data)
        {
            $e = function ($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); };
            $providerLabels = array('ippanel'=>Lang::t('provider_ippanel'),'kavenegar'=>Lang::t('provider_kavenegar'),'generic'=>Lang::t('provider_generic'));
            $provider = isset($providerLabels[$data['provider']]) ? $providerLabels[$data['provider']] : Lang::t('not_selected');
            $status = !empty($data['enabled']) ? Lang::t('status_active') : Lang::t('status_inactive');
            $balanceText = '—';
            $unit = '';
            if (isset($data['provider']) && $data['provider'] === 'farazsms') {
                $provider = Lang::t('provider_farazsms');
            }
            if (!empty($data['balance']) && $data['balance']->success) {
                $balanceText = is_numeric($data['balance']->value)
                    ? number_format((float)$data['balance']->value, 0, '.', ',')
                    : (string) $data['balance']->value;
                $unit = (string) $data['balance']->unit;
            }
            $updated = !empty($data['updated_at'])
                ? Lang::t('balance_last_updated', array('time'=>$data['updated_at']))
                : Lang::t('balance_never_updated');
            if (Lang::isRtl()) {
                $balanceText = Digits::toPersian($balanceText);
                $updated = Digits::toPersian($updated);
            }
            $canRefresh = !empty($data['can_refresh']);
            $state = '';
            if (!$canRefresh) {
                $state = (!empty($data['provider']) && !empty($data['has_key']))
                    ? Lang::t('balance_unavailable')
                    : Lang::t('balance_not_configured');
            } elseif (!empty($data['last_status']) && $data['last_status'] === 'failure'
                && !empty($data['checked_at']) && $data['checked_at'] !== $data['updated_at']) {
                $state = Lang::t('balance_last_check_failed');
            }

            $widgetStyle = Lang::isRtl()
                ? 'font-family:Vazirmatn,Tahoma,Arial,sans-serif;font-feature-settings:"ss01","tnum";'
                : 'font-feature-settings:normal;';
            $updateHtml = '';
            if (!empty($data['update_version'])) {
                $updateHtml = '<a href="addonmodules.php?module=otp_login_pro&tab=updates" style="display:flex;align-items:center;justify-content:space-between;gap:10px;margin:0 0 12px;padding:9px 10px;border:1px solid #f59e0b;border-radius:8px;background:#fffbeb;color:#92400e;text-decoration:none">'
                    .'<span><i class="fas fa-cloud-download-alt" aria-hidden="true" style="margin-inline-end:6px"></i>'.$e(Lang::t('widget_update_available',array('version'=>$data['update_version']))).'</span>'
                    .'<strong>'.$e(Lang::t('widget_update_action')).'</strong></a>';
            }
            return '<div class="widget-content-padded otp_login_pro-widget" dir="'.(Lang::isRtl()?'rtl':'ltr').'" style="'.$widgetStyle.'">'
                .$updateHtml
                .'<div style="display:flex;justify-content:space-between;gap:12px;margin-bottom:10px"><span>'.$e(Lang::t('card_module_status')).'</span><strong>'.$e($status).'</strong></div>'
                .'<div style="display:flex;justify-content:space-between;gap:12px;margin-bottom:10px"><span>'.$e(Lang::t('card_provider')).'</span><strong>'.$e($provider).'</strong></div>'
                .'<div style="display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:6px"><span>'.$e(Lang::t('card_balance')).'</span><span style="display:flex;align-items:center;gap:7px;flex-wrap:wrap;justify-content:flex-end"><strong dir="ltr" data-otp_login_pro-widget-balance>'.$e($balanceText).'</strong><span data-otp_login_pro-widget-unit>'.$e($unit).'</span>'
                .'<button type="button" class="btn btn-default btn-xs otp_login_pro-widget-refresh" data-otp_login_pro-widget-refresh data-endpoint="'.$e(isset($data['balance_endpoint']) ? $data['balance_endpoint'] : '').'" data-csrf="'.$e(Csrf::token()).'" title="'.$e(Lang::t('balance_refresh')).'" aria-label="'.$e(Lang::t('balance_refresh')).'"'.($canRefresh?'':' disabled').'><i class="fas fa-sync-alt otp_login_pro-widget-refresh-icon" aria-hidden="true"></i></button>'
                .'<small style="font-size:10px;color:#667085" data-otp_login_pro-widget-updated>'.$e($updated).'</small></span></div>'
                .'<div style="font-size:11px;margin-bottom:12px" data-otp_login_pro-widget-state>'.$e($state).'</div>'
                .'<a class="btn btn-default btn-sm" href="addonmodules.php?module=otp_login_pro">'.$e(Lang::t('tab_dashboard')).'</a>'
                .'</div>';
        }
    }

    /**
     * Load Vazirmatn for the addon administration UI and dashboard widget only.
     * Client-area typography is intentionally inherited from the active WHMCS theme.
     */
    add_hook('AdminAreaHeadOutput', 1, function ($vars) {
        if (!AdminAccess::canAccess('otp_login_pro')) {
            return '';
        }

        $script = isset($_SERVER['SCRIPT_NAME']) ? basename((string) $_SERVER['SCRIPT_NAME']) : '';
        try { $requestedModule = Input::getString('module', 64, ''); }
        catch (\InvalidArgumentException $e) { $requestedModule = ''; }
        $isAddonPage = $script === 'addonmodules.php' && $requestedModule === Product::MODULE_ID;
        $isAdminHome = $script === '' || $script === 'index.php';

        if (!$isAddonPage && !$isAdminHome) {
            return '';
        }

        return '<link rel="stylesheet" href="'
            . htmlspecialchars(Product::ADMIN_FONT_STYLESHEET, ENT_QUOTES, 'UTF-8')
            . '" referrerpolicy="no-referrer">';
    });

    /**
     * Register the dashboard widget using the native WHMCS widget hook.
     */
    add_hook('AdminHomeWidgets', 1, function () {
        if (!AdminAccess::canAccess('otp_login_pro')) {
            return null;
        }
        return new OtpLoginProOtpBalanceWidget();
    });

    /**
     * Add a tiny event-delegated controller for the manual widget refresh button.
     * No request is made until an administrator clicks the button.
     */
    add_hook('AdminAreaFooterOutput', 1, function ($vars) {
        if (!AdminAccess::canAccess('otp_login_pro')) {
            return '';
        }
        $refreshFailed = json_encode(Lang::t('balance_refresh_failed'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $refreshSuccess = json_encode(Lang::t('balance_refresh_success'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $isRtl = Lang::isRtl() ? 'true' : 'false';
        return '<style>.otp_login_pro-widget-refresh-icon{display:inline-block;font-size:14px;line-height:1;transform-origin:center}.otp_login_pro-widget-refresh.is-loading .otp_login_pro-widget-refresh-icon{animation:otp_login_proWidgetSpin .8s linear infinite}@keyframes otp_login_proWidgetSpin{to{transform:rotate(360deg)}}</style>'
            .'<script>(function(){"use strict";var fa='.$isRtl.';function fd(v){return fa?String(v||"").replace(/[0-9]/g,function(d){return "۰۱۲۳۴۵۶۷۸۹".charAt(parseInt(d,10));}):String(v||"");}if(window.__otp_login_proWidgetRefreshBound){return;}window.__otp_login_proWidgetRefreshBound=true;document.addEventListener("click",function(e){var b=e.target.closest("[data-otp_login_pro-widget-refresh]");if(!b||b.disabled||b.classList.contains("is-loading")){return;}e.preventDefault();var box=b.closest(".otp_login_pro-widget");if(!box){return;}b.disabled=true;b.classList.add("is-loading");var body=new URLSearchParams();body.set("otp_login_pro_admin_action","refresh_balance");body.set("otp_login_pro_admin_csrf",b.getAttribute("data-csrf")||"");body.set("otp_login_pro_ajax","1");fetch(b.getAttribute("data-endpoint"),{method:"POST",credentials:"same-origin",headers:{"Content-Type":"application/x-www-form-urlencoded; charset=UTF-8","X-Requested-With":"XMLHttpRequest"},body:body.toString()}).then(function(r){return r.json().then(function(d){if(!r.ok||!d.ok){throw new Error(d&&d.message?d.message:'.($refreshFailed ?: '""').');}return d;});}).then(function(d){var v=box.querySelector("[data-otp_login_pro-widget-balance]");var u=box.querySelector("[data-otp_login_pro-widget-unit]");var t=box.querySelector("[data-otp_login_pro-widget-updated]");var st=box.querySelector("[data-otp_login_pro-widget-state]");if(v){v.textContent=fd(d.value||"—");}if(u){u.textContent=d.unit||"";}if(t){t.textContent=fd(d.updated_label||d.updated_at||"");}if(st){st.textContent=d.message||'.($refreshSuccess ?: '""').';st.style.color="#15803d";}}).catch(function(err){var st=box.querySelector("[data-otp_login_pro-widget-state]");if(st){st.textContent=err&&err.message?err.message:'.($refreshFailed ?: '""').';st.style.color="#b42318";}}).finally(function(){b.disabled=false;b.classList.remove("is-loading");});});})();</script>';
    });
}


/** Daily cleanup of expired authentication state and bounded security logs. */
add_hook('DailyCronJob', 1, function () {
    try {
        Installer::ensureSchema();
        $challenges = new \OtpLoginPro\WhmcsOtp\Infrastructure\Persistence\ChallengeRepository();
        $audit = new \OtpLoginPro\WhmcsOtp\Infrastructure\Persistence\AuditRepository();
        $limits = new \OtpLoginPro\WhmcsOtp\Infrastructure\Persistence\RateLimiterRepository();
        $challenges->expireElapsed();
        $challenges->cleanup(date('Y-m-d H:i:s', time() - 7 * 86400));
        $audit->cleanup(date('Y-m-d H:i:s', time() - 90 * 86400));
        $limits->cleanup(date('Y-m-d H:i:s', time() - 86400));
        ModuleLogger::event('security.cleanup', array(), array('result'=>'success'));
    } catch (\Exception $e) {
        ModuleLogger::event('security.cleanup', array(), array('result'=>'failure','message'=>$e->getMessage()));
    } catch (\Throwable $e) {
        ModuleLogger::event('security.cleanup', array(), array('result'=>'failure','message'=>$e->getMessage()));
    }
});
