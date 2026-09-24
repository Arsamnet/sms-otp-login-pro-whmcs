<?php
namespace OtpLoginPro\WhmcsOtp\Support;

if (!defined('WHMCS')) {
    http_response_code(403);
    exit;
}

/**
 * Normalizes and validates pattern parameter maps used by SMS gateways.
 */
final class PatternVariables
{
    /**
     * Decode a stored JSON object while tolerating common copy/paste artifacts.
     *
     * @param string $json JSON object.
     * @return array<string,string>|null
     */
    public static function decode($json)
    {
        $input = self::normalizeText((string) $json);
        $candidates = array($input);

        $decodedEntities = html_entity_decode($input, ENT_QUOTES, 'UTF-8');
        if ($decodedEntities !== $input) {
            $candidates[] = $decodedEntities;
        }
        $unslashed = stripslashes($input);
        if ($unslashed !== $input) {
            $candidates[] = $unslashed;
        }

        // Smart quotes are a common copy/paste artifact. Keep this as a fallback
        // so valid JSON containing typographic quotes inside string values is
        // parsed unchanged before quote normalization is attempted.
        foreach (array_values($candidates) as $candidate) {
            $normalizedQuotes = self::normalizeQuotes($candidate);
            if ($normalizedQuotes !== $candidate) {
                $candidates[] = $normalizedQuotes;
            }
        }

        foreach (array_unique($candidates) as $candidate) {
            $decoded = json_decode($candidate);
            if (json_last_error() !== JSON_ERROR_NONE || !is_object($decoded)) {
                continue;
            }
            $data = json_decode($candidate, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($data)) {
                return self::normalizeMap($data);
            }
        }
        return null;
    }

    /**
     * Build a validated map from form row arrays.
     *
     * @param mixed $keys Variable names.
     * @param mixed $values Variable values/templates.
     * @return array<string,string>|null
     */
    public static function fromRows($keys, $values)
    {
        if (!is_array($keys) || !is_array($values)) {
            return null;
        }
        $map = array();
        $count = max(count($keys), count($values));
        for ($i = 0; $i < $count; $i++) {
            if ((isset($keys[$i]) && !is_scalar($keys[$i])) || (isset($values[$i]) && !is_scalar($values[$i]))) { return null; }
            $key = isset($keys[$i]) ? trim((string) $keys[$i]) : '';
            $value = isset($values[$i]) ? trim((string) $values[$i]) : '';
            if ($key !== '' && !preg_match('/^[A-Za-z0-9_]{1,40}$/D', $key)) { return null; }
            if (strlen($value) > 500 || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)) { return null; }
            if ($key === '' && $value === '') {
                continue;
            }
            if ($key === '' || array_key_exists($key, $map)) {
                return null;
            }
            $map[$key] = $value;
        }
        return !empty($map) ? $map : null;
    }

    /**
     * Determine whether non-empty submitted variable names contain duplicates.
     *
     * @param mixed $keys Variable names.
     * @return bool
     */
    public static function hasDuplicateKeys($keys)
    {
        if (!is_array($keys)) {
            return false;
        }
        $seen = array();
        foreach ($keys as $key) {
            if (!is_scalar($key)) { return true; }
            $key = trim((string) $key);
            if ($key === '') {
                continue;
            }
            if (isset($seen[$key])) {
                return true;
            }
            $seen[$key] = true;
        }
        return false;
    }

    /**
     * Encode a map as an object-shaped JSON string.
     *
     * @param array<string,string> $map Pattern variables.
     * @return string
     */
    public static function encode(array $map)
    {
        return (string) json_encode((object) $map, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Verify that at least one variable injects the generated OTP.
     *
     * @param array<string,string> $map Pattern variables.
     * @return bool
     */
    public static function containsOtp(array $map)
    {
        foreach ($map as $value) {
            if (strpos((string) $value, '{otp}') !== false) {
                return true;
            }
        }
        return false;
    }

    /**
     * Normalize decoded values and reject nested structures.
     *
     * @param array<mixed,mixed> $data Decoded JSON.
     * @return array<string,string>|null
     */
    private static function normalizeMap(array $data)
    {
        if (empty($data)) {
            return null;
        }
        $map = array();
        foreach ($data as $key=>$value) {
            $key = trim((string) $key);
            if ($key === '' || !preg_match('/^[A-Za-z0-9_]{1,40}$/D', $key) || is_array($value) || is_object($value)) {
                return null;
            }
            $normalized = $value === null ? '' : (string) $value;
            if (strlen($normalized) > 500 || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $normalized)) { return null; }
            $map[$key] = $normalized;
        }
        return $map;
    }

    /**
     * Remove only outer copy/paste artifacts while preserving JSON value content.
     *
     * @param string $value Raw copied text.
     * @return string
     */
    private static function normalizeText($value)
    {
        $value = trim((string) $value);
        $value = preg_replace('/^(?:\xEF\xBB\xBF)+/', '', $value);
        // Remove invisible copy/paste markers only at the outer edges. Do not
        // strip ZWNJ characters from Persian text stored inside JSON values.
        $value = preg_replace('/^[\x{200B}\x{200C}\x{200D}\x{2060}]+|[\x{200B}\x{200C}\x{200D}\x{2060}]+$/u', '', (string) $value);
        return trim((string) $value);
    }

    /**
     * Normalize typographic double quotes when they were used as JSON syntax.
     * This is only attempted after parsing the original candidate fails.
     *
     * @param string $value Candidate JSON.
     * @return string
     */
    private static function normalizeQuotes($value)
    {
        return str_replace(array('“','”','„','‟'), '"', (string) $value);
    }
}
