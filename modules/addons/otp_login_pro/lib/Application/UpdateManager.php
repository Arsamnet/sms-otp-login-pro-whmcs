<?php
namespace OtpLoginPro\WhmcsOtp\Application;

if (!defined('WHMCS')) {
    http_response_code(403);
    exit;
}

use OtpLoginPro\WhmcsOtp\Support\Installer;
use OtpLoginPro\WhmcsOtp\Support\ModuleLogger;
use OtpLoginPro\WhmcsOtp\Support\Product;

/**
 * Secure, dependency-free updater for the public stable release channel.
 *
 * Updates are staged next to the addon, checksum verified, validated for
 * path traversal/symlinks, snapshotted, and then swapped into place. Database
 * migrations remain additive so a file rollback never attempts destructive
 * schema downgrades.
 */
final class UpdateManager
{
    const MAX_PACKAGE_BYTES = 26214400; // 25 MiB
    const BACKUP_LIMIT = 5;
    const MAX_ARCHIVE_ENTRIES = 2000;
    const MAX_UNCOMPRESSED_BYTES = 104857600; // 100 MiB
    const CHECK_CACHE_TTL = 3600;

    /** @var string */ private $moduleRoot;
    /** @var string */ private $addonsRoot;
    /** @var string */ private $dataRoot;
    /** @var string */ private $backupRoot;

    public function __construct()
    {
        $this->moduleRoot = dirname(__DIR__, 2);
        $this->addonsRoot = dirname($this->moduleRoot);
        $this->dataRoot = $this->addonsRoot . DIRECTORY_SEPARATOR . '.otp_login_pro-data';
        $this->backupRoot = $this->dataRoot . DIRECTORY_SEPARATOR . 'backups';
        $this->protectDataRoot();
    }

    /** @return array<string,mixed> */
    public function check()
    {
        try {
            $manifest = $this->fetchManifest();
            $this->writeCheckCache(array('manifest'=>$manifest,'error'=>'','checked_at'=>time()));
            return $this->withInstalledState($manifest);
        } catch (\Exception $e) {
            $this->writeCheckCache(array('manifest'=>null,'error'=>$e->getMessage(),'checked_at'=>time()));
            throw $e;
        } catch (\Throwable $e) {
            $this->writeCheckCache(array('manifest'=>null,'error'=>$e->getMessage(),'checked_at'=>time()));
            throw $e;
        }
    }

    /**
     * Return a cached stable-channel check for passive UI surfaces.
     * This prevents admin page/widget rendering from contacting GitHub on every request.
     *
     * @param int $ttl Cache lifetime in seconds.
     * @return array<string,mixed>
     */
    public function checkCached($ttl = self::CHECK_CACHE_TTL)
    {
        $ttl = max(60, (int) $ttl);
        $cache = $this->readCheckCache();
        $checkedAt = isset($cache['checked_at']) ? (int) $cache['checked_at'] : 0;
        if ($checkedAt > 0 && (time() - $checkedAt) < $ttl) {
            if (isset($cache['manifest']) && is_array($cache['manifest'])) {
                return $this->withInstalledState($cache['manifest']);
            }
            $error = isset($cache['error']) && trim((string)$cache['error']) !== '' ? (string)$cache['error'] : 'UPDATE_MANIFEST_UNAVAILABLE';
            throw new \RuntimeException($error);
        }
        return $this->check();
    }

    /** @param array<string,mixed> $manifest @return array<string,mixed> */
    private function withInstalledState(array $manifest)
    {
        $installed = $this->installedVersion();
        $remote = isset($manifest['version']) ? (string) $manifest['version'] : '';
        $manifest['installed_version'] = $installed;
        $manifest['update_available'] = $remote !== '' && version_compare($remote, $installed, '>');
        return $manifest;
    }

    /** @return string */
    private function checkCachePath()
    {
        return $this->dataRoot . DIRECTORY_SEPARATOR . 'update-check.json';
    }

    /** @return array<string,mixed> */
    private function readCheckCache()
    {
        $path = $this->checkCachePath();
        if (!is_file($path)) { return array(); }
        $decoded = json_decode((string) @file_get_contents($path), true);
        return is_array($decoded) ? $decoded : array();
    }

    /** @param array<string,mixed> $data @return void */
    private function writeCheckCache(array $data)
    {
        $this->protectDataRoot();
        @file_put_contents($this->checkCachePath(), json_encode($data, JSON_UNESCAPED_SLASHES));
    }

    /** @return array<string,mixed> */
    public function installLatest()
    {
        $lock = $this->acquireLock();
        $package = '';
        try {
            $manifest = $this->check();
            if (empty($manifest['update_available'])) {
                throw new \RuntimeException('UPDATE_NOT_AVAILABLE');
            }
            $this->assertRuntimeRequirements($manifest);
            $package = $this->downloadPackage($manifest);
            $staged = $this->stagePackage($package, (string) $manifest['version']);
            $backup = $this->createBackup('pre-update');
            $this->swapDirectory($staged, $backup);
            $this->cleanupBackups();
            ModuleLogger::event('admin.update.installed', array(
                'from'=>$manifest['installed_version'],
                'to'=>$manifest['version'],
                'source'=>Product::UPDATE_MANIFEST_URL,
            ), array('result'=>'success'));
            return array(
                'version'=>(string) $manifest['version'],
                'previous_version'=>(string) $manifest['installed_version'],
                'backup_id'=>basename($backup),
            );
        } finally {
            if ($package !== '' && is_file($package)) { @unlink($package); }
            $this->releaseLock($lock);
        }
    }

    /** @param string $backupId Backup folder basename. @return array<string,string> */
    public function rollback($backupId)
    {
        $lock = $this->acquireLock();
        try {
            $backupId = basename(trim((string) $backupId));
            if ($backupId === '' || !preg_match('/^[A-Za-z0-9._-]+$/', $backupId)) {
                throw new \RuntimeException('ROLLBACK_INVALID_BACKUP');
            }
            $backupPath = $this->backupRoot . DIRECTORY_SEPARATOR . $backupId;
            $source = $backupPath . DIRECTORY_SEPARATOR . 'otp_login_pro';
            if (!is_dir($source) || !is_file($source . '/otp_login_pro.php')) {
                throw new \RuntimeException('ROLLBACK_BACKUP_NOT_FOUND');
            }
            $version = $this->versionFromProductFile($source . '/lib/Support/Product.php');
            if ($version === '') {
                throw new \RuntimeException('ROLLBACK_INVALID_BACKUP');
            }
    
            $safety = $this->createBackup('pre-rollback');
            $stage = $this->addonsRoot . DIRECTORY_SEPARATOR . '.otp_login_pro-rollback-' . $this->randomSuffix();
            $this->copyDirectory($source, $stage);
            try {
                $this->swapDirectory($stage, $safety);
                $this->cleanupBackups();
                ModuleLogger::event('admin.update.rollback', array(
                    'to'=>$version,
                    'backup_id'=>$backupId,
                ), array('result'=>'success'));
                return array('version'=>$version,'safety_backup_id'=>basename($safety));
            } catch (\Exception $e) {
                if (is_dir($stage)) { $this->removeDirectory($stage); }
                throw $e;
            } catch (\Throwable $e) {
                if (is_dir($stage)) { $this->removeDirectory($stage); }
                throw $e;
            }
        
        } finally {
            $this->releaseLock($lock);
        }
    }

    /** @return array<int,array<string,string>> */
    public function backups()
    {
        if (!is_dir($this->backupRoot)) { return array(); }
        $items = array();
        foreach ((array) glob($this->backupRoot . DIRECTORY_SEPARATOR . '*', GLOB_ONLYDIR) as $dir) {
            $metadata = array();
            $metaPath = $dir . DIRECTORY_SEPARATOR . 'metadata.json';
            if (is_file($metaPath)) {
                $decoded = json_decode((string) @file_get_contents($metaPath), true);
                if (is_array($decoded)) { $metadata = $decoded; }
            }
            $source = $dir . DIRECTORY_SEPARATOR . 'otp_login_pro';
            $version = isset($metadata['version']) ? (string) $metadata['version'] : $this->versionFromProductFile($source . '/lib/Support/Product.php');
            if ($version === '') { continue; }
            $items[] = array(
                'id'=>basename($dir),
                'version'=>$version,
                'created_at'=>isset($metadata['created_at']) ? (string) $metadata['created_at'] : date('Y-m-d H:i:s', @filemtime($dir) ?: time()),
                'reason'=>isset($metadata['reason']) ? (string) $metadata['reason'] : 'backup',
            );
        }
        usort($items, function ($a, $b) { return strcmp($b['created_at'], $a['created_at']); });
        return $items;
    }

    /** @return string */
    public function installedVersion()
    {
        $version = $this->versionFromProductFile($this->moduleRoot . '/lib/Support/Product.php');
        return $version !== '' ? $version : Product::VERSION;
    }

    /** @return array<string,mixed> */
    private function fetchManifest()
    {
        $this->assertAllowedUrl(Product::UPDATE_MANIFEST_URL, true);
        $result = $this->httpGet(Product::UPDATE_MANIFEST_URL, 1048576);
        if (!$result['ok']) {
            throw new \RuntimeException('UPDATE_MANIFEST_UNAVAILABLE');
        }
        $manifest = json_decode($result['body'], true);
        if (!is_array($manifest)) {
            throw new \RuntimeException('UPDATE_MANIFEST_INVALID');
        }
        if (isset($manifest['schema']) && (int) $manifest['schema'] !== 1) { throw new \RuntimeException('UPDATE_MANIFEST_INVALID'); }
        if (isset($manifest['channel']) && strtolower((string) $manifest['channel']) !== 'stable') { throw new \RuntimeException('UPDATE_MANIFEST_INVALID'); }
        foreach (array('version','package_url','sha256') as $required) {
            if (!isset($manifest[$required]) || trim((string) $manifest[$required]) === '') {
                throw new \RuntimeException('UPDATE_MANIFEST_INVALID');
            }
        }
        if (!preg_match('/^\d+\.\d+\.\d+(?:[-+][0-9A-Za-z.-]+)?$/', (string) $manifest['version'])) {
            throw new \RuntimeException('UPDATE_MANIFEST_INVALID');
        }
        if (!preg_match('/^[a-f0-9]{64}$/i', (string) $manifest['sha256'])) {
            throw new \RuntimeException('UPDATE_MANIFEST_INVALID');
        }
        $this->assertAllowedUrl((string) $manifest['package_url'], false);
        return $manifest;
    }

    /** @param array<string,mixed> $manifest @return void */
    private function assertRuntimeRequirements(array $manifest)
    {
        if (!empty($manifest['requires_php']) && version_compare(PHP_VERSION, (string) $manifest['requires_php'], '<')) {
            throw new \RuntimeException('UPDATE_PHP_REQUIREMENT');
        }
        $whmcs = $this->whmcsVersion();
        if ($whmcs !== '' && !empty($manifest['requires_whmcs']) && version_compare($whmcs, (string) $manifest['requires_whmcs'], '<')) {
            throw new \RuntimeException('UPDATE_WHMCS_REQUIREMENT');
        }
        if (!class_exists('ZipArchive')) {
            throw new \RuntimeException('UPDATE_ZIP_REQUIRED');
        }
        if (!is_dir($this->addonsRoot) || !is_writable($this->addonsRoot)) {
            throw new \RuntimeException('UPDATE_DIRECTORY_NOT_WRITABLE');
        }
    }

    /** @param array<string,mixed> $manifest @return string */
    private function downloadPackage(array $manifest)
    {
        $url = (string) $manifest['package_url'];
        $this->assertAllowedUrl($url, false);
        $this->ensureDirectory($this->dataRoot);
        $path = $this->dataRoot . DIRECTORY_SEPARATOR . 'update-' . $this->randomSuffix() . '.zip';

        $ch = curl_init();
        if (!$ch) { throw new \RuntimeException('UPDATE_DOWNLOAD_FAILED'); }
        $fh = @fopen($path, 'wb');
        if (!$fh) { curl_close($ch); throw new \RuntimeException('UPDATE_DIRECTORY_NOT_WRITABLE'); }
        $bytes = 0;
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
        curl_setopt($ch, CURLOPT_TIMEOUT, 90);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        if (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTPS')) { curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS); }
        if (defined('CURLOPT_REDIR_PROTOCOLS') && defined('CURLPROTO_HTTPS')) { curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTPS); }
        curl_setopt($ch, CURLOPT_USERAGENT, Product::NAME_EN . '/' . Product::VERSION);
        curl_setopt($ch, CURLOPT_WRITEFUNCTION, function ($ch, $data) use ($fh, &$bytes) {
            $length = strlen($data);
            $bytes += $length;
            if ($bytes > self::MAX_PACKAGE_BYTES) { return 0; }
            return fwrite($fh, $data);
        });
        $ok = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        fclose($fh);
        if ($ok === false || $error !== '' || $status < 200 || $status >= 300 || $bytes <= 0 || $bytes > self::MAX_PACKAGE_BYTES) {
            @unlink($path);
            throw new \RuntimeException('UPDATE_DOWNLOAD_FAILED');
        }
        $actual = hash_file('sha256', $path);
        if (!hash_equals(strtolower((string) $manifest['sha256']), strtolower((string) $actual))) {
            @unlink($path);
            throw new \RuntimeException('UPDATE_CHECKSUM_FAILED');
        }
        return $path;
    }

    /** @param string $package @param string $expectedVersion @return string */
    private function stagePackage($package, $expectedVersion)
    {
        $stageRoot = $this->addonsRoot . DIRECTORY_SEPARATOR . '.otp_login_pro-update-' . $this->randomSuffix();
        $this->ensureDirectory($stageRoot);
        $zip = new \ZipArchive();
        if ($zip->open($package) !== true) {
            $this->removeDirectory($stageRoot);
            throw new \RuntimeException('UPDATE_PACKAGE_INVALID');
        }
        $stageValidated = false;
        try {
            if ($zip->numFiles <= 0 || $zip->numFiles > self::MAX_ARCHIVE_ENTRIES) {
                throw new \RuntimeException('UPDATE_PACKAGE_UNSAFE');
            }
            $uncompressedBytes = 0;
            $archiveNames = array();
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                $stat = $zip->statIndex($i);
                if (is_array($stat) && isset($stat['size'])) {
                    $uncompressedBytes += max(0, (int) $stat['size']);
                    if ($uncompressedBytes > self::MAX_UNCOMPRESSED_BYTES) { throw new \RuntimeException('UPDATE_PACKAGE_UNSAFE'); }
                }
                $normalized = str_replace('\\', '/', $name);
                if ($normalized === '' || strpos($normalized, "\0") !== false || strpos($normalized, ':') !== false || $normalized[0] === '/' || preg_match('#(^|/)\.\.(/|$)#', $normalized)) {
                    throw new \RuntimeException('UPDATE_PACKAGE_UNSAFE');
                }
                $archiveKey = strtolower(rtrim($normalized, '/'));
                if ($archiveKey !== '' && isset($archiveNames[$archiveKey])) { throw new \RuntimeException('UPDATE_PACKAGE_UNSAFE'); }
                $archiveNames[$archiveKey] = true;
                if (strpos($normalized, 'otp_login_pro/') !== 0 && rtrim($normalized, '/') !== 'otp_login_pro') {
                    throw new \RuntimeException('UPDATE_PACKAGE_INVALID');
                }
                if (method_exists($zip, 'getExternalAttributesIndex')) {
                    $opsys = 0; $attr = 0;
                    if ($zip->getExternalAttributesIndex($i, $opsys, $attr)) {
                        $type = ($attr >> 16) & 0170000;
                        if ($type !== 0 && !in_array($type, array(0040000,0100000), true)) { throw new \RuntimeException('UPDATE_PACKAGE_UNSAFE'); }
                    }
                }
            }
            if (!$zip->extractTo($stageRoot)) {
                throw new \RuntimeException('UPDATE_PACKAGE_INVALID');
            }
            $this->assertExtractedTreeSafe($stageRoot);
            $stageValidated = true;
        } finally {
            $zip->close();
            if (!$stageValidated) { $this->removeDirectory($stageRoot); }
        }
        $source = $stageRoot . DIRECTORY_SEPARATOR . 'otp_login_pro';
        foreach (array('otp_login_pro.php','hooks.php','lib/bootstrap.php','lib/Support/Product.php') as $required) {
            if (!is_file($source . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $required))) {
                $this->removeDirectory($stageRoot);
                throw new \RuntimeException('UPDATE_PACKAGE_INVALID');
            }
        }
        $actualVersion = $this->versionFromProductFile($source . '/lib/Support/Product.php');
        if ($actualVersion === '' || version_compare($actualVersion, (string) $expectedVersion, '!=')) {
            $this->removeDirectory($stageRoot);
            throw new \RuntimeException('UPDATE_VERSION_MISMATCH');
        }
        return $source;
    }

    /** @param string $reason @return string */
    private function createBackup($reason)
    {
        $this->ensureDirectory($this->backupRoot);
        $version = $this->installedVersion();
        $id = 'v' . preg_replace('/[^0-9A-Za-z._-]/', '-', $version) . '-' . date('Ymd-His') . '-' . $this->randomSuffix();
        $dir = $this->backupRoot . DIRECTORY_SEPARATOR . $id;
        $source = $dir . DIRECTORY_SEPARATOR . 'otp_login_pro';
        $this->ensureDirectory($dir);
        $this->copyDirectory($this->moduleRoot, $source);
        @file_put_contents($dir . DIRECTORY_SEPARATOR . 'metadata.json', json_encode(array(
            'version'=>$version,
            'created_at'=>date('Y-m-d H:i:s'),
            'reason'=>(string) $reason,
        ), JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
        return $dir;
    }

    /**
     * Atomically swap the staged directory into the canonical module path.
     * The provided backup path is only metadata for logging; restore-on-failure
     * uses the immediate temporary old directory to minimize recovery time.
     *
     * @param string $stagedModuleRoot
     * @param string $backupPath
     * @return void
     */
    private function swapDirectory($stagedModuleRoot, $backupPath)
    {
        $stagedModuleRoot = rtrim((string) $stagedModuleRoot, DIRECTORY_SEPARATOR);
        if (!is_dir($stagedModuleRoot)) { throw new \RuntimeException('UPDATE_STAGE_MISSING'); }
        $stageParent = dirname($stagedModuleRoot);
        $old = $this->addonsRoot . DIRECTORY_SEPARATOR . '.otp_login_pro-old-' . $this->randomSuffix();
        if (!@rename($this->moduleRoot, $old)) {
            throw new \RuntimeException('UPDATE_SWAP_FAILED');
        }
        if (!@rename($stagedModuleRoot, $this->moduleRoot)) {
            @rename($old, $this->moduleRoot);
            throw new \RuntimeException('UPDATE_SWAP_FAILED');
        }
        if (is_dir($old)) { $this->removeDirectory($old); }
        if (is_dir($stageParent)) { @rmdir($stageParent); }
        ModuleLogger::event('admin.update.swap', array('backup'=>basename($backupPath)), array('result'=>'success'));
    }

    /** @return void */
    private function cleanupBackups()
    {
        $items = $this->backups();
        foreach (array_slice($items, self::BACKUP_LIMIT) as $item) {
            $path = $this->backupRoot . DIRECTORY_SEPARATOR . basename($item['id']);
            if (is_dir($path)) { $this->removeDirectory($path); }
        }
    }

    /** @param string $url @param bool $manifest @return void */
    private function assertAllowedUrl($url, $manifest)
    {
        $parts = parse_url((string) $url);
        if (!is_array($parts) || strtolower(isset($parts['scheme']) ? $parts['scheme'] : '') !== 'https') {
            throw new \RuntimeException('UPDATE_SOURCE_NOT_ALLOWED');
        }
        if (!empty($parts['user']) || !empty($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || (isset($parts['port']) && (int)$parts['port'] !== 443)) {
            throw new \RuntimeException('UPDATE_SOURCE_NOT_ALLOWED');
        }
        $host = strtolower(isset($parts['host']) ? $parts['host'] : '');
        if ($host !== 'raw.githubusercontent.com') {
            throw new \RuntimeException('UPDATE_SOURCE_NOT_ALLOWED');
        }
        $path = isset($parts['path']) ? (string) $parts['path'] : '';
        if ($manifest) {
            if ($path !== '/Arsamnet/sms-otp-login-pro-whmcs/main/updates/stable.json') { throw new \RuntimeException('UPDATE_SOURCE_NOT_ALLOWED'); }
            return;
        }
        if (!preg_match('#^/Arsamnet/sms-otp-login-pro-whmcs/main/dist/sms-otp-login-pro-for-whmcs-v\d+\.\d+\.\d+(?:[-+][0-9A-Za-z.-]+)?\.zip$#', $path)) {
            throw new \RuntimeException('UPDATE_SOURCE_NOT_ALLOWED');
        }
    }

    /** @param string $url @param int $limit @return array<string,mixed> */
    private function httpGet($url, $limit)
    {
        if (!function_exists('curl_init')) {
            throw new \RuntimeException('UPDATE_CURL_REQUIRED');
        }
        $body = '';
        $bytes = 0;
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        if (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTPS')) { curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS); }
        if (defined('CURLOPT_REDIR_PROTOCOLS') && defined('CURLPROTO_HTTPS')) { curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTPS); }
        curl_setopt($ch, CURLOPT_USERAGENT, Product::NAME_EN . '/' . Product::VERSION);
        curl_setopt($ch, CURLOPT_WRITEFUNCTION, function ($ch, $data) use (&$body, &$bytes, $limit) {
            $bytes += strlen($data);
            if ($bytes > $limit) { return 0; }
            $body .= $data;
            return strlen($data);
        });
        $ok = curl_exec($ch);
        $error = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return array('ok'=>$ok !== false && $error === '' && $status >= 200 && $status < 300 && $bytes <= $limit,'status'=>$status,'body'=>$body,'error'=>$error);
    }

    /** @param string $path @return string */
    private function versionFromProductFile($path)
    {
        if (!is_file($path)) { return ''; }
        $source = (string) @file_get_contents($path);
        if (preg_match("/const\\s+VERSION\\s*=\\s*['\"]([^'\"]+)['\"]/", $source, $match)) {
            return trim((string) $match[1]);
        }
        return '';
    }

    /** @return string */
    private function whmcsVersion()
    {
        try {
            if (class_exists('\\WHMCS\\Application')) {
                $app = new \WHMCS\Application();
                if (method_exists($app, 'getVersion')) {
                    $version = $app->getVersion();
                    if (is_object($version) && method_exists($version, 'getCanonical')) { return (string) $version->getCanonical(); }
                    return (string) $version;
                }
            }
        } catch (\Exception $e) {} catch (\Throwable $e) {}
        return '';
    }

    /** @return resource */
    private function acquireLock()
    {
        $this->protectDataRoot();
        $path = $this->dataRoot . DIRECTORY_SEPARATOR . 'update.lock';
        $handle = @fopen($path, 'c+');
        if (!$handle || !@flock($handle, LOCK_EX | LOCK_NB)) {
            if (is_resource($handle)) { @fclose($handle); }
            throw new \RuntimeException('UPDATE_BUSY');
        }
        return $handle;
    }

    /** @param resource|null $handle @return void */
    private function releaseLock($handle)
    {
        if (is_resource($handle)) { @flock($handle, LOCK_UN); @fclose($handle); }
    }

    /** @return void */
    private function protectDataRoot()
    {
        if (!is_dir($this->dataRoot) && !@mkdir($this->dataRoot, 0750, true) && !is_dir($this->dataRoot)) { return; }
        $htaccess = $this->dataRoot . DIRECTORY_SEPARATOR . '.htaccess';
        if (!is_file($htaccess)) { @file_put_contents($htaccess, "Require all denied\nDeny from all\n"); }
        $webConfig = $this->dataRoot . DIRECTORY_SEPARATOR . 'web.config';
        if (!is_file($webConfig)) { @file_put_contents($webConfig, '<configuration><system.webServer><authorization><deny users="*" /></authorization></system.webServer></configuration>'); }
        $index = $this->dataRoot . DIRECTORY_SEPARATOR . 'index.php';
        if (!is_file($index)) { @file_put_contents($index, "<?php http_response_code(403); exit;\n"); }
    }

    /** Reject links or paths escaping the staging root after ZIP extraction. */
    private function assertExtractedTreeSafe($stageRoot)
    {
        $realRoot = realpath((string)$stageRoot);
        if ($realRoot === false) { throw new \RuntimeException('UPDATE_PACKAGE_UNSAFE'); }
        $prefix = rtrim($realRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($stageRoot, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($iterator as $item) {
            if ($item->isLink() || (!$item->isDir() && !$item->isFile())) { throw new \RuntimeException('UPDATE_PACKAGE_UNSAFE'); }
            $real = realpath($item->getPathname());
            if ($real === false || strpos($real, $prefix) !== 0) { throw new \RuntimeException('UPDATE_PACKAGE_UNSAFE'); }
        }
    }

    /** @param string $path @return void */
    private function ensureDirectory($path)
    {
        if (!is_dir($path) && !@mkdir($path, 0750, true) && !is_dir($path)) {
            throw new \RuntimeException('UPDATE_DIRECTORY_NOT_WRITABLE');
        }
    }

    /** @param string $source @param string $destination @return void */
    private function copyDirectory($source, $destination)
    {
        $this->ensureDirectory($destination);
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($iterator as $item) {
            $relative = substr($item->getPathname(), strlen($source) + 1);
            $target = $destination . DIRECTORY_SEPARATOR . $relative;
            if ($item->isLink()) { throw new \RuntimeException('UPDATE_PACKAGE_UNSAFE'); }
            if ($item->isDir()) {
                $this->ensureDirectory($target);
            } else {
                $parent = dirname($target);
                $this->ensureDirectory($parent);
                if (!@copy($item->getPathname(), $target)) { throw new \RuntimeException('UPDATE_COPY_FAILED'); }
            }
        }
    }

    /** @param string $path @return void */
    private function removeDirectory($path)
    {
        if (!is_dir($path)) { return; }
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $item) {
            if ($item->isDir() && !$item->isLink()) { @rmdir($item->getPathname()); }
            else { @unlink($item->getPathname()); }
        }
        @rmdir($path);
    }

    /** @return string */
    private function randomSuffix()
    {
        return bin2hex(random_bytes(8));
    }
}
