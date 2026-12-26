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
 * Official Faraz SMS REST adapter for pattern OTP, ordinary SMS, credit, and delivery lookup.
 *
 * Website: https://farazsms.com
 * Docs: https://docs.farazsms.com
 */
class FarazSmsProvider implements SmsProviderInterface, BalanceProviderInterface, DeliveryStatusProviderInterface
{
    const BASE_URL = 'https://api.farazsms.com';

    /** @var HttpClient */ private $http;
    /** @var string */ private $apiKey;

    /** @param HttpClient $http HTTP client. @param string $apiKey Faraz SMS API key. */
    public function __construct(HttpClient $http, $apiKey)
    {
        $this->http = $http;
        $this->apiKey = (string) $apiKey;
    }

    /** {@inheritdoc} */
    public function key() { return 'farazsms'; }

    /** {@inheritdoc} */
    public function send(SmsMessage $message)
    {
        if ($this->apiKey === '') {
            ModuleLogger::event('farazsms.send.validation', array('provider'=>'farazsms'), array('error'=>'api_key_empty'));
            return new SmsResult(false, 'Faraz SMS API key is empty.');
        }

        $lineNumber = $this->normalizeLineNumber($message->sender);
        if ($lineNumber === '') {
            ModuleLogger::event('farazsms.send.validation', array('provider'=>'farazsms','mode'=>$message->mode), array('error'=>'line_number_required'));
            return new SmsResult(false, 'Faraz SMS line number is required.');
        }

        $recipient = $this->localMobile($message->mobile);
        if ($recipient === '') {
            ModuleLogger::event('farazsms.send.validation', array('provider'=>'farazsms','mode'=>$message->mode), array('error'=>'invalid_mobile'));
            return new SmsResult(false, 'Faraz SMS recipient mobile number is invalid.');
        }

        if ($message->mode === 'pattern') {
            $patternCode = trim((string) $message->patternId);
            if ($patternCode === '') {
                ModuleLogger::event('farazsms.send.validation', array('provider'=>'farazsms','mode'=>'pattern'), array('error'=>'pattern_code_required'));
                return new SmsResult(false, 'Faraz SMS pattern code is required.');
            }
            $payload = array(
                'code' => $patternCode,
                'attributes' => (object) $this->patternAttributes($message),
                'recipient' => $recipient,
                'line_number' => $lineNumber,
                'number_format' => 'english',
            );
            $url = self::BASE_URL . '/ws/v1/sms/pattern';
        } else {
            $text = trim((string) $message->text);
            if ($text === '') {
                ModuleLogger::event('farazsms.send.validation', array('provider'=>'farazsms','mode'=>'text'), array('error'=>'text_required'));
                return new SmsResult(false, 'Faraz SMS message text is required.');
            }
            $payload = array(
                'text' => $text,
                'recipients' => array($recipient),
                'line_number' => $lineNumber,
                'number_format' => 'english',
            );
            $url = self::BASE_URL . '/ws/v1/sms/simple';
        }

        $response = $this->http->request('POST', $url, $this->headers(), json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $status = isset($response['json']['status']) ? (string) $response['json']['status'] : '';
        $providerId = null;
        if (isset($response['json']['data']['id']) && is_scalar($response['json']['data']['id'])) {
            $providerId = (string) $response['json']['data']['id'];
        }
        $ok = !empty($response['ok']) && $status === 'success' && $providerId !== null && $providerId !== '';
        $detail = $this->responseMessage($response, $ok ? 'Faraz SMS accepted the request.' : 'Faraz SMS rejected the send request.');

        ModuleLogger::providerCall('farazsms', 'send', array(
            'method' => 'POST',
            'endpoint' => $url,
            'mode' => $message->mode,
            'payload' => $payload,
        ), $response, array(
            'provider_ok' => $ok,
            'provider_status' => $status,
            'provider_message_id' => $providerId,
            'provider_message' => $detail,
        ), ModuleLogger::smsSecrets($this->apiKey, $message));

        return new SmsResult($ok, $detail, $ok ? $providerId : null, array('http_status'=>$response['status'], 'provider_status'=>$status));
    }

    /** {@inheritdoc} */
    public function getDeliveryStatus($providerMessageId)
    {
        if ($this->apiKey === '') {
            return new DeliveryStatusResult(false, 'unknown', '', 'api_key_empty');
        }
        $id = trim((string) $providerMessageId);
        if ($id === '' || !preg_match('/^[0-9]+$/D', $id)) {
            return new DeliveryStatusResult(false, 'unavailable', '', 'message_id_unavailable');
        }

        $url = self::BASE_URL . '/ws/v1/send_request/' . rawurlencode($id) . '/items?page=1&limit=10';
        $response = $this->http->request('GET', $url, $this->headers());
        $status = isset($response['json']['status']) ? (string) $response['json']['status'] : '';
        $entry = null;
        if (isset($response['json']['data']['data'][0]) && is_array($response['json']['data']['data'][0])) {
            $entry = $response['json']['data']['data'][0];
        } elseif (isset($response['json']['data'][0]) && is_array($response['json']['data'][0])) {
            $entry = $response['json']['data'][0];
        }

        if (empty($response['ok']) || $status !== 'success' || !$entry || !isset($entry['status'])) {
            ModuleLogger::providerCall('farazsms', 'delivery_status', array(
                'method' => 'GET',
                'endpoint' => $url,
                'provider_message_id' => $id,
            ), $response, array('provider_ok'=>false,'provider_status'=>$status,'reason'=>'provider_error'), array('api_key'=>$this->apiKey));
            return new DeliveryStatusResult(false, 'unknown', '', 'provider_error', array('http_status'=>$response['status']));
        }

        $code = (string) $entry['status'];
        $map = array(
            'not-started' => 'queued',
            'in-queue' => 'queued',
            'sent' => 'sent_to_operator',
            'delivered' => 'delivered',
            'send-failure' => 'not_delivered',
            'delivery-failure' => 'not_delivered',
            'delivery-undetermined' => 'unknown',
            'system-error' => 'not_delivered',
            'blacklist' => 'blacklisted',
        );
        $normalized = isset($map[$code]) ? $map[$code] : 'unknown';
        $label = isset($entry['status_text']) && (string) $entry['status_text'] !== ''
            ? (string) $entry['status_text']
            : ('Faraz SMS status ' . $code);
        ModuleLogger::providerCall('farazsms', 'delivery_status', array(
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
            return new BalanceResult(false, '', '', 'Faraz SMS API key is empty.');
        }
        $url = self::BASE_URL . '/ws/v1/account/balance';
        $response = $this->http->request('GET', $url, $this->headers());
        $status = isset($response['json']['status']) ? (string) $response['json']['status'] : '';
        $data = isset($response['json']['data']) && is_array($response['json']['data']) ? $response['json']['data'] : null;
        if (empty($response['ok']) || $status !== 'success' || !$data || !isset($data['balanceAmount'])) {
            $detail = $this->responseMessage($response, 'Unable to read Faraz SMS credit.');
            ModuleLogger::providerCall('farazsms', 'balance', array(
                'method' => 'GET',
                'endpoint' => $url,
            ), $response, array('provider_ok'=>false,'provider_message'=>$detail), array('api_key'=>$this->apiKey));
            return new BalanceResult(false, '', '', $detail);
        }
        ModuleLogger::providerCall('farazsms', 'balance', array(
            'method' => 'GET',
            'endpoint' => $url,
        ), $response, array('provider_ok'=>true,'credit'=>$data['balanceAmount']), array('api_key'=>$this->apiKey));
        return new BalanceResult(true, $data['balanceAmount'], 'Toman', '');
    }

    /**
     * Shared JSON headers required by the Faraz SMS web service.
     *
     * @return array<string,string>
     */
    private function headers()
    {
        return array(
            'Api-Key' => $this->apiKey,
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        );
    }

    /**
     * Build Faraz SMS pattern attributes from the addon pattern map.
     *
     * @param SmsMessage $message Message DTO.
     * @return array<string,string>
     */
    private function patternAttributes(SmsMessage $message)
    {
        $attributes = array();
        foreach ($message->patternParams as $key => $value) {
            $name = trim((string) $key);
            if ($name === '') {
                continue;
            }
            $attributes[$name] = (string) $value;
        }
        if (!$attributes && $message->otp !== '') {
            $attributes['code'] = (string) $message->otp;
        }
        return $attributes;
    }

    /**
     * Convert a stored E.164 Iranian mobile into the 09XXXXXXXXX recipient format.
     *
     * @param string $mobile Normalized or local mobile number.
     * @return string Empty string when the number cannot be converted.
     */
    private function localMobile($mobile)
    {
        $digits = preg_replace('/\D+/', '', (string) $mobile);
        if (!is_string($digits) || $digits === '') {
            return '';
        }
        if (strpos($digits, '0098') === 0) {
            $digits = substr($digits, 4);
        } elseif (strpos($digits, '98') === 0 && strlen($digits) === 12) {
            $digits = substr($digits, 2);
        }
        if (strpos($digits, '0') === 0) {
            $digits = substr($digits, 1);
        }
        if (!preg_match('/^9[0-9]{9}$/D', $digits)) {
            return '';
        }
        return '0' . $digits;
    }

    /**
     * Keep Faraz SMS line numbers as ASCII digits.
     *
     * @param string $sender Configured sender / line number.
     * @return string
     */
    private function normalizeLineNumber($sender)
    {
        $line = preg_replace('/\s+/', '', trim((string) $sender));
        if (!is_string($line) || $line === '' || !preg_match('/^[0-9]+$/D', $line)) {
            return '';
        }
        return $line;
    }

    /**
     * Extract a safe provider message from success or error payloads.
     *
     * @param array<string,mixed> $response HttpClient result.
     * @param string $fallback Fallback text.
     * @return string
     */
    private function responseMessage(array $response, $fallback)
    {
        if (isset($response['json']['message']) && is_scalar($response['json']['message']) && (string) $response['json']['message'] !== '') {
            return (string) $response['json']['message'];
        }
        if (isset($response['json']['messages'])) {
            $messages = $response['json']['messages'];
            if (is_string($messages) && $messages !== '') {
                return $messages;
            }
            if (is_array($messages)) {
                $flat = array();
                array_walk_recursive($messages, function ($item) use (&$flat) {
                    if (is_scalar($item) && (string) $item !== '') {
                        $flat[] = (string) $item;
                    }
                });
                if ($flat) {
                    return implode(' ', $flat);
                }
            }
        }
        if (!empty($response['error'])) {
            return (string) $response['error'];
        }
        return (string) $fallback;
    }
}
