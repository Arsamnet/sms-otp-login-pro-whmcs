<?php
namespace OtpLoginPro\WhmcsOtp\Application;

if (!defined('WHMCS')) {
    http_response_code(403);
    exit;
}

use OtpLoginPro\WhmcsOtp\Support\Container;
use OtpLoginPro\WhmcsOtp\Support\Csrf;
use OtpLoginPro\WhmcsOtp\Support\Lang;
use OtpLoginPro\WhmcsOtp\Support\Input;

/**
 * Handles administrator-only AJAX operations for archived SMS messages.
 */
final class AdminMessageController
{
    /**
     * Refresh the delivery status of a single archived message.
     *
     * @return void
     */
    public function handle()
    {
        if (!isset($_SERVER['REQUEST_METHOD']) || strtoupper((string) $_SERVER['REQUEST_METHOD']) !== 'POST') {
            $this->respond(405, array('ok'=>false,'message'=>Lang::t('error_invalid_request')));
            return;
        }
        try { $token=Input::postString('otp_login_pro_admin_csrf',128,''); } catch (\InvalidArgumentException $e) { $token=''; }
        if (!Csrf::check($token)) {
            $this->respond(419, array('ok'=>false,'message'=>Lang::t('csrf_expired')));
            return;
        }
        try { $idRaw=Input::postString('message_id',20,'0'); } catch (\InvalidArgumentException $e) { $idRaw='0'; }
        $id=preg_match('/^[0-9]+$/D',$idRaw)?(int)$idRaw:0;
        if ($id <= 0) {
            $this->respond(422, array('ok'=>false,'message'=>Lang::t('delivery_status_invalid_message')));
            return;
        }

        $result = Container::deliveryStatus()->refresh($id);
        if (!$result->success) {
            $messageKey = 'delivery_error_' . $result->message;
            $message = Lang::t($messageKey);
            if ($message === $messageKey) {
                $message = Lang::t('delivery_status_failed');
            }
            $this->respond(422, array('ok'=>false,'message'=>$message));
            return;
        }

        $row = Container::messages()->find($id);
        $checkedAt = $row && isset($row->delivery_checked_at) ? (string) $row->delivery_checked_at : date('Y-m-d H:i:s');
        $this->respond(200, array(
            'ok'=>true,
            'status'=>$result->status,
            'status_label'=>Lang::t('delivery_' . $result->status),
            'provider_label'=>$result->providerLabel,
            'checked_at'=>$checkedAt,
            'checked_label'=>Lang::t('delivery_checked_at', array('time'=>$checkedAt)),
            'message'=>Lang::t('delivery_status_updated'),
        ));
    }

    /**
     * Emit JSON without exposing raw provider data.
     *
     * @param int $status HTTP status.
     * @param array<string,mixed> $payload Response payload.
     * @return void
     */
    private function respond($status, array $payload)
    {
        http_response_code((int) $status);
        header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0'); header('Pragma: no-cache'); header('Expires: 0'); header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: no-referrer');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    }
}
