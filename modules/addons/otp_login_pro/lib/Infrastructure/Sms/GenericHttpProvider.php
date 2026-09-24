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
 * Configurable HTTPS adapter for providers without a dedicated integration.
 */
class GenericHttpProvider implements SmsProviderInterface, BalanceProviderInterface, DeliveryStatusProviderInterface
{
    /** @var HttpClient */ private $http;
    /** @var array<string,string> */ private $config;

    /** @param HttpClient $http HTTP client. @param array<string,string> $config Provider configuration. */
    public function __construct(HttpClient $http, array $config)
    {
        $this->http = $http;
        $this->config = $config;
    }

    /** {@inheritdoc} */
    public function key() { return 'generic'; }

    /** {@inheritdoc} */
    public function send(SmsMessage $message)
    {
        $url = isset($this->config['generic_url']) ? trim($this->config['generic_url']) : '';
        $method = isset($this->config['generic_method']) ? strtoupper($this->config['generic_method']) : 'POST_JSON';
        if ($url === '') {
            ModuleLogger::event('generic.send.validation', array('provider'=>'generic'), array('error'=>'url_empty'));
            return new SmsResult(false, 'Generic provider URL is empty.');
        }

        $vars = $this->variables($message);
        $headers = $this->renderHeaders($vars);
        $bodyTemplate = isset($this->config['generic_body_template']) ? $this->config['generic_body_template'] : '';
        $body = strtr($bodyTemplate, $vars);
        $requestEndpoint = $url;

        if ($method === 'GET') {
            $separator = strpos($url, '?') === false ? '?' : '&';
            $target = $url . ($body !== '' ? $separator . ltrim($body, '?&') : '');
            $requestEndpoint = $target;
            $response = $this->http->request('GET', $target, $headers);
        } elseif ($method === 'POST_FORM') {
            $headers['Content-Type'] = 'application/x-www-form-urlencoded';
            $response = $this->http->request('POST', $url, $headers, $body);
        } else {
            $headers['Content-Type'] = isset($headers['Content-Type']) ? $headers['Content-Type'] : 'application/json';
            $response = $this->http->request('POST', $url, $headers, $body);
        }

        $messageId = null;
        $messageIdPath = isset($this->config['generic_message_id_path']) ? trim($this->config['generic_message_id_path']) : '';
        if ($response['ok'] && $messageIdPath !== '' && is_array($response['json'])) {
            $candidate = $this->readPath($response['json'], $messageIdPath);
            if ($candidate !== null && !is_array($candidate) && !is_object($candidate)) {
                $messageId = trim((string) $candidate);
            }
        }
        $accepted = !empty($response['ok']);
        if ($messageIdPath !== '' && ($messageId === null || $messageId === '')) {
            // When the administrator configured a response contract, a malformed
            // or missing message ID must fail closed instead of treating HTTP 2xx
            // alone as proof that an SMS was accepted.
            $accepted = false;
        }
        $detail = $accepted ? 'Generic provider accepted the request.' : ($response['error'] ?: 'Generic provider response did not satisfy the configured success contract.');
        ModuleLogger::providerCall('generic', 'send', array(
            'method' => $method,
            'endpoint' => $requestEndpoint,
            'headers' => $headers,
            'body' => $body,
            'mode' => $message->mode,
        ), $response, array(
            'provider_ok' => $accepted,
            'provider_message_id' => $messageId,
            'provider_message' => $detail,
        ), ModuleLogger::smsSecrets(isset($this->config['api_key']) ? $this->config['api_key'] : '', $message));
        return new SmsResult($accepted, $detail, $messageId, array('http_status'=>$response['status']));
    }


    /** {@inheritdoc} */
    public function getDeliveryStatus($providerMessageId)
    {
        $url = isset($this->config['generic_status_url']) ? trim($this->config['generic_status_url']) : '';
        $path = isset($this->config['generic_status_path']) ? trim($this->config['generic_status_path']) : '';
        if ($url === '' || $path === '') {
            return new DeliveryStatusResult(false, 'unsupported', '', 'delivery_status_unsupported');
        }
        $vars = array(
            '{{api_key}}'=>isset($this->config['api_key']) ? $this->config['api_key'] : '',
            '{{message_id}}'=>(string) $providerMessageId,
        );
        $target = strtr($url, $vars);
        $headers = $this->renderHeaders($vars);
        $response = $this->http->request('GET', $target, $headers);
        if (!$response['ok'] || !is_array($response['json'])) {
            ModuleLogger::providerCall('generic', 'delivery_status', array(
                'method' => 'GET',
                'endpoint' => $target,
                'headers' => $headers,
                'provider_message_id' => (string) $providerMessageId,
            ), $response, array('provider_ok'=>false,'reason'=>'provider_error'), array('api_key'=>isset($this->config['api_key'])?$this->config['api_key']:''));
            return new DeliveryStatusResult(false, 'unknown', '', 'provider_error', array('http_status'=>$response['status']));
        }
        $value = $this->readPath($response['json'], $path);
        if ($value === null || is_array($value) || is_object($value)) {
            ModuleLogger::providerCall('generic', 'delivery_status', array(
                'method' => 'GET',
                'endpoint' => $target,
                'headers' => $headers,
                'provider_message_id' => (string) $providerMessageId,
            ), $response, array('provider_ok'=>false,'reason'=>'status_path_not_found','status_path'=>$path), array('api_key'=>isset($this->config['api_key'])?$this->config['api_key']:''));
            return new DeliveryStatusResult(false, 'unknown', '', 'provider_error');
        }
        $rawStatus = (string) $value;
        $mapJson = isset($this->config['generic_status_map_json']) ? $this->config['generic_status_map_json'] : '{}';
        $map = json_decode($mapJson, true);
        $normalized = is_array($map) && isset($map[$rawStatus]) ? (string) $map[$rawStatus] : 'unknown';
        $allowed = array('queued','scheduled','sent_to_operator','operator_received','delivered','not_delivered','blacklisted','cancelled','pending','unknown');
        if (!in_array($normalized, $allowed, true)) {
            $normalized = 'unknown';
        }
        ModuleLogger::providerCall('generic', 'delivery_status', array(
            'method' => 'GET',
            'endpoint' => $target,
            'headers' => $headers,
            'provider_message_id' => (string) $providerMessageId,
        ), $response, array(
            'provider_ok' => true,
            'provider_status' => $rawStatus,
            'delivery_status' => $normalized,
        ), array('api_key'=>isset($this->config['api_key'])?$this->config['api_key']:''));
        return new DeliveryStatusResult(true, $normalized, $rawStatus, '', array());
    }

    /** {@inheritdoc} */
    public function getBalance()
    {
        $url = isset($this->config['generic_balance_url']) ? trim($this->config['generic_balance_url']) : '';
        $path = isset($this->config['generic_balance_path']) ? trim($this->config['generic_balance_path']) : '';
        if ($url === '' || $path === '') {
            return new BalanceResult(false, '', '', 'Generic balance endpoint is not configured.');
        }
        $vars = array('{{api_key}}' => isset($this->config['api_key']) ? $this->config['api_key'] : '');
        $target = strtr($url, $vars);
        $headers = $this->renderHeaders($vars);
        $response = $this->http->request('GET', $target, $headers);
        if (!$response['ok'] || !is_array($response['json'])) {
            $detail = $response['error'] ?: 'Unable to read Generic provider balance.';
            ModuleLogger::providerCall('generic', 'balance', array(
                'method' => 'GET',
                'endpoint' => $target,
                'headers' => $headers,
            ), $response, array('provider_ok'=>false,'provider_message'=>$detail), array('api_key'=>isset($this->config['api_key'])?$this->config['api_key']:''));
            return new BalanceResult(false, '', '', $detail);
        }
        $value = $this->readPath($response['json'], $path);
        if ($value === null || is_array($value) || is_object($value)) {
            ModuleLogger::providerCall('generic', 'balance', array(
                'method' => 'GET',
                'endpoint' => $target,
                'headers' => $headers,
            ), $response, array('provider_ok'=>false,'reason'=>'balance_path_not_found','balance_path'=>$path), array('api_key'=>isset($this->config['api_key'])?$this->config['api_key']:''));
            return new BalanceResult(false, '', '', 'Configured Generic balance path was not found.');
        }
        $unit = isset($this->config['generic_balance_unit']) ? $this->config['generic_balance_unit'] : '';
        ModuleLogger::providerCall('generic', 'balance', array(
            'method' => 'GET',
            'endpoint' => $target,
            'headers' => $headers,
        ), $response, array('provider_ok'=>true,'credit'=>$value,'unit'=>$unit), array('api_key'=>isset($this->config['api_key'])?$this->config['api_key']:''));
        return new BalanceResult(true, $value, $unit, '');
    }

    /**
     * Build provider template placeholders.
     *
     * @param SmsMessage $message Message DTO.
     * @return array<string,string>
     */
    private function variables(SmsMessage $message)
    {
        return array(
            '{{api_key}}' => isset($this->config['api_key']) ? $this->config['api_key'] : '',
            '{{mobile}}' => $message->mobile,
            '{{sender}}' => $message->sender,
            '{{otp}}' => $message->otp,
            '{{message}}' => $message->text,
            '{{pattern_id}}' => $message->patternId,
            '{{pattern_params_json}}' => json_encode($message->patternParams, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        );
    }

    /**
     * Render configured headers without exposing them to logs.
     *
     * @param array<string,string> $vars Placeholder map.
     * @return array<string,string>
     */
    private function renderHeaders(array $vars)
    {
        $headers = array();
        $headersJson = isset($this->config['generic_headers_json']) ? strtr($this->config['generic_headers_json'], $vars) : '{}';
        $decodedHeaders = json_decode($headersJson, true);
        if (is_array($decodedHeaders)) {
            foreach ($decodedHeaders as $key => $value) {
                $headers[(string) $key] = (string) $value;
            }
        }
        return $headers;
    }

    /**
     * Read a dot-notated JSON value.
     *
     * @param array<string,mixed> $data JSON object.
     * @param string $path Dot path such as data.balance.
     * @return mixed|null
     */
    private function readPath(array $data, $path)
    {
        $current = $data;
        foreach (explode('.', (string) $path) as $segment) {
            if (!is_array($current) || !array_key_exists($segment, $current)) {
                return null;
            }
            $current = $current[$segment];
        }
        return $current;
    }
}
