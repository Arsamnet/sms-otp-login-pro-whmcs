<?php
namespace OtpLoginPro\WhmcsOtp\Contracts;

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
