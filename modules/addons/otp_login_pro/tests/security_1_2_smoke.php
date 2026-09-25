<?php
define('WHMCS', true);
require dirname(__DIR__) . '/lib/bootstrap.php';

use OtpLoginPro\WhmcsOtp\Support\Csrf;
use OtpLoginPro\WhmcsOtp\Support\Digits;
use OtpLoginPro\WhmcsOtp\Support\Input;
use OtpLoginPro\WhmcsOtp\Support\Phone;
use OtpLoginPro\WhmcsOtp\Support\UrlSecurity;
use OtpLoginPro\WhmcsOtp\Support\ModuleLogger;
use OtpLoginPro\WhmcsOtp\Support\AdminAccess;
use OtpLoginPro\WhmcsOtp\Domain\SmsMessage;
use OtpLoginPro\WhmcsOtp\Infrastructure\Http\HttpClient;
use OtpLoginPro\WhmcsOtp\Infrastructure\Sms\GenericHttpProvider;
use OtpLoginPro\WhmcsOtp\Infrastructure\Sms\KavenegarProvider;

if (!function_exists('logModuleCall')) {
    function logModuleCall($module,$action,$request,$response,$processed,$replaceValues=array()) {
        $GLOBALS['otp_login_pro_test_logs'][]=array($module,$action,$request,$response,$processed);
    }
}

class OtpLoginProSecurityFakeHttpClient extends HttpClient
{
    public $calls=array();
    public $response=array('ok'=>true,'status'=>200,'body'=>'','json'=>array(),'error'=>'');
    public function request($method,$url,array $headers=array(),$body=null,$timeout=10)
    {
        $this->calls[]=array('method'=>$method,'url'=>$url,'headers'=>$headers,'body'=>$body,'timeout'=>$timeout);
        return $this->response;
    }
}

$_SESSION = array();
$tests = array();
$tests['persian mobile normalizes'] = Phone::normalizeIranMobile('۰۹۱۲۱۲۳۴۵۶۷') === '+989121234567';
$tests['arabic mobile normalizes'] = Phone::normalizeIranMobile('٠٩١٢١٢٣٤٥٦٧') === '+989121234567';
$tests['mobile invisible unicode rejected'] = Phone::normalizeIranMobile("0912\u{200B}1234567") === '';
$tests['mobile letters rejected instead of stripped'] = Phone::normalizeIranMobile('0912x1234567') === '';
$tests['otp persian digits normalize'] = Digits::normalizeOtp('۱۲۳۴۵۶', 6, 6) === '123456';
$tests['otp arabic digits normalize'] = Digits::normalizeOtp('١٢٣٤٥٦', 6, 6) === '123456';
$tests['otp whitespace rejected'] = Digits::normalizeOtp('123 456', 6, 6) === '';
$tests['otp invisible unicode rejected'] = Digits::normalizeOtp("123\u{200B}456", 6, 6) === '';
$_POST = array('otp'=>array('123456','654321'));
$pollutionRejected = false;
try { Input::postString('otp', 32, ''); } catch (InvalidArgumentException $e) { $pollutionRejected = true; }
$tests['array injection rejected'] = $pollutionRejected;
$token = Csrf::token();
$tests['valid csrf accepted'] = Csrf::check($token) === true;
$tests['invalid csrf rejected'] = Csrf::check(str_repeat('0', 48)) === false;
$tests['private ipv4 rejected'] = UrlSecurity::isPublicIp('127.0.0.1') === false && UrlSecurity::isPublicIp('10.0.0.1') === false && UrlSecurity::isPublicIp('169.254.169.254') === false;
$tests['private ipv6 rejected'] = UrlSecurity::isPublicIp('::1') === false && UrlSecurity::isPublicIp('fd00::1') === false;
$tests['special and transition ipv6 rejected'] = UrlSecurity::isPublicIp('100::') === false && UrlSecurity::isPublicIp('2002:7f00:1::') === false && UrlSecurity::isPublicIp('64:ff9b::7f00:1') === false;
$tests['public ip accepted'] = UrlSecurity::isPublicIp('8.8.8.8') === true;
$tests['sso redirect requires exact https origin'] = UrlSecurity::isSameOriginHttps('https://billing.example/clientarea.php?token=abc','https://billing.example') === true
    && UrlSecurity::isSameOriginHttps('http://billing.example/clientarea.php','http://billing.example') === false
    && UrlSecurity::isSameOriginHttps('https://evil.example/clientarea.php','https://billing.example') === false
    && UrlSecurity::isSameOriginHttps('//evil.example/path','https://billing.example') === false
    && UrlSecurity::isSameOriginHttps('%2f%2fevil.example','https://billing.example') === false
    && UrlSecurity::isSameOriginHttps('https://billing.example\\@evil.example/clientarea.php','https://billing.example') === false;

$permissionCheck=new ReflectionMethod(AdminAccess::class,'moduleListContains');
$permissionCheck->setAccessible(true);
$tests['explicit false admin module permission denied'] = $permissionCheck->invoke(null,array('otp_login_pro'=>false),'otp_login_pro') === false
    && $permissionCheck->invoke(null,array('otp_login_pro'=>true),'otp_login_pro') === true;

$sms=new SmsMessage('+989121234567','pattern','Code 123456','login',array('token'=>'123456'),'1000','123456');
$fake=new OtpLoginProSecurityFakeHttpClient();
$genericConfig=array('api_key'=>'secret-key','generic_url'=>'https://sms.example/send','generic_method'=>'GET','generic_headers_json'=>'{}','generic_body_template'=>'code={{otp}}','generic_message_id_path'=>'data.id');
$generic=new GenericHttpProvider($fake,$genericConfig);
$tests['generic otp GET fails closed before transport'] = $generic->send($sms)->success === false && count($fake->calls) === 0;
$genericConfig['generic_method']='POST_FORM'; $genericConfig['generic_url']='https://sms.example/send?key=secret-key';
$generic=new GenericHttpProvider($fake,$genericConfig);
$tests['generic credential in URL fails closed'] = $generic->send($sms)->success === false && count($fake->calls) === 0;
$genericConfig['generic_url']='https://sms.example/send';
$genericConfig['generic_method']='POST_FORM'; $genericConfig['generic_message_id_path']='';
$generic=new GenericHttpProvider($fake,$genericConfig);
$tests['generic missing success contract fails closed'] = $generic->send($sms)->success === false && count($fake->calls) === 0;
$genericConfig['generic_message_id_path']='data.id';
$fake->response=array('ok'=>true,'status'=>200,'body'=>'{}','json'=>array(),'error'=>'');
$generic=new GenericHttpProvider($fake,$genericConfig);
$tests['generic malformed 2xx response fails closed'] = $generic->send($sms)->success === false;
$fake->response=array('ok'=>true,'status'=>200,'body'=>'{"data":{"id":"m-1"}}','json'=>array('data'=>array('id'=>'m-1')),'error'=>'');
$generic=new GenericHttpProvider($fake,$genericConfig);
$tests['generic explicit success contract accepted'] = $generic->send($sms)->success === true;

$kavenegarHttp=new OtpLoginProSecurityFakeHttpClient();
$kavenegarHttp->response=array('ok'=>true,'status'=>200,'body'=>'{}','json'=>array('return'=>array('status'=>200),'entries'=>array(array('messageid'=>'42'))),'error'=>'');
$kavenegar=new KavenegarProvider($kavenegarHttp,'provider-secret');
$kavenegarResult=$kavenegar->send($sms);
$kavenegarCall=$kavenegarHttp->calls[0];
$tests['kavenegar otp uses post body not query'] = $kavenegarResult->success === true && $kavenegarCall['method'] === 'POST'
    && strpos($kavenegarCall['url'],'?') === false && strpos((string)$kavenegarCall['body'],'token=123456') !== false;

$GLOBALS['otp_login_pro_test_logs']=array();
ModuleLogger::event('security.redaction.test',array('otp'=>'123456','mobile'=>'+989121234567','email'=>'alice@example.com'),array('authorization'=>'Bearer provider-secret'));
$serializedLogs=serialize($GLOBALS['otp_login_pro_test_logs']);
$tests['operational logs redact otp credentials and pii'] = strpos($serializedLogs,'123456') === false && strpos($serializedLogs,'+989121234567') === false && strpos($serializedLogs,'alice@example.com') === false && strpos($serializedLogs,'Bearer provider-secret') === false;

$root=dirname(__DIR__);
$read=function($p)use($root){return file_get_contents($root.'/'.$p);};
$otp=$read('lib/Application/OtpService.php');
$challenge=$read('lib/Infrastructure/Persistence/ChallengeRepository.php');
$resolver=$read('lib/Application/ClientResolver.php');
$client=$read('lib/Application/ClientController.php');
$auth=$read('lib/Application/AuthService.php');
$http=$read('lib/Infrastructure/Http/HttpClient.php');
$genericSource=$read('lib/Infrastructure/Sms/GenericHttpProvider.php');
$kavenegarSource=$read('lib/Infrastructure/Sms/KavenegarProvider.php');
$admin=$read('lib/Application/AdminController.php');
$auditRepo=$read('lib/Infrastructure/Persistence/AuditRepository.php');
$messageRepo=$read('lib/Infrastructure/Persistence/MessageRepository.php');
$updater=$read('lib/Application/UpdateManager.php');
$adminAjax=$read('admin-ajax.php');
$installer=$read('lib/Support/Installer.php');
$hasher=$read('lib/Support/SecurityHasher.php');
$hooks=$read('hooks.php');
$loginJs=$read('assets/js/login.js');

$tests['old otp superseded on successful resend'] = strpos($otp,'invalidatePendingForIdentities') !== false && strpos($challenge,"'superseded'") !== false;
$tests['concurrent verify requires atomic claim'] = strpos($otp,'claimForVerification') !== false && strpos($challenge,"->where('status', 'pending')") !== false && strpos($challenge,"'status'=>'verifying'") !== false;
$tests['otp single use conditional finalization'] = strpos($challenge,"->where('status', 'verifying')") !== false && strpos($challenge,"'status'=>'verified'") !== false;
$tests['legacy pending challenges invalidated on upgrade'] = strpos($installer,"whereNull('otp_length')") !== false && strpos($installer,"'status'=>'superseded'") !== false;
$tests['otp verification only accepts keyed hash'] = strpos($hasher,"strpos(\$stored, 'h1:') !== 0") !== false && strpos($hasher,'password_verify') === false;
$tests['verification bound to server session'] = strpos($otp,"hash('session'") !== false && strpos($otp,'session_mismatch') !== false;
$tests['multi-client mobile fails closed'] = strpos($resolver,'count($matches) !== 1') !== false && strpos($resolver,"'status'=>'ambiguous'") !== false;
$tests['closed client fails closed'] = strpos($resolver,"strcasecmp(\$status, 'Closed')") !== false && strpos($resolver,"'status'=>'blocked'") !== false;
$tests['mobile ownership re-resolved before sso'] = substr_count($otp,'$this->resolver->resolve($mobile)') >= 1 && strpos($otp,'ACCOUNT_MAPPING_CHANGED') !== false;
$tests['server side multidimensional request rate limits'] = strpos($otp,'request:global:minute') !== false && strpos($otp,'request:ip:') !== false && strpos($otp,'request:session:') !== false && strpos($otp,'request:identity:') !== false && strpos($otp,'request:client:') !== false;
$tests['server side resend limits'] = strpos($otp,'resend:identity:') !== false && strpos($otp,'resend:ip:') !== false && strpos($otp,'resend:session:') !== false;
$tests['server side verify limits'] = strpos($otp,'verify:global:minute') !== false && strpos($otp,'verify:ip:') !== false && strpos($otp,'verify:session:') !== false && strpos($otp,'verify:identity:') !== false;
$tests['distributed registration has global hourly and daily caps'] = strpos($otp,'registration:global:hour') !== false && strpos($otp,'registration:global:day') !== false;
$tests['auth responses are no-store'] = strpos($client,'Cache-Control: private, no-store') !== false && strpos($hooks,'Cache-Control: private, no-store') !== false;
$tests['auth request uses strict scalar input'] = strpos($client,"Input::postString('mobile'") !== false && strpos($client,"Input::postString('otp'") !== false && strpos($client,"Input::postString('challenge'") !== false;
$tests['configured six to eight digit otp length reaches browser'] = strpos($hooks,"settings->get('otp_length','6')") !== false && strpos($loginJs,'activeOtpLength') !== false && strpos($loginJs,"slice(0, activeOtpLength)") !== false;
$tests['redirect destination is allowlisted'] = strpos($auth,"sso:custom_redirect") !== false && strpos($auth,"clientarea.php?action=details") !== false && strpos($auth,'SSO_DESTINATION_REJECTED') !== false;
$tests['returned sso redirect must be same origin'] = strpos($auth,'sameOriginRedirect') !== false;
$tests['returned sso redirect requires https'] = strpos($auth,'UrlSecurity::isSameOriginHttps') !== false;
$tests['provider http forbids redirects and validates tls'] = strpos($http,'CURLOPT_FOLLOWLOCATION,false') !== false && strpos($http,'CURLOPT_SSL_VERIFYPEER,true') !== false && strpos($http,'CURLOPT_SSL_VERIFYHOST,2') !== false;
$tests['provider dns is pinned after public address validation'] = strpos($http,'UrlSecurity::validatePublicHttps') !== false && strpos($http,'CURLOPT_RESOLVE') !== false;
$tests['provider forbids authority and framing header overrides'] = strpos($http,"'host','content-length','transfer-encoding','connection'") !== false;
$tests['generic provider requires post and response contract'] = strpos($genericSource,"array('POST_JSON','POST_FORM')") !== false && strpos($genericSource,'HTTP 2xx alone is never proof') !== false;
$tests['generic admin configuration excludes get'] = strpos($admin,"'GET'=>'GET'") === false && strpos($admin,'validation_generic_message_id_path') !== false;
$tests['provider urls reject api key credentials'] = strpos($genericSource,'urlContainsCredential') !== false && strpos($admin,'validation_generic_url_secret') !== false;
$tests['security audit and message logging are fail safe'] = strpos($auditRepo,'security.audit_write_failed') !== false && strpos($messageRepo,'security.message_archive_write_failed') !== false;
$tests['updater rejects alternate URL authorities and archive types'] = strpos($updater,"!empty(\$parts['user'])") !== false && strpos($updater,'assertExtractedTreeSafe') !== false && strpos($updater,'CURLOPT_PROTOCOLS') !== false;
$tests['support download is post csrf protected'] = strpos($adminAjax,"REQUEST_METHOD'] === 'POST'") !== false && strpos($adminAjax,"Input::postString('otp_login_pro_admin_csrf'") !== false && strpos($adminAjax,"Input::getString('token'") === false;
$tests['daily cleanup configured'] = strpos($hooks,"add_hook('DailyCronJob'") !== false && strpos($hooks,'expireElapsed') !== false && strpos($hooks,'$limits->cleanup') !== false;

$danger = '/\\b(eval|exec|shell_exec|system|passthru|proc_open|popen|unserialize|extract)\\s*\\(/';
$bad = array();
$it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS));
foreach($it as $file){if($file->isFile() && substr($file->getFilename(),-4)==='.php'){$src=file_get_contents($file->getPathname());if(preg_match($danger,$src)){$bad[]=$file->getPathname();}}}
$tests['dangerous php primitives absent'] = !$bad;
$jsBad=false;
foreach(glob($root.'/assets/js/*.js') as $f){$src=file_get_contents($f);if(preg_match('/localStorage|sessionStorage|document\\.cookie|innerHTML|outerHTML|insertAdjacentHTML|document\\.write|eval\\(/',$src)){$jsBad=true;}}
$tests['unsafe browser storage and dom sinks absent'] = !$jsBad;

$failed=0;
foreach($tests as $name=>$ok){echo ($ok?'[PASS] ':'[FAIL] ').$name.PHP_EOL; if(!$ok){$failed++;}}
echo "Security smoke tests: ".(count($tests)-$failed)."/".count($tests)." passed\n";
exit($failed?1:0);
