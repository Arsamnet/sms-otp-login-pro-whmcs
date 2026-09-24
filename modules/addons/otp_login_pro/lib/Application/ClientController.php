<?php
namespace OtpLoginPro\WhmcsOtp\Application;

use OtpLoginPro\WhmcsOtp\Support\Container;
use OtpLoginPro\WhmcsOtp\Support\Csrf;
use OtpLoginPro\WhmcsOtp\Support\Lang;
use OtpLoginPro\WhmcsOtp\Support\ModuleLogger;
use OtpLoginPro\WhmcsOtp\Support\Installer;
use WHMCS\Database\Capsule;

/**
 * Handles OTP AJAX requests and direct module-route handoff to WHMCS login.
 */
class ClientController
{
    /**
     * Build WHMCS addon client-area response or emit AJAX JSON.
     *
     * The normal user-facing login page is the native WHMCS login page. Hooks
     * enhance that page in-place with the unified OTP/password interface.
     *
     * @param array<string,mixed> $vars WHMCS addon variables.
     * @return array<string,mixed>
     */
    public function handle(array $vars)
    {
        Installer::ensureSchema();
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['otp_login_pro_action'])) {
            $this->handleAjax();
        }

        $systemUrl = rtrim((string) Capsule::table('tblconfiguration')->where('setting','SystemURL')->value('value'),'/');
        ModuleLogger::event('auth.login_page.direct_module_handoff', array(
            'method'=>isset($_SERVER['REQUEST_METHOD']) ? (string) $_SERVER['REQUEST_METHOD'] : 'GET',
        ), array(
            'result'=>'redirect',
            'target'=>'clientarea.php',
        ));
        header('Location: ' . $systemUrl . '/clientarea.php', true, 302);
        exit;
    }

    /**
     * Process request/verify AJAX actions and terminate with JSON.
     *
     * @return void
     */
    private function handleAjax()
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        if (!Csrf::check(isset($_POST['csrf']) ? $_POST['csrf'] : '')) {
            http_response_code(419);
            echo json_encode(array('ok'=>false,'code'=>'OTP-SEC-001','message'=>Lang::t('error_session_expired')),JSON_UNESCAPED_UNICODE);
            exit;
        }

        $ip = isset($_SERVER['REMOTE_ADDR']) ? (string)$_SERVER['REMOTE_ADDR'] : '';
        $action = isset($_POST['otp_login_pro_action']) ? (string) $_POST['otp_login_pro_action'] : '';
        $requestId = isset($_POST['request_id']) ? preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $_POST['request_id']) : '';
        $cacheKey = $requestId !== '' ? $action . ':' . substr($requestId, 0, 80) : '';

        $this->cleanupIdempotencyCache();
        if ($cacheKey !== '' && isset($_SESSION['otp_login_pro_idempotency'][$cacheKey])) {
            $cached = $_SESSION['otp_login_pro_idempotency'][$cacheKey];
            if (is_array($cached) && !empty($cached['expires']) && (int) $cached['expires'] >= time() && isset($cached['result']) && is_array($cached['result'])) {
                ModuleLogger::event('auth.ajax.idempotency_hit', array('action'=>$action,'request_id'=>$requestId), array('result'=>'cached'));
                echo json_encode($cached['result'],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
                exit;
            }
        }

        ModuleLogger::event('auth.ajax.request', array(
            'action'=>$action,
            'request_id'=>$requestId,
        ), array('result'=>'received'));

        try {
            if ($action === 'request') {
                $result = Container::otp()->request(
                    isset($_POST['mobile']) ? $_POST['mobile'] : '',
                    $ip
                );
            } elseif ($action === 'verify') {
                $result = Container::otp()->verify(
                    isset($_POST['challenge']) ? $_POST['challenge'] : '',
                    isset($_POST['otp']) ? $_POST['otp'] : '',
                    $ip
                );
            } else {
                $result = array('ok'=>false,'code'=>'OTP-REQ-400','message'=>Lang::t('error_invalid_request'));
            }
        } catch (\Exception $e) {
            ModuleLogger::event('auth.ajax.exception', array('action'=>$action,'request_id'=>$requestId), array(
                'result'=>'failure','exception'=>get_class($e),'message'=>$e->getMessage(),
            ));
            http_response_code(500);
            $result = array('ok'=>false,'code'=>'OTP-SRV-001','message'=>Lang::t('error_server_connection'));
        } catch (\Throwable $e) {
            ModuleLogger::event('auth.ajax.throwable', array('action'=>$action,'request_id'=>$requestId), array(
                'result'=>'failure','exception'=>get_class($e),'message'=>$e->getMessage(),
            ));
            http_response_code(500);
            $result = array('ok'=>false,'code'=>'OTP-SRV-001','message'=>Lang::t('error_server_connection'));
        }

        ModuleLogger::event('auth.ajax.response', array(
            'action'=>$action,
            'request_id'=>$requestId,
        ), array(
            'result'=>!empty($result['ok']) ? 'success' : 'failure',
            'code'=>isset($result['code']) ? (string) $result['code'] : '',
            'resend_after'=>isset($result['resend_after']) ? (int) $result['resend_after'] : null,
            'profile_required'=>isset($result['profile_required']) ? (int) $result['profile_required'] : null,
        ));

        if ($requestId !== '') {
            $result['request_id'] = $requestId;
        }
        if ($cacheKey !== '') {
            if (!isset($_SESSION['otp_login_pro_idempotency']) || !is_array($_SESSION['otp_login_pro_idempotency'])) {
                $_SESSION['otp_login_pro_idempotency'] = array();
            }
            $_SESSION['otp_login_pro_idempotency'][$cacheKey] = array(
                'expires'=>time()+180,
                'result'=>$result,
            );
        }

        echo json_encode($result,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        exit;
    }

    /**
     * Remove stale AJAX idempotency responses from the current WHMCS session.
     *
     * @return void
     */
    private function cleanupIdempotencyCache()
    {
        if (!isset($_SESSION['otp_login_pro_idempotency']) || !is_array($_SESSION['otp_login_pro_idempotency'])) {
            $_SESSION['otp_login_pro_idempotency'] = array();
            return;
        }
        $now = time();
        foreach ($_SESSION['otp_login_pro_idempotency'] as $key=>$entry) {
            if (!is_array($entry) || empty($entry['expires']) || (int) $entry['expires'] < $now) {
                unset($_SESSION['otp_login_pro_idempotency'][$key]);
            }
        }
        if (count($_SESSION['otp_login_pro_idempotency']) > 20) {
            $_SESSION['otp_login_pro_idempotency'] = array_slice($_SESSION['otp_login_pro_idempotency'], -20, null, true);
        }
    }
}
