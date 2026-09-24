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
use OtpLoginPro\WhmcsOtp\Support\Input;

header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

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

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['otp_login_pro_admin_action']) && $_POST['otp_login_pro_admin_action'] === 'support_download') {
    try {
        $token = Input::postString('otp_login_pro_admin_csrf', 128, '');
        $requestId = Input::postString('support_download', 20, '');
        $fileIndex = Input::postString('file', 10, '');
    } catch (\InvalidArgumentException $e) {
        http_response_code(400); header('Content-Type: text/plain; charset=utf-8'); echo Lang::t('error_invalid_request'); exit;
    }
    if (!Csrf::check($token)) {
        http_response_code(403); header('Content-Type: text/plain; charset=utf-8'); echo Lang::t('csrf_expired'); exit;
    }
    if (!preg_match('/^[0-9]+$/D', $requestId) || !preg_match('/^[0-9]+$/D', $fileIndex)) {
        http_response_code(400); header('Content-Type: text/plain; charset=utf-8'); echo Lang::t('error_invalid_request'); exit;
    }
    $request = Container::supportRequests()->find((int)$requestId);
    $index = (int)$fileIndex;
    $meta = $request && isset($request->attachment_meta) ? json_decode((string)$request->attachment_meta, true) : array();
    if (!$request || !is_array($meta) || !isset($meta[$index]) || !is_array($meta[$index])) {
        http_response_code(404); header('Content-Type: text/plain; charset=utf-8'); echo Lang::t('support_attachment_not_found'); exit;
    }
    $path = Container::supportStorage()->resolve((string)$request->reference, $meta[$index]);
    if ($path === '' || !is_file($path)) {
        http_response_code(404); header('Content-Type: text/plain; charset=utf-8'); echo Lang::t('support_attachment_not_found'); exit;
    }
    $name = isset($meta[$index]['name']) ? basename((string)$meta[$index]['name']) : 'attachment';
    $name = preg_replace('/[\x00-\x1F\x7F]/', '', $name);
    // Force an inert download content type. The original display name is kept
    // only in Content-Disposition; archived bytes are never rendered inline.
    header('Content-Type: application/octet-stream'); header('Content-Length: '.filesize($path));
    header('Content-Disposition: attachment; filename="attachment"; filename*=UTF-8\'\''.rawurlencode($name));
    readfile($path); exit;
}

header('Content-Type: application/json; charset=utf-8');
try { $action = Input::postString('otp_login_pro_admin_action', 40, ''); } catch (\InvalidArgumentException $e) { $action = ''; }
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
