<?php
namespace OtpLoginPro\WhmcsOtp\Application;

if (!defined('WHMCS')) {
    http_response_code(403);
    exit;
}

use OtpLoginPro\WhmcsOtp\Support\ModuleLogger;

/**
 * Stores support attachments outside the addon code directory so updates and
 * rollbacks do not remove them. Files are never linked directly from the web;
 * the admin controller streams authorized downloads.
 */
final class SupportStorage
{
    /** @var string */ private $root;

    public function __construct()
    {
        $moduleRoot = dirname(__DIR__, 2);
        $dataRoot = dirname($moduleRoot) . DIRECTORY_SEPARATOR . '.otp_login_pro-data';
        $this->root = $dataRoot . DIRECTORY_SEPARATOR . 'support';
        $this->protectDirectory($dataRoot);
    }

    /** @param string $reference @param array<int,array<string,mixed>> $attachments @return array<int,array<string,mixed>> */
    public function archive($reference, array $attachments)
    {
        if (!$attachments) { return array(); }
        $safeReference = preg_replace('/[^A-Za-z0-9_-]/', '-', (string) $reference);
        if ($safeReference === '') { throw new \RuntimeException('SUPPORT_ATTACHMENT_STORAGE'); }
        $dir = $this->root . DIRECTORY_SEPARATOR . $safeReference;
        $this->ensureProtectedDirectory($dir);
        $stored = array();
        foreach ($attachments as $attachment) {
            $name = isset($attachment['name']) ? basename((string) $attachment['name']) : '';
            $name = preg_replace('/[\x00-\x1F\x7F]/', '', $name);
            $name = substr((string)$name, 0, 180);
            $source = isset($attachment['tmp_name']) ? (string) $attachment['tmp_name'] : '';
            $size = isset($attachment['size']) ? (int) $attachment['size'] : 0;
            $extension = isset($attachment['extension']) ? strtolower((string) $attachment['extension']) : '';
            if ($name === '' || $source === '' || !is_file($source)) { throw new \RuntimeException('SUPPORT_ATTACHMENT_STORAGE'); }
            $storedName = $this->randomToken() . '.bin';
            $target = $dir . DIRECTORY_SEPARATOR . $storedName;
            if (!@copy($source, $target)) { throw new \RuntimeException('SUPPORT_ATTACHMENT_STORAGE'); }
            @chmod($target, 0640);
            $stored[] = array('name'=>$name,'file'=>$storedName,'size'=>$size);
        }
        ModuleLogger::event('admin.support.attachments_archived', array('reference'=>$safeReference,'count'=>count($stored)), array('result'=>'success'));
        return $stored;
    }

    /** @param string $reference @param array<string,mixed> $metadata @return string */
    public function resolve($reference, array $metadata)
    {
        $safeReference = preg_replace('/[^A-Za-z0-9_-]/', '-', (string) $reference);
        $file = isset($metadata['file']) ? basename((string) $metadata['file']) : '';
        if ($safeReference === '' || $file === '') { return ''; }
        $candidate = $this->root . DIRECTORY_SEPARATOR . $safeReference . DIRECTORY_SEPARATOR . $file;
        $realRoot = realpath($this->root);
        $realFile = realpath($candidate);
        if ($realRoot === false || $realFile === false || strpos($realFile, $realRoot . DIRECTORY_SEPARATOR) !== 0 || !is_file($realFile)) { return ''; }
        return $realFile;
    }

    /** @param string $dir @return void */
    private function protectDirectory($dir)
    {
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) { return; }
        $htaccess = $dir . DIRECTORY_SEPARATOR . '.htaccess';
        if (!is_file($htaccess)) { @file_put_contents($htaccess, "Require all denied\nDeny from all\n"); }
        $webConfig = $dir . DIRECTORY_SEPARATOR . 'web.config';
        if (!is_file($webConfig)) { @file_put_contents($webConfig, '<configuration><system.webServer><authorization><deny users="*" /></authorization></system.webServer></configuration>'); }
        $index = $dir . DIRECTORY_SEPARATOR . 'index.php';
        if (!is_file($index)) { @file_put_contents($index, "<?php http_response_code(403); exit;\n"); }
    }

    /** @param string $dir @return void */
    private function ensureProtectedDirectory($dir)
    {
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) { throw new \RuntimeException('SUPPORT_ATTACHMENT_STORAGE'); }
        $this->protectDirectory($this->root);
    }

    /** @return string */
    private function randomToken()
    {
        return bin2hex(random_bytes(24));
    }
}
