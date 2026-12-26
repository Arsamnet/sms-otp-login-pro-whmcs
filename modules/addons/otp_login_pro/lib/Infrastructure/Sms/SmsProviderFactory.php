<?php
namespace OtpLoginPro\WhmcsOtp\Infrastructure\Sms;

if (!defined('WHMCS')) {
    http_response_code(403);
    exit;
}

use OtpLoginPro\WhmcsOtp\Contracts\SettingsRepositoryInterface;
use OtpLoginPro\WhmcsOtp\Infrastructure\Http\HttpClient;

/**
 * Factory that isolates provider selection from OTP business logic.
 */
class SmsProviderFactory
{
    /** @var SettingsRepositoryInterface */ private $settings;
    /** @var HttpClient */ private $http;

    /** @param SettingsRepositoryInterface $settings Settings. @param HttpClient $http HTTP client. */
    public function __construct(SettingsRepositoryInterface $settings, HttpClient $http)
    {
        $this->settings = $settings;
        $this->http = $http;
    }

    /**
     * Create the configured SMS provider.
     *
     * @return \OtpLoginPro\WhmcsOtp\Contracts\SmsProviderInterface
     */
    public function make()
    {
        return $this->makeFor((string) $this->settings->get('provider', ''));
    }

    /**
     * Create a provider by key using only credentials scoped to that provider.
     *
     * This allows delivery lookup for archived messages after the active
     * provider changes, without ever reusing one gateway's secret with another.
     *
     * @param string $provider Provider key.
     * @return \OtpLoginPro\WhmcsOtp\Contracts\SmsProviderInterface
     */
    public function makeFor($provider)
    {
        $provider = (string) $provider;
        $apiKey = (string) $this->settings->get('api_key_' . $provider, '');

        // Backward compatibility for 0.1.0 installations created before
        // provider-scoped credential slots were introduced.
        if ($apiKey === '' && (string) $this->settings->get('api_key_provider', '') === $provider) {
            $apiKey = (string) $this->settings->get('api_key', '');
        }

        if ($provider === 'kavenegar') {
            return new KavenegarProvider($this->http, $apiKey);
        }
        if ($provider === 'farazsms') {
            return new FarazSmsProvider($this->http, $apiKey);
        }
        if ($provider === 'generic') {
            return new GenericHttpProvider($this->http, array(
                'api_key'=>$apiKey,
                'generic_url'=>$this->settings->get('generic_url', ''),
                'generic_method'=>$this->settings->get('generic_method', 'POST_JSON'),
                'generic_headers_json'=>$this->settings->get('generic_headers_json', '{}'),
                'generic_body_template'=>$this->settings->get('generic_body_template', ''),
                'generic_message_id_path'=>$this->settings->get('generic_message_id_path', ''),
                'generic_status_url'=>$this->settings->get('generic_status_url', ''),
                'generic_status_path'=>$this->settings->get('generic_status_path', ''),
                'generic_status_map_json'=>$this->settings->get('generic_status_map_json', '{}'),
                'generic_balance_url'=>$this->settings->get('generic_balance_url', ''),
                'generic_balance_path'=>$this->settings->get('generic_balance_path', ''),
                'generic_balance_unit'=>$this->settings->get('generic_balance_unit', ''),
            ));
        }
        if ($provider === 'ippanel') {
            return new IpPanelProvider($this->http, $apiKey, $this->settings->get('ippanel_base_url', 'https://edge.ippanel.com/v1/api'));
        }
        throw new \RuntimeException('SMS provider is not configured.');
    }
}
