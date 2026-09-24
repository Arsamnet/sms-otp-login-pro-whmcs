<?php
namespace OtpLoginPro\WhmcsOtp\Domain;

if (!defined('WHMCS')) {
    http_response_code(403);
    exit;
}

/**
 * Provider-neutral SMS delivery result.
 */
class SmsResult
{
    /** @var bool */
    public $success;
    /** @var string */
    public $message;
    /** @var string|null */
    public $providerMessageId;
    /** @var array<string,mixed> */
    public $raw;

    /**
     * @param bool $success Whether the provider accepted the request.
     * @param string $message Human-readable result.
     * @param string|null $providerMessageId Provider message identifier.
     * @param array<string,mixed> $raw Sanitized provider response.
     */
    public function __construct($success, $message, $providerMessageId = null, array $raw = array())
    {
        $this->success = (bool) $success;
        $this->message = (string) $message;
        $this->providerMessageId = $providerMessageId !== null ? (string) $providerMessageId : null;
        $this->raw = $raw;
    }
}
