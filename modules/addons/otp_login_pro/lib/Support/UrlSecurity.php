<?php
namespace OtpLoginPro\WhmcsOtp\Support;

if (!defined('WHMCS')) {
    http_response_code(403);
    exit;
}

/** SSRF-resistant validation and DNS resolution for provider HTTPS endpoints. */
final class UrlSecurity
{
    /**
     * Validate an HTTPS URL and resolve every address to public routable space.
     *
     * @param string $url URL.
     * @return array{host:string,port:int,ips:array<int,string>,is_ip:bool}
     */
    public static function validatePublicHttps($url)
    {
        $url = trim((string) $url);
        if ($url === '' || strlen($url) > 4096 || preg_match('/[\x00-\x20\x7f]/', $url)) {
            throw new \InvalidArgumentException('INVALID_PROVIDER_URL');
        }
        $parts = parse_url($url);
        if (!is_array($parts) || strtolower(isset($parts['scheme']) ? (string) $parts['scheme'] : '') !== 'https') {
            throw new \InvalidArgumentException('HTTPS_REQUIRED');
        }
        if (!empty($parts['user']) || !empty($parts['pass'])) {
            throw new \InvalidArgumentException('URL_USERINFO_FORBIDDEN');
        }
        $host = strtolower(rtrim(isset($parts['host']) ? (string) $parts['host'] : '', '.'));
        if ($host === '' || strpos($host, '{{') !== false || strpos($host, '}}') !== false) {
            throw new \InvalidArgumentException('INVALID_PROVIDER_HOST');
        }
        $port = isset($parts['port']) ? (int) $parts['port'] : 443;
        if ($port < 1 || $port > 65535) {
            throw new \InvalidArgumentException('INVALID_PROVIDER_PORT');
        }
        if ($host === 'localhost' || preg_match('/\.(?:localhost|local|internal|lan|home)$/i', $host)) {
            throw new \InvalidArgumentException('PRIVATE_PROVIDER_HOST');
        }

        $isIp = filter_var($host, FILTER_VALIDATE_IP) !== false;
        $ips = array();
        if ($isIp) {
            $ips[] = $host;
        } else {
            if (!preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/i', $host)) {
                throw new \InvalidArgumentException('INVALID_PROVIDER_HOST');
            }
            if (function_exists('dns_get_record')) {
                $records = @dns_get_record($host, DNS_A | DNS_AAAA);
                if (is_array($records)) {
                    foreach ($records as $record) {
                        if (!empty($record['ip'])) { $ips[] = (string) $record['ip']; }
                        if (!empty($record['ipv6'])) { $ips[] = (string) $record['ipv6']; }
                    }
                }
            }
            if (!$ips && function_exists('gethostbynamel')) {
                $v4 = @gethostbynamel($host);
                if (is_array($v4)) { $ips = array_merge($ips, $v4); }
            }
            $ips = array_values(array_unique(array_filter($ips)));
            if (!$ips) {
                throw new \InvalidArgumentException('PROVIDER_DNS_UNRESOLVED');
            }
        }
        foreach ($ips as $ip) {
            if (!self::isPublicIp($ip)) {
                throw new \InvalidArgumentException('PRIVATE_PROVIDER_ADDRESS');
            }
        }
        usort($ips, function ($a, $b) {
            $a4 = filter_var($a, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;
            $b4 = filter_var($b, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;
            return $a4 === $b4 ? 0 : ($a4 ? -1 : 1);
        });
        return array('host'=>$host,'port'=>$port,'ips'=>$ips,'is_ip'=>$isIp);
    }

    /** @param string $ip Address. @return bool */
    public static function isPublicIp($ip)
    {
        $ip = (string) $ip;
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) { return false; }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) { return false; }
        // Explicitly cover ranges that historically varied between PHP filter versions.
        if (preg_match('/^(?:0\.|10\.|127\.|169\.254\.|192\.0\.0\.|192\.0\.2\.|192\.168\.|198\.18\.|198\.19\.|198\.51\.100\.|203\.0\.113\.|224\.|240\.|255\.)/', $ip)) { return false; }
        if (preg_match('/^172\.(?:1[6-9]|2[0-9]|3[01])\./', $ip)) { return false; }
        if (preg_match('/^100\.(?:6[4-9]|[7-9][0-9]|1[01][0-9]|12[0-7])\./', $ip)) { return false; }
        $lower = strtolower($ip);
        if ($lower === '::' || $lower === '::1' || strpos($lower, 'fe8') === 0 || strpos($lower, 'fe9') === 0 || strpos($lower, 'fea') === 0 || strpos($lower, 'feb') === 0 || strpos($lower, 'fc') === 0 || strpos($lower, 'fd') === 0 || strpos($lower, '2001:db8') === 0) { return false; }
        return true;
    }
}
