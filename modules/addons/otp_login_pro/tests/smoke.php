<?php
/** Lightweight dependency-free smoke tests for pure helpers and provider parsing. */
$GLOBALS['otp_login_pro_module_calls'] = array();

$GLOBALS['otp_login_pro_local_api_calls'] = array();
$GLOBALS['otp_login_pro_local_api_result'] = array(
    'result'=>'success',
    'access_token'=>'sso-secret-token-123',
    'redirect_url'=>'https://example.test/oauth/singlesignon.php?access_token=sso-secret-token-123',
);
$GLOBALS['otp_login_pro_activity_log'] = array();
if (!function_exists('localAPI')) {
    /** Capture WHMCS Local API calls during smoke testing. */
    function localAPI($command, $postData = array(), $adminUsername = null)
    {
        $GLOBALS['otp_login_pro_local_api_calls'][] = array(
            'command'=>$command,
            'postData'=>$postData,
            'adminUsername'=>$adminUsername,
        );
        return $GLOBALS['otp_login_pro_local_api_result'];
    }
}
if (!function_exists('logActivity')) {
    /** Capture fallback WHMCS Activity Log writes during smoke testing. */
    function logActivity($message, $clientId = 0)
    {
        $GLOBALS['otp_login_pro_activity_log'][] = array('message'=>$message,'client_id'=>$clientId);
    }
}
if (!function_exists('logModuleCall')) {
    /** Capture WHMCS Module Log calls during smoke testing. */
    function logModuleCall($module, $action, $requestString, $responseData, $processedData, $replaceVars)
    {
        $GLOBALS['otp_login_pro_module_calls'][] = array(
            'module'=>$module, 'action'=>$action, 'request'=>$requestString,
            'response'=>$responseData, 'processed'=>$processedData, 'replace'=>$replaceVars,
        );
    }
}
require __DIR__ . '/bootstrap.php';

use OtpLoginPro\WhmcsOtp\Application\AuthService;
use OtpLoginPro\WhmcsOtp\Application\BalanceService;
use OtpLoginPro\WhmcsOtp\Application\ClientResolver;
use OtpLoginPro\WhmcsOtp\Contracts\BalanceProviderInterface;
use OtpLoginPro\WhmcsOtp\Contracts\SettingsRepositoryInterface;
use OtpLoginPro\WhmcsOtp\Contracts\SmsProviderInterface;
use OtpLoginPro\WhmcsOtp\Domain\BalanceResult;
use OtpLoginPro\WhmcsOtp\Domain\SmsMessage;
use OtpLoginPro\WhmcsOtp\Domain\SmsResult;
use OtpLoginPro\WhmcsOtp\Infrastructure\Http\HttpClient;
use OtpLoginPro\WhmcsOtp\Infrastructure\Sms\GenericHttpProvider;
use OtpLoginPro\WhmcsOtp\Infrastructure\Sms\IpPanelProvider;
use OtpLoginPro\WhmcsOtp\Infrastructure\Sms\KavenegarProvider;
use OtpLoginPro\WhmcsOtp\Infrastructure\Sms\SmsProviderFactory;
use OtpLoginPro\WhmcsOtp\Support\Digits;
use OtpLoginPro\WhmcsOtp\Support\Phone;
use OtpLoginPro\WhmcsOtp\Support\PatternVariables;

/** Fixed-response HTTP client for dependency-free provider smoke tests. */
class SmokeFakeHttpClient extends HttpClient
{
    /** @var array<string,mixed> */ private $response;
    /** @var string */ public $lastUrl = '';
    /** @var string */ public $lastMethod = '';
    /** @var string|null */ public $lastBody = null;

    /** @param array<string,mixed> $response Fixed response. */
    public function __construct(array $response) { $this->response = $response; }

    /** {@inheritdoc} */
    public function request($method, $url, array $headers = array(), $body = null, $timeout = 10)
    {
        $this->lastMethod = (string) $method;
        $this->lastUrl = (string) $url;
        $this->lastBody = $body === null ? null : (string) $body;
        return $this->response;
    }
}

/** Minimal in-memory settings repository for factory smoke tests. */
class SmokeArraySettings implements SettingsRepositoryInterface
{
    /** @var array<string,string> */ private $values;
    /** @param array<string,string> $values Initial values. */
    public function __construct(array $values) { $this->values = $values; }
    /** {@inheritdoc} */ public function get($key, $default = null) { return array_key_exists($key,$this->values) ? $this->values[$key] : $default; }
    /** {@inheritdoc} */ public function all() { return $this->values; }
    /** {@inheritdoc} */ public function set($key, $value, $secret = false) { $this->values[$key] = (string)$value; }
    /** {@inheritdoc} */ public function setMany(array $values, array $secretKeys = array()) { foreach($values as $key=>$value){$this->set($key,$value,in_array($key,$secretKeys,true));} }
}

/** Counting balance provider used to verify that cached reads perform no HTTP/provider work. */
class SmokeCountingBalanceProvider implements SmsProviderInterface, BalanceProviderInterface
{
    /** @var int */ public $balanceCalls = 0;
    /** {@inheritdoc} */ public function key() { return 'ippanel'; }
    /** {@inheritdoc} */ public function send(SmsMessage $message) { return new SmsResult(true, 'ok'); }
    /** {@inheritdoc} */ public function getBalance() { $this->balanceCalls++; return new BalanceResult(true, '4321', 'credit', ''); }
}

/** Factory stub returning a single counting provider. */
class SmokeBalanceFactory extends SmsProviderFactory
{
    /** @var SmokeCountingBalanceProvider */ private $provider;
    /** @param SmokeCountingBalanceProvider $provider Provider stub. */
    public function __construct(SmokeCountingBalanceProvider $provider) { $this->provider = $provider; }
    /** {@inheritdoc} */ public function make() { return $this->provider; }
}

$patternPretty = "{\n  \"code\": \"{otp}\",\n  \"name\": \"مجید\"\n}";
$patternBom = "\xEF\xBB\xBF{“code”:“{otp}”}";
$patternRows = PatternVariables::fromRows(array('code','name'), array('{otp}','User'));

$clientControllerSource = file_get_contents(dirname(__DIR__) . '/lib/Application/ClientController.php');
$clientResolverSource = file_get_contents(dirname(__DIR__) . '/lib/Application/ClientResolver.php');
$loginJsSource = file_get_contents(dirname(__DIR__) . '/assets/js/login.js');
$hooksSource = file_get_contents(dirname(__DIR__) . '/hooks.php');
$otpServiceSource = file_get_contents(dirname(__DIR__) . '/lib/Application/OtpService.php');
$registrationSource = file_get_contents(dirname(__DIR__) . '/lib/Application/RegistrationService.php');
$installerSource = file_get_contents(dirname(__DIR__) . '/lib/Support/Installer.php');
$profileCompletionSource = file_get_contents(dirname(__DIR__) . '/lib/Application/ProfileCompletionService.php');
$profileCompletionJsSource = file_get_contents(dirname(__DIR__) . '/assets/js/profile-completion.js');
$adminControllerSource = file_get_contents(dirname(__DIR__) . '/lib/Application/AdminController.php');
$adminCssSource = file_get_contents(dirname(__DIR__) . '/assets/css/admin.css');
$loginCssSource = file_get_contents(dirname(__DIR__) . '/assets/css/login.css');
$clientCssSource = file_get_contents(dirname(__DIR__) . '/assets/css/client.css');
$productSource = file_get_contents(dirname(__DIR__) . '/lib/Support/Product.php');
$langSource = file_get_contents(dirname(__DIR__) . '/lib/Support/Lang.php');
$supportMailerSource = file_get_contents(dirname(__DIR__) . '/lib/Application/SupportMailer.php');

$resolver = new ClientResolver(new SmokeArraySettings(array('mobile_source'=>'client_phone')));
$resolverReflection = new ReflectionClass($resolver);
$resolveRowsMethod = $resolverReflection->getMethod('resolveRows');
$resolveRowsMethod->setAccessible(true);
$canonicalMobile = '+989121234567';

$duplicateRowsSameClient = array(
    (object) array('client_id'=>7,'firstname'=>'A','lastname'=>'B','client_status'=>'Active','mobile_value'=>'09121234567'),
    (object) array('client_id'=>7,'firstname'=>'A','lastname'=>'B','client_status'=>'Active','mobile_value'=>'+989121234567'),
);
$duplicateRowsResult = $resolveRowsMethod->invoke($resolver, $duplicateRowsSameClient, $canonicalMobile, 'custom_field');

$activeAndInactiveRows = array(
    (object) array('client_id'=>7,'firstname'=>'Active','lastname'=>'Client','client_status'=>'Active','mobile_value'=>'09121234567'),
    (object) array('client_id'=>8,'firstname'=>'Old','lastname'=>'Client','client_status'=>'Inactive','mobile_value'=>'+989121234567'),
);
$activePriorityResult = $resolveRowsMethod->invoke($resolver, $activeAndInactiveRows, $canonicalMobile, 'client_phone');

$twoActiveRows = array(
    (object) array('client_id'=>7,'firstname'=>'A','lastname'=>'One','client_status'=>'Active','mobile_value'=>'09121234567'),
    (object) array('client_id'=>8,'firstname'=>'B','lastname'=>'Two','client_status'=>'Active','mobile_value'=>'+989121234567'),
);
$twoActiveResult = $resolveRowsMethod->invoke($resolver, $twoActiveRows, $canonicalMobile, 'client_phone');

$tests = array(
    'persian digits' => Digits::toEnglish('۱۲۳۴۵') === '12345',
    'mobile local normalization' => Phone::normalizeIranMobile('09121234567') === '+989121234567',
    'mobile e164 normalization' => Phone::normalizeIranMobile('+989121234567') === '+989121234567',
    'invalid mobile rejected' => Phone::normalizeIranMobile('02112345678') === '',
    'mobile lookup variants include local and e164' => in_array('09121234567', Phone::lookupVariants('+989121234567'), true) && in_array('+989121234567', Phone::lookupVariants('09121234567'), true),
    'resolver deduplicates repeated rows for same client' => $duplicateRowsResult['status'] === 'found' && $duplicateRowsResult['identity']->clientId === 7,
    'resolver prioritizes single active client over inactive duplicate' => $activePriorityResult['status'] === 'found' && $activePriorityResult['identity']->clientId === 7,
    'resolver only flags ambiguity for multiple active client ids' => $twoActiveResult['status'] === 'ambiguous',
    'client resolver is mobile only' => strpos((string)$clientResolverSource, 'submittedMobile') !== false && strpos(strtolower((string)$clientResolverSource), 'national') === false,
    'client ajax request is mobile only' => strpos((string)$clientControllerSource, "isset(\$_POST['mobile'])") !== false && strpos(strtolower((string)$clientControllerSource), 'national') === false,
    'unified login preserves native password form' => strpos((string)$loginJsSource, 'form.login-form') !== false && strpos((string)$loginJsSource, 'passwordPane.appendChild(nativeForm)') !== false,
    'unified login clones active theme structure' => strpos((string)$loginJsSource, 'nativeCard.cloneNode(false)') !== false && strpos((string)$loginJsSource, 'sourceGroup.cloneNode(true)') !== false,
    'login hook no longer redirects native login' => strpos((string)$hooksSource, 'ClientAreaPageLogin') !== false && strpos(substr((string)$hooksSource, 0, strpos((string)$hooksSource, "add_hook('ClientAreaHeadOutput'")), "header('Location:") === false,
    'pattern valid json accepted' => PatternVariables::decode('{"code":"{otp}"}') === array('code'=>'{otp}'),
    'pattern pretty json accepted' => PatternVariables::decode($patternPretty) === array('code'=>'{otp}','name'=>'مجید'),
    'pattern bom smart quote accepted' => PatternVariables::decode($patternBom) === array('code'=>'{otp}'),
    'pattern rows encode as object json' => $patternRows === array('code'=>'{otp}','name'=>'User') && PatternVariables::encode($patternRows) === '{"code":"{otp}","name":"User"}',
    'pattern otp placeholder detected' => PatternVariables::containsOtp($patternRows) === true,
    'otp input uses text type' => strpos((string)$loginJsSource, "codeField.input.type = 'text'") !== false,
    'otp input enables mobile autofill' => strpos((string)$loginJsSource, "setAttribute('autocomplete', 'one-time-code')") !== false && strpos((string)$loginJsSource, "setAttribute('inputmode', 'numeric')") !== false,
    'otp input is six digit numeric' => strpos((string)$loginJsSource, "setAttribute('pattern', '[0-9]*')") !== false && strpos((string)$loginJsSource, "setAttribute('maxlength', '6')") !== false && strpos((string)$loginJsSource, "setAttribute('enterkeyhint', 'done')") !== false,
    'otp autofill and paste are normalized' => strpos((string)$loginJsSource, 'normalizeOtpValue') !== false && strpos((string)$loginJsSource, "addEventListener('input', syncOtpInput)") !== false && strpos((string)$loginJsSource, "addEventListener('change', syncOtpInput)") !== false && strpos((string)$loginJsSource, "addEventListener('paste'") !== false,
    'masked mobile is explicitly ltr' => strpos((string)$loginJsSource, "el('bdi', 'otp_login_pro-sent__mobile'") !== false && strpos((string)$loginJsSource, "setAttribute('dir', 'ltr')") !== false,
    'verified redirect keeps controls disabled' => strpos((string)$loginJsSource, 'verifyButton.disabled = true;') !== false && strpos((string)$loginJsSource, 'codeField.input.disabled = true;') !== false && strpos((string)$loginJsSource, 'window.location.assign(data.redirect)') !== false,
    'otp ajax locks controls while awaiting server' => strpos((string)$loginJsSource, 'setUiBusy(true)') !== false && strpos((string)$loginJsSource, "querySelectorAll('input, button, select, textarea')") !== false,
    'otp ajax retries transient failures with request id' => strpos((string)$loginJsSource, 'var maxAttempts = 3;') !== false && strpos((string)$loginJsSource, 'retryDelay(number)') !== false && strpos((string)$loginJsSource, 'request_id:opId') !== false,
    'otp errors expose diagnostic codes' => strpos((string)$loginJsSource, "label('errorCode'") !== false && strpos((string)$clientControllerSource, "'OTP-SRV-001'") !== false,
    'login switcher has animated orange indicator' => strpos(file_get_contents(dirname(__DIR__) . '/assets/css/login.css'), '.otp_login_pro-tabs::before') !== false && strpos(file_get_contents(dirname(__DIR__) . '/assets/css/login.css'), '#ff5429') !== false && strpos(file_get_contents(dirname(__DIR__) . '/assets/css/login.css'), '#ff6c3f') !== false,
    'pending profile hides registration bridge values' => strpos((string)$profileCompletionJsSource, "toLowerCase() === 'otp'") !== false && strpos((string)$profileCompletionJsSource, "@otp\.invalid") !== false && strpos((string)$profileCompletionJsSource, "phone.value = ''") !== false,
    'admin uses Vazirmatn font' => strpos((string)$adminCssSource, 'font-family:"Vazirmatn"') !== false && strpos((string)$productSource, 'ADMIN_FONT_STYLESHEET') !== false && strpos((string)$hooksSource, 'Product::ADMIN_FONT_STYLESHEET') !== false,
    'kavenegar admin exposes all five lookup tokens' => strpos((string)$adminControllerSource, "renderKavenegarTokenField('token'") !== false && strpos((string)$adminControllerSource, "renderKavenegarTokenField('token2'") !== false && strpos((string)$adminControllerSource, "renderKavenegarTokenField('token3'") !== false && strpos((string)$adminControllerSource, "renderKavenegarTokenField('token10'") !== false && strpos((string)$adminControllerSource, "renderKavenegarTokenField('token20'") !== false,
    'unregistered mobile is registered only after verify' => strpos((string)$otpServiceSource, 'registerVerifiedMobile($mobile, $ip)') !== false && strpos((string)$registrationSource, "localAPI('AddClient'") !== false,
    'registration uses no welcome email and skip validation' => strpos((string)$registrationSource, "'noemail'=>true") !== false && strpos((string)$registrationSource, "'skipvalidation'=>true") !== false,
    'registration schema stores pending profile state' => strpos((string)$installerSource, 'mod_otp_login_pro_profiles') !== false && strpos((string)$installerSource, 'mobile_cipher') !== false,
    'temporary OTP User names do not complete profile' => strpos((string)$profileCompletionSource, "strcasecmp(\$firstName, 'OTP')") !== false && strpos((string)$profileCompletionSource, "strcasecmp(\$lastName, 'User')") !== false,
    'persian admin uses vazirmatn ss01 digits only in rtl' => strpos((string)$adminCssSource, '.otp_login_pro-admin[dir="rtl"]') !== false && strpos((string)$adminCssSource, 'font-feature-settings:"ss01","tnum"') !== false && strpos((string)$adminCssSource, '.otp_login_pro-admin[dir="ltr"]{direction:ltr;text-align:left;font-feature-settings:normal}') !== false,
    'client login inherits active theme font' => strpos((string)$loginCssSource, 'font-family:"Vazirmatn"') === false && strpos((string)$loginCssSource, 'font-family:"Vazir"') === false && strpos((string)$loginCssSource, 'font-family:inherit!important') !== false && strpos((string)$clientCssSource, 'Vazirmatn') === false && strpos((string)$clientCssSource, 'Vazir') === false,
    'mobile menu uses Font Awesome bars' => strpos((string)$clientCssSource, 'content:"\\\\f0c9"') !== false && strpos((string)$clientCssSource, 'Font Awesome 5 Free') !== false && strpos((string)$clientCssSource, 'menu-dots.svg') === false,
    'non-persian addon languages fall back to english' => strpos((string)$langSource, "return 'english';") !== false && strpos((string)$langSource, "array('farsi', 'persian', 'fa', 'fa_ir', 'fa-ir')") !== false,
    'admin tables are rtl in persian' => strpos((string)$adminCssSource, '.otp_login_pro-admin[dir="rtl"] .otp_login_pro-table') !== false && strpos((string)$adminCssSource, 'direction:rtl;text-align:right') !== false,
    'archive and activity history are paginated and searchable' => substr_count((string)$adminControllerSource, '$limit = 25;') >= 2 && strpos((string)$adminControllerSource, 'filter_search_placeholder_archive') !== false && strpos((string)$adminControllerSource, 'filter_search_placeholder_history') !== false && strpos((string)$adminControllerSource, 'renderPagination') !== false,
    'support form targets arsam support using current admin and mail provider' => strpos((string)$supportMailerSource, 'const SUPPORT_EMAIL = Product::SUPPORT_EMAIL;') !== false && strpos((string)$supportMailerSource, "isset(\$_SESSION['adminid'])") !== false && strpos((string)$supportMailerSource, '\\WHMCS\\Module\\Mail::factory') !== false,
    'support mail wrapper receives message as first argument' => strpos((string)$supportMailerSource, 'return $mailModule->send($message);') !== false && strpos((string)$supportMailerSource, '$mailModule->send($params, $message)') !== false,
    'support request accepts validated attachments' => strpos((string)$supportMailerSource, 'addFileAttachment($name, $path)') !== false && strpos((string)$supportMailerSource, 'MAX_ATTACHMENTS = 5') !== false && strpos((string)$adminControllerSource, 'enctype="multipart/form-data"') !== false && strpos((string)$adminControllerSource, 'support_attachments[]') !== false,
    'support requests have local ticket history' => strpos((string)$installerSource, 'mod_otp_login_pro_support_requests') !== false && strpos((string)$adminControllerSource, 'support_history_title') !== false && strpos((string)$adminControllerSource, 'support_reference') !== false,
    'profile completion redirects authenticated client to dashboard once' => strpos((string)$profileCompletionSource, 'otp_login_pro_profile_completed_redirect') !== false && strpos((string)$hooksSource, "header('Location: clientarea.php', true, 303);") !== false && strpos((string)$hooksSource, "unset(\$_SESSION['otp_login_pro_profile_completed_redirect'])") !== false,
);

$ipHttp = new SmokeFakeHttpClient(array(
    'ok'=>true,'status'=>200,'body'=>'','json'=>array('data'=>array('credit'=>125000),'meta'=>array('status'=>true)),'error'=>'',
));
$ipBalance = (new IpPanelProvider($ipHttp,'secret'))->getBalance();
$tests['ippanel balance parse'] = $ipBalance->success && $ipBalance->value === '125000';
$tests['ippanel balance endpoint'] = $ipHttp->lastUrl === 'https://edge.ippanel.com/v1/api/payment/credit/mine';

$ipDeliveryHttp = new SmokeFakeHttpClient(array(
    'ok'=>true,'status'=>200,'body'=>'','json'=>array('data'=>array(array('message_status'=>'2')),'meta'=>array('status'=>true)),'error'=>'',
));
$ipDelivery = (new IpPanelProvider($ipDeliveryHttp,'secret'))->getDeliveryStatus('1123544244');
$tests['ippanel delivery maps delivered'] = $ipDelivery->success && $ipDelivery->status === 'delivered';
$tests['ippanel delivery endpoint'] = $ipDeliveryHttp->lastUrl === 'https://edge.ippanel.com/v1/api/report/recipients?page=1&per_page=10&bulk_id=1123544244';
$ipPendingHttp = new SmokeFakeHttpClient(array(
    'ok'=>true,'status'=>200,'body'=>'','json'=>array('data'=>array(array('recipient'=>'+989121111111')),'meta'=>array('status'=>true)),'error'=>'',
));
$ipPending = (new IpPanelProvider($ipPendingHttp,'secret'))->getDeliveryStatus('1123544244');
$tests['ippanel delivery pending before final status'] = $ipPending->success && $ipPending->status === 'pending';
$pendingLog = end($GLOBALS['otp_login_pro_module_calls']);
$pendingDump = json_encode(array('response'=>$pendingLog['response'],'processed'=>$pendingLog['processed']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$tests['delivery response masks recipient mobile'] = strpos((string)$pendingDump, '+989121111111') === false && strpos((string)$pendingDump, '9891') !== false;

$ipPatternHttp = new SmokeFakeHttpClient(array(
    'ok'=>true,'status'=>200,'body'=>'',
    'json'=>array('data'=>array('message_outbox_ids'=>array(998877)),'meta'=>array('status'=>true,'message'=>'ok')),
    'error'=>'',
));
$ipPatternProvider = new IpPanelProvider($ipPatternHttp,'secret');
$ipPatternSend = $ipPatternProvider->send(new SmsMessage(
    '+989121234567','pattern','abc-pattern','',array('code'=>'654321'),'+983000505','654321'
));
$ipPatternPayload = json_decode((string) $ipPatternHttp->lastBody);
$tests['ippanel pattern send accepted'] = $ipPatternSend->success && $ipPatternSend->providerMessageId === '998877';
$tests['ippanel pattern params encoded as object'] = is_object($ipPatternPayload) && isset($ipPatternPayload->params) && is_object($ipPatternPayload->params) && $ipPatternPayload->params->code === '654321';
$tests['ippanel pattern uses single recipient'] = is_object($ipPatternPayload) && isset($ipPatternPayload->recipients) && count($ipPatternPayload->recipients) === 1;
$lastModuleCall = end($GLOBALS['otp_login_pro_module_calls']);
$moduleCallDump = json_encode(array('request'=>$lastModuleCall['request'],'response'=>$lastModuleCall['response'],'processed'=>$lastModuleCall['processed']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$tests['provider writes WHMCS module log'] = is_array($lastModuleCall) && $lastModuleCall['module'] === 'otp_login_pro' && $lastModuleCall['action'] === 'ippanel.send';
$tests['module log scrubs otp'] = strpos((string)$moduleCallDump, '654321') === false;
$tests['module log scrubs mobile'] = strpos((string)$moduleCallDump, '+989121234567') === false;
$tests['module log keeps provider response diagnostics'] = isset($lastModuleCall['processed']['decoded_response']['data']['message_outbox_ids'][0]) && (string)$lastModuleCall['processed']['decoded_response']['data']['message_outbox_ids'][0] === '998877';

$kvHttp = new SmokeFakeHttpClient(array(
    'ok'=>true,'status'=>200,'body'=>'','json'=>array('return'=>array('status'=>200),'entries'=>array('remaincredit'=>7250)),'error'=>'',
));
$kvBalance = (new KavenegarProvider($kvHttp,'abc123'))->getBalance();
$tests['kavenegar balance parse'] = $kvBalance->success && $kvBalance->value === '7250';
$tests['kavenegar balance endpoint'] = $kvHttp->lastUrl === 'https://api.kavenegar.com/v1/abc123/account/info.json';

$kvDeliveryHttp = new SmokeFakeHttpClient(array(
    'ok'=>true,'status'=>200,'body'=>'','json'=>array('return'=>array('status'=>200),'entries'=>array(array('status'=>14,'statustext'=>'Black List'))),'error'=>'',
));
$kvDelivery = (new KavenegarProvider($kvDeliveryHttp,'abc123'))->getDeliveryStatus('12345');
$tests['kavenegar delivery maps blacklisted'] = $kvDelivery->success && $kvDelivery->status === 'blacklisted';

$kvLookupHttp = new SmokeFakeHttpClient(array(
    'ok'=>true,'status'=>200,'body'=>'','json'=>array('return'=>array('status'=>200,'message'=>'OK'),'entries'=>array(array('messageid'=>778899))),'error'=>'',
));
$kvLookup = (new KavenegarProvider($kvLookupHttp,'abc123'))->send(new SmsMessage(
    '+989121234567','pattern','', 'otpTemplate', array(
        'token'=>'654321','token2'=>'A2','token3'=>'A3','token10'=>'hello world','token20'=>'one two three'
    ),'', '654321'
));
$kvLookupQuery = array();
parse_str((string) parse_url($kvLookupHttp->lastUrl, PHP_URL_QUERY), $kvLookupQuery);
$tests['kavenegar lookup supports five documented tokens'] = $kvLookup->success
    && isset($kvLookupQuery['token']) && $kvLookupQuery['token'] === '654321'
    && isset($kvLookupQuery['token2']) && $kvLookupQuery['token2'] === 'A2'
    && isset($kvLookupQuery['token3']) && $kvLookupQuery['token3'] === 'A3'
    && isset($kvLookupQuery['token10']) && $kvLookupQuery['token10'] === 'hello world'
    && isset($kvLookupQuery['token20']) && $kvLookupQuery['token20'] === 'one two three';
$tests['kavenegar lookup uses verify endpoint'] = strpos($kvLookupHttp->lastUrl, '/verify/lookup.json?') !== false;

$kvToken10Http = new SmokeFakeHttpClient(array(
    'ok'=>true,'status'=>200,'body'=>'','json'=>array('return'=>array('status'=>200,'message'=>'OK'),'entries'=>array(array('messageid'=>1))),'error'=>'',
));
(new KavenegarProvider($kvToken10Http,'abc123'))->send(new SmsMessage(
    '+989121234567','pattern','', 'otpTemplate', array('token'=>'654321','token10'=>'a b'),'', '654321'
));
$kvToken10Query = array();
parse_str((string) parse_url($kvToken10Http->lastUrl, PHP_URL_QUERY), $kvToken10Query);
$tests['kavenegar named token10 is not remapped to token2'] = isset($kvToken10Query['token10']) && $kvToken10Query['token10'] === 'a b' && !isset($kvToken10Query['token2']);

$kvInvalidTokenHttp = new SmokeFakeHttpClient(array(
    'ok'=>true,'status'=>200,'body'=>'','json'=>array('return'=>array('status'=>200),'entries'=>array(array('messageid'=>1))),'error'=>'',
));
$kvInvalidToken = (new KavenegarProvider($kvInvalidTokenHttp,'abc123'))->send(new SmsMessage(
    '+989121234567','pattern','', 'otpTemplate', array('token'=>'654321','token2'=>'has space'),'', '654321'
));
$tests['kavenegar token2 rejects spaces before provider call'] = !$kvInvalidToken->success && $kvInvalidTokenHttp->lastUrl === '';

$genericHttp = new SmokeFakeHttpClient(array(
    'ok'=>true,'status'=>200,'body'=>'','json'=>array('data'=>array('wallet'=>array('balance'=>'99.5'))),'error'=>'',
));
$genericBalance = (new GenericHttpProvider($genericHttp,array(
    'api_key'=>'secret',
    'generic_headers_json'=>'{"Authorization":"Bearer {{api_key}}"}',
    'generic_balance_url'=>'https://sms.example.test/balance',
    'generic_balance_path'=>'data.wallet.balance',
    'generic_balance_unit'=>'credit',
)))->getBalance();
$tests['generic balance dot path'] = $genericBalance->success && $genericBalance->value === '99.5' && $genericBalance->unit === 'credit';

$missingStatusHttp = new SmokeFakeHttpClient(array('ok'=>true,'status'=>200,'body'=>'{}','json'=>array(),'error'=>''));
$missingStatusResult = (new KavenegarProvider($missingStatusHttp,'abc123'))->send(
    new SmsMessage('+989121234567','text','code','',array(),'','123456')
);
$tests['kavenegar requires provider success status'] = $missingStatusResult->success === false;

$factory = new SmsProviderFactory(new SmokeArraySettings(array(
    'provider'=>'ippanel',
    'api_key'=>'wrong-provider-key',
    'api_key_provider'=>'kavenegar',
    'ippanel_base_url'=>'https://edge.ippanel.com/v1/api',
)), new HttpClient());
$factoryProvider = $factory->make();
$reflection = new ReflectionClass($factoryProvider);
$apiProperty = $reflection->getProperty('apiKey');
$apiProperty->setAccessible(true);
$tests['provider credential scoping'] = $apiProperty->getValue($factoryProvider) === '';

$historicalFactory = new SmsProviderFactory(new SmokeArraySettings(array(
    'provider'=>'kavenegar',
    'api_key'=>'current-kavenegar',
    'api_key_provider'=>'kavenegar',
    'api_key_ippanel'=>'historical-ippanel',
    'ippanel_base_url'=>'https://edge.ippanel.com/v1/api',
)), new HttpClient());
$historicalProvider = $historicalFactory->makeFor('ippanel');
$historicalReflection = new ReflectionClass($historicalProvider);
$historicalApiProperty = $historicalReflection->getProperty('apiKey');
$historicalApiProperty->setAccessible(true);
$tests['historical provider uses own scoped credential'] = $historicalApiProperty->getValue($historicalProvider) === 'historical-ippanel';

$balanceSettings = new SmokeArraySettings(array(
    'provider'=>'ippanel',
    'api_key'=>'secret',
    'api_key_provider'=>'ippanel',
    'balance_provider'=>'',
    'balance_value'=>'',
    'balance_unit'=>'',
    'balance_updated_at'=>'',
    'balance_checked_at'=>'',
    'balance_last_status'=>'',
));
$countingProvider = new SmokeCountingBalanceProvider();
$balanceService = new BalanceService(new SmokeBalanceFactory($countingProvider), $balanceSettings);
$beforeRefresh = $balanceService->snapshot();
$tests['balance snapshot never calls provider'] = $countingProvider->balanceCalls === 0 && $beforeRefresh['result'] === null;
$tests['balance refresh capability is local'] = $balanceService->canRefresh() === true && $countingProvider->balanceCalls === 0;
$refreshResult = $balanceService->refresh();
$afterRefresh = $balanceService->snapshot();
$tests['manual balance refresh calls provider once'] = $refreshResult->success && $countingProvider->balanceCalls === 1;
$tests['manual balance refresh persists snapshot'] = $afterRefresh['result'] !== null && $afterRefresh['result']->value === '4321' && $afterRefresh['updated_at'] !== '';
$balanceService->snapshot();
$tests['subsequent balance render remains local'] = $countingProvider->balanceCalls === 1;


$GLOBALS['otp_login_pro_local_api_calls'] = array();
$GLOBALS['otp_login_pro_module_calls'] = array();
$GLOBALS['otp_login_pro_local_api_result'] = array(
    'result'=>'success',
    'access_token'=>'sso-secret-token-123',
    'redirect_url'=>'https://example.test/oauth/singlesignon.php?access_token=sso-secret-token-123',
);
$authUrl = (new AuthService())->createRedirectUrl(42);
$authApiCall = end($GLOBALS['otp_login_pro_local_api_calls']);
$authModuleCall = end($GLOBALS['otp_login_pro_module_calls']);
$authLogDump = json_encode(array('request'=>$authModuleCall['request'],'response'=>$authModuleCall['response'],'processed'=>$authModuleCall['processed']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$tests['sso uses CreateSsoToken'] = is_array($authApiCall) && $authApiCall['command'] === 'CreateSsoToken';
$tests['sso homepage omits invalid destination'] = is_array($authApiCall) && !array_key_exists('destination', $authApiCall['postData']);
$tests['sso returns WHMCS redirect url'] = $authUrl === 'https://example.test/oauth/singlesignon.php?access_token=sso-secret-token-123';
$tests['sso response is written to module log'] = is_array($authModuleCall) && $authModuleCall['action'] === 'auth.sso.response';
$tests['sso token is scrubbed from module log'] = strpos((string)$authLogDump, 'sso-secret-token-123') === false;

$GLOBALS['otp_login_pro_local_api_calls'] = array();
$GLOBALS['otp_login_pro_module_calls'] = array();
$GLOBALS['otp_login_pro_local_api_result'] = array(
    'result'=>'success',
    'access_token'=>'profile-token-secret',
    'redirect_url'=>'https://example.test/oauth/singlesignon.php?access_token=profile-token-secret',
);
$profileSsoUrl = (new AuthService())->createRedirectUrl(42, 'sso:custom_redirect', 'clientarea.php?action=details');
$profileSsoCall = end($GLOBALS['otp_login_pro_local_api_calls']);
$tests['new registration SSO targets profile completion'] = is_array($profileSsoCall)
    && $profileSsoCall['command'] === 'CreateSsoToken'
    && isset($profileSsoCall['postData']['destination'])
    && $profileSsoCall['postData']['destination'] === 'sso:custom_redirect'
    && isset($profileSsoCall['postData']['sso_redirect_path'])
    && $profileSsoCall['postData']['sso_redirect_path'] === 'clientarea.php?action=details'
    && strpos($profileSsoUrl, 'profile-token-secret') !== false;

$GLOBALS['otp_login_pro_local_api_result'] = array('result'=>'error','message'=>'Invalid destination');
$GLOBALS['otp_login_pro_activity_log'] = array();
$GLOBALS['otp_login_pro_module_calls'] = array();
$ssoFailureCaught = false;
try {
    (new AuthService())->createRedirectUrl(42);
} catch (RuntimeException $e) {
    $ssoFailureCaught = strpos($e->getMessage(), 'Invalid destination') !== false;
}
$tests['sso failure preserves WHMCS reason internally'] = $ssoFailureCaught;
$tests['sso failure leaves activity-log diagnostic'] = !empty($GLOBALS['otp_login_pro_activity_log']) && strpos($GLOBALS['otp_login_pro_activity_log'][0]['message'], 'Invalid destination') !== false;

$failed = 0;
foreach ($tests as $name => $ok) {
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $name . PHP_EOL;
    if (!$ok) { $failed++; }
}
exit($failed === 0 ? 0 : 1);
