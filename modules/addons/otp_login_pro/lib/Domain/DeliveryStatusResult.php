<?php
namespace OtpLoginPro\WhmcsOtp\Domain;

if (!defined('WHMCS')) {
    http_response_code(403);
    exit;
}

/**
 * Provider-neutral delivery status result.
 */
class DeliveryStatusResult
{
    /** @var bool */ public $success;
    /** @var string */ public $status;
    /** @var string */ public $providerLabel;
    /** @var string */ public $message;
    /** @var array<string,mixed> */ public $raw;

    /**
     * @param bool $success Whether the status lookup itself succeeded.
     * @param string $status Normalized status key.
     * @param string $providerLabel Provider's human-readable status text.
     * @param string $message Safe diagnostic message.
     * @param array<string,mixed> $raw Sanitized metadata.
     */
    public function __construct($success, $status, $providerLabel = '', $message = '', array $raw = array())
    {
        $this->success = (bool) $success;
        $this->status = (string) $status;
        $this->providerLabel = (string) $providerLabel;
        $this->message = (string) $message;
        $this->raw = $raw;
    }
}
