<?php
namespace OtpLoginPro\WhmcsOtp\Infrastructure\Persistence;

if (!defined('WHMCS')) {
    http_response_code(403);
    exit;
}

use OtpLoginPro\WhmcsOtp\Contracts\SettingsRepositoryInterface;
use OtpLoginPro\WhmcsOtp\Support\Crypto;
use WHMCS\Database\Capsule;

/**
 * Capsule-backed settings repository with optional WHMCS encryption.
 */
class SettingsRepository implements SettingsRepositoryInterface
{
    const TABLE = 'mod_otp_login_pro_settings';

    /** @var Crypto */
    private $crypto;

    /** @param Crypto $crypto Encryption adapter. */
    public function __construct(Crypto $crypto)
    {
        $this->crypto = $crypto;
    }

    /** {@inheritdoc} */
    public function get($key, $default = null)
    {
        $row = Capsule::table(self::TABLE)->where('setting_key', (string) $key)->first();
        if (!$row) {
            return $default;
        }
        $value = $row->setting_value === null ? '' : (string) $row->setting_value;
        if ((int) $row->is_secret === 1 && $value !== '') {
            try {
                return $this->crypto->decrypt($value);
            } catch (\Exception $e) {
                return $default;
            }
        }
        return $value;
    }

    /** {@inheritdoc} */
    public function all()
    {
        $result = array();
        $rows = Capsule::table(self::TABLE)->get();
        foreach ($rows as $row) {
            $result[$row->setting_key] = $this->get($row->setting_key);
        }
        return $result;
    }

    /** {@inheritdoc} */
    public function set($key, $value, $secret = false)
    {
        $stored = $value === null ? '' : (string) $value;
        if ($secret && $stored !== '') {
            $stored = $this->crypto->encrypt($stored);
        }
        $existing = Capsule::table(self::TABLE)->where('setting_key', (string) $key)->first();
        $payload = array(
            'setting_value' => $stored,
            'is_secret' => $secret ? 1 : 0,
            'updated_at' => date('Y-m-d H:i:s'),
        );
        if ($existing) {
            Capsule::table(self::TABLE)->where('setting_key', (string) $key)->update($payload);
        } else {
            $payload['setting_key'] = (string) $key;
            $payload['created_at'] = date('Y-m-d H:i:s');
            Capsule::table(self::TABLE)->insert($payload);
        }
    }

    /** {@inheritdoc} */
    public function setMany(array $values, array $secretKeys = array())
    {
        foreach ($values as $key => $value) {
            $this->set($key, $value, in_array($key, $secretKeys, true));
        }
    }
}
