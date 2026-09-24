<?php
namespace OtpLoginPro\WhmcsOtp\Contracts;

if (!defined('WHMCS')) {
    http_response_code(403);
    exit;
}

use OtpLoginPro\WhmcsOtp\Domain\SmsMessage;
use OtpLoginPro\WhmcsOtp\Domain\SmsResult;

/**
 * Contract implemented by every SMS gateway adapter.
 */
interface SmsProviderInterface
{
    /**
     * Send an OTP message through the provider.
     *
     * @param SmsMessage $message Message DTO.
     * @return SmsResult
     */
    public function send(SmsMessage $message);

    /**
     * Return a stable machine-readable provider key.
     *
     * @return string
     */
    public function key();
}
