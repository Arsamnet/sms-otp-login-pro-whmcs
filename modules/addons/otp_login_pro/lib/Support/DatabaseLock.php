<?php
namespace OtpLoginPro\WhmcsOtp\Support;

if (!defined('WHMCS')) {
    http_response_code(403);
    exit;
}

use WHMCS\Database\Capsule;

/**
 * Cross-request advisory lock backed by the WHMCS MySQL/MariaDB connection.
 * All SQL parameters are bound; no request value is concatenated into SQL.
 */
final class DatabaseLock
{
    /**
     * Acquire one advisory lock.
     *
     * @param string $key Logical lock key.
     * @param int $timeoutSeconds Acquisition timeout.
     * @return array{pdo:\PDO,name:string}
     */
    public static function acquire($key, $timeoutSeconds = 2)
    {
        $name = 'otp_login_pro:' . substr(hash('sha256', (string) $key), 0, 44);
        $pdo = Capsule::connection()->getPdo();
        $stmt = $pdo->prepare('SELECT GET_LOCK(?, ?)');
        $stmt->execute(array($name, max(0, min(5, (int) $timeoutSeconds))));
        $value = $stmt->fetchColumn();
        if ((string) $value !== '1') {
            throw new \RuntimeException('SECURITY_LOCK_UNAVAILABLE');
        }
        return array('pdo'=>$pdo, 'name'=>$name);
    }


    /**
     * Acquire multiple locks in deterministic order to avoid deadlocks.
     *
     * @param array<int,string> $keys Logical keys.
     * @param int $timeoutSeconds Per-lock timeout.
     * @return array<int,array{pdo:\PDO,name:string}>
     */
    public static function acquireMany(array $keys, $timeoutSeconds = 2)
    {
        $keys = array_values(array_unique(array_filter(array_map('strval', $keys))));
        sort($keys, SORT_STRING);
        $handles = array();
        try {
            foreach ($keys as $key) {
                $handles[] = self::acquire($key, $timeoutSeconds);
            }
            return $handles;
        } catch (\Exception $e) {
            self::releaseMany($handles);
            throw $e;
        } catch (\Throwable $e) {
            self::releaseMany($handles);
            throw $e;
        }
    }

    /** @param array<int,array{pdo:\PDO,name:string}> $handles Lock handles. @return void */
    public static function releaseMany(array $handles)
    {
        for ($i = count($handles) - 1; $i >= 0; $i--) {
            self::release($handles[$i]);
        }
    }

    /** @param array{pdo:\PDO,name:string}|null $handle Lock handle. @return void */
    public static function release($handle)
    {
        if (!is_array($handle) || !isset($handle['pdo'], $handle['name']) || !($handle['pdo'] instanceof \PDO)) {
            return;
        }
        try {
            $stmt = $handle['pdo']->prepare('SELECT RELEASE_LOCK(?)');
            $stmt->execute(array((string) $handle['name']));
        } catch (\Exception $e) {
            // The database connection will also release advisory locks when it closes.
        } catch (\Throwable $e) {
        }
    }
}
