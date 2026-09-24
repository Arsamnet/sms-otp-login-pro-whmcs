<?php
namespace OtpLoginPro\WhmcsOtp\Support;

if (!defined('WHMCS')) {
    http_response_code(403);
    exit;
}

/**
 * Small module-scoped CSRF helper independent from WHMCS internal APIs.
 */
final class Csrf
{
    const SESSION_KEY = 'otp_login_pro_csrf';

    /**
     * Get or generate a session CSRF token.
     *
     * @return string
     */
    public static function token()
    {
        if (empty($_SESSION[self::SESSION_KEY]) || !is_string($_SESSION[self::SESSION_KEY])) {
            $_SESSION[self::SESSION_KEY] = bin2hex(random_bytes(24));
        }
        return $_SESSION[self::SESSION_KEY];
    }

    /**
     * Validate a submitted CSRF token.
     *
     * @param string $token Submitted token.
     * @return bool
     */
    public static function check($token)
    {
        $expected = isset($_SESSION[self::SESSION_KEY]) ? (string) $_SESSION[self::SESSION_KEY] : '';
        return $expected !== '' && hash_equals($expected, (string) $token);
    }
}
