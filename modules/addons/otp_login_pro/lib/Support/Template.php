<?php
namespace OtpLoginPro\WhmcsOtp\Support;

/**
 * Safe placeholder renderer for SMS text and pattern variables.
 */
final class Template
{
    /**
     * Replace supported {placeholder} tokens.
     *
     * @param string $text Template text.
     * @param array<string,string|int> $context Replacement context.
     * @return string
     */
    public static function render($text, array $context)
    {
        $replace = array();
        foreach ($context as $key => $value) {
            $replace['{' . $key . '}'] = (string) $value;
        }
        return strtr((string) $text, $replace);
    }
}
