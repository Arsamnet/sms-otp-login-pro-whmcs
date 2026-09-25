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
        // Explicit binary CIDR checks cover PHP-version differences and IPv6
        // transition/special-purpose ranges that can tunnel requests elsewhere.
        $blocked = array(
            '0.0.0.0/8','10.0.0.0/8','100.64.0.0/10','127.0.0.0/8','169.254.0.0/16',
            '172.16.0.0/12','192.0.0.0/24','192.0.2.0/24','192.88.99.0/24','192.168.0.0/16',
            '198.18.0.0/15','198.51.100.0/24','203.0.113.0/24','224.0.0.0/4','240.0.0.0/4',
            '::/128','::1/128','::ffff:0:0/96','64:ff9b::/96','64:ff9b:1::/48','100::/64',
            '2001::/23','2001:db8::/32','2002::/16','3fff::/20','fc00::/7','fe80::/10','ff00::/8',
        );
        foreach ($blocked as $cidr) {
            if (self::inCidr($ip, $cidr)) { return false; }
        }
        return true;
    }

    /** Validate a security-sensitive redirect against one configured HTTPS origin. */
    public static function isSameOriginHttps($redirect, $baseUrl)
    {
        $redirect = (string)$redirect;
        $baseUrl = (string)$baseUrl;
        if ($redirect === '' || $baseUrl === '' || strlen($redirect) > 4096 || strlen($baseUrl) > 4096) { return false; }
        if (preg_match('/[\\\\\x00-\x20\x7f]/', $redirect) || preg_match('/[\\\\\x00-\x20\x7f]/', $baseUrl)) { return false; }
        $target = parse_url($redirect);
        $base = parse_url($baseUrl);
        if (!is_array($target) || !is_array($base) || !empty($target['user']) || !empty($target['pass']) || !empty($base['user']) || !empty($base['pass'])) { return false; }
        if (strtolower(isset($target['scheme']) ? (string)$target['scheme'] : '') !== 'https'
            || strtolower(isset($base['scheme']) ? (string)$base['scheme'] : '') !== 'https') { return false; }
        $targetHost = strtolower(rtrim(isset($target['host']) ? (string)$target['host'] : '', '.'));
        $baseHost = strtolower(rtrim(isset($base['host']) ? (string)$base['host'] : '', '.'));
        if ($targetHost === '' || $baseHost === '' || !hash_equals($baseHost, $targetHost)) { return false; }
        $targetPort = isset($target['port']) ? (int)$target['port'] : 443;
        $basePort = isset($base['port']) ? (int)$base['port'] : 443;
        return $targetPort === $basePort;
    }

    /** @param string $ip @param string $cidr @return bool */
    private static function inCidr($ip, $cidr)
    {
        list($network, $bits) = explode('/', (string)$cidr, 2);
        $addressBytes = @inet_pton((string)$ip);
        $networkBytes = @inet_pton($network);
        if ($addressBytes === false || $networkBytes === false || strlen($addressBytes) !== strlen($networkBytes)) { return false; }
        $bits = (int)$bits;
        $maxBits = strlen($addressBytes) * 8;
        if ($bits < 0 || $bits > $maxBits) { return false; }
        $whole = intdiv($bits, 8);
        $remaining = $bits % 8;
        if ($whole > 0 && substr($addressBytes, 0, $whole) !== substr($networkBytes, 0, $whole)) { return false; }
        if ($remaining === 0) { return true; }
        $mask = (0xFF << (8 - $remaining)) & 0xFF;
        return (ord($addressBytes[$whole]) & $mask) === (ord($networkBytes[$whole]) & $mask);
    }
}
