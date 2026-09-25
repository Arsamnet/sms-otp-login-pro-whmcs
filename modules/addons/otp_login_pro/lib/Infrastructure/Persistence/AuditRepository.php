<?php
namespace OtpLoginPro\WhmcsOtp\Infrastructure\Persistence;

if (!defined('WHMCS')) {
    http_response_code(403);
    exit;
}

use WHMCS\Database\Capsule;
use OtpLoginPro\WhmcsOtp\Support\ModuleLogger;

/**
 * Security-oriented audit logger. It never stores OTP values or full mobiles.
 */
class AuditRepository
{
    const TABLE = 'mod_otp_login_pro_audit';

    /**
     * Store an audit event.
     *
     * @param string $event Event name.
     * @param string $status success|failure|info.
     * @param int|null $clientId WHMCS client ID.
     * @param string $identityHash Hashed identity.
     * @param string $ipHash Hashed IP.
     * @param string $message Sanitized detail.
     * @return void
     */
    public function log($event, $status, $clientId, $identityHash, $ipHash, $message = '', $sessionHash = '')
    {
        try {
            Capsule::table(self::TABLE)->insert(array(
                'event_name' => substr((string) $event, 0, 64),
                'status' => substr((string) $status, 0, 16),
                'client_id' => $clientId ? (int) $clientId : null,
                'identity_hash' => substr((string) $identityHash, 0, 64),
                'ip_hash' => substr((string) $ipHash, 0, 64),
                'session_hash' => substr((string) $sessionHash, 0, 64),
                'message' => substr((string) $message, 0, 500),
                'created_at' => date('Y-m-d H:i:s'),
            ));
        } catch (\Exception $e) {
            self::reportFailure($event, $clientId, $e);
        } catch (\Throwable $e) {
            self::reportFailure($event, $clientId, $e);
        }
    }

    /** Security logging is best-effort and must never change authentication outcomes. */
    private static function reportFailure($event, $clientId, $error)
    {
        ModuleLogger::event('security.audit_write_failed', array(
            'event_name'=>substr((string)$event, 0, 64),
            'client_id'=>$clientId ? (int)$clientId : null,
        ), array(
            'result'=>'warning',
            'exception'=>is_object($error) ? get_class($error) : 'unknown',
        ));
    }

    /**
     * Count OTP request audit events by identity or IP hash since a timestamp.
     *
     * @param string $column identity_hash|ip_hash.
     * @param string $hash Hash value.
     * @param string $since SQL datetime.
     * @return int
     */
    public function countRequestsSince($column, $hash, $since)
    {
        if (!in_array($column, array('identity_hash', 'ip_hash'), true)) {
            throw new \InvalidArgumentException('Unsupported audit rate-limit column.');
        }
        return (int) Capsule::table(self::TABLE)
            ->where('event_name', 'otp_request')
            ->where($column, (string) $hash)
            ->where('created_at', '>=', (string) $since)
            ->count();
    }

    /**
     * Return recent audit entries for diagnostics.
     *
     * @param int $limit Maximum rows.
     * @return mixed
     */
    public function recent($limit = 20)
    {
        return Capsule::table(self::TABLE)->orderBy('id', 'desc')->limit((int) $limit)->get();
    }

    /**
     * Return paginated activity-history rows with optional filters.
     *
     * @param int $limit Rows per page.
     * @param int $offset SQL offset.
     * @param string $status Optional status filter.
     * @param string $event Optional event-name filter.
     * @param string $search Optional free-text search.
     * @return mixed
     */
    public function history($limit = 25, $offset = 0, $status = '', $event = '', $search = '')
    {
        $query = Capsule::table(self::TABLE . ' as a')
            ->leftJoin('tblclients as c', 'c.id', '=', 'a.client_id')
            ->select('a.*', 'c.firstname as client_firstname', 'c.lastname as client_lastname');
        $this->applyFilters($query, $status, $event, $search);
        return $query->orderBy('a.id', 'desc')
            ->offset(max(0, (int) $offset))
            ->limit(max(1, min(200, (int) $limit)))
            ->get();
    }

    /**
     * Count activity-history rows using the same filters as history().
     *
     * @param string $status Optional status filter.
     * @param string $event Optional event-name filter.
     * @param string $search Optional free-text search.
     * @return int
     */
    public function countFiltered($status = '', $event = '', $search = '')
    {
        $query = Capsule::table(self::TABLE . ' as a')
            ->leftJoin('tblclients as c', 'c.id', '=', 'a.client_id');
        $this->applyFilters($query, $status, $event, $search);
        return (int) $query->count('a.id');
    }

    /**
     * Return distinct event names for the administrator filter.
     *
     * @return array<int,string>
     */
    public function eventNames()
    {
        $rows = Capsule::table(self::TABLE)
            ->select('event_name')
            ->where('event_name', '<>', '')
            ->distinct()
            ->orderBy('event_name', 'asc')
            ->get();
        $events = array();
        foreach ($rows as $row) {
            $name = isset($row->event_name) ? trim((string) $row->event_name) : '';
            if ($name !== '') {
                $events[] = $name;
            }
        }
        return $events;
    }

    /** Delete all local activity-history rows. @return int */
    public function clear()
    {
        return (int) Capsule::table(self::TABLE)->delete();
    }

    /** Delete old audit rows to bound security-log growth. @param string $before SQL datetime. @return int */
    public function cleanup($before)
    {
        return (int) Capsule::table(self::TABLE)->where('created_at', '<', (string) $before)->delete();
    }

    /**
     * Apply administrator-facing filters to an audit query.
     *
     * @param mixed $query Query builder.
     * @param string $status Status filter.
     * @param string $event Event filter.
     * @param string $search Search text.
     * @return void
     */
    private function applyFilters($query, $status, $event, $search)
    {
        $status = trim((string) $status);
        $event = trim((string) $event);
        $search = trim((string) $search);

        if ($status !== '') {
            $query->where('a.status', $status);
        }
        if ($event !== '') {
            $query->where('a.event_name', $event);
        }
        if ($search !== '') {
            $needle = '%' . substr($search, 0, 100) . '%';
            $query->where(function ($nested) use ($needle, $search) {
                $nested->where('a.event_name', 'like', $needle)
                    ->orWhere('a.message', 'like', $needle)
                    ->orWhere('c.firstname', 'like', $needle)
                    ->orWhere('c.lastname', 'like', $needle);
                if (ctype_digit($search)) {
                    $nested->orWhere('a.client_id', (int) $search);
                }
            });
        }
    }
}
