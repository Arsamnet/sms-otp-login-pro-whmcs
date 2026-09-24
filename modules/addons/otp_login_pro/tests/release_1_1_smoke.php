<?php
/** Static release smoke checks for v1.1.0 features that do not require WHMCS bootstrap. */
$root = dirname(__DIR__);
$read = function ($relative) use ($root) {
    $path = $root . '/' . ltrim($relative, '/');
    return is_file($path) ? (string) file_get_contents($path) : '';
};
$product = $read('lib/Support/Product.php');
$updater = $read('lib/Application/UpdateManager.php');
$admin = $read('lib/Application/AdminController.php');
$mailer = $read('lib/Application/SupportMailer.php');
$storage = $read('lib/Application/SupportStorage.php');
$diagnostics = $read('lib/Application/SupportDiagnostics.php');
$installer = $read('lib/Support/Installer.php');
$ajax = $read('admin-ajax.php');
$css = $read('assets/css/admin.css');
$audit = $read('lib/Infrastructure/Persistence/AuditRepository.php');
$messages = $read('lib/Infrastructure/Persistence/MessageRepository.php');
$tests = array(
    'release version is 1.1.0' => strpos($product, "const VERSION = '1.1.0'") !== false,
    'update manifest is hard-coded public repository path' => strpos($product, 'raw.githubusercontent.com/Arsamnet/sms-otp-login-pro-whmcs/main/updates/stable.json') !== false,
    'updater verifies sha256 before install' => strpos($updater, "hash_file('sha256'") !== false && strpos($updater, 'hash_equals') !== false,
    'updater rejects unsafe archives' => strpos($updater, 'UPDATE_PACKAGE_UNSAFE') !== false && strpos($updater, 'MAX_UNCOMPRESSED_BYTES') !== false && strpos($updater, 'MAX_ARCHIVE_ENTRIES') !== false,
    'updater uses exclusive operation lock' => strpos($updater, 'LOCK_EX | LOCK_NB') !== false && strpos($updater, 'UPDATE_BUSY') !== false,
    'updater creates pre-update and pre-rollback snapshots' => strpos($updater, "createBackup('pre-update')") !== false && strpos($updater, "createBackup('pre-rollback')") !== false,
    'updater restricts package location to main dist' => strpos($updater, 'main/dist/sms-otp-login-pro-for-whmcs-v') !== false,
    'data directory is protected from direct web access' => strpos($updater, 'Require all denied') !== false && strpos($storage, 'Require all denied') !== false,
    'sms archive has separate clear operation' => strpos($admin, "'clear_archive'") !== false && strpos($messages, 'public function clear()') !== false,
    'activity history has separate clear operation' => strpos($admin, "'clear_history'") !== false && strpos($audit, 'public function clear()') !== false,
    'support recipient is fixed to arsam support' => strpos($mailer, 'const SUPPORT_EMAIL = Product::SUPPORT_EMAIL') !== false && strpos($product, "const SUPPORT_EMAIL = 'support@arsamnet.com'") !== false,
    'support transport is explicit smtp or phpmail' => strpos($mailer, "array('smtp','phpmail')") !== false && strpos($admin, "array('smtp'=>") !== false && strpos($admin, "'phpmail'=>") !== false,
    'smtp recognizes WHMCS SmtpMail provider' => strpos($mailer, "array('smtpmail','smtp')") !== false && strpos($mailer, "'SmtpMail'") !== false && strpos($mailer, 'SUPPORT_SMTP_NOT_CONFIGURED') !== false,
    'support UI does not show administrator email field' => strpos($admin, "t('support_sender')") === false,
    'support admin email is reply-to but hidden from UI' => strpos($mailer, 'setReplyTo') !== false && strpos($admin, "t('support_sender')") === false,
    'support mail bypasses WHMCS template wrappers' => strpos($mailer, 'setBody($bodies') !== false && strpos($mailer, 'setPlainText($bodies') !== false && strpos($mailer, 'applyGlobalWrapper') === false,
    'activity history resolves client names' => strpos($audit, "leftJoin('tblclients as c'") !== false && strpos($admin, '$clientName') !== false,
    'update notices use cached checks' => strpos($updater, 'function checkCached') !== false && strpos($admin, 'renderUpdateNotice') !== false && strpos($hooks, 'widget_update_available') !== false,
    'support diagnostics appear on help page and email' => strpos($admin, 'supportDiagnostics()->') === false && strpos($admin, 'Container::supportDiagnostics()') !== false && strpos($admin, "Recent Module Log") !== false && strpos($diagnostics, 'recentModuleLogText') !== false,
    'support attachment archive and protected download exist' => strpos($storage, 'function archive') !== false && strpos($ajax, "support_download") !== false && strpos($ajax, 'Content-Disposition: attachment') !== false,
    'support history renders download buttons' => strpos($admin, 'otp_login_pro-attachment-button') !== false && strpos($admin, "faIcon('download'") !== false,
    'developer contact is visible in help' => strpos($admin, 'Product::SUPPORT_EMAIL') !== false && strpos($admin, 'Product::DEVELOPER_DOMAIN') !== false,
    'diagnostics and module log share card styling' => strpos($css, 'otp_login_pro-diagnostics-card') !== false && strpos($css, 'otp_login_pro-diagnostic-log') !== false,
    'uniform section gap is defined' => strpos($css, '--na-section-gap:16px') !== false,
    'date display is isolated ltr and inherits font' => strpos($css, '.otp_login_pro-datetime') !== false && strpos($css, 'unicode-bidi:isolate') !== false && strpos($css, 'font-family:inherit!important') !== false,
    'support attachment metadata migration exists' => strpos($installer, "attachment_meta") !== false,
);
$failed = 0;
foreach ($tests as $name => $ok) {
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $name . PHP_EOL;
    if (!$ok) { $failed++; }
}
exit($failed === 0 ? 0 : 1);
