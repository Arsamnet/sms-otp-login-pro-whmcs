<?php
namespace OtpLoginPro\WhmcsOtp\Infrastructure\Persistence;

if (!defined('WHMCS')) {
    http_response_code(403);
    exit;
}

use OtpLoginPro\WhmcsOtp\Support\DatabaseLock;
use WHMCS\Database\Capsule;

/** Atomic fixed-window server-side rate limiter. */
final class RateLimiterRepository
{
    const TABLE = 'mod_otp_login_pro_rate_limits';

    /**
     * Consume one unit from a rate-limit bucket.
     *
     * @param string $bucket Security bucket material (never persisted directly).
     * @param int $limit Maximum actions in the window.
     * @param int $windowSeconds Window size in seconds.
     * @return array{allowed:bool,count:int,retry_after:int}
     */
    public function consume($bucket, $limit, $windowSeconds)
    {
        $limit = max(1, (int) $limit);
        $windowSeconds = max(1, (int) $windowSeconds);
        $bucketKey = hash('sha256', (string) $bucket);
        $lock = DatabaseLock::acquire('rate:' . $bucketKey, 2);
        try {
            $now = time();
            $row = Capsule::table(self::TABLE)->where('bucket_key', $bucketKey)->first();
            if (!$row || strtotime((string) $row->expires_at) <= $now) {
                $payload = array(
                    'counter'=>1,
                    'window_started_at'=>date('Y-m-d H:i:s', $now),
                    'expires_at'=>date('Y-m-d H:i:s', $now + $windowSeconds),
                    'updated_at'=>date('Y-m-d H:i:s', $now),
                );
                if ($row) {
                    Capsule::table(self::TABLE)->where('bucket_key', $bucketKey)->update($payload);
                } else {
                    $payload['bucket_key'] = $bucketKey;
                    Capsule::table(self::TABLE)->insert($payload);
                }
                return array('allowed'=>true,'count'=>1,'retry_after'=>$windowSeconds);
            }

            $current = (int) $row->counter;
            $retry = max(1, strtotime((string) $row->expires_at) - $now);
            if ($current >= $limit) {
                // Do not turn a blocked flood into an unbounded write-amplification
                // stream. The bucket remains blocked until the fixed window expires.
                return array('allowed'=>false,'count'=>$current,'retry_after'=>$retry);
            }
            $count = $current + 1;
            Capsule::table(self::TABLE)->where('bucket_key', $bucketKey)->update(array(
                'counter'=>$count,
                'updated_at'=>date('Y-m-d H:i:s', $now),
            ));
            return array('allowed'=>true,'count'=>$count,'retry_after'=>$retry);
        } finally {
            DatabaseLock::release($lock);
        }
    }

    /** @param string $before SQL datetime cutoff. @return int */
    public function cleanup($before)
    {
        return (int) Capsule::table(self::TABLE)->where('expires_at', '<', (string) $before)->delete();
    }
}
