<?php
namespace OtpLoginPro\WhmcsOtp\Application;

use OtpLoginPro\WhmcsOtp\Contracts\SettingsRepositoryInterface;
use OtpLoginPro\WhmcsOtp\Domain\ClientIdentity;
use OtpLoginPro\WhmcsOtp\Support\ModuleLogger;
use OtpLoginPro\WhmcsOtp\Support\Phone;
use WHMCS\Database\Capsule;

/**
 * Resolves one normalized mobile number to a single WHMCS client.
 *
 * Active clients have deterministic priority over inactive/legacy clients.
 * Candidate rows are always deduplicated by the WHMCS client primary key,
 * so repeated custom-field rows can never be interpreted as multiple accounts.
 */
class ClientResolver
{
    /** @var SettingsRepositoryInterface */
    private $settings;

    /** @param SettingsRepositoryInterface $settings Addon settings. */
    public function __construct(SettingsRepositoryInterface $settings)
    {
        $this->settings = $settings;
    }

    /**
     * Resolve a client by mobile number.
     *
     * Resolution rules:
     * 1. Normalize the submitted and stored values.
     * 2. Deduplicate every match by client ID.
     * 3. If exactly one Active client matches, select it.
     * 4. If no Active client matches, accept exactly one non-Closed client.
     * 5. Only report ambiguity when multiple unique clients remain at the
     *    same resolution priority.
     *
     * @param string $submittedMobile Submitted mobile number.
     * @return array{status:string,identity:ClientIdentity|null}
     */
    public function resolve($submittedMobile)
    {
        $mobile = Phone::normalizeIranMobile($submittedMobile);
        if ($mobile === '') {
            return array('status'=>'invalid_mobile','identity'=>null);
        }

        $source = $this->settings->get('mobile_source', 'client_phone');
        $variants = Phone::lookupVariants($mobile);
        if (empty($variants)) {
            return array('status'=>'invalid_mobile','identity'=>null);
        }

        if ($source === 'custom_field') {
            $fieldId = (int) $this->settings->get('mobile_field_id', '0');
            if ($fieldId <= 0) {
                return array('status'=>'configuration_error','identity'=>null);
            }

            $rows = Capsule::table('tblcustomfieldsvalues as cfv')
                ->join('tblclients as c', 'c.id', '=', 'cfv.relid')
                ->where('cfv.fieldid', $fieldId)
                ->where('c.status', '!=', 'Closed')
                ->whereIn('cfv.value', $variants)
                ->select(
                    'c.id as client_id',
                    'c.firstname',
                    'c.lastname',
                    'c.status as client_status',
                    'cfv.value as mobile_value'
                )
                ->get();
        } else {
            $rows = Capsule::table('tblclients as c')
                ->where('c.status', '!=', 'Closed')
                ->whereIn('c.phonenumber', $variants)
                ->select(
                    'c.id as client_id',
                    'c.firstname',
                    'c.lastname',
                    'c.status as client_status',
                    'c.phonenumber as mobile_value'
                )
                ->get();
        }

        return $this->resolveRows($rows, $mobile, $source);
    }

    /**
     * Resolve database candidate rows after normalization and ID deduplication.
     *
     * Kept as a separate method to make the ambiguity rules explicit and
     * independently testable without changing the database query contract.
     *
     * @param iterable<int,object> $rows Candidate rows.
     * @param string $mobile Canonical E.164 mobile.
     * @param string $source Configured mobile source.
     * @return array{status:string,identity:ClientIdentity|null}
     */
    private function resolveRows($rows, $mobile, $source)
    {
        $matches = array();

        foreach ($rows as $row) {
            $clientId = isset($row->client_id) ? (int) $row->client_id : 0;
            if ($clientId <= 0) {
                continue;
            }

            $stored = Phone::normalizeIranMobile(isset($row->mobile_value) ? (string) $row->mobile_value : '');
            if ($stored === '' || !hash_equals($mobile, $stored)) {
                continue;
            }

            // The client primary key is the only identity key. Multiple rows
            // for the same custom field/client must never increase the count.
            if (!isset($matches[$clientId])) {
                $matches[$clientId] = $row;
            }
        }

        if (count($matches) === 0) {
            $this->logResolution($source, array(), array(), 'not_found');
            return array('status'=>'not_found','identity'=>null);
        }

        $active = array();
        foreach ($matches as $clientId => $row) {
            $status = isset($row->client_status) ? trim((string) $row->client_status) : '';
            if (strcasecmp($status, 'Active') === 0) {
                $active[$clientId] = $row;
            }
        }

        // A single active account always wins over stale/inactive duplicates.
        if (count($active) === 1) {
            $this->logResolution($source, $matches, $active, 'found_active');
            return $this->found(reset($active), $mobile);
        }

        if (count($active) > 1) {
            $this->logResolution($source, $matches, $active, 'ambiguous_active');
            return array('status'=>'ambiguous','identity'=>null);
        }

        // WHMCS permits non-Closed client records to remain usable depending
        // on installation policy. With no Active match, one unique candidate
        // is safe and deterministic; two or more are genuinely ambiguous.
        if (count($matches) === 1) {
            $this->logResolution($source, $matches, $active, 'found_non_closed');
            return $this->found(reset($matches), $mobile);
        }

        $this->logResolution($source, $matches, $active, 'ambiguous_non_closed');
        return array('status'=>'ambiguous','identity'=>null);
    }

    /**
     * Build a successful resolver result.
     *
     * @param object $client Resolved database row.
     * @param string $mobile Canonical mobile.
     * @return array{status:string,identity:ClientIdentity}
     */
    private function found($client, $mobile)
    {
        return array(
            'status'=>'found',
            'identity'=>new ClientIdentity(
                (int) $client->client_id,
                $mobile,
                isset($client->firstname) ? (string) $client->firstname : '',
                isset($client->lastname) ? (string) $client->lastname : ''
            ),
        );
    }

    /**
     * Write privacy-safe resolver diagnostics to WHMCS Module Log.
     *
     * Client IDs and statuses are intentionally recorded because they are the
     * information required to diagnose duplicate-account resolution. The full
     * mobile number is never included here.
     *
     * @param string $source Mobile source.
     * @param array<int,object> $matches Unique matching clients.
     * @param array<int,object> $active Unique Active matching clients.
     * @param string $result Resolution result.
     * @return void
     */
    private function logResolution($source, array $matches, array $active, $result)
    {
        $statuses = array();
        foreach ($matches as $clientId => $row) {
            $statuses[(string) $clientId] = isset($row->client_status) ? (string) $row->client_status : '';
        }

        ModuleLogger::event('auth.otp.mobile_resolution', array(
            'source'=>(string) $source,
        ), array(
            'result'=>(string) $result,
            'unique_client_count'=>count($matches),
            'active_client_count'=>count($active),
            'client_ids'=>array_values(array_map('intval', array_keys($matches))),
            'client_statuses'=>$statuses,
        ));
    }
}
