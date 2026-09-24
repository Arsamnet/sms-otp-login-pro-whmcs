<?php
namespace OtpLoginPro\WhmcsOtp\Application;

if (!defined('WHMCS')) {
    http_response_code(403);
    exit;
}

use OtpLoginPro\WhmcsOtp\Support\Container;
use OtpLoginPro\WhmcsOtp\Support\ModuleLogger;
use OtpLoginPro\WhmcsOtp\Support\Product;
use WHMCS\Database\Capsule;

/** Privacy-safe diagnostics shared by the Help screen and support email. */
final class SupportDiagnostics
{
    /** @return array<string,string> */
    public function summary()
    {
        $settings = Container::settings();
        $provider = (string) $settings->get('provider', '');
        $mode = (string) $settings->get('sms_mode', '');
        $systemUrl = '';
        try { $systemUrl = (string) Capsule::table('tblconfiguration')->where('setting','SystemURL')->value('value'); } catch (\Exception $e) {}
        $dbVersion = '';
        try { $dbVersion = (string) Capsule::connection()->getPdo()->getAttribute(\PDO::ATTR_SERVER_VERSION); } catch (\Exception $e) {} catch (\Throwable $e) {}
        return array(
            'Product'=>Product::NAME_EN,
            'Addon Version'=>Product::VERSION,
            'WHMCS Version'=>$this->whmcsVersion(),
            'PHP Version'=>PHP_VERSION,
            'PHP SAPI'=>PHP_SAPI,
            'Operating System'=>PHP_OS,
            'Database Version'=>$dbVersion,
            'cURL'=>$this->curlVersion(),
            'OpenSSL'=>defined('OPENSSL_VERSION_TEXT') ? OPENSSL_VERSION_TEXT : 'Unavailable',
            'ZipArchive'=>class_exists('ZipArchive') ? 'Available' : 'Unavailable',
            'System URL'=>$systemUrl,
            'Addon Enabled'=>(string) $settings->get('enabled','0') === '1' ? 'Yes' : 'No',
            'SMS Provider'=>$provider !== '' ? $provider : 'Not configured',
            'SMS Mode'=>$mode !== '' ? $mode : 'Not configured',
            'Support Mail Transport'=>(string) $settings->get('support_mail_transport','smtp'),
            'Update Channel'=>Product::UPDATE_MANIFEST_URL,
            'Addon Directory Writable'=>is_writable(dirname(__DIR__, 2)) ? 'Yes' : 'No',
            'PHP Memory Limit'=>(string) ini_get('memory_limit'),
            'Upload Max Filesize'=>(string) ini_get('upload_max_filesize'),
            'Generated At'=>date('Y-m-d H:i:s T'),
        );
    }

    /** @param int $limit @return array<int,array<string,string>> */
    public function recentModuleLog($limit = 8)
    {
        try {
            if (!Capsule::schema()->hasTable('tblmodulelog')) { return array(); }
            $rows = Capsule::table('tblmodulelog')->where('module', ModuleLogger::MODULE)->orderBy('id','desc')->limit(max(1,min(20,(int)$limit)))->get();
            $result = array();
            foreach ($rows as $row) {
                $date = isset($row->date) ? (string) $row->date : (isset($row->created_at) ? (string) $row->created_at : '');
                $action = isset($row->action) ? (string) $row->action : '';
                $response = isset($row->response) ? (string) $row->response : '';
                $response = trim(strip_tags(html_entity_decode($response, ENT_QUOTES, 'UTF-8')));
                $response = ModuleLogger::redactText($response);
                if (strlen($response) > 500) { $response = substr($response, 0, 500) . '…'; }
                $result[] = array('date'=>$date,'action'=>$action,'response'=>$response);
            }
            return $result;
        } catch (\Exception $e) { return array(); }
        catch (\Throwable $e) { return array(); }
    }

    /** @return string */
    public function recentModuleLogText()
    {
        $lines = array();
        foreach ($this->recentModuleLog(6) as $row) {
            $lines[] = '['.$row['date'].'] '.$row['action'].($row['response'] !== '' ? ' — '.$row['response'] : '');
        }
        return $lines ? implode("\n", $lines) : 'No recent module-log entries available.';
    }

    /** @return string */
    private function curlVersion()
    {
        if (!function_exists('curl_version')) { return 'Unavailable'; }
        $info = curl_version();
        return is_array($info) && isset($info['version']) ? (string) $info['version'] : 'Available';
    }

    /** @return string */
    private function whmcsVersion()
    {
        try {
            if (class_exists('\\WHMCS\\Application')) {
                $app = new \WHMCS\Application();
                if (method_exists($app,'getVersion')) {
                    $v = $app->getVersion();
                    if (is_object($v) && method_exists($v,'getCanonical')) { return (string) $v->getCanonical(); }
                    return (string) $v;
                }
            }
        } catch (\Exception $e) {} catch (\Throwable $e) {}
        return 'Unknown';
    }
}
