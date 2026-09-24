<?php
namespace OtpLoginPro\WhmcsOtp\Infrastructure\Persistence;

use WHMCS\Database\Capsule;

/**
 * Database persistence for OTP challenges and security rate limits.
 */
class ChallengeRepository
{
    const TABLE = 'mod_otp_login_pro_challenges';

    /**
     * Persist a newly-sent challenge.
     *
     * @param array<string,mixed> $data Challenge fields.
     * @return int
     */
    public function create(array $data)
    {
        return (int) Capsule::table(self::TABLE)->insertGetId($data);
    }

    /**
     * Find an active challenge by public token.
     *
     * @param string $token Public random challenge token.
     * @return object|null
     */
    public function findActiveByToken($token)
    {
        return Capsule::table(self::TABLE)
            ->where('challenge_token', hash('sha256', (string) $token))
            ->where('status', 'pending')
            ->first();
    }

    /**
     * Increment failed verification attempts.
     *
     * @param int $id Challenge ID.
     * @return void
     */
    public function incrementAttempts($id)
    {
        Capsule::table(self::TABLE)->where('id', (int) $id)->increment('attempts');
    }

    /**
     * Associate a previously-unregistered OTP challenge with a new client.
     *
     * @param int $id Challenge row ID.
     * @param int $clientId WHMCS client ID.
     * @return void
     */
    public function assignClient($id, $clientId)
    {
        Capsule::table(self::TABLE)->where('id', (int) $id)->update(array(
            'client_id'=>(int) $clientId,
        ));
    }

    /**
     * Mark challenge as consumed.
     *
     * @param int $id Challenge ID.
     * @return void
     */
    public function markVerified($id)
    {
        Capsule::table(self::TABLE)->where('id', (int) $id)->update(array(
            'status' => 'verified',
            'verified_at' => date('Y-m-d H:i:s'),
        ));
    }

    /**
     * Expire a challenge.
     *
     * @param int $id Challenge ID.
     * @return void
     */
    public function markExpired($id)
    {
        Capsule::table(self::TABLE)->where('id', (int) $id)->update(array('status' => 'expired'));
    }

    /**
     * Return most recent challenge for an identity hash.
     *
     * @param string $identityHash Identity hash.
     * @return object|null
     */
    public function latestForIdentity($identityHash)
    {
        return Capsule::table(self::TABLE)->where('identity_hash', $identityHash)->orderBy('id', 'desc')->first();
    }

    /**
     * Count requests for a hash since a timestamp.
     *
     * @param string $column identity_hash|ip_hash.
     * @param string $hash Hash value.
     * @param string $since SQL datetime.
     * @return int
     */
    public function countSince($column, $hash, $since)
    {
        if (!in_array($column, array('identity_hash', 'ip_hash'), true)) {
            throw new \InvalidArgumentException('Unsupported rate-limit column.');
        }
        return (int) Capsule::table(self::TABLE)->where($column, $hash)->where('created_at', '>=', $since)->count();
    }

    /**
     * Remove old challenge rows.
     *
     * @param string $before SQL datetime cutoff.
     * @return int
     */
    public function cleanup($before)
    {
        return (int) Capsule::table(self::TABLE)->where('created_at', '<', $before)->delete();
    }
}
