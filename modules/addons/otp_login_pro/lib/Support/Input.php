<?php
namespace OtpLoginPro\WhmcsOtp\Support;

if (!defined('WHMCS')) {
    http_response_code(403);
    exit;
}

/**
 * Strict request-input helpers. Security-sensitive values must be scalar and
 * bounded before domain-specific normalization is attempted.
 */
final class Input
{
    /**
     * Read a POST string while rejecting HTTP parameter pollution / array injection.
     *
     * @param string $key Parameter name.
     * @param int $maxBytes Maximum byte length.
     * @param string $default Default when parameter is absent.
     * @return string
     * @throws \InvalidArgumentException On non-scalar or oversized input.
     */
    public static function postString($key, $maxBytes = 2048, $default = '')
    {
        if (!array_key_exists($key, $_POST)) {
            return (string) $default;
        }
        return self::string($_POST[$key], $maxBytes);
    }

    /**
     * Read a GET string while rejecting array injection.
     *
     * @param string $key Parameter name.
     * @param int $maxBytes Maximum byte length.
     * @param string $default Default when missing.
     * @return string
     */
    public static function getString($key, $maxBytes = 2048, $default = '')
    {
        if (!array_key_exists($key, $_GET)) {
            return (string) $default;
        }
        return self::string($_GET[$key], $maxBytes);
    }

    /**
     * Convert a scalar request value to string, rejecting arrays/objects/resources.
     *
     * @param mixed $value Input value.
     * @param int $maxBytes Maximum byte length.
     * @return string
     */
    public static function string($value, $maxBytes = 2048)
    {
        if (!(is_string($value) || is_int($value) || is_float($value))) {
            throw new \InvalidArgumentException('INVALID_INPUT_TYPE');
        }
        $value = (string) $value;
        if (strlen($value) > max(1, (int) $maxBytes)) {
            throw new \InvalidArgumentException('INPUT_TOO_LARGE');
        }
        if (strpos($value, "\0") !== false) {
            throw new \InvalidArgumentException('INVALID_INPUT_CONTROL');
        }
        return $value;
    }

    /**
     * Reject Unicode format/control characters that should never be part of an
     * authentication identifier or OTP.
     *
     * @param string $value Input text.
     * @return bool
     */
    public static function hasInvisibleControls($value)
    {
        return preg_match('/[\p{Cf}\p{Cc}]/u', (string) $value) === 1;
    }

    /**
     * Unicode-aware trim for normal spaces plus common Unicode separators.
     *
     * @param string $value Input text.
     * @return string
     */
    public static function trimUnicode($value)
    {
        return (string) preg_replace('/^[\p{Z}\s]+|[\p{Z}\s]+$/u', '', (string) $value);
    }
}
