<?php
/**
 * Administrator-only AJAX boundary for SMS OTP Login Pro for WHMCS operational actions.
 *
 * @package OtpLoginPro\WhmcsOtp
 */

$whmcsRoot = dirname(__DIR__, 3);
$initFile = $whmcsRoot . '/init.php';

if (!is_file($initFile)) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array('ok'=>false, 'message'=>'WHMCS bootstrap is unavailable.'));
    exit;
}

require_once $initFile;
require_once __DIR__ . '/lib/bootstrap.php';

use OtpLoginPro\WhmcsOtp\Application\AdminBalanceController;
use OtpLoginPro\WhmcsOtp\Application\AdminMessageController;
use OtpLoginPro\WhmcsOtp\Support\AdminAccess;
use OtpLoginPro\WhmcsOtp\Support\Installer;
use OtpLoginPro\WhmcsOtp\Support\Lang;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$admin = null;
try {
    if (class_exists('\\WHMCS\\User\\Admin')) {
        $admin = \WHMCS\User\Admin::getAuthenticatedUser();
    }
} catch (\Exception $e) {
    $admin = null;
}

if (!$admin || empty($_SESSION['adminid'])) {
    http_response_code(401);
    echo json_encode(array('ok'=>false, 'message'=>Lang::t('admin_auth_required')), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (!AdminAccess::canAccess('otp_login_pro')) {
    http_response_code(403);
    echo json_encode(array('ok'=>false, 'message'=>Lang::t('admin_access_denied')), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    Installer::ensureSchema();
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode(array('ok'=>false, 'message'=>Lang::t('schema_update_failed')), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$action = isset($_POST['otp_login_pro_admin_action']) ? (string) $_POST['otp_login_pro_admin_action'] : '';
if ($action === 'refresh_balance') {
    (new AdminBalanceController())->handle();
    exit;
}
if ($action === 'check_delivery') {
    (new AdminMessageController())->handle();
    exit;
}

http_response_code(400);
echo json_encode(array('ok'=>false, 'message'=>Lang::t('error_invalid_request')), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
