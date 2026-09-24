<?php
namespace OtpLoginPro\WhmcsOtp\Contracts;

if (!defined('WHMCS')) {
    http_response_code(403);
    exit;
}

use OtpLoginPro\WhmcsOtp\Domain\BalanceResult;

/**
 * Optional capability for SMS providers that expose account credit.
 */
interface BalanceProviderInterface
{
    /**
     * Fetch the current provider account balance.
     *
     * @return BalanceResult
     */
    public function getBalance();
}
