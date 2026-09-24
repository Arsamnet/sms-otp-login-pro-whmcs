<?php
namespace OtpLoginPro\WhmcsOtp\Support;

if (!defined('WHMCS')) {
    http_response_code(403);
    exit;
}

use OtpLoginPro\WhmcsOtp\Domain\SmsMessage;

/**
 * Writes provider interactions to the native WHMCS Module Log.
 *
 * The logger deliberately keeps provider request/response diagnostics useful
 * while redacting credentials, OTP values, and mobile numbers.
 * WHMCS only persists these entries when Module Log debugging is enabled.
 */
final class ModuleLogger
{
    /** Native WHMCS addon module identifier used in Module Log. */
    const MODULE = 'otp_login_pro';

    /**
     * Record one external provider API call.
     *
     * @param string $provider Provider key such as ippanel or kavenegar.
     * @param string $action Provider action such as send, balance, or delivery_status.
     * @param array<string,mixed> $request Request diagnostics excluding raw secrets where possible.
     * @param array<string,mixed> $httpResult Raw HttpClient result.
     * @param array<string,mixed> $processed Parsed provider outcome useful for debugging.
     * @param array<string,string> $secrets Secret values keyed by their semantic label.
     * @return void
     */
    public static function providerCall($provider, $action, array $request, array $httpResult, array $processed = array(), array $secrets = array())
    {
        if (!function_exists('logModuleCall')) {
            return;
        }

        $replacements = self::normalizeSecrets($secrets);
        $safeRequest = self::sanitize($request, $replacements);
        $response = isset($httpResult['body']) && (string) $httpResult['body'] !== ''
            ? (string) $httpResult['body']
            : (isset($httpResult['error']) ? (string) $httpResult['error'] : '');
        if (isset($httpResult['json']) && is_array($httpResult['json']) && !empty($httpResult['json'])) {
            $safeResponse = self::sanitize($httpResult['json'], $replacements);
        } else {
            $safeResponse = self::sanitizeString($response, $replacements);
        }

        $processedData = array_merge(array(
            'http_ok' => !empty($httpResult['ok']),
            'http_status' => isset($httpResult['status']) ? (int) $httpResult['status'] : 0,
            'transport_error' => isset($httpResult['error']) ? (string) $httpResult['error'] : '',
            'decoded_response' => isset($httpResult['json']) && is_array($httpResult['json']) ? $httpResult['json'] : array(),
        ), $processed);
        $safeProcessed = self::sanitize($processedData, $replacements);

        try {
            logModuleCall(
                self::MODULE,
                strtolower((string) $provider) . '.' . strtolower((string) $action),
                $safeRequest,
                $safeResponse,
                $safeProcessed,
                array_values($replacements)
            );
        } catch (\Exception $e) {
            // Logging must never interrupt authentication or provider calls.
        } catch (\Throwable $e) {
            // PHP 7+ safeguard for engine-level logging failures.
        }
    }

    /**
     * Record an internal module event that is useful during troubleshooting.
     *
     * @param string $action Event/action name.
     * @param array<string,mixed> $request Input context.
     * @param array<string,mixed>|string $result Event result or error details.
     * @param array<string,string> $secrets Values that must be scrubbed.
     * @return void
     */
    public static function event($action, array $request = array(), $result = array(), array $secrets = array())
    {
        if (!function_exists('logModuleCall')) {
            return;
        }

        $replacements = self::normalizeSecrets($secrets);
        $safeRequest = self::sanitize($request, $replacements);
        $safeResult = is_array($result)
            ? self::sanitize($result, $replacements)
            : self::sanitizeString((string) $result, $replacements);

        try {
            logModuleCall(
                self::MODULE,
                strtolower((string) $action),
                $safeRequest,
                $safeResult,
                $safeResult,
                array_values($replacements)
            );
        } catch (\Exception $e) {
            // Diagnostics must not affect the main request lifecycle.
        } catch (\Throwable $e) {
            // PHP 7+ safeguard.
        }
    }

    /**
     * Build the sensitive-value set for an SMS provider request.
     *
     * @param string $apiKey Provider credential.
     * @param SmsMessage $message SMS message DTO.
     * @return array<string,string>
     */
    public static function smsSecrets($apiKey, SmsMessage $message)
    {
        return array(
            'api_key' => (string) $apiKey,
            'otp' => (string) $message->otp,
            'mobile' => (string) $message->mobile,
        );
    }

    /**
     * Build a sensitive-value map and remove empty/too-short values.
     *
     * @param array<string,string> $secrets Secret values.
     * @return array<string,string>
     */
    private static function normalizeSecrets(array $secrets)
    {
        $result = array();
        foreach ($secrets as $label => $value) {
            $value = trim((string) $value);
            if ($value === '' || strlen($value) < 3) {
                continue;
            }
            $result[(string) $label] = $value;
        }
        return $result;
    }

    /**
     * Recursively sanitize structured diagnostic data.
     *
     * @param mixed $value Value to sanitize.
     * @param array<string,string> $replacements Sensitive value map.
     * @param string $key Current associative key.
     * @return mixed
     */
    private static function sanitize($value, array $replacements, $key = '')
    {
        if (is_object($value)) {
            $value = get_object_vars($value);
        }

        $normalizedKey = strtolower(str_replace(array('-', ' '), '_', (string) $key));

        if (self::isSecretKey($normalizedKey)) {
            return '[redacted]';
        }
        if (self::isEmailKey($normalizedKey)) {
            if (is_array($value)) {
                return array_map(function ($item) { return self::maskEmail((string) $item); }, $value);
            }
            return self::maskEmail((string) $value);
        }
        if (self::isMobileKey($normalizedKey)) {
            if (is_array($value)) {
                return array_map(function ($item) { return self::maskPhone((string) $item); }, $value);
            }
            return self::maskPhone((string) $value);
        }

        if (is_array($value)) {
            $safe = array();
            foreach ($value as $childKey => $childValue) {
                $safe[$childKey] = self::sanitize($childValue, $replacements, (string) $childKey);
            }
            return $safe;
        }

        if (is_string($value)) {
            return self::sanitizeString($value, $replacements);
        }
        return $value;
    }

    /**
     * Scrub exact secret values and common sensitive tokens from free text.
     *
     * @param string $value Text to sanitize.
     * @param array<string,string> $replacements Sensitive values.
     * @return string
     */
    private static function sanitizeString($value, array $replacements)
    {
        $safe = (string) $value;
        foreach ($replacements as $label => $secret) {
            $safe = str_replace((string) $secret, '[redacted:' . preg_replace('/[^a-z0-9_\-]/i', '', (string) $label) . ']', $safe);
            $encoded = rawurlencode((string) $secret);
            if ($encoded !== $secret) {
                $safe = str_replace($encoded, '[redacted:' . preg_replace('/[^a-z0-9_\-]/i', '', (string) $label) . ']', $safe);
            }
        }

        // Authorization header values can otherwise leak in Generic HTTPS logs.
        $safe = preg_replace('/(Authorization\s*[:=]\s*)([^\s,}\]]+)/i', '$1[redacted]', $safe);
        $safe = preg_replace('/(["\']?(?:api[_-]?key|apikey|access[_-]?token|secret|password)["\']?\s*[:=]\s*["\']?)([^"\'\s,}\]]+)/i', '$1[redacted]', $safe);
        $safe = preg_replace_callback('/(?<!\d)(?:\+?98|0098|0)?9\d{9}(?!\d)/', function ($matches) {
            return self::maskPhone($matches[0]);
        }, $safe);
        $safe = preg_replace_callback('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', function ($matches) {
            return self::maskEmail($matches[0]);
        }, $safe);
        // Prevent CR/LF/control-character log injection and bound log growth.
        $safe = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', ' ', (string) $safe);
        return substr((string) $safe, 0, 8000);
    }

    /** Public defense-in-depth redaction for support/debug display. @param mixed $value @return mixed */
    public static function redact($value)
    {
        return self::sanitize($value, array());
    }

    /** Public free-text redaction. @param string $value @return string */
    public static function redactText($value)
    {
        return self::sanitizeString((string)$value, array());
    }

    /** @param string $key Key name. @return bool */
    private static function isSecretKey($key)
    {
        return in_array($key, array(
            'api_key', 'apikey', 'access_token', 'token', 'authorization', 'password', 'secret', 'otp', 'otp_code',
            'csrf', 'csrf_token', 'session', 'session_id', 'cookie', 'set_cookie', 'challenge', 'challenge_token',
            'client_secret', 'refresh_token', 'sso_token', 'bearer', 'private_key'
        ), true);
    }



    /** @param string $key Key name. @return bool */
    private static function isEmailKey($key)
    {
        return $key === 'email' || $key === 'admin_email' || $key === 'from_email' || $key === 'reply_to' || $key === 'support_email' || substr($key, -6) === '_email';
    }

    /**
     * Mask an email while retaining the domain for diagnostics.
     *
     * @param string $email Email address.
     * @return string
     */
    private static function maskEmail($email)
    {
        $email = trim((string) $email);
        if (strpos($email, '@') === false) {
            return '[masked]';
        }
        list($local, $domain) = explode('@', $email, 2);
        $prefix = $local !== '' ? substr($local, 0, 1) : '*';
        return $prefix . str_repeat('*', max(3, strlen($local) - 1)) . '@' . $domain;
    }

    /** @param string $key Key name. @return bool */
    private static function isMobileKey($key)
    {
        return strpos($key, 'mobile') !== false || strpos($key, 'phone') !== false || $key === 'receptor' || $key === 'recipient' || $key === 'recipients';
    }

    /**
     * Mask a phone number while keeping enough shape for troubleshooting.
     *
     * @param string $phone Phone number.
     * @return string
     */
    private static function maskPhone($phone)
    {
        $phone = (string) $phone;
        $digits = preg_replace('/\D+/', '', $phone);
        if (strlen($digits) < 7) {
            return '[masked]';
        }
        return substr($digits, 0, 4) . str_repeat('*', max(3, strlen($digits) - 7)) . substr($digits, -3);
    }

}
