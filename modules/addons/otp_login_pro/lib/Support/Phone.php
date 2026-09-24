<?php
namespace OtpLoginPro\WhmcsOtp\Support;

if (!defined('WHMCS')) {
    http_response_code(403);
    exit;
}

/** Iranian mobile normalization and masking helper. */
final class Phone
{
    /**
     * Normalize Iranian mobile numbers to +989XXXXXXXXX.
     *
     * The parser intentionally accepts only known presentation separators and
     * Persian/Arabic/ASCII digits. Letters, bidi controls, zero-width marks,
     * and other Unicode content are rejected instead of silently removed.
     *
     * @param string $value Raw phone value.
     * @return string Empty string when invalid.
     */
    public static function normalizeIranMobile($value)
    {
        $value = (string) $value;
        if ($value === '' || strlen($value) > 64 || Input::hasInvisibleControls($value)) {
            return '';
        }
        $value = Digits::toEnglish(Input::trimUnicode($value));
        if ($value === '' || !preg_match('/^[0-9+().\-\x20\x09]+$/D', $value)) {
            return '';
        }
        if (substr_count($value, '+') > 1 || (strpos($value, '+') !== false && strpos($value, '+') !== 0)) {
            return '';
        }
        $digits = preg_replace('/[().\-\x20\x09]+/', '', $value);
        if (strpos($digits, '+') === 0) {
            $digits = substr($digits, 1);
        }
        if (!preg_match('/^[0-9]+$/D', $digits)) {
            return '';
        }
        if (strpos($digits, '0098') === 0) {
            $digits = substr($digits, 4);
        } elseif (strpos($digits, '98') === 0) {
            $digits = substr($digits, 2);
        }
        if (strpos($digits, '0') === 0) {
            $digits = substr($digits, 1);
        }
        if (!preg_match('/^9[0-9]{9}$/D', $digits)) {
            return '';
        }
        return '+98' . $digits;
    }

    /** @param string $value Mobile number. @return array<int,string> */
    public static function lookupVariants($value)
    {
        $e164 = self::normalizeIranMobile($value);
        if ($e164 === '') { return array(); }
        $ten = substr($e164, 3);
        $local = '0' . $ten;
        return array_values(array_unique(array(
            $e164,
            '98' . $ten,
            '0098' . $ten,
            $local,
            $ten,
            '+98.' . $ten,
            '98.' . $ten,
            '+98 ' . $ten,
            '98 ' . $ten,
            substr($local, 0, 4) . ' ' . substr($local, 4),
            substr($local, 0, 4) . '-' . substr($local, 4),
            Digits::toPersian($local),
            Digits::toPersian($ten),
        )));
    }

    /** @param string $value Mobile number. @return string */
    public static function mask($value)
    {
        $e164 = self::normalizeIranMobile($value);
        if ($e164 === '') { return '***********'; }
        $local = '0' . substr($e164, 3);
        return substr($local, 0, 4) . '***' . substr($local, -4);
    }
}
