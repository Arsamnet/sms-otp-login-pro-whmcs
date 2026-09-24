<?php
/**
 * SMS OTP Login Pro for WHMCS bootstrap and lightweight PSR-4-style autoloader.
 *
 * @package OtpLoginPro\WhmcsOtp
 */

if (!defined('WHMCS')) {
    die('This file cannot be accessed directly.');
}

/**
 * Autoload a SMS OTP Login Pro for WHMCS class from the module lib directory.
 *
 * @param string $class Fully-qualified class name.
 * @return void
 */
spl_autoload_register(function ($class) {
    $prefix = 'OtpLoginPro\\WhmcsOtp\\';
    $length = strlen($prefix);
    if (strncmp($prefix, $class, $length) !== 0) {
        return;
    }
    $relative = substr($class, $length);
    $file = __DIR__ . '/' . str_replace('\\', '/', $relative) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});
