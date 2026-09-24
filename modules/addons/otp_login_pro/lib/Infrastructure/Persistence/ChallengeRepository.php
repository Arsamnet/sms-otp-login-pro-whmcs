<?php
namespace OtpLoginPro\WhmcsOtp\Infrastructure\Persistence;

if (!defined('WHMCS')) {
    http_response_code(403);
    exit;
}

use WHMCS\Database\Capsule;

/** Database persistence for OTP challenges. */
class ChallengeRepository
{
    const TABLE = 'mod_otp_login_pro_challenges';

    /** @param array<string,mixed> $data Challenge fields. @return int */
    public function create(array $data)
    {
        return (int) Capsule::table(self::TABLE)->insertGetId($data);
    }

    /**
     * Find a pending challenge by high-entropy public token.
     *
     * @param string $token Public token.
     * @return object|null
     */
    public function findActiveByToken($token)
    {
        $token = (string) $token;
        if (!preg_match('/^[a-f0-9]{48}$/D', $token)) {
            return null;
        }
        return Capsule::table(self::TABLE)
            ->where('challenge_token', hash('sha256', $token))
            ->where('status', 'pending')
            ->first();
    }

    /** @param int $id Row ID. @return object|null */
    public function findPendingById($id)
    {
        return Capsule::table(self::TABLE)->where('id', (int) $id)->where('status', 'pending')->first();
    }

    /**
     * Atomically claim a pending challenge for one verifier. The caller must
     * already hold the per-identity advisory lock; the conditional update is a
     * second defense that prevents replay if the lock discipline changes later.
     *
     * @param int $id Challenge ID.
     * @return bool
     */
    public function claimForVerification($id)
    {
        return (int) Capsule::table(self::TABLE)
            ->where('id', (int) $id)
            ->where('status', 'pending')
            ->where('expires_at', '>=', date('Y-m-d H:i:s'))
            ->update(array('status'=>'verifying')) === 1;
    }

    /**
     * Increment an invalid-code attempt only while still pending.
     *
     * @param int $id Challenge ID.
     * @return int Updated attempt count, or -1 if no pending challenge remains.
     */
    public function incrementAttempts($id)
    {
        $updated = (int) Capsule::table(self::TABLE)
            ->where('id', (int) $id)
            ->where('status', 'pending')
            ->increment('attempts');
        if ($updated !== 1) { return -1; }
        $row = Capsule::table(self::TABLE)->select('attempts','max_attempts')->where('id',(int)$id)->first();
        return $row ? (int) $row->attempts : -1;
    }

    /** @param int $id Challenge row ID. @param int $clientId WHMCS client ID. @return bool */
    public function assignClient($id, $clientId)
    {
        return (int) Capsule::table(self::TABLE)
            ->where('id', (int) $id)
            ->where('status', 'verifying')
            ->update(array('client_id'=>(int) $clientId)) === 1;
    }

    /** @param int $id Challenge ID. @return bool */
    public function markVerified($id)
    {
        return (int) Capsule::table(self::TABLE)
            ->where('id', (int) $id)
            ->where('status', 'verifying')
            ->update(array('status'=>'verified','verified_at'=>date('Y-m-d H:i:s'))) === 1;
    }

    /** @param int $id Challenge ID. @return void */
    public function markFailed($id)
    {
        Capsule::table(self::TABLE)
            ->where('id', (int) $id)
            ->whereIn('status', array('pending','verifying'))
            ->update(array('status'=>'failed'));
    }

    /** @param int $id Challenge ID. @return void */
    public function markExpired($id)
    {
        Capsule::table(self::TABLE)
            ->where('id', (int) $id)
            ->whereIn('status', array('pending','verifying'))
            ->update(array('status'=>'expired'));
    }

    /**
     * Invalidate every older live challenge for the same normalized mobile.
     * Both current HMAC and legacy SHA-256 hashes can be supplied during upgrade.
     *
     * @param array<int,string> $identityHashes Identity hashes.
     * @return int
     */
    public function invalidatePendingForIdentities(array $identityHashes)
    {
        $identityHashes = array_values(array_unique(array_filter(array_map('strval', $identityHashes))));
        if (!$identityHashes) { return 0; }
        return (int) Capsule::table(self::TABLE)
            ->whereIn('identity_hash', $identityHashes)
            ->whereIn('status', array('pending','verifying'))
            ->update(array('status'=>'superseded'));
    }

    /**
     * Return most recent challenge for any compatible identity hash.
     *
     * @param array<int,string> $identityHashes Current and legacy identity hashes.
     * @return object|null
     */
    public function latestForIdentities(array $identityHashes)
    {
        $identityHashes = array_values(array_unique(array_filter(array_map('strval', $identityHashes))));
        if (!$identityHashes) { return null; }
        return Capsule::table(self::TABLE)
            ->whereIn('identity_hash', $identityHashes)
            ->orderBy('id', 'desc')
            ->first();
    }

    /** @deprecated Use latestForIdentities(). */
    public function latestForIdentity($identityHash)
    {
        return $this->latestForIdentities(array((string) $identityHash));
    }

    /** @param string $before SQL datetime cutoff. @return int */
    public function cleanup($before)
    {
        return (int) Capsule::table(self::TABLE)
            ->where('created_at', '<', (string) $before)
            ->delete();
    }

    /** Expire stale pending/verifying rows whose TTL elapsed. @return int */
    public function expireElapsed()
    {
        return (int) Capsule::table(self::TABLE)
            ->whereIn('status', array('pending','verifying'))
            ->where('expires_at', '<', date('Y-m-d H:i:s'))
            ->update(array('status'=>'expired'));
    }
}
