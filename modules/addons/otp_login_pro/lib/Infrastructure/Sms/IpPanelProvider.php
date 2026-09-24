<?php
namespace OtpLoginPro\WhmcsOtp\Infrastructure\Sms;

if (!defined('WHMCS')) {
    http_response_code(403);
    exit;
}

use OtpLoginPro\WhmcsOtp\Contracts\BalanceProviderInterface;
use OtpLoginPro\WhmcsOtp\Contracts\DeliveryStatusProviderInterface;
use OtpLoginPro\WhmcsOtp\Contracts\SmsProviderInterface;
use OtpLoginPro\WhmcsOtp\Domain\BalanceResult;
use OtpLoginPro\WhmcsOtp\Domain\DeliveryStatusResult;
use OtpLoginPro\WhmcsOtp\Domain\SmsMessage;
use OtpLoginPro\WhmcsOtp\Domain\SmsResult;
use OtpLoginPro\WhmcsOtp\Infrastructure\Http\HttpClient;
use OtpLoginPro\WhmcsOtp\Support\ModuleLogger;

/**
 * IPPanel Edge API adapter supporting pattern, ordinary SMS, and credit lookup.
 */
class IpPanelProvider implements SmsProviderInterface, BalanceProviderInterface, DeliveryStatusProviderInterface
{
    /** @var HttpClient */ private $http;
    /** @var string */ private $apiKey;
    /** @var string */ private $baseUrl;

    /**
     * @param HttpClient $http HTTP client.
     * @param string $apiKey IPPanel API token.
     * @param string $baseUrl API base URL ending in /v1/api.
     */
    public function __construct(HttpClient $http, $apiKey, $baseUrl = 'https://edge.ippanel.com/v1/api')
    {
        $this->http = $http;
        $this->apiKey = (string) $apiKey;
        $this->baseUrl = rtrim((string) $baseUrl, '/');
    }

    /** {@inheritdoc} */
    public function key() { return 'ippanel'; }

    /** {@inheritdoc} */
    public function send(SmsMessage $message)
    {
        if ($this->apiKey === '') {
            ModuleLogger::event('ippanel.send.validation', array('provider'=>'ippanel'), array('error'=>'api_key_empty'));
            return new SmsResult(false, 'IPPanel API key is empty.');
        }
        if ($message->sender === '') {
            ModuleLogger::event('ippanel.send.validation', array('provider'=>'ippanel','mode'=>$message->mode), array('error'=>'sender_required'));
            return new SmsResult(false, 'IPPanel sender number is required.');
        }

        if ($message->mode === 'pattern') {
            $payload = array(
                'sending_type' => 'pattern',
                'from_number' => $message->sender,
                'code' => $message->patternId,
                'recipients' => array($message->mobile),
                'params' => (object) $message->patternParams,
            );
        } else {
            $payload = array(
                'sending_type' => 'webservice',
                'from_number' => $message->sender,
                'message' => $message->text,
                'params' => array('recipients' => array($message->mobile)),
            );
        }

        $response = $this->http->request('POST', $this->baseUrl . '/send', array(
            'Content-Type' => 'application/json',
            'Authorization' => $this->apiKey,
        ), json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        $metaOk = isset($response['json']['meta']['status']) && (bool) $response['json']['meta']['status'];
        $providerId = null;
        if (isset($response['json']['data']['message_outbox_ids'][0])) {
            $providerId = (string) $response['json']['data']['message_outbox_ids'][0];
        }
        $ok = $response['ok'] && $metaOk && $providerId !== null && $providerId !== '';
        $detail = isset($response['json']['meta']['message']) ? (string) $response['json']['meta']['message'] : ($response['error'] ?: 'IPPanel response received.');

        ModuleLogger::providerCall('ippanel', 'send', array(
            'method' => 'POST',
            'endpoint' => $this->baseUrl . '/send',
            'payload' => $payload,
        ), $response, array(
            'provider_ok' => $ok,
            'provider_message_id' => $providerId,
            'provider_message' => $detail,
        ), ModuleLogger::smsSecrets($this->apiKey, $message));

        return new SmsResult($ok, $detail, $providerId, array('http_status'=>$response['status']));
    }


    /** {@inheritdoc} */
    public function getDeliveryStatus($providerMessageId)
    {
        if ($this->apiKey === '') {
            return new DeliveryStatusResult(false, 'unknown', '', 'api_key_empty');
        }
        $id = trim((string) $providerMessageId);
        if ($id === '') {
            return new DeliveryStatusResult(false, 'unavailable', '', 'message_id_unavailable');
        }

        $url = $this->baseUrl . '/report/recipients?page=1&per_page=10&bulk_id=' . rawurlencode($id);
        $response = $this->http->request('GET', $url, array(
            'Content-Type' => 'application/json',
            'Authorization' => $this->apiKey,
        ));
        $metaOk = isset($response['json']['meta']['status']) && (bool) $response['json']['meta']['status'];
        $entry = isset($response['json']['data'][0]) && is_array($response['json']['data'][0]) ? $response['json']['data'][0] : null;
        if (!$response['ok'] || !$metaOk || !$entry) {
            ModuleLogger::providerCall('ippanel', 'delivery_status', array(
                'method' => 'GET',
                'endpoint' => $url,
                'provider_message_id' => $id,
            ), $response, array('provider_ok'=>false,'reason'=>'provider_error'), array('api_key'=>$this->apiKey));
            return new DeliveryStatusResult(false, 'unknown', '', 'provider_error', array('http_status'=>$response['status']));
        }

        // IPPanel documents message_status as a finalized delivery field. A
        // successful report response can therefore exist before a final status
        // is available; expose that state as pending instead of an API error.
        if (!array_key_exists('message_status', $entry) || $entry['message_status'] === null || $entry['message_status'] === '') {
            ModuleLogger::providerCall('ippanel', 'delivery_status', array(
                'method' => 'GET',
                'endpoint' => $url,
                'provider_message_id' => $id,
            ), $response, array('provider_ok'=>true,'delivery_status'=>'pending'), array('api_key'=>$this->apiKey));
            return new DeliveryStatusResult(true, 'pending', 'Pending', '', array('http_status'=>$response['status']));
        }

        $code = (string) $entry['message_status'];
        $map = array(
            '0' => array('sent_to_operator', 'Sent to operator'),
            '1' => array('operator_received', 'Operator received'),
            '2' => array('delivered', 'Delivered'),
            '3' => array('not_delivered', 'Not delivered'),
            '4' => array('blacklisted', 'Blacklisted'),
        );
        $normalized = isset($map[$code]) ? $map[$code][0] : 'unknown';
        $label = isset($map[$code]) ? $map[$code][1] : ('IPPanel status ' . $code);
        ModuleLogger::providerCall('ippanel', 'delivery_status', array(
            'method' => 'GET',
            'endpoint' => $url,
            'provider_message_id' => $id,
        ), $response, array(
            'provider_ok' => true,
            'provider_status' => $code,
            'delivery_status' => $normalized,
            'delivery_label' => $label,
        ), array('api_key'=>$this->apiKey));
        return new DeliveryStatusResult(true, $normalized, $label, '', array('provider_status'=>$code));
    }

    /** {@inheritdoc} */
    public function getBalance()
    {
        if ($this->apiKey === '') {
            return new BalanceResult(false, '', '', 'IPPanel API key is empty.');
        }
        $response = $this->http->request('GET', $this->baseUrl . '/payment/credit/mine', array(
            'Content-Type' => 'application/json',
            'Authorization' => $this->apiKey,
        ));
        if (!$response['ok'] || !isset($response['json']['data']['credit'])) {
            $detail = isset($response['json']['meta']['message']) ? (string) $response['json']['meta']['message'] : ($response['error'] ?: 'Unable to read IPPanel credit.');
            ModuleLogger::providerCall('ippanel', 'balance', array(
                'method' => 'GET',
                'endpoint' => $this->baseUrl . '/payment/credit/mine',
            ), $response, array('provider_ok'=>false,'provider_message'=>$detail), array('api_key'=>$this->apiKey));
            return new BalanceResult(false, '', '', $detail);
        }
        ModuleLogger::providerCall('ippanel', 'balance', array(
            'method' => 'GET',
            'endpoint' => $this->baseUrl . '/payment/credit/mine',
        ), $response, array('provider_ok'=>true,'credit'=>$response['json']['data']['credit']), array('api_key'=>$this->apiKey));
        return new BalanceResult(true, $response['json']['data']['credit'], '', '');
    }
}
