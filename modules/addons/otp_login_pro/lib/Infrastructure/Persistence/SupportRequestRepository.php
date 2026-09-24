<?php
namespace OtpLoginPro\WhmcsOtp\Infrastructure\Persistence;

if (!defined('WHMCS')) {
    http_response_code(403);
    exit;
}

use WHMCS\Database\Capsule;

/**
 * Persists the local audit trail for support requests sent from the addon.
 *
 * Attachment files are archived in protected addon data storage. The database
 * stores only safe metadata and randomized storage filenames for authorized downloads.
 */
class SupportRequestRepository
{
    /** @var string */
    private $table = 'mod_otp_login_pro_support_requests';

    /**
     * Create a support request audit row.
     *
     * @param array<string,mixed> $data Row data.
     * @return int
     */
    public function create(array $data)
    {
        return (int) Capsule::table($this->table)->insertGetId(array(
            'reference' => isset($data['reference']) ? (string) $data['reference'] : '',
            'admin_id' => isset($data['admin_id']) ? (int) $data['admin_id'] : 0,
            'admin_email' => isset($data['admin_email']) ? (string) $data['admin_email'] : '',
            'subject' => isset($data['subject']) ? (string) $data['subject'] : '',
            'status' => isset($data['status']) ? (string) $data['status'] : 'pending',
            'provider' => isset($data['provider']) ? (string) $data['provider'] : '',
            'attachment_names' => isset($data['attachment_names']) ? json_encode(array_values((array) $data['attachment_names']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '[]',
            'attachment_meta' => isset($data['attachment_meta']) ? json_encode(array_values((array) $data['attachment_meta']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '[]',
            'error_message' => isset($data['error_message']) ? (string) $data['error_message'] : '',
            'created_at' => date('Y-m-d H:i:s'),
            'sent_at' => null,
        ));
    }

    /**
     * Mark a support request as sent.
     *
     * @param int $id Row ID.
     * @return void
     */
    public function markSent($id)
    {
        Capsule::table($this->table)->where('id', (int) $id)->update(array(
            'status' => 'sent',
            'error_message' => '',
            'sent_at' => date('Y-m-d H:i:s'),
        ));
    }

    /**
     * Mark a support request as failed.
     *
     * @param int $id Row ID.
     * @param string $message Failure message for administrators.
     * @return void
     */
    public function markFailed($id, $message)
    {
        Capsule::table($this->table)->where('id', (int) $id)->update(array(
            'status' => 'failed',
            'error_message' => substr((string) $message, 0, 2000),
        ));
    }

    /** @param int $id @return object|null */
    public function find($id)
    {
        return Capsule::table($this->table)->where('id', (int) $id)->first();
    }

    /**
     * Return recent support requests for the Help tab.
     *
     * @param int $limit Maximum rows.
     * @return array<int,object>
     */
    public function recent($limit = 10)
    {
        return Capsule::table($this->table)
            ->orderBy('id', 'desc')
            ->limit(max(1, (int) $limit))
            ->get()
            ->all();
    }
}
