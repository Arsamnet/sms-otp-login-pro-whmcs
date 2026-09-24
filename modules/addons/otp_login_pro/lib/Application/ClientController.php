<?php
namespace OtpLoginPro\WhmcsOtp\Application;

if (!defined('WHMCS')) {
    http_response_code(403);
    exit;
}

use OtpLoginPro\WhmcsOtp\Support\Container;
use OtpLoginPro\WhmcsOtp\Support\Csrf;
use OtpLoginPro\WhmcsOtp\Support\Input;
use OtpLoginPro\WhmcsOtp\Support\Installer;
use OtpLoginPro\WhmcsOtp\Support\Lang;
use OtpLoginPro\WhmcsOtp\Support\ModuleLogger;
use WHMCS\Database\Capsule;

/** Handles OTP AJAX requests and direct module-route handoff to WHMCS login. */
class ClientController
{
    /** @param array<string,mixed> $vars WHMCS addon variables. @return array<string,mixed> */
    public function handle(array $vars)
    {
        Installer::ensureSchema();
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['otp_login_pro_action'])) {
            $this->handleAjax();
        }
        $systemUrl=rtrim((string)Capsule::table('tblconfiguration')->where('setting','SystemURL')->value('value'),'/');
        ModuleLogger::event('auth.login_page.direct_module_handoff',array('method'=>isset($_SERVER['REQUEST_METHOD'])?(string)$_SERVER['REQUEST_METHOD']:'GET'),array('result'=>'redirect','target'=>'clientarea.php'));
        header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: 0');
        header('Location: '.$systemUrl.'/clientarea.php',true,302);
        exit;
    }

    /** Process request/verify AJAX actions and terminate with JSON. @return void */
    private function handleAjax()
    {
        $started=microtime(true);
        $this->securityHeaders();
        try {
            $csrf=Input::postString('csrf',128,'');
        } catch (\InvalidArgumentException $e) {
            $this->emit(array('ok'=>false,'code'=>'OTP-SEC-001','message'=>Lang::t('error_session_expired')),'', $started,419);
        }
        if (!Csrf::check($csrf)) {
            $this->emit(array('ok'=>false,'code'=>'OTP-SEC-001','message'=>Lang::t('error_session_expired')),'',$started,419);
        }

        $ip=isset($_SERVER['REMOTE_ADDR'])?(string)$_SERVER['REMOTE_ADDR']:'';
        $sessionId=session_id();
        try {
            $action=Input::postString('otp_login_pro_action',16,'');
            $requestId=Input::postString('request_id',96,'');
        } catch (\InvalidArgumentException $e) {
            $this->emit(array('ok'=>false,'code'=>'OTP-REQ-400','message'=>Lang::t('error_invalid_request')),'',$started,400);
        }
        if (!in_array($action,array('request','verify'),true)) {
            $this->emit(array('ok'=>false,'code'=>'OTP-REQ-400','message'=>Lang::t('error_invalid_request')),$action,$started,400);
        }
        if ($requestId!=='' && !preg_match('/^[A-Za-z0-9_-]{8,80}$/D',$requestId)) {
            $this->emit(array('ok'=>false,'code'=>'OTP-REQ-400','message'=>Lang::t('error_invalid_request')),$action,$started,400);
        }
        $cacheKey=$requestId!==''?$action.':'.$requestId:'';

        $this->cleanupIdempotencyCache();
        if ($cacheKey!=='' && isset($_SESSION['otp_login_pro_idempotency'][$cacheKey])) {
            $cached=$_SESSION['otp_login_pro_idempotency'][$cacheKey];
            if (is_array($cached) && !empty($cached['expires']) && (int)$cached['expires']>=time() && isset($cached['result']) && is_array($cached['result'])) {
                ModuleLogger::event('auth.ajax.idempotency_hit',array('action'=>$action,'request_id'=>$requestId),array('result'=>'cached'));
                $this->emit($cached['result'],$action,$started,200,false);
            }
        }

        ModuleLogger::event('auth.ajax.request',array('action'=>$action,'request_id'=>$requestId),array('result'=>'received'));
        try {
            if ($action==='request') {
                $mobile=Input::postString('mobile',64,'');
                $result=Container::otp()->request($mobile,$ip,$sessionId);
            } else {
                $challenge=Input::postString('challenge',64,'');
                $otp=Input::postString('otp',32,'');
                $result=Container::otp()->verify($challenge,$otp,$ip,$sessionId);
            }
        } catch (\InvalidArgumentException $e) {
            $result=array('ok'=>false,'code'=>'OTP-REQ-400','message'=>Lang::t('error_invalid_request'));
        } catch (\Exception $e) {
            ModuleLogger::event('auth.ajax.exception',array('action'=>$action,'request_id'=>$requestId),array('result'=>'failure','exception'=>get_class($e),'message'=>$e->getMessage()));
            $result=array('ok'=>false,'code'=>'OTP-SRV-001','message'=>Lang::t('error_server_connection'));
        } catch (\Throwable $e) {
            ModuleLogger::event('auth.ajax.throwable',array('action'=>$action,'request_id'=>$requestId),array('result'=>'failure','exception'=>get_class($e),'message'=>$e->getMessage()));
            $result=array('ok'=>false,'code'=>'OTP-SRV-001','message'=>Lang::t('error_server_connection'));
        }

        ModuleLogger::event('auth.ajax.response',array('action'=>$action,'request_id'=>$requestId),array(
            'result'=>!empty($result['ok'])?'success':'failure','code'=>isset($result['code'])?(string)$result['code']:'',
            'resend_after'=>isset($result['resend_after'])?(int)$result['resend_after']:null,
            'profile_required'=>isset($result['profile_required'])?(int)$result['profile_required']:null,
        ));
        if ($requestId!=='') { $result['request_id']=$requestId; }
        if ($cacheKey!=='') {
            if (!isset($_SESSION['otp_login_pro_idempotency']) || !is_array($_SESSION['otp_login_pro_idempotency'])) { $_SESSION['otp_login_pro_idempotency']=array(); }
            $ttl=!empty($result['ok']) && $action==='verify' ? 45 : (!empty($result['ok']) ? 180 : 30);
            $_SESSION['otp_login_pro_idempotency'][$cacheKey]=array('expires'=>time()+$ttl,'result'=>$result);
        }
        $this->emit($result,$action,$started,200);
    }

    /** @return void */
    private function securityHeaders()
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: 0');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: no-referrer');
    }

    /**
     * Emit JSON after a small response floor to reduce practical account-state
     * timing differences. This is defense-in-depth; rate limits remain primary.
     *
     * @param array<string,mixed> $result Response.
     * @param string $action Action.
     * @param float $started Start time.
     * @param int $status HTTP status.
     * @param bool $timing Whether to enforce timing floor.
     * @return void
     */
    private function emit(array $result,$action,$started,$status=200,$timing=true)
    {
        if ($timing && in_array($action,array('request','verify'),true)) {
            $floorMs=$action==='request' ? 900+random_int(0,150) : 180+random_int(0,60);
            $elapsedMs=(int)round((microtime(true)-(float)$started)*1000);
            if ($elapsedMs<$floorMs) { usleep(($floorMs-$elapsedMs)*1000); }
        }
        http_response_code((int)$status);
        echo json_encode($result,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);
        exit;
    }

    /** @return void */
    private function cleanupIdempotencyCache()
    {
        if (!isset($_SESSION['otp_login_pro_idempotency']) || !is_array($_SESSION['otp_login_pro_idempotency'])) { $_SESSION['otp_login_pro_idempotency']=array(); return; }
        $now=time(); foreach($_SESSION['otp_login_pro_idempotency'] as $key=>$entry){if(!is_array($entry)||empty($entry['expires'])||(int)$entry['expires']<$now){unset($_SESSION['otp_login_pro_idempotency'][$key]);}}
        if(count($_SESSION['otp_login_pro_idempotency'])>20){$_SESSION['otp_login_pro_idempotency']=array_slice($_SESSION['otp_login_pro_idempotency'],-20,null,true);}
    }
}
