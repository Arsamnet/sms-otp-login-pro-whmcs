<?php
namespace OtpLoginPro\WhmcsOtp\Application;

if (!defined('WHMCS')) {
    http_response_code(403);
    exit;
}

use OtpLoginPro\WhmcsOtp\Contracts\BalanceProviderInterface;
use OtpLoginPro\WhmcsOtp\Contracts\SettingsRepositoryInterface;
use OtpLoginPro\WhmcsOtp\Domain\BalanceResult;
use OtpLoginPro\WhmcsOtp\Infrastructure\Sms\SmsProviderFactory;
use OtpLoginPro\WhmcsOtp\Support\ModuleLogger;

/**
 * Manages provider credit using an explicit refresh and persistent cache.
 *
 * Dashboard rendering never calls the SMS provider. External provider requests
 * are made only through refresh(), which is invoked by an explicit admin action.
 */
class BalanceService
{
    /** @var SmsProviderFactory */ private $providers;
    /** @var SettingsRepositoryInterface */ private $settings;

    /**
     * @param SmsProviderFactory $providers Provider factory.
     * @param SettingsRepositoryInterface $settings Settings repository used as the persistent cache.
     */
    public function __construct(SmsProviderFactory $providers, SettingsRepositoryInterface $settings)
    {
        $this->providers = $providers;
        $this->settings = $settings;
    }

    /**
     * Return the cached balance snapshot without contacting the provider.
     *
     * @return array<string,mixed>
     */
    public function snapshot()
    {
        $provider = (string) $this->settings->get('provider', '');
        $cachedProvider = (string) $this->settings->get('balance_provider', '');
        $value = (string) $this->settings->get('balance_value', '');
        $unit = (string) $this->settings->get('balance_unit', '');
        $updatedAt = (string) $this->settings->get('balance_updated_at', '');
        $checkedAt = (string) $this->settings->get('balance_checked_at', '');
        $lastStatus = (string) $this->settings->get('balance_last_status', '');

        $result = null;
        if ($provider !== '' && $cachedProvider === $provider && $value !== '' && $updatedAt !== '') {
            $result = new BalanceResult(true, $value, $unit, '');
        }

        return array(
            'result' => $result,
            'provider' => $provider,
            'cached_provider' => $cachedProvider,
            'updated_at' => $updatedAt,
            'checked_at' => $checkedAt,
            'last_status' => $lastStatus,
        );
    }

    /**
     * Determine whether the selected provider has enough configuration for an explicit balance refresh.
     *
     * @return bool
     */
    public function canRefresh()
    {
        $provider = (string) $this->settings->get('provider', '');
        $apiKey = $provider !== '' ? (string) $this->settings->get('api_key_' . $provider, '') : '';
        if ($apiKey === '' && (string) $this->settings->get('api_key_provider', '') === $provider) {
            $apiKey = (string) $this->settings->get('api_key', '');
        }

        if ($provider === '' || $apiKey === '') {
            return false;
        }

        if ($provider === 'farazsms') {
            return true;
        }

        if ($provider === 'generic') {
            return trim((string) $this->settings->get('generic_balance_url', '')) !== ''
                && trim((string) $this->settings->get('generic_balance_path', '')) !== '';
        }

        return in_array($provider, array('ippanel', 'kavenegar'), true);
    }

    /**
     * Explicitly fetch and persist the current provider balance.
     *
     * A failed refresh preserves the last successful balance while recording
     * the time and failure status of the latest check.
     *
     * @return BalanceResult
     */
    public function refresh()
    {
        $checkedAt = date('Y-m-d H:i:s');
        $providerKey = (string) $this->settings->get('provider', '');

        if (!$this->canRefresh()) {
            $this->recordFailure($checkedAt);
            return new BalanceResult(false, '', '', 'Balance refresh is not configured for this provider.');
        }

        try {
            $provider = $this->providers->make();
            if (!$provider instanceof BalanceProviderInterface) {
                $this->recordFailure($checkedAt);
                return new BalanceResult(false, '', '', 'Balance lookup is not supported by this provider.');
            }

            $result = $provider->getBalance();
            if (!$result->success) {
                $this->recordFailure($checkedAt);
                return $result;
            }

            $this->settings->setMany(array(
                'balance_provider' => $providerKey,
                'balance_value' => $result->value,
                'balance_unit' => $result->unit,
                'balance_updated_at' => $checkedAt,
                'balance_checked_at' => $checkedAt,
                'balance_last_status' => 'success',
            ));

            return $result;
        } catch (\Exception $e) {
            ModuleLogger::event('provider.exception', array(
                'provider' => $providerKey,
                'operation' => 'balance_refresh',
            ), array('exception_class'=>get_class($e),'message'=>$e->getMessage()));
            $this->recordFailure($checkedAt);
            return new BalanceResult(false, '', '', 'Unable to refresh provider balance.');
        }
    }

    /**
     * Remove cached credit when provider credentials or provider selection change.
     *
     * @return void
     */
    public function invalidate()
    {
        $this->settings->setMany(array(
            'balance_provider' => '',
            'balance_value' => '',
            'balance_unit' => '',
            'balance_updated_at' => '',
            'balance_checked_at' => '',
            'balance_last_status' => '',
        ));
    }

    /**
     * Record a failed refresh without deleting the last successful snapshot.
     *
     * @param string $checkedAt Check timestamp.
     * @return void
     */
    private function recordFailure($checkedAt)
    {
        $this->settings->setMany(array(
            'balance_checked_at' => (string) $checkedAt,
            'balance_last_status' => 'failure',
        ));
    }
}
