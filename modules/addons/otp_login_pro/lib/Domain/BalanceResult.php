<?php
namespace OtpLoginPro\WhmcsOtp\Domain;

if (!defined('WHMCS')) {
    http_response_code(403);
    exit;
}

/**
 * Provider-neutral account balance response.
 */
class BalanceResult
{
    /** @var bool */ public $success;
    /** @var string */ public $value;
    /** @var string */ public $unit;
    /** @var string */ public $message;

    /**
     * @param bool $success Whether the provider returned a balance.
     * @param string|int|float $value Balance value.
     * @param string $unit Balance unit/label.
     * @param string $message Provider detail or error.
     */
    public function __construct($success, $value = '', $unit = '', $message = '')
    {
        $this->success = (bool) $success;
        $this->value = (string) $value;
        $this->unit = (string) $unit;
        $this->message = (string) $message;
    }
}
