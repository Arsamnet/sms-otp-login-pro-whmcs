<?php
/**
 * SMS OTP Login Pro for WHMCS addon entry point.
 *
 * @package OtpLoginPro\WhmcsOtp
 */

if (!defined('WHMCS')) {
    die('This file cannot be accessed directly.');
}

require_once __DIR__ . '/lib/bootstrap.php';

use OtpLoginPro\WhmcsOtp\Application\AdminController;
use OtpLoginPro\WhmcsOtp\Application\ClientController;
use OtpLoginPro\WhmcsOtp\Support\Installer;
use OtpLoginPro\WhmcsOtp\Support\Lang;
use OtpLoginPro\WhmcsOtp\Support\ModuleLogger;
use OtpLoginPro\WhmcsOtp\Support\Product;

/**
 * Module metadata shown in WHMCS addon management.
 *
 * @return array<string,mixed>
 */
function otp_login_pro_config()
{
    return array(
        'name' => Lang::t('module_name'),
        'description' => Lang::t('module_description'),
        'version' => Product::VERSION,
        'author' => Product::AUTHOR,
        'language' => Lang::code(),
        'fields' => array(),
    );
}

/** @return array<string,string> */
function otp_login_pro_activate() { $result = Installer::activate(); ModuleLogger::event('module.activate', array('version'=>Product::VERSION), $result); return $result; }

/** @return array<string,string> */
function otp_login_pro_deactivate() { $result = Installer::deactivate(); ModuleLogger::event('module.deactivate', array('version'=>Product::VERSION), $result); return $result; }

/**
 * Render addon administration page.
 *
 * @param array<string,mixed> $vars WHMCS module variables.
 * @return void
 */
function otp_login_pro_output($vars) { (new AdminController())->output($vars); }

/**
 * Render client OTP login or process AJAX requests.
 *
 * @param array<string,mixed> $vars WHMCS module variables.
 * @return array<string,mixed>
 */
function otp_login_pro_clientarea($vars) { return (new ClientController())->handle($vars); }
