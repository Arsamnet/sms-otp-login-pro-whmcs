<?php
namespace OtpLoginPro\WhmcsOtp\Contracts;

if (!defined('WHMCS')) {
    http_response_code(403);
    exit;
}

use OtpLoginPro\WhmcsOtp\Domain\DeliveryStatusResult;

/**
 * Optional contract for SMS providers that expose delivery-report APIs.
 */
interface DeliveryStatusProviderInterface
{
    /**
     * Retrieve the latest provider-side delivery status for a sent message.
     *
     * @param string $providerMessageId Provider message or bulk identifier.
     * @return DeliveryStatusResult
     */
    public function getDeliveryStatus($providerMessageId);
}
