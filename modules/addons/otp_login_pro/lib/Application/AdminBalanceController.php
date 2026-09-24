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
 * Handles the authenticated administrator-only provider-credit refresh endpoint.
 */
final class AdminBalanceController
{
    /**
     * Process a balance refresh request and emit a JSON response.
     *
     * @return void
     */
    public function handle()
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');

        if (!isset($_SERVER['REQUEST_METHOD']) || strtoupper((string) $_SERVER['REQUEST_METHOD']) !== 'POST') {
            $this->respond(405, array('ok'=>false, 'message'=>Lang::t('error_invalid_request')));
            return;
        }

        try { $action=Input::postString('otp_login_pro_admin_action',40,''); } catch (\InvalidArgumentException $e) { $action=''; }
        if ($action !== 'refresh_balance') {
            $this->respond(400, array('ok'=>false, 'message'=>Lang::t('error_invalid_request')));
            return;
        }

        try { $token=Input::postString('otp_login_pro_admin_csrf',128,''); } catch (\InvalidArgumentException $e) { $token=''; }
        if (!Csrf::check($token)) {
            $this->respond(419, array('ok'=>false, 'message'=>Lang::t('csrf_expired')));
            return;
        }

        $settings = Container::settings();
        $provider = (string) $settings->get('provider', '');
        $hasKey = (string) $settings->get('api_key_' . $provider, '') !== '';
        if (!$hasKey) {
            $hasKey = $settings->get('api_key', '') !== '' && $settings->get('api_key_provider', '') === $provider;
        }

        if ($provider === '' || !$hasKey) {
            $this->respond(422, array('ok'=>false, 'message'=>Lang::t('balance_not_configured')));
            return;
        }

        $balanceService = Container::balance();
        if (!$balanceService->canRefresh()) {
            $this->respond(422, array('ok'=>false, 'message'=>Lang::t('balance_unavailable')));
            return;
        }

        $result = $balanceService->refresh();
        $snapshot = $balanceService->snapshot();

        if (!$result->success) {
            $this->respond(502, array(
                'ok'=>false,
                'message'=>Lang::t('balance_refresh_failed'),
                'checked_at'=>isset($snapshot['checked_at']) ? (string) $snapshot['checked_at'] : '',
            ));
            return;
        }

        $updatedAt = isset($snapshot['updated_at']) ? (string) $snapshot['updated_at'] : '';
        $this->respond(200, array(
            'ok'=>true,
            'message'=>Lang::t('balance_refresh_success'),
            'value'=>$this->formatBalance($result->value),
            'unit'=>(string) $result->unit,
            'updated_at'=>$updatedAt,
            'updated_label'=>$updatedAt !== ''
                ? Lang::t('balance_last_updated', array('time'=>$updatedAt))
                : Lang::t('balance_never_updated'),
        ));
    }

    /**
     * Emit a JSON response without exposing provider diagnostics.
     *
     * @param int $status HTTP status code.
     * @param array<string,mixed> $payload Response payload.
     * @return void
     */
    private function respond($status, array $payload)
    {
        http_response_code((int) $status);
        header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0'); header('Pragma: no-cache'); header('Expires: 0'); header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: no-referrer');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    }

    /**
     * Format a provider balance for administration display.
     *
     * @param string|int|float $value Balance value.
     * @return string
     */
    private function formatBalance($value)
    {
        if (!is_numeric($value)) {
            return (string) $value;
        }
        $number = (float) $value;
        $decimals = abs($number - round($number)) > 0.00001 ? 2 : 0;
        return number_format($number, $decimals, '.', ',');
    }
}
