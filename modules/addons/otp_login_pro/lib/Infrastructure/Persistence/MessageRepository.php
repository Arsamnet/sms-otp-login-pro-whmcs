<?php
namespace OtpLoginPro\WhmcsOtp\Infrastructure\Persistence;

if (!defined('WHMCS')) {
    http_response_code(403);
    exit;
}

use OtpLoginPro\WhmcsOtp\Domain\DeliveryStatusResult;
use OtpLoginPro\WhmcsOtp\Support\ModuleLogger;
use WHMCS\Database\Capsule;

/**
 * Stores privacy-safe SMS delivery metadata for the administrator archive.
 */
class MessageRepository
{
    const TABLE = 'mod_otp_login_pro_messages';

    /**
     * Store one SMS send attempt without OTP or full phone content.
     *
     * @param array<string,mixed> $data Message metadata.
     * @return void
     */
    public function log(array $data)
    {
        try {
            Capsule::table(self::TABLE)->insert(array(
                'client_id' => !empty($data['client_id']) ? (int) $data['client_id'] : null,
                'mobile_masked' => substr((string) (isset($data['mobile_masked']) ? $data['mobile_masked'] : ''), 0, 32),
                'provider' => substr((string) (isset($data['provider']) ? $data['provider'] : ''), 0, 32),
                'mode' => substr((string) (isset($data['mode']) ? $data['mode'] : ''), 0, 16),
                'purpose' => substr((string) (isset($data['purpose']) ? $data['purpose'] : 'otp'), 0, 16),
                'status' => substr((string) (isset($data['status']) ? $data['status'] : 'failure'), 0, 16),
                'pattern_id' => substr((string) (isset($data['pattern_id']) ? $data['pattern_id'] : ''), 0, 191),
                'provider_message_id' => substr((string) (isset($data['provider_message_id']) ? $data['provider_message_id'] : ''), 0, 191),
                'detail' => substr((string) (isset($data['detail']) ? $data['detail'] : ''), 0, 500),
                'created_at' => date('Y-m-d H:i:s'),
            ));
        } catch (\Exception $e) {
            self::reportFailure($data, $e);
        } catch (\Throwable $e) {
            self::reportFailure($data, $e);
        }
    }

    /** Operational archive writes are best-effort and cannot break OTP delivery. */
    private static function reportFailure(array $data, $error)
    {
        ModuleLogger::event('security.message_archive_write_failed', array(
            'client_id'=>!empty($data['client_id']) ? (int)$data['client_id'] : null,
            'provider'=>isset($data['provider']) ? (string)$data['provider'] : '',
            'purpose'=>isset($data['purpose']) ? (string)$data['purpose'] : '',
        ), array(
            'result'=>'warning',
            'exception'=>is_object($error) ? get_class($error) : 'unknown',
        ));
    }

    /** @param int $id Local message archive ID. @return mixed|null */
    public function find($id)
    {
        return Capsule::table(self::TABLE)->where('id', (int) $id)->first();
    }

    /**
     * Persist the latest delivery status snapshot.
     *
     * @param int $id Local archive row ID.
     * @param DeliveryStatusResult $result Provider-neutral status result.
     * @return void
     */
    public function updateDeliveryStatus($id, DeliveryStatusResult $result)
    {
        $values = array('delivery_checked_at'=>date('Y-m-d H:i:s'));
        if ($result->success) {
            $values['delivery_status'] = substr((string) $result->status, 0, 32);
            $values['delivery_provider_label'] = substr((string) $result->providerLabel, 0, 191);
        }
        Capsule::table(self::TABLE)->where('id', (int) $id)->update($values);
    }

    /**
     * Get archive rows with optional status and free-text filters.
     *
     * @param int $limit Rows per page.
     * @param int $offset SQL offset.
     * @param string $status Send-status filter.
     * @param string $search Free-text search.
     * @return mixed
     */
    public function archive($limit = 50, $offset = 0, $status = '', $search = '')
    {
        $query = Capsule::table(self::TABLE);
        $this->applyFilters($query, $status, $search);
        return $query->orderBy('id', 'desc')
            ->offset(max(0, (int) $offset))
            ->limit(max(1, min(200, (int) $limit)))
            ->get();
    }

    /**
     * Count archive rows using the same filters as archive().
     *
     * @param string $status Send-status filter.
     * @param string $search Free-text search.
     * @return int
     */
    public function count($status = '', $search = '')
    {
        $query = Capsule::table(self::TABLE);
        $this->applyFilters($query, $status, $search);
        return (int) $query->count();
    }

    /**
     * Return dashboard aggregate statistics.
     *
     * @return array<string,int|float>
     */
    public function stats()
    {
        $total = (int) Capsule::table(self::TABLE)->count();
        $success = (int) Capsule::table(self::TABLE)->where('status', 'success')->count();
        $today = (int) Capsule::table(self::TABLE)->where('created_at', '>=', date('Y-m-d 00:00:00'))->count();
        return array(
            'total' => $total,
            'success' => $success,
            'failure' => max(0, $total - $success),
            'today' => $today,
            'success_rate' => $total > 0 ? round(($success / $total) * 100, 1) : 0,
        );
    }

    /** Delete all archived SMS metadata rows. @return int */
    public function clear()
    {
        return (int) Capsule::table(self::TABLE)->delete();
    }

    /**
     * Apply archive filters to a query.
     *
     * @param mixed $query Query builder.
     * @param string $status Status filter.
     * @param string $search Search text.
     * @return void
     */
    private function applyFilters($query, $status, $search)
    {
        $status = trim((string) $status);
        $search = trim((string) $search);
        if ($status !== '') {
            $query->where('status', $status);
        }
        if ($search !== '') {
            $needle = '%' . substr($search, 0, 100) . '%';
            $query->where(function ($nested) use ($needle, $search) {
                $nested->where('mobile_masked', 'like', $needle)
                    ->orWhere('provider_message_id', 'like', $needle)
                    ->orWhere('delivery_provider_label', 'like', $needle)
                    ->orWhere('detail', 'like', $needle)
                    ->orWhere('pattern_id', 'like', $needle);
                if (ctype_digit($search)) {
                    $nested->orWhere('client_id', (int) $search);
                }
            });
        }
    }
}
