<?php
namespace OtpLoginPro\WhmcsOtp\Support;

if (!defined('WHMCS')) {
    http_response_code(403);
    exit;
}

/** Normalizes Persian and Arabic-Indic digits to ASCII. */
final class Digits
{
    /** @param string $value Input value. @return string */
    public static function toEnglish($value)
    {
        return strtr((string) $value, array(
            '۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9',
            '٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9',
        ));
    }

    /**
     * Strictly normalize an OTP. Only Persian, Arabic-Indic, or ASCII digits
     * are accepted; whitespace, invisible characters, signs, and separators
     * are rejected rather than stripped.
     *
     * @param string $value Raw OTP.
     * @param int $minLength Minimum length.
     * @param int $maxLength Maximum length.
     * @return string Empty when invalid.
     */
    public static function normalizeOtp($value, $minLength = 6, $maxLength = 8)
    {
        $value = (string) $value;
        if ($value === '' || strlen($value) > 32 || Input::hasInvisibleControls($value)) {
            return '';
        }
        $value = self::toEnglish($value);
        if (!preg_match('/^[0-9]+$/D', $value)) {
            return '';
        }
        $length = strlen($value);
        return $length >= (int) $minLength && $length <= (int) $maxLength ? $value : '';
    }

    /** @param string $value ASCII digits. @return string */
    public static function toPersian($value)
    {
        return strtr((string) $value, array('0'=>'۰','1'=>'۱','2'=>'۲','3'=>'۳','4'=>'۴','5'=>'۵','6'=>'۶','7'=>'۷','8'=>'۸','9'=>'۹'));
    }
}
