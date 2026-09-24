<?php
namespace OtpLoginPro\WhmcsOtp\Support;

/**
 * Iranian mobile normalization and masking helper.
 */
final class Phone
{
    /**
     * Normalize Iranian mobile numbers to +989XXXXXXXXX.
     *
     * @param string $value Raw phone value.
     * @return string Empty string when invalid.
     */
    public static function normalizeIranMobile($value)
    {
        $value = Digits::toEnglish((string) $value);
        $digits = preg_replace('/\D+/', '', $value);

        if (strpos($digits, '0098') === 0) {
            $digits = substr($digits, 4);
        } elseif (strpos($digits, '98') === 0) {
            $digits = substr($digits, 2);
        }
        if (strpos($digits, '0') === 0) {
            $digits = substr($digits, 1);
        }
        if (!preg_match('/^9\d{9}$/', $digits)) {
            return '';
        }
        return '+98' . $digits;
    }

    /**
     * Return common local/international storage variants.
     *
     * @param string $value Mobile number.
     * @return array<int,string>
     */
    public static function lookupVariants($value)
    {
        $e164 = self::normalizeIranMobile($value);
        if ($e164 === '') {
            return array();
        }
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

    /**
     * Mask a mobile number for UI display.
     *
     * @param string $value Mobile number.
     * @return string
     */
    public static function mask($value)
    {
        $e164 = self::normalizeIranMobile($value);
        if ($e164 === '') {
            return '***********';
        }
        $local = '0' . substr($e164, 3);
        return substr($local, 0, 4) . '***' . substr($local, -4);
    }
}
