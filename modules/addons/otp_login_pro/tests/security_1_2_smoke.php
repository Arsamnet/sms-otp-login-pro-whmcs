<?php
define('WHMCS', true);
require dirname(__DIR__) . '/lib/bootstrap.php';

use OtpLoginPro\WhmcsOtp\Support\Csrf;
use OtpLoginPro\WhmcsOtp\Support\Digits;
use OtpLoginPro\WhmcsOtp\Support\Input;
use OtpLoginPro\WhmcsOtp\Support\Phone;
use OtpLoginPro\WhmcsOtp\Support\UrlSecurity;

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
$tests['public ip accepted'] = UrlSecurity::isPublicIp('8.8.8.8') === true;

$root=dirname(__DIR__);
$read=function($p)use($root){return file_get_contents($root.'/'.$p);};
$otp=$read('lib/Application/OtpService.php');
$challenge=$read('lib/Infrastructure/Persistence/ChallengeRepository.php');
$resolver=$read('lib/Application/ClientResolver.php');
$client=$read('lib/Application/ClientController.php');
$auth=$read('lib/Application/AuthService.php');
$http=$read('lib/Infrastructure/Http/HttpClient.php');
$adminAjax=$read('admin-ajax.php');
$installer=$read('lib/Support/Installer.php');
$hasher=$read('lib/Support/SecurityHasher.php');
$hooks=$read('hooks.php');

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
$tests['auth responses are no-store'] = strpos($client,'Cache-Control: private, no-store') !== false && strpos($hooks,'Cache-Control: private, no-store') !== false;
$tests['auth request uses strict scalar input'] = strpos($client,"Input::postString('mobile'") !== false && strpos($client,"Input::postString('otp'") !== false && strpos($client,"Input::postString('challenge'") !== false;
$tests['redirect destination is allowlisted'] = strpos($auth,"sso:custom_redirect") !== false && strpos($auth,"clientarea.php?action=details") !== false && strpos($auth,'SSO_DESTINATION_REJECTED') !== false;
$tests['returned sso redirect must be same origin'] = strpos($auth,'sameOriginRedirect') !== false;
$tests['provider http forbids redirects and validates tls'] = strpos($http,'CURLOPT_FOLLOWLOCATION,false') !== false && strpos($http,'CURLOPT_SSL_VERIFYPEER,true') !== false && strpos($http,'CURLOPT_SSL_VERIFYHOST,2') !== false;
$tests['provider dns is pinned after public address validation'] = strpos($http,'UrlSecurity::validatePublicHttps') !== false && strpos($http,'CURLOPT_RESOLVE') !== false;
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
