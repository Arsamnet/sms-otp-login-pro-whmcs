<?php
namespace OtpLoginPro\WhmcsOtp\Support;

if (!defined('WHMCS')) {
    http_response_code(403);
    exit;
}

use OtpLoginPro\WhmcsOtp\Contracts\SettingsRepositoryInterface;

/**
 * Keyed hashing for privacy-sensitive identifiers and low-entropy OTP values.
 * The HMAC key is generated per installation and stored encrypted by WHMCS.
 */
final class SecurityHasher
{
    /** @var string */
    private $key;

    /** @param SettingsRepositoryInterface $settings Addon settings repository. */
    public function __construct(SettingsRepositoryInterface $settings)
    {
        $key = (string) $settings->get('security_hmac_key', '');
        if (strlen($key) < 32) {
            throw new \RuntimeException('SECURITY_KEY_UNAVAILABLE');
        }
        $this->key = $key;
    }

    /** @param string $purpose Domain-separation label. @param string $value Value. @return string */
    public function hash($purpose, $value)
    {
        return hash_hmac('sha256', (string) $purpose . "\0" . (string) $value, $this->key);
    }

    /** @param string $otp OTP. @return string */
    public function otpHash($otp)
    {
        return 'h1:' . $this->hash('otp', (string) $otp);
    }

    /** Verify the current keyed OTP hash format. Legacy pending challenges are invalidated on upgrade.
     * @param string $stored Stored challenge hash. @param string $otp Submitted OTP. @return bool
     */
    public function verifyOtp($stored, $otp)
    {
        $stored = (string) $stored;
        if (strpos($stored, 'h1:') !== 0 || strlen($stored) !== 67) { return false; }
        return hash_equals(substr($stored, 3), $this->hash('otp', (string) $otp));
    }

    /** @param string $value Legacy value. @return string */
    public static function legacySha256($value)
    {
        return hash('sha256', (string) $value);
    }
}
