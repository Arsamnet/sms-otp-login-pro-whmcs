<?php
namespace OtpLoginPro\WhmcsOtp\Contracts;

if (!defined('WHMCS')) {
    http_response_code(403);
    exit;
}

/**
 * Persistence contract for addon settings.
 */
interface SettingsRepositoryInterface
{
    /** @return string|null */
    public function get($key, $default = null);

    /** @return array<string,string|null> */
    public function all();

    /** @return void */
    public function set($key, $value, $secret = false);

    /** @return void */
    public function setMany(array $values, array $secretKeys = array());
}
