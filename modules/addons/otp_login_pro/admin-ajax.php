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
use OtpLoginPro\WhmcsOtp\Support\Container;
use OtpLoginPro\WhmcsOtp\Support\Csrf;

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
    header('Content-Type: application/json; charset=utf-8');
    http_response_code(500);
    echo json_encode(array('ok'=>false, 'message'=>Lang::t('schema_update_failed')), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (isset($_GET['support_download'])) {
    $token = isset($_GET['token']) ? (string) $_GET['token'] : '';
    if (!Csrf::check($token)) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo Lang::t('csrf_expired');
        exit;
    }
    $request = Container::supportRequests()->find((int) $_GET['support_download']);
    $index = isset($_GET['file']) ? (int) $_GET['file'] : -1;
    $meta = $request && isset($request->attachment_meta) ? json_decode((string) $request->attachment_meta, true) : array();
    if (!$request || !is_array($meta) || !isset($meta[$index]) || !is_array($meta[$index])) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo Lang::t('support_attachment_not_found');
        exit;
    }
    $path = Container::supportStorage()->resolve((string) $request->reference, $meta[$index]);
    if ($path === '' || !is_file($path)) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo Lang::t('support_attachment_not_found');
        exit;
    }
    $name = isset($meta[$index]['name']) ? basename((string) $meta[$index]['name']) : 'attachment';
    $type = 'application/octet-stream';
    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo) { $detected = finfo_file($finfo, $path); if (is_string($detected) && $detected !== '') { $type = $detected; } finfo_close($finfo); }
    }
    header('Content-Type: ' . $type);
    header('Content-Length: ' . filesize($path));
    header('X-Content-Type-Options: nosniff');
    header('Content-Disposition: attachment; filename="attachment"; filename*=UTF-8\'\'' . rawurlencode($name));
    readfile($path);
    exit;
}

header('Content-Type: application/json; charset=utf-8');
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
