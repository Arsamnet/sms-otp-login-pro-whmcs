<?php
namespace OtpLoginPro\WhmcsOtp\Support;

if (!defined('WHMCS')) {
    http_response_code(403);
    exit;
}

use WHMCS\Database\Capsule;

/**
 * Lightweight bilingual translation loader for addon, AJAX, and hook contexts.
 */
final class Lang
{
    /** @var array<string,array<string,string>> */
    private static $catalogs = array();

    /**
     * Resolve the active WHMCS language to a bundled language file.
     *
     * @return string
     */
    public static function code()
    {
        $isAdmin = !empty($_SESSION['adminid']);
        $candidates = $isAdmin
            ? array(
                isset($_SESSION['adminlang']) ? $_SESSION['adminlang'] : '',
                isset($_SESSION['Language']) ? $_SESSION['Language'] : '',
            )
            : array(
                isset($_SESSION['Language']) ? $_SESSION['Language'] : '',
                isset($_SESSION['adminlang']) ? $_SESSION['adminlang'] : '',
            );

        try {
            $candidates[] = (string) Capsule::table('tblconfiguration')
                ->where('setting', 'Language')
                ->value('value');
        } catch (\Exception $e) {
            // WHMCS may not be fully bootstrapped in isolated tests.
        }

        foreach ($candidates as $candidate) {
            $value = strtolower(trim((string) $candidate));
            if ($value === '') {
                continue;
            }
            if (in_array($value, array('farsi', 'persian', 'fa', 'fa_ir', 'fa-ir'), true)) {
                return 'farsi';
            }

            // The addon intentionally ships only Persian and English UI text.
            // Any explicitly selected non-Persian WHMCS language falls back to
            // English instead of inheriting the installation default language.
            return 'english';
        }

        return 'english';
    }

    /**
     * Load all strings for a language.
     *
     * @param string|null $code Language code.
     * @return array<string,string>
     */
    public static function all($code = null)
    {
        $code = $code ?: self::code();
        $code = $code === 'english' ? 'english' : 'farsi';
        if (isset(self::$catalogs[$code])) {
            return self::$catalogs[$code];
        }

        $_ADDONLANG = array();
        $file = dirname(dirname(__DIR__)) . '/lang/' . $code . '.php';
        if (is_file($file)) {
            include $file;
        }
        self::$catalogs[$code] = is_array($_ADDONLANG) ? $_ADDONLANG : array();
        return self::$catalogs[$code];
    }

    /**
     * Translate a key with optional token replacements.
     *
     * @param string $key Translation key.
     * @param array<string,string|int|float> $replace Replacement tokens without braces.
     * @param string|null $code Language code.
     * @return string
     */
    public static function t($key, array $replace = array(), $code = null)
    {
        $catalog = self::all($code);
        $text = isset($catalog[$key]) ? (string) $catalog[$key] : (string) $key;
        foreach ($replace as $token => $value) {
            $text = str_replace('{' . $token . '}', (string) $value, $text);
        }
        return $text;
    }

    /**
     * Determine whether the current UI should use RTL direction.
     *
     * @return bool
     */
    public static function isRtl()
    {
        return self::code() === 'farsi';
    }
}
