<?php
namespace OtpLoginPro\WhmcsOtp\Support;

if (!defined('WHMCS')) {
    http_response_code(403);
    exit;
}

/**
 * Wraps WHMCS reversible encryption API for provider credentials.
 */
class Crypto
{
    /**
     * Encrypt a secret using WHMCS encryption facilities.
     *
     * @param string $plain Plain text.
     * @return string
     * @throws \RuntimeException When encryption fails.
     */
    public function encrypt($plain)
    {
        if ($plain === '') {
            return '';
        }
        $result = localAPI('EncryptPassword', array('password2' => (string) $plain));
        if (!is_array($result) || isset($result['result']) && $result['result'] !== 'success' || !isset($result['password'])) {
            throw new \RuntimeException('WHMCS could not encrypt the addon secret.');
        }
        return (string) $result['password'];
    }

    /**
     * Decrypt a secret using WHMCS encryption facilities.
     *
     * @param string $cipher Encrypted value.
     * @return string
     * @throws \RuntimeException When decryption fails.
     */
    public function decrypt($cipher)
    {
        if ($cipher === '') {
            return '';
        }
        $result = localAPI('DecryptPassword', array('password2' => (string) $cipher));
        if (!is_array($result) || isset($result['result']) && $result['result'] !== 'success' || !isset($result['password'])) {
            throw new \RuntimeException('WHMCS could not decrypt the addon secret.');
        }
        return (string) $result['password'];
    }
}
