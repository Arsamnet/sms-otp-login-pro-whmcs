<?php
namespace OtpLoginPro\WhmcsOtp\Application;

if (!defined('WHMCS')) {
    http_response_code(403);
    exit;
}

use OtpLoginPro\WhmcsOtp\Domain\SmsMessage;
use OtpLoginPro\WhmcsOtp\Support\Container;
use OtpLoginPro\WhmcsOtp\Support\Csrf;
use OtpLoginPro\WhmcsOtp\Support\Lang;
use OtpLoginPro\WhmcsOtp\Support\ModuleLogger;
use OtpLoginPro\WhmcsOtp\Support\Installer;
use OtpLoginPro\WhmcsOtp\Support\PatternVariables;
use OtpLoginPro\WhmcsOtp\Support\Phone;
use OtpLoginPro\WhmcsOtp\Support\Template;
use OtpLoginPro\WhmcsOtp\Support\Product;
use OtpLoginPro\WhmcsOtp\Support\Input;
use OtpLoginPro\WhmcsOtp\Support\UrlSecurity;
use OtpLoginPro\WhmcsOtp\Support\Digits;
use WHMCS\Database\Capsule;

/**
 * Processes addon administration actions and renders the tabbed management UI.
 */
class AdminController
{
    /** @var array<string,string> */ private $lang = array();
    /** @var string */ private $moduleLink = '';
    /** @var string */ private $assetBase = '';
    /** @var string */ private $systemUrl = '';

    /**
     * Render the addon admin interface.
     *
     * @param array<string,mixed> $vars WHMCS addon variables.
     * @return void
     */
    public function output(array $vars)
    {
        if (!headers_sent()) {
            header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
            header('Pragma: no-cache');
            header('Expires: 0');
            header('X-Content-Type-Options: nosniff');
            header('Referrer-Policy: no-referrer');
        }
        Installer::ensureSchema();
        $this->lang = Lang::all();
        $this->moduleLink = isset($vars['modulelink']) ? (string) $vars['modulelink'] : 'addonmodules.php?module=otp_login_pro';
        $this->systemUrl = rtrim((string) Capsule::table('tblconfiguration')->where('setting','SystemURL')->value('value'), '/');
        $this->assetBase = $this->systemUrl . '/modules/addons/otp_login_pro/assets';
        $settings = Container::settings();
        $notice = '';

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['otp_login_pro_admin_action'])) {
            try { $requestedAction = Input::postString('otp_login_pro_admin_action', 40, ''); } catch (\InvalidArgumentException $e) { $requestedAction = ''; }
            ModuleLogger::event('admin.action.request', array('action'=>$requestedAction,'admin_id'=>isset($_SESSION['adminid'])?(int)$_SESSION['adminid']:0), array('result'=>'received'));
            try { $adminCsrf = Input::postString('otp_login_pro_admin_csrf', 128, ''); } catch (\InvalidArgumentException $e) { $adminCsrf = ''; }
            if (!Csrf::check($adminCsrf)) {
                ModuleLogger::event('admin.csrf.rejected', array('action'=>$requestedAction), array('result'=>'failure'));
                $notice = $this->notice('danger', $this->t('csrf_expired'));
            } else {
                try {
                    $action = $requestedAction;
                    if ($action === 'save') {
                        $this->saveSettings($settings);
                        ModuleLogger::event('admin.settings.saved', array('admin_id'=>isset($_SESSION['adminid'])?(int)$_SESSION['adminid']:0), array('result'=>'success'));
                        $notice = $this->notice('success', $this->t('settings_saved'));
                    } elseif ($action === 'test_sms') {
                        $notice = $this->sendTest($settings);
                    } elseif ($action === 'support_request') {
                        $notice = $this->sendSupportRequest();
                    } elseif ($action === 'clear_archive') {
                        $deleted = Container::messages()->clear();
                        ModuleLogger::event('admin.archive.cleared', array('admin_id'=>isset($_SESSION['adminid'])?(int)$_SESSION['adminid']:0), array('deleted'=>$deleted));
                        $notice = $this->notice('success', Lang::t('archive_clear_success', array('count'=>$deleted)));
                    } elseif ($action === 'clear_history') {
                        $deleted = Container::audit()->clear();
                        ModuleLogger::event('admin.history.cleared', array('admin_id'=>isset($_SESSION['adminid'])?(int)$_SESSION['adminid']:0), array('deleted'=>$deleted));
                        $notice = $this->notice('success', Lang::t('history_clear_success', array('count'=>$deleted)));
                    } elseif ($action === 'update_install') {
                        $result = Container::updater()->installLatest();
                        $notice = $this->notice('success', Lang::t('update_install_success', array('version'=>$result['version'])));
                    } elseif ($action === 'update_rollback') {
                        $backupId = Input::postString('backup_id', 120, '');
                        $result = Container::updater()->rollback($backupId);
                        $notice = $this->notice('success', Lang::t('update_rollback_success', array('version'=>$result['version'])));
                    }
                } catch (\Exception $e) {
                    ModuleLogger::event('admin.action.exception', array('action'=>$requestedAction), array('result'=>'failure','message'=>$e->getMessage()));
                    $notice = $this->notice('danger', $this->adminErrorMessage($e->getMessage()));
                } catch (\Throwable $e) {
                    ModuleLogger::event('admin.action.exception', array('action'=>$requestedAction), array('result'=>'failure','message'=>$e->getMessage()));
                    $notice = $this->notice('danger', $this->adminErrorMessage($e->getMessage()));
                }
            }
        }

        try { $tab = Input::getString('tab', 24, 'dashboard'); } catch (\InvalidArgumentException $e) { $tab='dashboard'; }
        if (!in_array($tab, array('dashboard','settings','archive','security','updates','help'), true)) {
            $tab = 'dashboard';
        }

        $all = $settings->all();
        $fields = Capsule::table('tblcustomfields')->where('type','client')->orderBy('id')->get();

        echo '<link rel="stylesheet" href="'.$this->e($this->assetBase.'/css/admin.css?v='.Product::ASSET_VERSION).'">';
        echo '<div class="otp_login_pro-admin" dir="'.(Lang::isRtl() ? 'rtl' : 'ltr').'"'
            .' data-locale="'.(Lang::isRtl() ? 'fa' : 'en').'"'
            .' data-module-url="'.$this->e($this->moduleLink).'"'
            .' data-balance-endpoint="'.$this->e($this->systemUrl.'/modules/addons/otp_login_pro/admin-ajax.php').'"'
            .' data-admin-csrf="'.$this->e(Csrf::token()).'"'
            .' data-refresh-failed="'.$this->e($this->t('balance_refresh_failed')).'"'
            .' data-refresh-success="'.$this->e($this->t('balance_refresh_success')).'"'
            .' data-last-updated-template="'.$this->e($this->t('balance_last_updated')).'"'
            .' data-never-updated="'.$this->e($this->t('balance_never_updated')).'"'
            .' data-delivery-endpoint="'.$this->e($this->systemUrl.'/modules/addons/otp_login_pro/admin-ajax.php').'"'
            .' data-delivery-failed="'.$this->e($this->t('delivery_status_failed')).'"'
            .' data-delivery-updated="'.$this->e($this->t('delivery_status_updated')).'"'
            .' data-pattern-required="'.$this->e($this->t('validation_pattern_rows')).'"'
            .' data-pattern-otp-required="'.$this->e($this->t('validation_pattern_otp')).'"'
            .' data-pattern-duplicate="'.$this->e($this->t('validation_pattern_duplicate')).'">';
        $this->renderHeader($all);
        $this->renderUpdateNotice();
        echo $notice;
        $this->renderTabs($tab);

        if ($tab === 'settings') {
            $this->renderSettings($all, $fields);
        } elseif ($tab === 'archive') {
            $this->renderArchive();
        } elseif ($tab === 'security') {
            $this->renderSecurity();
        } elseif ($tab === 'updates') {
            $this->renderUpdates();
        } elseif ($tab === 'help') {
            $this->renderHelp();
        } else {
            $this->renderDashboard($all);
        }

        echo '</div>';
        echo '<script src="'.$this->e($this->assetBase.'/js/admin.js?v='.Product::ASSET_VERSION).'" defer></script>';
    }

    /**
     * Format the cached balance timestamp for display.
     *
     * @param string $updatedAt Last successful update timestamp.
     * @return string
     */
    private function balanceUpdatedLabel($updatedAt)
    {
        if ((string) $updatedAt === '') {
            return $this->t('balance_never_updated');
        }
        return Lang::t('balance_last_updated', array('time'=>(string) $updatedAt));
    }

    /**
     * Render the product heading and active status badge.
     *
     * @param array<string,mixed> $settings Settings map.
     * @return void
     */
    private function renderHeader(array $settings)
    {
        $enabled = $this->v($settings, 'enabled', '0') === '1';
        echo '<header class="otp_login_pro-hero">';
        $badge = str_replace('{version}', Product::VERSION, $this->t('addon_badge'));
        echo '<div><div class="otp_login_pro-eyebrow">'.$this->e($badge).'</div>';
        echo '<h2>'.$this->e($this->t('module_name')).'</h2><p>'.$this->e($this->t('module_tagline')).'</p></div>';
        echo '<span class="otp_login_pro-status '.($enabled ? 'is-on' : 'is-off').'">'.
            $this->e($enabled ? $this->t('status_active') : $this->t('status_inactive')).'</span>';
        echo '</header>';
    }

    /** Render a passive cached update notice above every addon page when a newer stable release exists. @return void */
    private function renderUpdateNotice()
    {
        try {
            $manifest = Container::updater()->checkCached();
            if (empty($manifest['update_available']) || empty($manifest['version'])) { return; }
            echo '<a class="otp_login_pro-update-notice" href="'.$this->e($this->url('updates')).'">'
                .$this->faIcon('update','otp_login_pro-ui-icon')
                .'<span><strong>'.$this->e(Lang::t('update_notice_available',array('version'=>$manifest['version']))).'</strong><small>'.$this->e($this->t('update_notice_action')).'</small></span>'
                .'<i class="fas fa-chevron-right otp_login_pro-update-notice__arrow" aria-hidden="true"></i></a>';
        } catch (\Exception $e) {
            return;
        } catch (\Throwable $e) {
            return;
        }
    }

    /**
     * Render horizontally scrollable management tabs.
     *
     * @param string $active Active tab key.
     * @return void
     */
    private function renderTabs($active)
    {
        $tabs = array(
            'dashboard'=>array('tab_dashboard','dashboard'),
            'settings'=>array('tab_settings','settings'),
            'archive'=>array('tab_archive','archive'),
            'security'=>array('tab_security','history'),
            'updates'=>array('tab_updates','update'),
            'help'=>array('tab_help','support'),
        );
        echo '<nav class="otp_login_pro-tabs" aria-label="'.$this->e($this->t('navigation_label')).'"><div class="otp_login_pro-tabs__track">';
        foreach ($tabs as $key=>$item) {
            echo '<a class="otp_login_pro-tab '.($active === $key ? 'is-active' : '').'" href="'.$this->e($this->url($key)).'">'.$this->faIcon($item[1], 'otp_login_pro-ui-icon').$this->e($this->t($item[0])).'</a>';
        }
        echo '</div></nav>';
    }

    /**
     * Render dashboard summary cards, provider balance, tests, and environment details.
     *
     * @param array<string,mixed> $settings Settings map.
     * @return void
     */
    private function renderDashboard(array $settings)
    {
        $stats = Container::messages()->stats();
        $provider = $this->v($settings,'provider','');
        $mode = $this->v($settings,'sms_mode','');
        $hasKey = $provider !== '' && ((string) Container::settings()->get('api_key_' . $provider,'') !== '' || (Container::settings()->get('api_key','') !== '' && Container::settings()->get('api_key_provider','') === $provider));
        $snapshot = Container::balance()->snapshot();
        $balance = isset($snapshot['result']) ? $snapshot['result'] : null;
        $updatedAt = isset($snapshot['updated_at']) ? (string) $snapshot['updated_at'] : '';
        $checkedAt = isset($snapshot['checked_at']) ? (string) $snapshot['checked_at'] : '';
        $lastStatus = isset($snapshot['last_status']) ? (string) $snapshot['last_status'] : '';
        $canRefresh = Container::balance()->canRefresh();

        echo '<div class="otp_login_pro-pagehead"><div><h3>'.$this->e($this->t('dashboard_title')).'</h3><p>'.$this->e($this->t('dashboard_intro')).'</p></div></div>';
        echo '<div class="otp_login_pro-statgrid">';
        $this->statCard($this->t('card_module_status'), $this->v($settings,'enabled','0') === '1' ? $this->t('status_active') : $this->t('status_inactive'), 'shield');
        $this->statCard($this->t('card_provider'), $provider !== '' ? $this->displayProviderLabel($provider) : $this->t('not_selected'), 'gateway');
        $this->statCard($this->t('card_sms_mode'), $mode !== '' ? $this->modeLabel($mode) : $this->t('not_selected'), 'message');
        $this->statCard($this->t('card_today'), (string) $stats['today'], 'today');
        $this->statCard($this->t('card_total'), (string) $stats['total'], 'total');
        $this->statCard($this->t('card_success_rate'), $stats['success_rate'].'%', 'rate');
        echo '</div>';

        echo '<div class="otp_login_pro-dashboardgrid">';
        echo '<section class="otp_login_pro-card otp_login_pro-balance-card">';
        echo '<div class="otp_login_pro-card__head"><div><h4>'.$this->e($this->t('card_balance')).'</h4><p>'.$this->e($provider !== '' ? $this->displayProviderLabel($provider) : $this->t('not_selected')).'</p></div>';
        echo '<div class="otp_login_pro-balance-tools">';
        echo '<span class="otp_login_pro-balance-updated" data-otp_login_pro-balance-updated>'.$this->e($this->balanceUpdatedLabel($updatedAt)).'</span>';
        echo '<button type="button" class="otp_login_pro-refresh-button" data-otp_login_pro-balance-refresh aria-label="'.$this->e($this->t('balance_refresh')).'" title="'.$this->e($this->t('balance_refresh')).'"'.($canRefresh ? '' : ' disabled').'>';
        echo $this->faIcon('refresh', 'otp_login_pro-refresh-icon').'</button></div></div>';
        echo '<div class="otp_login_pro-balance-value"><strong dir="ltr" data-otp_login_pro-balance-value>'.($balance && $balance->success ? $this->e($this->formatBalance($balance->value)) : '—').'</strong><span data-otp_login_pro-balance-unit>'.($balance && $balance->success ? $this->e($balance->unit) : '').'</span></div>';
        echo '<small class="otp_login_pro-note" data-otp_login_pro-balance-state>';
        if (!$canRefresh) {
            echo $this->e(($provider !== '' && $hasKey) ? $this->t('balance_unavailable') : $this->t('balance_not_configured'));
        } elseif (!$balance) {
            echo $this->e($this->t('balance_never_updated'));
        } elseif ($lastStatus === 'failure' && $checkedAt !== '' && $checkedAt !== $updatedAt) {
            echo $this->e($this->t('balance_last_check_failed'));
        }
        echo '</small>';
        echo '</section>';

        echo '<section class="otp_login_pro-card"><div class="otp_login_pro-card__head"><div><h4>'.$this->e($this->t('quick_actions')).'</h4></div></div><div class="otp_login_pro-quickactions">';
        echo '<a class="otp_login_pro-action" href="'.$this->e($this->url('settings')).'">'.$this->faIcon('settings', 'otp_login_pro-ui-icon').''.$this->e($this->t('action_settings')).'</a>';
        echo '<a class="otp_login_pro-action" href="'.$this->e($this->url('archive')).'">'.$this->faIcon('archive', 'otp_login_pro-ui-icon').''.$this->e($this->t('action_archive')).'</a>';
        echo '<a class="otp_login_pro-action" href="'.$this->e($this->url('dashboard').'#otp_login_pro-test').'">'.$this->faIcon('send', 'otp_login_pro-ui-icon').''.$this->e($this->t('action_test_sms')).'</a>';
        echo '</div></section>';
        echo '</div>';

        echo '<div class="otp_login_pro-dashboardgrid">';
        $this->renderEnvironment();
        $this->renderTestForm();
        echo '</div>';
    }

    /**
     * Render full settings form with data attributes used by dynamic JavaScript.
     *
     * @param array<string,mixed> $settings Settings map.
     * @param mixed $fields WHMCS client custom fields.
     * @return void
     */
    private function renderSettings(array $settings, $fields)
    {
        $selectedProvider = $this->v($settings,'provider','');
        $storedKeyProvider = (string) Container::settings()->get('api_key_provider','');
        $secretProviders = array();
        foreach (array('ippanel','kavenegar','generic') as $providerKey) {
            if ((string) Container::settings()->get('api_key_' . $providerKey, '') !== '') {
                $secretProviders[] = $providerKey;
            }
        }
        if (Container::settings()->get('api_key','') !== '' && in_array($storedKeyProvider,array('ippanel','kavenegar','generic'),true) && !in_array($storedKeyProvider,$secretProviders,true)) {
            $secretProviders[] = $storedKeyProvider;
        }
        $hasApiKey = $selectedProvider !== '' && in_array($selectedProvider,$secretProviders,true);
        $patternMap = PatternVariables::decode($this->v($settings,'pattern_variables_json','{"code":"{otp}"}'));
        if (!$patternMap) { $patternMap = array('code'=>'{otp}'); }
        $kavenegarTokens = array(
            'token'=>isset($patternMap['token']) && strpos((string)$patternMap['token'],'{otp}') !== false ? (string)$patternMap['token'] : '{otp}',
            'token2'=>isset($patternMap['token2']) ? (string)$patternMap['token2'] : '',
            'token3'=>isset($patternMap['token3']) ? (string)$patternMap['token3'] : '',
            'token10'=>isset($patternMap['token10']) ? (string)$patternMap['token10'] : '',
            'token20'=>isset($patternMap['token20']) ? (string)$patternMap['token20'] : '',
        );
        if ((string) Container::settings()->get('api_key_farazsms', '') !== '' && !in_array('farazsms', $secretProviders, true)) {
            $secretProviders[] = 'farazsms';
        }
        if (Container::settings()->get('api_key','') !== '' && $storedKeyProvider === 'farazsms' && !in_array('farazsms', $secretProviders, true)) {
            $secretProviders[] = 'farazsms';
        }
        $hasApiKey = $selectedProvider !== '' && in_array($selectedProvider,$secretProviders,true);

        echo '<div class="otp_login_pro-pagehead"><div><h3>'.$this->e($this->t('settings_title')).'</h3><p>'.$this->e($this->t('settings_intro')).'</p></div></div>';
        echo '<div class="otp_login_pro-settings-summary">';
        $this->settingsSummaryItem('settings_summary_mobile', $this->v($settings,'mobile_source','') !== '' ? $this->t('status_configured') : $this->t('status_not_configured'));
        $this->settingsSummaryItem('settings_summary_provider', $selectedProvider !== '' ? $this->displayProviderLabel($selectedProvider) : $this->t('not_selected'));
        $this->settingsSummaryItem('settings_summary_delivery', $this->v($settings,'sms_mode','') !== '' ? $this->modeLabel($this->v($settings,'sms_mode','')) : $this->t('not_selected'));
        echo '</div>';

        echo '<form id="otp_login_pro-settings-form" class="otp_login_pro-settings" method="post" action="'.$this->e($this->url('settings')).'" novalidate>';
        echo '<input type="hidden" name="otp_login_pro_admin_csrf" value="'.$this->e(Csrf::token()).'">';
        echo '<input type="hidden" name="otp_login_pro_admin_action" value="save">';
        echo '<input type="hidden" name="pattern_variables_json" value="'.$this->e(PatternVariables::encode($patternMap)).'" data-pattern-json>';
        echo '<div class="otp_login_pro-settings-layout"><aside class="otp_login_pro-settings-nav"><strong>'.$this->e($this->t('settings_sections')).'</strong><a href="#na-general">'.$this->e($this->t('section_general')).'</a><a href="#na-mobile">'.$this->e($this->t('section_mobile')).'</a><a href="#na-provider">'.$this->e($this->t('section_provider')).'</a><a href="#na-delivery">'.$this->e($this->t('section_delivery')).'</a><a href="#na-security">'.$this->e($this->t('section_security')).'</a></aside><div class="otp_login_pro-settings-main">';

        echo '<section class="otp_login_pro-card otp_login_pro-settings-card" id="na-general"><div class="otp_login_pro-card__head"><div><span class="otp_login_pro-section-index">1</span><h4>'.$this->e($this->t('section_general')).'</h4><p>'.$this->e($this->t('section_general_help')).'</p></div></div>';
        $this->toggle('enabled','enabled_label',$this->v($settings,'enabled','0'),'enabled_help');
        $this->toggle('theme_auto_adapt','theme_auto_adapt',$this->v($settings,'theme_auto_adapt','1'),'theme_auto_adapt_help');
        echo $this->select('default_login_method','default_login_method',array('otp'=>$this->t('login_tab_otp'),'password'=>$this->t('login_tab_password')),$this->v($settings,'default_login_method','otp'));
        echo '</section>';

        echo '<section class="otp_login_pro-card otp_login_pro-settings-card" id="na-mobile"><div class="otp_login_pro-card__head"><div><span class="otp_login_pro-section-index">2</span><h4>'.$this->e($this->t('section_mobile')).'</h4><p>'.$this->e($this->t('section_mobile_help')).'</p></div></div>';
        echo '<div class="otp_login_pro-fieldgrid">';
        echo $this->select('mobile_source','mobile_source',array(''=>$this->t('mobile_source_choose'),'client_phone'=>$this->t('mobile_source_client_phone'),'custom_field'=>$this->t('mobile_source_custom')),$this->v($settings,'mobile_source',''),'data-controller="mobile-source" required');
        echo '<div class="otp_login_pro-conditional" data-show-mobile-source="custom_field">'.$this->customFieldSelect('mobile_field_id','mobile_custom_field',$fields,$this->v($settings,'mobile_field_id','0')).'</div>';
        echo '</div></section>';

        echo '<section class="otp_login_pro-card otp_login_pro-settings-card" id="na-provider"><div class="otp_login_pro-card__head"><div><span class="otp_login_pro-section-index">3</span><h4>'.$this->e($this->t('section_provider')).'</h4><p>'.$this->e($this->t('section_provider_help')).'</p></div></div>';
        echo '<div class="otp_login_pro-fieldgrid">';
        echo $this->select('provider','provider',array(''=>$this->t('provider_choose'),'ippanel'=>$this->t('provider_ippanel'),'kavenegar'=>$this->t('provider_kavenegar'),'generic'=>$this->t('provider_generic')),$selectedProvider,'data-controller="provider" required');
        echo '<div class="otp_login_pro-conditional" data-show-provider="ippanel kavenegar generic">'.$this->field('api_key','api_key','password','',array('autocomplete'=>'new-password','placeholder'=>$this->t('api_key_placeholder'),'data-secret-present'=>$hasApiKey?'1':'0','data-secret-provider'=>$hasApiKey?$selectedProvider:$storedKeyProvider,'data-secret-providers'=>implode(' ',$secretProviders)),$hasApiKey?'api_key_help_saved':'api_key_help_empty').'</div>';
        echo '<div class="otp_login_pro-conditional" data-show-provider="ippanel kavenegar">'.$this->field('sender','sender','text',$this->v($settings,'sender',''),array('dir'=>'ltr'),'sender_help').'</div>';
        echo '</div><div class="otp_login_pro-provider-note otp_login_pro-conditional" data-show-provider="ippanel">'.$this->e($this->t('ippanel_pattern_note')).'</div></section>';

        echo '<section class="otp_login_pro-card otp_login_pro-settings-card otp_login_pro-conditional" id="na-delivery" data-show-provider="ippanel kavenegar generic"><div class="otp_login_pro-card__head"><div><span class="otp_login_pro-section-index">4</span><h4>'.$this->e($this->t('section_delivery')).'</h4><p>'.$this->e($this->t('section_delivery_help')).'</p></div></div>';
        echo $this->select('sms_mode','sms_mode',array(''=>$this->t('sms_mode_choose'),'pattern'=>$this->t('sms_mode_pattern'),'text'=>$this->t('sms_mode_text')),$this->v($settings,'sms_mode',''),'data-controller="sms-mode"');
        echo '<div class="otp_login_pro-conditional otp_login_pro-subsection" data-show-sms-mode="pattern">';
        echo $this->field('pattern_id','pattern_id','text',$this->v($settings,'pattern_id',''),array('dir'=>'ltr'),'pattern_id_help');
        echo '<div class="otp_login_pro-pattern-builder otp_login_pro-conditional" data-show-provider="ippanel generic"><div class="otp_login_pro-pattern-builder__head"><div><strong>'.$this->e($this->t('pattern_variables')).'</strong><small>'.$this->e($this->t('pattern_variables_help')).'</small></div><button type="button" class="btn btn-default btn-sm" data-pattern-add>'.$this->e($this->t('pattern_add_variable')).'</button></div><div data-pattern-rows>';
        foreach ($patternMap as $key=>$value) { $this->renderPatternVariableRow($key,$value); }
        echo '</div></div>';
        echo '<div class="otp_login_pro-kavenegar-tokens otp_login_pro-conditional" data-show-provider="kavenegar"><div class="otp_login_pro-pattern-builder__head"><div><strong>'.$this->e($this->t('kavenegar_tokens_title')).'</strong><small>'.$this->e($this->t('kavenegar_tokens_help')).'</small></div></div><div class="otp_login_pro-kavenegar-token-grid">';
        $this->renderKavenegarTokenField('token',$kavenegarTokens['token'],true);
        $this->renderKavenegarTokenField('token2',$kavenegarTokens['token2'],false);
        $this->renderKavenegarTokenField('token3',$kavenegarTokens['token3'],false);
        $this->renderKavenegarTokenField('token10',$kavenegarTokens['token10'],false);
        $this->renderKavenegarTokenField('token20',$kavenegarTokens['token20'],false);
        echo '</div><small class="otp_login_pro-kavenegar-doc-note">'.$this->e($this->t('kavenegar_tokens_note')).'</small></div></div>';
        echo '<div class="otp_login_pro-conditional otp_login_pro-subsection" data-show-sms-mode="text">';
        $textMessage=$this->v($settings,'text_message',''); if($textMessage===''){$textMessage=$this->t('default_sms_text');}
        echo $this->textarea('text_message','text_message',$textMessage,4,'text_message_help',Lang::isRtl()?'rtl':'ltr');
        echo '</div></section>';

        echo '<section class="otp_login_pro-card otp_login_pro-settings-card" id="na-security"><div class="otp_login_pro-card__head"><div><span class="otp_login_pro-section-index">5</span><h4>'.$this->e($this->t('section_security')).'</h4><p>'.$this->e($this->t('section_security_help')).'</p></div></div><div class="otp_login_pro-numbergrid">';
        echo $this->numberField('otp_length','otp_length',$this->v($settings,'otp_length','6'),6,8);
        echo $this->numberField('otp_ttl_seconds','otp_ttl',$this->v($settings,'otp_ttl_seconds','180'),60,300);
        echo $this->numberField('resend_cooldown_seconds','resend_cooldown',$this->v($settings,'resend_cooldown_seconds','60'),30,600);
        echo $this->numberField('max_verify_attempts','max_verify_attempts',$this->v($settings,'max_verify_attempts','5'),2,5);
        echo $this->numberField('hourly_identity_limit','hourly_identity_limit',$this->v($settings,'hourly_identity_limit','5'),1,10);
        echo $this->numberField('hourly_ip_limit','hourly_ip_limit',$this->v($settings,'hourly_ip_limit','20'),5,60);
        echo '</div></section>';

        echo '<section class="otp_login_pro-card otp_login_pro-settings-card otp_login_pro-conditional" data-show-provider="generic"><details class="otp_login_pro-advanced"><summary>'.$this->e($this->t('section_generic')).'</summary><p>'.$this->e($this->t('section_generic_help')).'</p><div class="otp_login_pro-fieldgrid">';
        echo $this->field('generic_url','generic_url','url',$this->v($settings,'generic_url',''),array('dir'=>'ltr','placeholder'=>'https://api.example.com/send'));
        echo $this->select('generic_method','generic_method',array('POST_JSON'=>'POST JSON','POST_FORM'=>'POST Form'),$this->v($settings,'generic_method','POST_JSON'));
        echo '</div>'.$this->textarea('generic_headers_json','generic_headers',$this->v($settings,'generic_headers_json','{}'),4,'','ltr').$this->textarea('generic_body_template','generic_body',$this->v($settings,'generic_body_template',''),6,'generic_placeholders','ltr');
        echo '<div class="otp_login_pro-fieldgrid">';
        echo $this->field('generic_message_id_path','generic_message_id_path','text',$this->v($settings,'generic_message_id_path',''),array('dir'=>'ltr','placeholder'=>'data.message_id'),'generic_message_id_path_help');
        echo $this->field('generic_status_url','generic_status_url','url',$this->v($settings,'generic_status_url',''),array('dir'=>'ltr','placeholder'=>'https://api.example.com/status/{{message_id}}','data-controller'=>'generic-status'),'generic_status_url_help');
        echo $this->field('generic_status_path','generic_status_path','text',$this->v($settings,'generic_status_path',''),array('dir'=>'ltr','placeholder'=>'data.status','data-controller'=>'generic-status'),'generic_status_path_help');
        echo '</div>'.$this->textarea('generic_status_map_json','generic_status_map',$this->v($settings,'generic_status_map_json','{"delivered":"delivered","failed":"not_delivered"}'),4,'generic_status_map_help','ltr').'<div class="otp_login_pro-fieldgrid">';
        echo $this->field('generic_balance_url','generic_balance_url','url',$this->v($settings,'generic_balance_url',''),array('dir'=>'ltr','placeholder'=>'https://api.example.com/balance','data-controller'=>'generic-balance'));
        echo $this->field('generic_balance_path','generic_balance_path','text',$this->v($settings,'generic_balance_path',''),array('dir'=>'ltr','placeholder'=>'data.balance','data-controller'=>'generic-balance'),'generic_balance_path_help');
        echo $this->field('generic_balance_unit','generic_balance_unit','text',$this->v($settings,'generic_balance_unit',''),array('dir'=>'ltr','placeholder'=>'IRR'));
        echo '</div></details></section>';

        echo '<div class="otp_login_pro-provider-note otp_login_pro-conditional" data-show-provider="farazsms">'.$this->e($this->t('farazsms_pattern_note')).'</div>';
        echo '</div></div><div class="otp_login_pro-formactions"><span>'.$this->e($this->t('save_settings_hint')).'</span><button class="btn btn-primary" type="submit">'.$this->e($this->t('save_settings')).'</button></div></form>';
    }

    /**
     * Render privacy-safe SMS archive with pagination and filters.
     *
     * @return void
     */
    private function renderArchive()
    {
        try { $status=trim(Input::getString('status',32,'')); } catch (\InvalidArgumentException $e) { $status=''; }
        try { $search=trim(Input::getString('q',100,'')); } catch (\InvalidArgumentException $e) { $search=''; }
        if (!in_array($status, array('','success','failure'), true)) { $status = ''; }
        try { $pageRaw=Input::getString('page_no',10,'1'); } catch (\InvalidArgumentException $e) { $pageRaw='1'; }
        $page=max(1,preg_match('/^[0-9]+$/D',$pageRaw)?(int)$pageRaw:1);
        $limit = 25;
        $repo = Container::messages();
        $total = $repo->count($status, $search);
        $pages = max(1, (int) ceil($total / $limit));
        if ($page > $pages) { $page = $pages; }
        $rows = $repo->archive($limit, ($page - 1) * $limit, $status, $search);

        echo '<div class="otp_login_pro-pagehead"><div><h3>'.$this->e($this->t('archive_title')).'</h3><p>'.$this->e($this->t('archive_intro')).'</p></div>'.$this->clearDataForm('clear_archive','archive_clear_button','archive_clear_confirm').'</div>';
        echo '<section class="otp_login_pro-card">';
        echo '<form class="otp_login_pro-filters" method="get">'
            .'<input type="hidden" name="module" value="otp_login_pro"><input type="hidden" name="tab" value="archive">'
            .'<label class="otp_login_pro-filter-search"><span>'.$this->e($this->t('filter_search')).'</span><input type="search" name="q" value="'.$this->e($search).'" placeholder="'.$this->e($this->t('filter_search_placeholder_archive')).'"></label>'
            .'<label><span>'.$this->e($this->t('table_status')).'</span><select name="status"><option value="">'.$this->e($this->t('filter_all_statuses')).'</option><option value="success"'.($status==='success'?' selected':'').'>'.$this->e($this->t('status_success')).'</option><option value="failure"'.($status==='failure'?' selected':'').'>'.$this->e($this->t('status_failure')).'</option></select></label>'
            .'<div class="otp_login_pro-filter-actions"><button class="btn btn-default" type="submit">'.$this->e($this->t('filter_apply')).'</button><a class="btn btn-link" href="'.$this->e($this->url('archive')).'">'.$this->e($this->t('filter_clear')).'</a></div></form>';
        echo '<div class="table-responsive"><table class="table otp_login_pro-table otp_login_pro-message-table"><thead><tr>';
        foreach(array('table_time','table_recipient','table_purpose','table_send_status','table_delivery_status','table_actions') as $key){echo '<th>'.$this->e($this->t($key)).'</th>';}
        echo '</tr></thead><tbody>';
        if (count($rows) === 0) {
            echo '<tr><td colspan="6" class="otp_login_pro-empty">'.$this->e($this->t('archive_empty')).'</td></tr>';
        } else {
            foreach($rows as $r){
                $delivery = !empty($r->delivery_status) ? (string) $r->delivery_status : 'not_checked';
                $deliveryClass = $this->deliveryClass($delivery);
                $canCheck = $r->status === 'success' && !empty($r->provider_message_id);
                echo '<tr data-message-row="'.(int)$r->id.'"><td class="otp_login_pro-nowrap">'.$this->dateTime($r->created_at).'</td><td><strong dir="ltr">'.$this->e($r->mobile_masked ?: '-').'</strong><small>'.($r->client_id?$this->e($this->t('client_prefix').' '.(int)$r->client_id):$this->e($this->t('no_client'))).'</small></td><td>'.$this->e($r->purpose==='test'?$this->t('purpose_test'):$this->t('purpose_otp')).'</td><td><span class="otp_login_pro-pill '.($r->status==='success'?'is-success':'is-failure').'">'.$this->e($r->status==='success'?$this->t('status_success'):$this->t('status_failure')).'</span></td><td><div class="otp_login_pro-delivery-cell"><span class="otp_login_pro-pill '.$deliveryClass.'" data-delivery-badge>'.$this->e($this->t('delivery_'.$delivery)).'</span>'.(!empty($r->delivery_checked_at)?'<small data-delivery-checked>'.$this->e(Lang::t('delivery_checked_at',array('time'=>$r->delivery_checked_at))).'</small>':'<small data-delivery-checked></small>').'</div></td><td><div class="otp_login_pro-row-actions">';
                echo '<button type="button" class="btn btn-default btn-xs" data-message-details-toggle="'.(int)$r->id.'">'.$this->e($this->t('view_details')).'</button>';
                echo '<button type="button" class="otp_login_pro-icon-button" data-delivery-refresh data-message-id="'.(int)$r->id.'" title="'.$this->e($this->t('check_delivery')).'" aria-label="'.$this->e($this->t('check_delivery')).'"'.($canCheck?'':' disabled').'>'.$this->faIcon('refresh').'</button></div></td></tr>';
                echo '<tr class="otp_login_pro-message-details" data-message-details="'.(int)$r->id.'" hidden><td colspan="6"><div class="otp_login_pro-detailgrid">';
                $details=array('table_provider'=>$this->displayProviderLabel($r->provider),'table_mode'=>$this->modeLabel($r->mode),'table_message_id'=>$r->provider_message_id ?: '-','pattern_id'=>$r->pattern_id ?: '-','table_detail'=>$r->detail ?: '-','delivery_provider_status'=>$r->delivery_provider_label ?: '-');
                foreach($details as $label=>$value){echo '<div><span>'.$this->e($this->t($label)).'</span><strong'.($label==='table_message_id'?' dir="ltr"':'').($label==='delivery_provider_status'?' data-delivery-provider-label':'').'>'.$this->e($value).'</strong></div>';}
                echo '</div></td></tr>';
            }
        }
        echo '</tbody></table></div>';
        echo $this->renderPagination('archive', $page, $pages, $total, $limit, array('status'=>$status,'q'=>$search));
        echo '</section>';
    }

    /**
     * Render recent security events.
     *
     * @return void
     */
    private function renderSecurity()
    {
        try { $status=trim(Input::getString('status',32,'')); } catch (\InvalidArgumentException $e) { $status=''; }
        try { $event=trim(Input::getString('event',64,'')); } catch (\InvalidArgumentException $e) { $event=''; }
        try { $search=trim(Input::getString('q',100,'')); } catch (\InvalidArgumentException $e) { $search=''; }
        if (!in_array($status, array('','success','failure','info'), true)) { $status = ''; }
        try { $pageRaw=Input::getString('page_no',10,'1'); } catch (\InvalidArgumentException $e) { $pageRaw='1'; }
        $page=max(1,preg_match('/^[0-9]+$/D',$pageRaw)?(int)$pageRaw:1);
        $limit = 25;
        $repo = Container::audit();
        $events = $repo->eventNames();
        if ($event !== '' && !in_array($event, $events, true)) { $event = ''; }
        $total = $repo->countFiltered($status, $event, $search);
        $pages = max(1, (int) ceil($total / $limit));
        if ($page > $pages) { $page = $pages; }
        $rows = $repo->history($limit, ($page - 1) * $limit, $status, $event, $search);

        echo '<div class="otp_login_pro-pagehead"><div><h3>'.$this->e($this->t('security_title')).'</h3><p>'.$this->e($this->t('security_intro')).'</p></div>'.$this->clearDataForm('clear_history','history_clear_button','history_clear_confirm').'</div>';
        echo '<section class="otp_login_pro-card">';
        echo '<form class="otp_login_pro-filters otp_login_pro-filters--history" method="get"><input type="hidden" name="module" value="otp_login_pro"><input type="hidden" name="tab" value="security">';
        echo '<label class="otp_login_pro-filter-search"><span>'.$this->e($this->t('filter_search')).'</span><input type="search" name="q" value="'.$this->e($search).'" placeholder="'.$this->e($this->t('filter_search_placeholder_history')).'"></label>';
        echo '<label><span>'.$this->e($this->t('table_status')).'</span><select name="status"><option value="">'.$this->e($this->t('filter_all_statuses')).'</option><option value="success"'.($status==='success'?' selected':'').'>'.$this->e($this->t('status_success')).'</option><option value="failure"'.($status==='failure'?' selected':'').'>'.$this->e($this->t('status_failure')).'</option><option value="info"'.($status==='info'?' selected':'').'>'.$this->e($this->t('status_info')).'</option></select></label>';
        echo '<label><span>'.$this->e($this->t('table_event')).'</span><select name="event"><option value="">'.$this->e($this->t('filter_all_events')).'</option>';
        foreach ($events as $eventName) { echo '<option value="'.$this->e($eventName).'"'.($event===$eventName?' selected':'').'>'.$this->e($this->auditEventLabel($eventName)).'</option>'; }
        echo '</select></label><div class="otp_login_pro-filter-actions"><button class="btn btn-default" type="submit">'.$this->e($this->t('filter_apply')).'</button><a class="btn btn-link" href="'.$this->e($this->url('security')).'">'.$this->e($this->t('filter_clear')).'</a></div></form>';
        echo '<div class="table-responsive"><table class="table table-striped otp_login_pro-table"><thead><tr><th>'.$this->e($this->t('table_time')).'</th><th>'.$this->e($this->t('table_event')).'</th><th>'.$this->e($this->t('table_status')).'</th><th>'.$this->e($this->t('table_client')).'</th><th>'.$this->e($this->t('table_detail')).'</th></tr></thead><tbody>';
        if (count($rows) === 0) {
            echo '<tr><td colspan="5" class="otp_login_pro-empty">'.$this->e($this->t('history_empty')).'</td></tr>';
        } else {
            foreach($rows as $r){
                $statusKey = in_array($r->status, array('success','failure','info'), true) ? $r->status : 'info';
                $clientName = trim((string)(isset($r->client_firstname)?$r->client_firstname:'').' '.(string)(isset($r->client_lastname)?$r->client_lastname:''));
                echo '<tr><td>'.$this->dateTime($r->created_at).'</td><td>'.$this->e($this->auditEventLabel($r->event_name)).'</td><td><span class="otp_login_pro-pill is-'.$this->e($statusKey).'">'.$this->e($this->t('status_'.$statusKey)).'</span></td><td>'.$this->e($clientName!==''?$clientName:'—').'</td><td>'.$this->e($this->auditDetailLabel($r->message)).'</td></tr>';
            }
        }
        echo '</tbody></table></div>';
        echo $this->renderPagination('security', $page, $pages, $total, $limit, array('status'=>$status,'event'=>$event,'q'=>$search));
        echo '</section>';
    }

    /** Render the secure public-repository updater and local rollback snapshots. @return void */
    private function renderUpdates()
    {
        $updater = Container::updater();
        $installed = $updater->installedVersion();
        $manifest = null; $error = '';
        try { $manifest = $updater->check(); }
        catch (\Exception $e) { $error = $this->adminErrorMessage($e->getMessage()); }
        catch (\Throwable $e) { $error = $this->adminErrorMessage($e->getMessage()); }

        echo '<div class="otp_login_pro-pagehead"><div><h3>'.$this->e($this->t('updates_title')).'</h3><p>'.$this->e($this->t('updates_intro')).'</p></div></div>';
        echo '<div class="otp_login_pro-update-grid">';
        echo '<section class="otp_login_pro-card"><div class="otp_login_pro-help-title">'.$this->faIcon('update','otp_login_pro-ui-icon').'<h4>'.$this->e($this->t('updates_current_title')).'</h4></div><dl class="otp_login_pro-info">';
        echo '<div><dt>'.$this->e($this->t('about_version')).'</dt><dd dir="ltr">'.$this->e($installed).'</dd></div>';
        echo '<div><dt>'.$this->e($this->t('updates_channel')).'</dt><dd>'.$this->e($this->t('updates_stable')).'</dd></div></dl></section>';
        echo '<section class="otp_login_pro-card"><div class="otp_login_pro-help-title">'.$this->faIcon('repo','otp_login_pro-ui-icon').'<h4>'.$this->e($this->t('updates_source_title')).'</h4></div><p>'.$this->e($this->t('updates_source_help')).'</p><a class="otp_login_pro-external-link" href="'.$this->e(Product::REPOSITORY_URL).'" target="_blank" rel="noopener noreferrer" dir="ltr">'.Product::DEVELOPER_DOMAIN.' / GitHub</a><small class="otp_login_pro-note" dir="ltr">'.$this->e(Product::UPDATE_MANIFEST_URL).'</small></section>';
        echo '</div>';

        echo '<section class="otp_login_pro-card otp_login_pro-update-card"><div class="otp_login_pro-card__head"><div><h4>'.$this->e($this->t('updates_available_title')).'</h4><p>'.$this->e($this->t('updates_available_help')).'</p></div></div>';
        if ($error !== '') {
            echo '<div class="otp_login_pro-inline-state is-warning">'.$this->faIcon('diagnostic','otp_login_pro-ui-icon').'<span>'.$this->e($error).'</span></div>';
        } elseif ($manifest && !empty($manifest['update_available'])) {
            echo '<div class="otp_login_pro-update-release"><div><span>'.$this->e($this->t('updates_new_version')).'</span><strong dir="ltr">'.$this->e($manifest['version']).'</strong>';
            if (!empty($manifest['released_at'])) { echo '<small>'.$this->dateTime($manifest['released_at']).'</small>'; }
            echo '</div>';
            if (!empty($manifest['summary'])) { echo '<p>'.$this->e((string)$manifest['summary']).'</p>'; }
            echo '<form method="post" action="'.$this->e($this->url('updates')).'" data-confirm="'.$this->e($this->t('update_install_confirm')).'" onsubmit="return window.confirm(this.getAttribute(\'data-confirm\'))"><input type="hidden" name="otp_login_pro_admin_csrf" value="'.$this->e(Csrf::token()).'"><input type="hidden" name="otp_login_pro_admin_action" value="update_install"><button class="btn btn-primary" type="submit">'.$this->faIcon('update','otp_login_pro-ui-icon').$this->e($this->t('update_install_button')).'</button></form></div>';
        } else {
            echo '<div class="otp_login_pro-inline-state is-success">'.$this->faIcon('checklist','otp_login_pro-ui-icon').'<span>'.$this->e($this->t('updates_up_to_date')).'</span></div>';
        }
        echo '<p class="otp_login_pro-update-security-note">'.$this->e($this->t('updates_security_note')).'</p></section>';

        $backups = $updater->backups();
        echo '<section class="otp_login_pro-card"><div class="otp_login_pro-card__head"><div><h4>'.$this->e($this->t('rollback_title')).'</h4><p>'.$this->e($this->t('rollback_help')).'</p></div></div>';
        if (!$backups) { echo '<p class="otp_login_pro-empty">'.$this->e($this->t('rollback_empty')).'</p>'; }
        else {
            echo '<div class="table-responsive"><table class="otp_login_pro-table otp_login_pro-backup-table"><thead><tr><th>'.$this->e($this->t('about_version')).'</th><th>'.$this->e($this->t('support_created_at')).'</th><th>'.$this->e($this->t('rollback_reason')).'</th><th>'.$this->e($this->t('table_actions')).'</th></tr></thead><tbody>';
            foreach ($backups as $backup) {
                echo '<tr><td dir="ltr">'.$this->e($backup['version']).'</td><td>'.$this->dateTime($backup['created_at']).'</td><td>'.$this->e($this->t('rollback_reason_'.$backup['reason'])).'</td><td><form method="post" action="'.$this->e($this->url('updates')).'" data-confirm="'.$this->e($this->t('rollback_confirm')).'" onsubmit="return window.confirm(this.getAttribute(\'data-confirm\'))"><input type="hidden" name="otp_login_pro_admin_csrf" value="'.$this->e(Csrf::token()).'"><input type="hidden" name="otp_login_pro_admin_action" value="update_rollback"><input type="hidden" name="backup_id" value="'.$this->e($backup['id']).'"><button type="submit" class="btn btn-default btn-sm">'.$this->faIcon('rollback','otp_login_pro-ui-icon').$this->e($this->t('rollback_button')).'</button></form></td></tr>';
            }
            echo '</tbody></table></div>';
        }
        echo '<p class="otp_login_pro-note">'.$this->e($this->t('rollback_schema_note')).'</p></section>';
    }

    /**
     * Render concise setup guide and product information.
     *
     * @return void
     */
    private function renderHelp()
    {
        $settings = Container::settings();
        $transport = (string) $settings->get('support_mail_transport','smtp');
        if (!in_array($transport,array('smtp','phpmail'),true)) { $transport='smtp'; }
        $mailer = Container::supportMailer();
        try { $provider = $mailer->providerName($transport); if (strtolower(preg_replace('/[^a-z]/i','',$provider)) === 'smtpmail') { $provider = 'SMTP'; } elseif (strtolower($provider) === 'phpmail') { $provider = 'PHP Mail'; } }
        catch (\Exception $e) { $provider = $this->t('not_available'); }
        catch (\Throwable $e) { $provider = $this->t('not_available'); }
        $diagnostics = Container::supportDiagnostics();
        $diagnosticSummary = $diagnostics->summary();
        $moduleLogs = $diagnostics->recentModuleLog(8);

        echo '<div class="otp_login_pro-pagehead"><div><h3>'.$this->e($this->t('help_title')).'</h3><p>'.$this->e($this->t('help_intro')).'</p></div></div>';
        echo '<div class="otp_login_pro-help-summary">';
        echo '<section class="otp_login_pro-card"><div class="otp_login_pro-help-title">'.$this->faIcon('checklist','otp_login_pro-ui-icon').'<h4>'.$this->e($this->t('help_steps_title')).'</h4></div><ol class="otp_login_pro-steps">';
        for($i=1;$i<=5;$i++){ echo '<li>'.$this->e($this->t('help_step_'.$i)).'</li>'; }
        echo '</ol></section>';
        echo '<section class="otp_login_pro-card"><div class="otp_login_pro-help-title">'.$this->faIcon('diagnostic','otp_login_pro-ui-icon').'<h4>'.$this->e($this->t('help_quick_checks_title')).'</h4></div><ul class="otp_login_pro-checklist"><li>'.$this->e($this->t('help_quick_check_1')).'</li><li>'.$this->e($this->t('help_quick_check_2')).'</li><li>'.$this->e($this->t('help_quick_check_3')).'</li></ul></section>';
        echo '</div>';

        echo '<div class="otp_login_pro-help-technical">';
        echo '<section class="otp_login_pro-card otp_login_pro-diagnostics-card"><div class="otp_login_pro-card__head"><div class="otp_login_pro-help-title">'.$this->faIcon('diagnostic','otp_login_pro-ui-icon').'<div><h4>'.$this->e($this->t('diagnostics_title')).'</h4><p>'.$this->e($this->t('diagnostics_help')).'</p></div></div></div>';
        echo '<dl class="otp_login_pro-diagnostics-grid">';
        foreach ($diagnosticSummary as $label=>$value) { echo '<div><dt>'.$this->e($this->diagnosticLabel($label)).'</dt><dd dir="ltr">'.$this->e($value).'</dd></div>'; }
        echo '</dl></section>';

        echo '<section class="otp_login_pro-card otp_login_pro-module-log-card"><div class="otp_login_pro-card__head"><div class="otp_login_pro-help-title">'.$this->faIcon('history','otp_login_pro-ui-icon').'<div><h4>'.$this->e($this->t('module_log_title')).'</h4><p>'.$this->e($this->t('module_log_help')).'</p></div></div><span class="otp_login_pro-log-count">'.count($moduleLogs).' '.$this->e($this->t('module_log_recent_count')).'</span></div>';
        echo '<p class="otp_login_pro-note">'.$this->e($this->t('module_log_path')).'</p>';
        if (!$moduleLogs) { echo '<p class="otp_login_pro-empty">'.$this->e($this->t('diagnostics_no_log')).'</p>'; }
        else { echo '<div class="otp_login_pro-log-list">'; foreach ($moduleLogs as $log) { echo '<div><span>'.$this->dateTime($log['date']).'</span><strong dir="ltr">'.$this->e($log['action']).'</strong><small>'.$this->e($log['response']!==''?$log['response']:'—').'</small></div>'; } echo '</div>'; }
        echo '</section></div>';

        echo '<section class="otp_login_pro-card otp_login_pro-support-card otp_login_pro-support-card--full"><div class="otp_login_pro-card__head"><div class="otp_login_pro-help-title">'.$this->faIcon('ticket','otp_login_pro-ui-icon').'<div><h4>'.$this->e($this->t('support_title')).'</h4><p>'.$this->e($this->t('support_intro')).'</p></div></div></div>';
        echo '<dl class="otp_login_pro-support-meta"><div><dt>'.$this->e($this->t('support_recipient')).'</dt><dd dir="ltr">'.Product::SUPPORT_EMAIL.'</dd></div><div><dt>'.$this->e($this->t('support_mail_provider')).'</dt><dd dir="ltr">'.$this->e($provider).'</dd></div></dl>';
        echo '<form method="post" enctype="multipart/form-data" action="'.$this->e($this->url('help')).'" class="otp_login_pro-support-form"><input type="hidden" name="otp_login_pro_admin_csrf" value="'.$this->e(Csrf::token()).'"><input type="hidden" name="otp_login_pro_admin_action" value="support_request">';
        echo '<div class="otp_login_pro-support-formgrid">';
        echo $this->field('support_subject','support_subject','text','',array('maxlength'=>'180','required'=>'required','placeholder'=>$this->t('support_subject_placeholder')));
        echo $this->select('support_mail_transport','support_mail_transport',array('smtp'=>$this->t('support_transport_smtp'),'phpmail'=>$this->t('support_transport_phpmail')),$transport);
        echo '<label class="otp_login_pro-field otp_login_pro-support-upload"><span>'.$this->e($this->t('support_attachments')).'</span><input type="file" name="support_attachments[]" multiple accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,.txt,.log,.json,.csv,.zip"><small>'.$this->e($this->t('support_attachments_help')).'</small></label>';
        echo '</div>';
        echo '<label class="otp_login_pro-field"><span>'.$this->e($this->t('support_message')).'</span><textarea name="support_message" rows="8" minlength="20" required placeholder="'.$this->e($this->t('support_message_placeholder')).'"></textarea></label>';
        echo '<p class="otp_login_pro-support-tech-note">'.$this->e($this->t('support_technical_info_note')).'</p>';
        echo '<div class="otp_login_pro-support-actions"><button class="btn btn-primary" type="submit">'.$this->faIcon('send','otp_login_pro-ui-icon').$this->e($this->t('support_send')).'</button></div></form>';

        $supportRows = Container::supportRequests()->recent(10);
        echo '<div class="otp_login_pro-support-history"><div class="otp_login_pro-support-history__head"><strong>'.$this->e($this->t('support_history_title')).'</strong><small>'.$this->e($this->t('support_history_help')).'</small></div>';
        if (!$supportRows) { echo '<p class="otp_login_pro-empty">'.$this->e($this->t('support_history_empty')).'</p>'; }
        else {
            echo '<div class="table-responsive"><table class="otp_login_pro-table otp_login_pro-support-table"><thead><tr><th>'.$this->e($this->t('support_reference')).'</th><th>'.$this->e($this->t('support_subject')).'</th><th>'.$this->e($this->t('support_status')).'</th><th>'.$this->e($this->t('support_attachments_short')).'</th><th>'.$this->e($this->t('support_created_at')).'</th></tr></thead><tbody>';
            foreach ($supportRows as $supportRow) {
                $attachmentNames=json_decode((string)$supportRow->attachment_names,true); if(!is_array($attachmentNames)){$attachmentNames=array();}
                $attachmentMeta=isset($supportRow->attachment_meta)?json_decode((string)$supportRow->attachment_meta,true):array(); if(!is_array($attachmentMeta)){$attachmentMeta=array();}
                $statusClass=$supportRow->status==='sent'?'success':($supportRow->status==='failed'?'failure':'info');
                $statusLabel=$supportRow->status==='sent'?$this->t('support_status_sent'):($supportRow->status==='failed'?$this->t('support_status_failed'):$this->t('support_status_pending'));
                echo '<tr><td><code dir="ltr">'.$this->e($supportRow->reference).'</code></td><td>'.$this->e($supportRow->subject).'</td><td><span class="otp_login_pro-pill is-'.$this->e($statusClass).'">'.$this->e($statusLabel).'</span></td><td><div class="otp_login_pro-attachment-list">';
                if ($attachmentMeta) {
                    foreach ($attachmentMeta as $index=>$meta) {
                        $name=isset($meta['name'])?(string)$meta['name']:(isset($attachmentNames[$index])?(string)$attachmentNames[$index]:$this->t('support_attachment'));
                        $url=$this->systemUrl.'/modules/addons/otp_login_pro/admin-ajax.php';
                        echo '<form method="post" action="'.$this->e($url).'" class="otp_login_pro-attachment-download">'
                            .'<input type="hidden" name="otp_login_pro_admin_action" value="support_download">'
                            .'<input type="hidden" name="otp_login_pro_admin_csrf" value="'.$this->e(Csrf::token()).'">'
                            .'<input type="hidden" name="support_download" value="'.(int)$supportRow->id.'">'
                            .'<input type="hidden" name="file" value="'.(int)$index.'">'
                            .'<button type="submit" class="otp_login_pro-attachment-button">'.$this->faIcon('download','otp_login_pro-ui-icon').'<span>'.$this->e($name).'</span></button></form>';
                    }
                } elseif ($attachmentNames) { foreach($attachmentNames as $name){echo '<span class="otp_login_pro-attachment-name">'.$this->e($name).'</span>';} }
                else { echo '—'; }
                echo '</div></td><td>'.$this->dateTime($supportRow->created_at).'</td></tr>';
                if ($supportRow->status==='failed'&&trim((string)$supportRow->error_message)!=='') { echo '<tr class="otp_login_pro-support-error"><td colspan="5"><small>'.$this->e($this->t('support_error_detail')).': '.$this->e($supportRow->error_message).'</small></td></tr>'; }
            }
            echo '</tbody></table></div>';
        }
        echo '</div></section>';

        echo '<section class="otp_login_pro-card otp_login_pro-about-card"><div class="otp_login_pro-help-title">'.$this->faIcon('contact','otp_login_pro-ui-icon').'<h4>'.$this->e($this->t('about_title')).'</h4></div><dl class="otp_login_pro-info"><div><dt>'.$this->e($this->t('about_product')).'</dt><dd>'.$this->e($this->t('module_name')).'</dd></div><div><dt>'.$this->e($this->t('about_version')).'</dt><dd dir="ltr">'.Product::VERSION.'</dd></div><div><dt>'.$this->e($this->t('about_author')).'</dt><dd>'.$this->e($this->t('about_author_value')).'</dd></div><div><dt>'.$this->e($this->t('developer_support_email')).'</dt><dd dir="ltr"><a href="mailto:'.Product::SUPPORT_EMAIL.'">'.Product::SUPPORT_EMAIL.'</a></dd></div><div><dt>'.$this->e($this->t('developer_website')).'</dt><dd dir="ltr"><a href="https://'.Product::DEVELOPER_DOMAIN.'" target="_blank" rel="noopener noreferrer">'.Product::DEVELOPER_DOMAIN.'</a></dd></div><div><dt>'.$this->e($this->t('changelog_label')).'</dt><dd dir="ltr"><a href="'.Product::CHANGELOG_URL.'" target="_blank" rel="noopener noreferrer">CHANGELOG.md</a></dd></div></dl></section>';
    }

    /**
     * Render system compatibility card.
     *
     * @return void
     */
    private function renderEnvironment()
    {
        echo '<section class="otp_login_pro-card"><div class="otp_login_pro-card__head"><div><h4>'.$this->e($this->t('section_environment')).'</h4></div></div><dl class="otp_login_pro-info">';
        $items=array(
            $this->t('environment_php')=>PHP_VERSION,
            $this->t('environment_whmcs')=>$this->whmcsVersion(),
            $this->t('environment_curl')=>function_exists('curl_init')?$this->t('yes'):$this->t('no'),
            $this->t('environment_https')=>stripos($this->systemUrl,'https://')===0?$this->t('yes'):$this->t('no'),
        );
        foreach($items as $label=>$value){echo '<div><dt>'.$this->e($label).'</dt><dd>'.$this->e($value).'</dd></div>';}
        echo '</dl></section>';
    }

    /**
     * Render test SMS form.
     *
     * @return void
     */
    private function renderTestForm()
    {
        echo '<section class="otp_login_pro-card" id="otp_login_pro-test"><div class="otp_login_pro-card__head"><div><h4>'.$this->e($this->t('section_test')).'</h4></div></div>';
        echo '<form method="post" action="'.$this->e($this->url('dashboard')).'"><input type="hidden" name="otp_login_pro_admin_csrf" value="'.$this->e(Csrf::token()).'"><input type="hidden" name="otp_login_pro_admin_action" value="test_sms">';
        echo $this->field('test_mobile','test_mobile','text','',array('dir'=>'ltr','placeholder'=>'0912xxxxxxx','required'=>'required'));
        echo $this->field('test_otp','test_otp','text','123456',array('dir'=>'ltr','required'=>'required'));
        echo '<button class="btn btn-default" type="submit">'.$this->e($this->t('send_test')).'</button></form></section>';
    }

    /**
     * Validate and persist admin settings.
     *
     * @param mixed $repo Settings repository.
     * @return void
     */
    private function saveSettings($repo)
    {
        $previousProvider = (string) $repo->get('provider','');
        $previousBalanceConfig = array(
            'generic_headers_json'=>(string) $repo->get('generic_headers_json',''),
            'generic_balance_url'=>(string) $repo->get('generic_balance_url',''),
            'generic_balance_path'=>(string) $repo->get('generic_balance_path',''),
            'generic_balance_unit'=>(string) $repo->get('generic_balance_unit',''),
        );
        $keys=array(
            'provider','sms_mode','sender','pattern_id','pattern_variables_json','text_message',
            'mobile_source','mobile_field_id','default_login_method',
            'otp_length','otp_ttl_seconds','resend_cooldown_seconds','max_verify_attempts',
            'hourly_identity_limit','hourly_ip_limit','generic_url','generic_method',
            'generic_headers_json','generic_body_template','generic_message_id_path','generic_status_url','generic_status_path','generic_status_map_json','generic_balance_url','generic_balance_path','generic_balance_unit'
        );
        $values=array();
        foreach($keys as $key){$values[$key]=trim(Input::postString($key, $key==='text_message'||strpos($key,'generic_')===0?8192:512, ''));}
        foreach(array('enabled','theme_auto_adapt') as $checkbox){
            if (!isset($_POST[$checkbox])) { $values[$checkbox]='0'; continue; }
            try { $checkboxValue=Input::postString($checkbox,8,''); }
            catch (\InvalidArgumentException $e) { throw new \InvalidArgumentException($this->t('error_invalid_request')); }
            $values[$checkbox]=$checkboxValue==='1'?'1':'0';
        }

        if ($values['provider'] === 'farazsms') {
            $this->saveFarazSmsSettings($repo, $values, $previousProvider);
            return;
        }

        if (!in_array($values['default_login_method'],array('otp','password'),true)) { throw new \InvalidArgumentException($this->t('validation_default_login_method')); }
        if (!in_array($values['mobile_source'],array('client_phone','custom_field'),true)) { throw new \InvalidArgumentException($this->t('validation_mobile_source_required')); }
        if ($values['mobile_source']==='custom_field' && !$this->validClientFieldId($values['mobile_field_id'])) { throw new \InvalidArgumentException($this->t('validation_mobile_field_required')); }
        if (!in_array($values['provider'],array('ippanel','kavenegar','generic'),true)) { throw new \InvalidArgumentException($this->t('validation_provider_required')); }
        $submittedApiKey = trim(Input::postString('api_key', 4096, ''));
        $apiKeyChanged = $submittedApiKey !== '';
        $existingScopedKey = (string) $repo->get('api_key_' . $values['provider'], '');
        $legacyMatchingKey = (string) $repo->get('api_key_provider','') === $values['provider'] ? (string) $repo->get('api_key','') : '';
        if ($submittedApiKey === '' && $existingScopedKey === '' && $legacyMatchingKey === '') { throw new \InvalidArgumentException($this->t('validation_api_key_required')); }
        if (!in_array($values['sms_mode'],array('pattern','text'),true)) { throw new \InvalidArgumentException($this->t('validation_sms_mode_required')); }
        if ($values['provider']==='ippanel' && $values['sender']==='') { throw new \InvalidArgumentException($this->t('validation_sender_required')); }

        if ($values['sms_mode']==='pattern') {
            if ($values['pattern_id']==='') { throw new \InvalidArgumentException($this->t('validation_pattern_id_required')); }
            if ($values['provider']==='kavenegar') {
                // Kavenegar VerifyLookup exposes exactly token, token2, token3,
                // token10 and token20. The primary token is reserved for OTP.
                $pattern = array('token'=>'{otp}');
                foreach (array('token2','token3','token10','token20') as $tokenKey) {
                    $postKey = 'kavenegar_' . $tokenKey;
                    $tokenValue = trim(Input::postString($postKey, 500, ''));
                    if ($tokenValue !== '' && !$this->validKavenegarTemplateToken($tokenKey, $tokenValue)) {
                        throw new \InvalidArgumentException(Lang::t('validation_kavenegar_token', array('token'=>'%' . $tokenKey)));
                    }
                    if ($tokenValue !== '') { $pattern[$tokenKey] = $tokenValue; }
                }
                $values['pattern_variables_json'] = PatternVariables::encode($pattern);
            } else {
                $patternKeys = isset($_POST['pattern_variable_keys']) ? $_POST['pattern_variable_keys'] : null;
                $patternValues = isset($_POST['pattern_variable_values']) ? $_POST['pattern_variable_values'] : null;
                if (PatternVariables::hasDuplicateKeys($patternKeys)) { throw new \InvalidArgumentException($this->t('validation_pattern_duplicate')); }
                $pattern = PatternVariables::fromRows($patternKeys, $patternValues);
                if (!$pattern) { $pattern = PatternVariables::decode($values['pattern_variables_json']); }
                if (!$pattern) { throw new \InvalidArgumentException($this->t('validation_pattern_rows')); }
                if (!PatternVariables::containsOtp($pattern)) { throw new \InvalidArgumentException($this->t('validation_pattern_otp')); }
                $values['pattern_variables_json'] = PatternVariables::encode($pattern);
            }
        }
        if ($values['sms_mode']==='text') {
            if ($values['text_message']==='') { throw new \InvalidArgumentException($this->t('validation_text_required')); }
            if (strpos($values['text_message'],'{otp}')===false) { throw new \InvalidArgumentException($this->t('validation_text_otp')); }
        }

        if ($values['provider']==='generic') {
            if (!$this->validHttpsUrl($values['generic_url'])) { throw new \InvalidArgumentException($this->t('validation_generic_url')); }
            if (!in_array($values['generic_method'],array('POST_JSON','POST_FORM'),true)) { throw new \InvalidArgumentException($this->t('validation_generic_method')); }
            json_decode($values['generic_headers_json'],true);
            if (json_last_error()!==JSON_ERROR_NONE) { throw new \InvalidArgumentException($this->t('validation_generic_headers')); }
            if ($values['generic_body_template']==='') { throw new \InvalidArgumentException($this->t('validation_generic_body')); }
            if ($values['generic_message_id_path']==='') { throw new \InvalidArgumentException($this->t('validation_generic_message_id_path')); }
            $effectiveApiKey=$submittedApiKey!==''?$submittedApiKey:($existingScopedKey!==''?$existingScopedKey:$legacyMatchingKey);
            foreach (array($values['generic_url'],$values['generic_status_url'],$values['generic_balance_url']) as $genericEndpoint) {
                if (strpos($genericEndpoint,'{{api_key}}')!==false
                    || ($effectiveApiKey!=='' && (strpos($genericEndpoint,$effectiveApiKey)!==false || strpos($genericEndpoint,rawurlencode($effectiveApiKey))!==false))) {
                    throw new \InvalidArgumentException($this->t('validation_generic_url_secret'));
                }
            }
            if ($values['generic_status_url']!=='' && !$this->validHttpsTemplateUrl($values['generic_status_url'])) { throw new \InvalidArgumentException($this->t('validation_generic_status_url')); }
            if (($values['generic_status_url']==='') !== ($values['generic_status_path']==='')) { throw new \InvalidArgumentException($this->t('validation_generic_status_pair')); }
            $statusMap=json_decode($values['generic_status_map_json'],true);
            if ($values['generic_status_map_json']!=='' && (!is_array($statusMap) || json_last_error()!==JSON_ERROR_NONE)) { throw new \InvalidArgumentException($this->t('validation_generic_status_map')); }
            if ($values['generic_balance_url']!=='' && !$this->validHttpsUrl($values['generic_balance_url'])) { throw new \InvalidArgumentException($this->t('validation_generic_url')); }
            if (($values['generic_balance_url']==='') !== ($values['generic_balance_path']==='')) { throw new \InvalidArgumentException($this->t('validation_generic_balance_pair')); }
        }

        $ranges=array(
            'otp_length'=>array(6,8,'otp_length'),
            'otp_ttl_seconds'=>array(60,300,'otp_ttl'),
            'resend_cooldown_seconds'=>array(30,600,'resend_cooldown'),
            'max_verify_attempts'=>array(2,5,'max_verify_attempts'),
            'hourly_identity_limit'=>array(1,10,'hourly_identity_limit'),
            'hourly_ip_limit'=>array(5,60,'hourly_ip_limit'),
        );
        foreach($ranges as $key=>$rule){$n=(int)$values[$key]; if($n<$rule[0]||$n>$rule[1]){throw new \InvalidArgumentException(Lang::t('validation_number_range',array('field'=>$this->t($rule[2]))));} $values[$key]=(string)$n;}

        $repo->setMany($values);
        if ($submittedApiKey !== '') {
            $repo->set('api_key_' . $values['provider'],$submittedApiKey,true);
            // Keep legacy/current aliases for compatibility with existing installations.
            $repo->set('api_key',$submittedApiKey,true);
            $repo->set('api_key_provider',$values['provider'],false);
        } elseif ($existingScopedKey === '' && $legacyMatchingKey !== '') {
            // Lazy migration of an existing 0.1.0 provider credential.
            $repo->set('api_key_' . $values['provider'],$legacyMatchingKey,true);
        }
        $balanceConfigChanged = false;
        foreach ($previousBalanceConfig as $key=>$oldValue) {
            if ((string) $oldValue !== (string) $values[$key]) {
                $balanceConfigChanged = true;
                break;
            }
        }
        if ($previousProvider !== $values['provider'] || $apiKeyChanged || $balanceConfigChanged) {
            Container::balance()->invalidate();
        }
    }

    /**
     * Persist Faraz SMS settings without altering the existing provider allowlist.
     *
     * @param mixed $repo Settings repository.
     * @param array<string,string> $values Parsed settings.
     * @param string $previousProvider Previously saved provider key.
     * @return void
     */
    private function saveFarazSmsSettings($repo, array $values, $previousProvider)
    {
        if (!in_array($values['default_login_method'],array('otp','password'),true)) { throw new \InvalidArgumentException($this->t('validation_default_login_method')); }
        if (!in_array($values['mobile_source'],array('client_phone','custom_field'),true)) { throw new \InvalidArgumentException($this->t('validation_mobile_source_required')); }
        if ($values['mobile_source']==='custom_field' && !$this->validClientFieldId($values['mobile_field_id'])) { throw new \InvalidArgumentException($this->t('validation_mobile_field_required')); }
        $submittedApiKey = trim(Input::postString('api_key', 4096, ''));
        $apiKeyChanged = $submittedApiKey !== '';
        $existingScopedKey = (string) $repo->get('api_key_farazsms', '');
        $legacyMatchingKey = (string) $repo->get('api_key_provider','') === 'farazsms' ? (string) $repo->get('api_key','') : '';
        if ($submittedApiKey === '' && $existingScopedKey === '' && $legacyMatchingKey === '') { throw new \InvalidArgumentException($this->t('validation_api_key_required')); }
        if (!in_array($values['sms_mode'],array('pattern','text'),true)) { throw new \InvalidArgumentException($this->t('validation_sms_mode_required')); }
        $values['sender'] = preg_replace('/\s+/', '', $values['sender']);
        if ($values['sender']==='') { throw new \InvalidArgumentException($this->t('validation_farazsms_line_required')); }
        if (!preg_match('/^[0-9]+$/D', $values['sender'])) { throw new \InvalidArgumentException($this->t('validation_farazsms_line_invalid')); }
        if ($values['sms_mode']==='pattern') {
            if ($values['pattern_id']==='') { throw new \InvalidArgumentException($this->t('validation_pattern_id_required')); }
            $patternKeys = isset($_POST['pattern_variable_keys']) ? $_POST['pattern_variable_keys'] : null;
            $patternValues = isset($_POST['pattern_variable_values']) ? $_POST['pattern_variable_values'] : null;
            if (PatternVariables::hasDuplicateKeys($patternKeys)) { throw new \InvalidArgumentException($this->t('validation_pattern_duplicate')); }
            $pattern = PatternVariables::fromRows($patternKeys, $patternValues);
            if (!$pattern) { $pattern = PatternVariables::decode($values['pattern_variables_json']); }
            if (!$pattern) { throw new \InvalidArgumentException($this->t('validation_pattern_rows')); }
            if (!PatternVariables::containsOtp($pattern)) { throw new \InvalidArgumentException($this->t('validation_pattern_otp')); }
            $values['pattern_variables_json'] = PatternVariables::encode($pattern);
        }
        if ($values['sms_mode']==='text') {
            if ($values['text_message']==='') { throw new \InvalidArgumentException($this->t('validation_text_required')); }
            if (strpos($values['text_message'],'{otp}')===false) { throw new \InvalidArgumentException($this->t('validation_text_otp')); }
        }
        $ranges=array(
            'otp_length'=>array(6,8,'otp_length'),
            'otp_ttl_seconds'=>array(60,300,'otp_ttl'),
            'resend_cooldown_seconds'=>array(30,600,'resend_cooldown'),
            'max_verify_attempts'=>array(2,5,'max_verify_attempts'),
            'hourly_identity_limit'=>array(1,10,'hourly_identity_limit'),
            'hourly_ip_limit'=>array(5,60,'hourly_ip_limit'),
        );
        foreach($ranges as $key=>$rule){$n=(int)$values[$key]; if($n<$rule[0]||$n>$rule[1]){throw new \InvalidArgumentException(Lang::t('validation_number_range',array('field'=>$this->t($rule[2]))));} $values[$key]=(string)$n;}
        $repo->setMany($values);
        if ($submittedApiKey !== '') {
            $repo->set('api_key_farazsms',$submittedApiKey,true);
            $repo->set('api_key',$submittedApiKey,true);
            $repo->set('api_key_provider','farazsms',false);
        } elseif ($existingScopedKey === '' && $legacyMatchingKey !== '') {
            $repo->set('api_key_farazsms',$legacyMatchingKey,true);
        }
        if ($previousProvider !== 'farazsms' || $apiKeyChanged) {
            Container::balance()->invalidate();
        }
    }

    /**
     * Send and archive an administrator test SMS.
     *
     * @param mixed $settings Settings repository.
     * @return string
     */
    private function sendTest($settings)
    {
        try { $mobile=Phone::normalizeIranMobile(Input::postString('test_mobile',64,'')); } catch (\InvalidArgumentException $e) { $mobile=''; }
        if($mobile===''){return $this->notice('danger',$this->t('test_mobile_invalid'));}
        try { $otp=Digits::normalizeOtp(Input::postString('test_otp',32,'123456'),6,8); } catch (\InvalidArgumentException $e) { $otp=''; }
        if($otp===''){$otp='123456';}
        $context=array('otp'=>$otp,'mobile'=>Phone::mask($mobile),'client_id'=>'1','firstname'=>$this->t('test_context_firstname'),'lastname'=>$this->t('test_context_lastname'));
        $map=PatternVariables::decode($settings->get('pattern_variables_json','{"code":"{otp}"}')); if(!$map){$map=array('code'=>'{otp}');}
        foreach($map as $k=>$v){$map[$k]=Template::render($v,$context);}
        $testTextTemplate=(string)$settings->get('text_message',''); if($testTextTemplate===''){$testTextTemplate=$this->t('default_sms_text');}
        $text=Template::render($testTextTemplate,$context);
        $msg=new SmsMessage($mobile,$settings->get('sms_mode','pattern'),$text,$settings->get('pattern_id',''),$map,$settings->get('sender',''),$otp);
        try {
            $provider=Container::providers()->make();
            $result=$provider->send($msg);
            $providerKey=$provider->key();
        } catch(\Exception $e) {
            $result=null; $providerKey=$settings->get('provider','');
            ModuleLogger::event('provider.exception', array(
                'provider' => $providerKey,
                'operation' => 'test_sms',
                'mobile' => $mobile,
            ), array('exception_class'=>get_class($e),'message'=>$e->getMessage()), array('otp'=>$otp,'mobile'=>$mobile));
        }
        Container::messages()->log(array(
            'client_id'=>null,'mobile_masked'=>Phone::mask($mobile),'provider'=>$providerKey,
            'mode'=>$settings->get('sms_mode',''),'purpose'=>'test','status'=>($result&&$result->success)?'success':'failure',
            'pattern_id'=>$settings->get('sms_mode','')==='pattern'?$settings->get('pattern_id',''):'',
            'provider_message_id'=>$result?$result->providerMessageId:'','detail'=>$result?$this->sanitizeProviderDetail($result->message):'provider_exception',
        ));
        return ($result&&$result->success)?$this->notice('success',$this->t('test_success')):$this->notice('danger',$this->t('test_failed'));
    }

    /**
     * Send a support request through the currently configured WHMCS Mail Provider.
     *
     * @return string
     */
    private function sendSupportRequest()
    {
        try {
            $subject=trim(Input::postString('support_subject',191,''));
            $message=trim(Input::postString('support_message',20000,''));
            $transport=Input::postString('support_mail_transport',16,'smtp');
        } catch (\InvalidArgumentException $e) { return $this->notice('danger',$this->t('error_invalid_request')); }
        if (!in_array($transport,array('smtp','phpmail'),true)) { $transport='smtp'; }
        if ($subject==='') { return $this->notice('danger',$this->t('support_validation_subject')); }
        $messageLength=function_exists('mb_strlen')?mb_strlen($message,'UTF-8'):strlen($message);
        if ($messageLength<20) { return $this->notice('danger',$this->t('support_validation_message')); }

        $mailer=Container::supportMailer();
        try { $attachments=$mailer->prepareAttachments(isset($_FILES['support_attachments'])?$_FILES['support_attachments']:null); }
        catch (\RuntimeException $e) {
            $map=array('SUPPORT_ATTACHMENT_UPLOAD_ERROR'=>'support_attachment_upload_error','SUPPORT_ATTACHMENT_COUNT'=>'support_attachment_count_error','SUPPORT_ATTACHMENT_INVALID'=>'support_attachment_invalid_error','SUPPORT_ATTACHMENT_SIZE'=>'support_attachment_size_error','SUPPORT_ATTACHMENT_TOTAL_SIZE'=>'support_attachment_total_size_error','SUPPORT_ATTACHMENT_TYPE'=>'support_attachment_type_error','SUPPORT_ATTACHMENT_SENSITIVE'=>'support_attachment_sensitive_error');
            $key=isset($map[$e->getMessage()])?$map[$e->getMessage()]:'support_attachment_invalid_error';
            return $this->notice('danger',$this->t($key));
        }

        try { $provider=$mailer->providerName($transport); }
        catch (\RuntimeException $e) {
            if ($e->getMessage()==='SUPPORT_SMTP_NOT_CONFIGURED') { return $this->notice('danger',$this->t('support_smtp_not_configured')); }
            return $this->notice('danger',$this->t('support_mail_config_unavailable'));
        }
        catch (\Throwable $e) { return $this->notice('danger',$this->t('support_mail_config_unavailable')); }

        $reference=$mailer->generateReference();
        try { $attachmentMeta=Container::supportStorage()->archive($reference,$attachments); }
        catch (\RuntimeException $e) { return $this->notice('danger',$this->t('support_attachment_storage_error')); }
        $attachmentNames=array(); foreach($attachments as $attachment){if(!empty($attachment['name'])){$attachmentNames[]=(string)$attachment['name'];}}
        Container::settings()->set('support_mail_transport',$transport,false);
        $admin=$mailer->administratorInfo();
        $requestId=Container::supportRequests()->create(array(
            'reference'=>$reference,'admin_id'=>(int)$admin['id'],'admin_email'=>'','subject'=>$subject,'status'=>'pending','provider'=>$provider,
            'attachment_names'=>$attachmentNames,'attachment_meta'=>$attachmentMeta,
        ));

        $diagnostics=Container::supportDiagnostics();
        $context=$diagnostics->summary();
        $context['Recent Module Log']=$diagnostics->recentModuleLogText();
        try {
            $mailer->send($subject,$message,$context,$attachments,$reference,$transport);
            Container::supportRequests()->markSent($requestId);
            return $this->notice('success',Lang::t('support_success',array('reference'=>$reference)));
        } catch (\Exception $e) {
            Container::supportRequests()->markFailed($requestId,$e->getMessage());
            ModuleLogger::event('admin.support.ui_error',array('reference'=>$reference),array('message'=>$e->getMessage()));
            return $this->notice('danger',Lang::t('support_failed_with_reference',array('reference'=>$reference)));
        } catch (\Throwable $e) {
            Container::supportRequests()->markFailed($requestId,$e->getMessage());
            ModuleLogger::event('admin.support.ui_error',array('reference'=>$reference),array('message'=>$e->getMessage()));
            return $this->notice('danger',Lang::t('support_failed_with_reference',array('reference'=>$reference)));
        }
    }

    /** @param string $label @return string */
    private function diagnosticLabel($label)
    {
        $map=array(
            'Product'=>'diagnostic_product','Addon Version'=>'diagnostic_addon_version','WHMCS Version'=>'diagnostic_whmcs_version','PHP Version'=>'diagnostic_php_version',
            'PHP SAPI'=>'diagnostic_php_sapi','Operating System'=>'diagnostic_os','Database Version'=>'diagnostic_database','cURL'=>'diagnostic_curl','OpenSSL'=>'diagnostic_openssl',
            'ZipArchive'=>'diagnostic_zip','System URL'=>'diagnostic_system_url','Addon Enabled'=>'diagnostic_enabled','SMS Provider'=>'diagnostic_sms_provider','SMS Mode'=>'diagnostic_sms_mode',
            'Support Mail Transport'=>'diagnostic_mail_transport','Update Channel'=>'diagnostic_update_channel','Addon Directory Writable'=>'diagnostic_addon_writable','PHP Memory Limit'=>'diagnostic_memory_limit','Upload Max Filesize'=>'diagnostic_upload_max','Generated At'=>'diagnostic_generated_at',
        );
        return isset($map[$label])?$this->t($map[$label]):(string)$label;
    }

    /** @param string $action @param string $labelKey @param string $confirmKey @return string */
    private function clearDataForm($action,$labelKey,$confirmKey)
    {
        $tab=$action==='clear_archive'?'archive':'security';
        return '<form class="otp_login_pro-clear-form" method="post" action="'.$this->e($this->url($tab)).'" data-confirm="'.$this->e($this->t($confirmKey)).'" onsubmit="return window.confirm(this.getAttribute(\'data-confirm\'))"><input type="hidden" name="otp_login_pro_admin_csrf" value="'.$this->e(Csrf::token()).'"><input type="hidden" name="otp_login_pro_admin_action" value="'.$this->e($action).'"><button type="submit" class="btn btn-default otp_login_pro-danger-button">'.$this->faIcon('trash','otp_login_pro-ui-icon').$this->e($this->t($labelKey)).'</button></form>';
    }

    /** @param string $value @return string */
    private function dateTime($value)
    {
        return '<span class="otp_login_pro-datetime" dir="ltr">'.$this->e((string)$value).'</span>';
    }

    /** @param string $message @return string */
    private function adminErrorMessage($message)
    {
        $map=array(
            'UPDATE_NOT_AVAILABLE'=>'update_error_not_available','UPDATE_MANIFEST_UNAVAILABLE'=>'update_error_manifest','UPDATE_MANIFEST_INVALID'=>'update_error_manifest_invalid',
            'UPDATE_SOURCE_NOT_ALLOWED'=>'update_error_source','UPDATE_PHP_REQUIREMENT'=>'update_error_php','UPDATE_WHMCS_REQUIREMENT'=>'update_error_whmcs','UPDATE_ZIP_REQUIRED'=>'update_error_zip',
            'UPDATE_BUSY'=>'update_error_busy','UPDATE_CURL_REQUIRED'=>'update_error_curl','UPDATE_DIRECTORY_NOT_WRITABLE'=>'update_error_writable','UPDATE_DOWNLOAD_FAILED'=>'update_error_download','UPDATE_CHECKSUM_FAILED'=>'update_error_checksum',
            'UPDATE_PACKAGE_INVALID'=>'update_error_package','UPDATE_PACKAGE_UNSAFE'=>'update_error_package_unsafe','UPDATE_VERSION_MISMATCH'=>'update_error_version','UPDATE_STAGE_MISSING'=>'update_error_install',
            'UPDATE_SWAP_FAILED'=>'update_error_install','UPDATE_COPY_FAILED'=>'update_error_install','ROLLBACK_INVALID_BACKUP'=>'rollback_error_invalid','ROLLBACK_BACKUP_NOT_FOUND'=>'rollback_error_missing',
        );
        return isset($map[$message])?$this->t($map[$message]):$this->t('error_server_connection');
    }

    /**
     * Render compact reusable pagination while preserving active filters.
     *
     * @param string $tab Tab key.
     * @param int $page Current page.
     * @param int $pages Total pages.
     * @param int $total Total rows.
     * @param int $limit Rows per page.
     * @param array<string,string> $params Filter parameters.
     * @return string
     */
    private function renderPagination($tab, $page, $pages, $total, $limit, array $params = array())
    {
        if ((int) $total <= 0) {
            return '';
        }
        $from = (($page - 1) * $limit) + 1;
        $to = min($page * $limit, $total);
        $summary = Lang::t('pagination_summary', array('from'=>$from,'to'=>$to,'total'=>$total));
        $html = '<div class="otp_login_pro-pagination-wrap"><span class="otp_login_pro-pagination-summary">'.$this->e($summary).'</span>';
        if ($pages <= 1) {
            return $html.'</div>';
        }
        $link = function ($target) use ($tab, $params) {
            $query = array_merge($params, array('page_no'=>(int) $target));
            foreach ($query as $key=>$value) { if ((string)$value === '') { unset($query[$key]); } }
            return $this->url($tab) . ($query ? '&'.http_build_query($query, '', '&') : '');
        };
        $html .= '<nav class="otp_login_pro-pagination" aria-label="pagination">';
        if ($page > 1) {
            $html .= '<a class="otp_login_pro-pagination__nav" href="'.$this->e($link($page-1)).'">'.$this->e($this->t('pagination_previous')).'</a>';
        }
        $numbers = array(1, $pages, $page-2, $page-1, $page, $page+1, $page+2);
        $numbers = array_values(array_unique(array_filter($numbers, function($n) use ($pages){return $n>=1 && $n<=$pages;})));
        sort($numbers);
        $last = 0;
        foreach ($numbers as $number) {
            if ($last > 0 && $number > $last + 1) { $html .= '<span class="otp_login_pro-pagination__ellipsis">…</span>'; }
            $html .= '<a class="'.($number===$page?'is-active':'').'" href="'.$this->e($link($number)).'">'.$this->e((string)$number).'</a>';
            $last = $number;
        }
        if ($page < $pages) {
            $html .= '<a class="otp_login_pro-pagination__nav" href="'.$this->e($link($page+1)).'">'.$this->e($this->t('pagination_next')).'</a>';
        }
        return $html.'</nav></div>';
    }

    /**
     * Redact digit sequences from provider diagnostics before archival.
     *
     * @param string $detail Provider response message.
     * @return string
     */
    private function sanitizeProviderDetail($detail)
    {
        $detail = preg_replace('/[0-9\x{06F0}-\x{06F9}\x{0660}-\x{0669}]{4,}/u', '[number]', (string) $detail);
        return substr((string) $detail, 0, 500);
    }

    /**
     * Translate known security event names while preserving unknown extension events.
     *
     * @param string $event Event key.
     * @return string
     */
    private function auditEventLabel($event)
    {
        $key = 'event_' . (string) $event;
        $translated = $this->t($key);
        return $translated === $key ? (string) $event : $translated;
    }

    /**
     * Translate known internal audit detail codes.
     *
     * @param string $detail Detail key.
     * @return string
     */
    private function auditDetailLabel($detail)
    {
        $key = 'audit_' . (string) $detail;
        $translated = $this->t($key);
        return $translated === $key ? (string) $detail : $translated;
    }

    /** @return bool */
    private function validClientFieldId($id)
    {
        $id=(int)$id; if($id<=0){return false;}
        return (int) Capsule::table('tblcustomfields')->where('id',$id)->where('type','client')->count()===1;
    }

    /** @return bool */
    private function validHttpsUrl($url)
    {
        try { UrlSecurity::validatePublicHttps((string)$url); return true; }
        catch (\Exception $e) { return false; }
        catch (\Throwable $e) { return false; }
    }

    /** @return bool */
    private function validHttpsTemplateUrl($url)
    {
        $candidate = str_replace('{{message_id}}', '123', (string) $url);
        $candidate = str_replace('{{api_key}}', 'key', $candidate);
        return $this->validHttpsUrl($candidate);
    }

    /**
     * Render an icon using the Font Awesome library provided by the active WHMCS admin/client theme.
     *
     * @param string $name Logical icon name.
     * @param string $extraClass Optional additional CSS class.
     * @return string
     */
    private function faIcon($name, $extraClass = '')
    {
        $map = array(
            'dashboard'=>'fa-tachometer-alt',
            'settings'=>'fa-cog',
            'archive'=>'fa-archive',
            'history'=>'fa-history',
            'support'=>'fa-life-ring',
            'send'=>'fa-paper-plane',
            'ticket'=>'fa-ticket-alt',
            'checklist'=>'fa-tasks',
            'diagnostic'=>'fa-search',
            'shield'=>'fa-shield-alt',
            'gateway'=>'fa-server',
            'message'=>'fa-comment-alt',
            'today'=>'fa-calendar-alt',
            'total'=>'fa-inbox',
            'rate'=>'fa-chart-line',
            'refresh'=>'fa-sync-alt',
            'remove'=>'fa-times',
            'update'=>'fa-cloud-download-alt',
            'rollback'=>'fa-undo-alt',
            'trash'=>'fa-trash-alt',
            'download'=>'fa-download',
            'contact'=>'fa-address-card',
            'repo'=>'fa-code-branch',
            'changelog'=>'fa-list-alt',
        );
        $icon = isset($map[$name]) ? $map[$name] : 'fa-circle';
        $extra = trim((string) $extraClass);
        return '<i class="fas '.$icon.($extra !== '' ? ' '.$extra : '').'" aria-hidden="true"></i>';
    }

    private function statCard($label,$value,$icon)
    {
        echo '<div class="otp_login_pro-stat"><span class="otp_login_pro-stat__icon" aria-hidden="true">'.$this->faIcon($icon).'</span><div><span>'.$this->e($label).'</span><strong>'.$this->e($value).'</strong></div></div>';
    }

    /** @return string */
    private function providerLabel($provider)
    {
        $map=array('ippanel'=>'provider_ippanel','kavenegar'=>'provider_kavenegar','generic'=>'provider_generic');
        return isset($map[$provider])?$this->t($map[$provider]):$this->t('not_selected');
    }

    /** @return string */
    private function modeLabel($mode)
    {
        if($mode==='pattern'){return $this->t('sms_mode_pattern');}
        if($mode==='text'){return $this->t('sms_mode_text');}
        return $this->t('not_selected');
    }

    /** @return void */
    private function settingsSummaryItem($labelKey,$value)
    {
        echo '<div class="otp_login_pro-settings-summary__item"><span>'.$this->e($this->t($labelKey)).'</span><strong>'.$this->e($value).'</strong></div>';
    }

    /** @return void */
    private function renderPatternVariableRow($key,$value)
    {
        echo '<div class="otp_login_pro-pattern-row" data-pattern-row><label><span>'.$this->e($this->t('pattern_variable_name')).'</span><input type="text" name="pattern_variable_keys[]" value="'.$this->e($key).'" dir="ltr" placeholder="code"></label><label><span>'.$this->e($this->t('pattern_variable_value')).'</span><input type="text" name="pattern_variable_values[]" value="'.$this->e($value).'" dir="ltr" placeholder="{otp}"></label><button type="button" class="otp_login_pro-icon-button is-danger" data-pattern-remove title="'.$this->e($this->t('pattern_remove_variable')).'" aria-label="'.$this->e($this->t('pattern_remove_variable')).'">' . $this->faIcon('remove') . '</button></div>';
    }


    /**
     * Render one of Kavenegar VerifyLookup's documented token inputs.
     *
     * @param string $token Token parameter name.
     * @param string $value Stored template value.
     * @param bool $reservedOtp Whether the token is reserved for {otp}.
     * @return void
     */
    private function renderKavenegarTokenField($token,$value,$reservedOtp)
    {
        $name = 'kavenegar_' . $token;
        $attrs = $reservedOtp ? ' readonly aria-readonly="true"' : '';
        if ($reservedOtp) {
            $help = $this->t('kavenegar_token_otp_help');
        } elseif ($token === 'token10') {
            $help = $this->t('kavenegar_token10_help');
        } elseif ($token === 'token20') {
            $help = $this->t('kavenegar_token20_help');
        } else {
            $help = $this->t('kavenegar_token_plain_help');
        }
        echo '<label class="otp_login_pro-kavenegar-token"><span><code>%'.$this->e($token).'</code>'.($reservedOtp ? ' <em>'.$this->e($this->t('required_mark')).'</em>' : '').'</span><input type="text" name="'.$this->e($name).'" value="'.$this->e($value).'" dir="ltr" maxlength="100" placeholder="'.$this->e($reservedOtp ? '{otp}' : $this->t('kavenegar_token_placeholder')).'"'.$attrs.'><small>'.$this->e($help).'</small></label>';
    }

    /**
     * Validate the static Kavenegar token template against documented limits.
     * Runtime rendered values are validated again by KavenegarProvider.
     *
     * @param string $token Token key.
     * @param string $value Configured template value.
     * @return bool
     */
    private function validKavenegarTemplateToken($token,$value)
    {
        $length = function_exists('mb_strlen') ? mb_strlen((string) $value, 'UTF-8') : strlen((string) $value);
        if ($length > 100 || preg_match('/[\r\n\t]/u', (string) $value)) {
            return false;
        }
        $maxSpaces = array('token2'=>0,'token3'=>0,'token10'=>5,'token20'=>8);
        return !isset($maxSpaces[$token]) || substr_count((string) $value, ' ') <= $maxSpaces[$token];
    }

    /** @return string */
    private function deliveryClass($status)
    {
        if ($status==='delivered') { return 'is-success'; }
        if (in_array($status,array('not_delivered','blacklisted','cancelled'),true)) { return 'is-failure'; }
        if (in_array($status,array('queued','scheduled','sent_to_operator','operator_received','pending'),true)) { return 'is-warning'; }
        return 'is-muted';
    }

    /** @return string */
    private function customFieldSelect($name,$labelKey,$fields,$selected)
    {
        $html='<label class="otp_login_pro-field"><span>'.$this->e($this->t($labelKey)).' <em>'.$this->e($this->t('required_mark')).'</em></span><select name="'.$this->e($name).'" data-dynamic-required="1"><option value="0">'.$this->e($this->t('custom_field_choose')).'</option>';
        foreach($fields as $f){$html.='<option value="'.(int)$f->id.'"'.((string)$f->id===(string)$selected?' selected':'').'>#'.(int)$f->id.' — '.$this->e($f->fieldname).'</option>';}
        return $html.'</select></label>';
    }

    /** @return string */
    private function field($name,$labelKey,$type,$value,array $attrs=array(),$helpKey='')
    {
        $html='<label class="otp_login_pro-field"><span>'.$this->e($this->t($labelKey)).'</span><input type="'.$this->e($type).'" name="'.$this->e($name).'" value="'.$this->e($value).'"';
        foreach($attrs as $k=>$v){$html.=' '.$this->e($k).'="'.$this->e($v).'"';}
        $html.='>';
        if($helpKey!==''){$html.='<small>'.$this->e($this->t($helpKey)).'</small>';}
        return $html.'</label>';
    }

    /** @return string */
    private function textarea($name,$labelKey,$value,$rows,$helpKey='',$dir='')
    {
        $html='<label class="otp_login_pro-field"><span>'.$this->e($this->t($labelKey)).'</span><textarea name="'.$this->e($name).'" rows="'.(int)$rows.'"'.($dir!==''?' dir="'.$this->e($dir).'"':'').'>'.$this->e($value).'</textarea>';
        if($helpKey!==''){$html.='<small>'.$this->e($this->t($helpKey)).'</small>';}
        return $html.'</label>';
    }

    /** @return string */
    private function select($name,$labelKey,array $options,$selected,$attrs='')
    {
        $html='<label class="otp_login_pro-field"><span>'.$this->e($this->t($labelKey)).'</span><select name="'.$this->e($name).'" '.$attrs.'>';
        foreach($options as $value=>$label){$html.='<option value="'.$this->e($value).'"'.((string)$value===(string)$selected?' selected':'').'>'.$this->e($label).'</option>';}
        if ($name === 'provider' && !isset($options['farazsms'])) {
            $html.='<option value="farazsms"'.((string)$selected==='farazsms'?' selected':'').'>'.$this->e($this->t('provider_farazsms')).'</option>';
        }
        return $html.'</select></label>';
    }

    /** @return string */
    private function numberField($name,$labelKey,$value,$min,$max)
    {
        return '<label class="otp_login_pro-field"><span>'.$this->e($this->t($labelKey)).'</span><input type="number" name="'.$this->e($name).'" value="'.$this->e($value).'" min="'.(int)$min.'" max="'.(int)$max.'" required></label>';
    }

    /** @return void */
    private function toggle($name,$labelKey,$value,$helpKey='')
    {
        echo '<label class="otp_login_pro-toggle"><input type="checkbox" name="'.$this->e($name).'" value="1"'.($value==='1'?' checked':'').'><span class="otp_login_pro-toggle__control" aria-hidden="true"></span><span class="otp_login_pro-toggle__text"><strong>'.$this->e($this->t($labelKey)).'</strong>'.($helpKey!==''?'<small>'.$this->e($this->t($helpKey)).'</small>':'').'</span></label>';
    }

    /** @return string */
    private function notice($type,$message)
    {
        return '<div class="alert alert-'.$this->e($type).' otp_login_pro-notice">'.$this->e($message).'</div>';
    }

    /** @return string */
    private function url($tab)
    {
        $sep = strpos($this->moduleLink,'?')===false?'?':'&';
        return $this->moduleLink.$sep.'tab='.rawurlencode($tab);
    }

    /** @return string */
    private function formatBalance($value)
    {
        if(!is_numeric($value)){return (string)$value;}
        $number=(float)$value;
        $decimals=abs($number-round($number))>0.00001?2:0;
        return number_format($number,$decimals,'.',',');
    }

    /** @return string */
    private function whmcsVersion()
    {
        try{$r=localAPI('WhmcsDetails',array());return isset($r['whmcs']['version'])?$r['whmcs']['version']:$this->t('status_unknown');}catch(\Exception $e){return $this->t('status_unknown');}
    }

    /** @param array<string,mixed> $all @return string */
    private function v(array $all,$key,$default=''){return isset($all[$key])?(string)$all[$key]:$default;}

    /** @return string */
    private function displayProviderLabel($provider)
    {
        if ((string) $provider === 'farazsms') {
            return $this->t('provider_farazsms');
        }
        return $this->providerLabel($provider);
    }

    /** @return string */
    private function t($key){return isset($this->lang[$key])?(string)$this->lang[$key]:$key;}

    /** @return string */
    private function e($value){return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');}
}
