<?php
namespace OtpLoginPro\WhmcsOtp\Domain;

if (!defined('WHMCS')) {
    http_response_code(403);
    exit;
}

/**
 * Immutable-ish DTO representing a provider-neutral SMS request.
 */
class SmsMessage
{
    /** @var string */
    public $mobile;
    /** @var string */
    public $mode;
    /** @var string */
    public $text;
    /** @var string */
    public $patternId;
    /** @var array<string,string> */
    public $patternParams;
    /** @var string */
    public $sender;
    /** @var string */
    public $otp;

    /**
     * @param string $mobile Destination mobile in normalized E.164 form.
     * @param string $mode pattern|text.
     * @param string $text Plain SMS body.
     * @param string $patternId Pattern/template identifier.
     * @param array<string,string> $patternParams Pattern variables.
     * @param string $sender Sender number/name when supported.
     * @param string $otp Generated OTP, available to generic adapters.
     */
    public function __construct($mobile, $mode, $text, $patternId, array $patternParams, $sender, $otp)
    {
        $this->mobile = (string) $mobile;
        $this->mode = (string) $mode;
        $this->text = (string) $text;
        $this->patternId = (string) $patternId;
        $this->patternParams = $patternParams;
        $this->sender = (string) $sender;
        $this->otp = (string) $otp;
    }
}
