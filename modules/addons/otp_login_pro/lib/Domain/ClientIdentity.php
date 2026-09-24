<?php
namespace OtpLoginPro\WhmcsOtp\Domain;

if (!defined('WHMCS')) {
    http_response_code(403);
    exit;
}

/**
 * Resolved WHMCS client identity used by the OTP application service.
 */
class ClientIdentity
{
    /** @var int */
    public $clientId;
    /** @var string */
    public $mobile;
    /** @var string */
    public $firstName;
    /** @var string */
    public $lastName;

    /**
     * @param int $clientId WHMCS client ID.
     * @param string $mobile Normalized destination mobile.
     * @param string $firstName Client first name.
     * @param string $lastName Client last name.
     */
    public function __construct($clientId, $mobile, $firstName = '', $lastName = '')
    {
        $this->clientId = (int) $clientId;
        $this->mobile = (string) $mobile;
        $this->firstName = (string) $firstName;
        $this->lastName = (string) $lastName;
    }
}
