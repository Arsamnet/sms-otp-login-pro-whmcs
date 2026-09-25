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
 * Kavenegar REST adapter supporting VerifyLookup, ordinary SMS, and account credit.
 */
class KavenegarProvider implements SmsProviderInterface, BalanceProviderInterface, DeliveryStatusProviderInterface
{
    /** @var HttpClient */ private $http;
    /** @var string */ private $apiKey;

    /** @param HttpClient $http HTTP client. @param string $apiKey API key. */
    public function __construct(HttpClient $http, $apiKey)
    {
        $this->http = $http;
        $this->apiKey = (string) $apiKey;
    }

    /** {@inheritdoc} */
    public function key() { return 'kavenegar'; }

    /** {@inheritdoc} */
    public function send(SmsMessage $message)
    {
        if ($this->apiKey === '') {
            ModuleLogger::event('kavenegar.send.validation', array('provider'=>'kavenegar'), array('error'=>'api_key_empty'));
            return new SmsResult(false, 'Kavenegar API key is empty.');
        }
        $base = 'https://api.kavenegar.com/v1/' . rawurlencode($this->apiKey);
        if ($message->mode === 'pattern') {
            $values = array_values($message->patternParams);
            $hasNamedTokens = false;
            foreach (array('token','token2','token3','token10','token20') as $tokenKey) {
                if (array_key_exists($tokenKey, $message->patternParams)) { $hasNamedTokens = true; break; }
            }
            $params = array(
                'receptor' => $message->mobile,
                'template' => $message->patternId,
                'token' => isset($message->patternParams['token']) ? $message->patternParams['token'] : (isset($values[0]) ? $values[0] : $message->otp),
            );
            if ($hasNamedTokens) {
                foreach (array('token2','token3','token10','token20') as $tokenKey) {
                    if (isset($message->patternParams[$tokenKey]) && (string) $message->patternParams[$tokenKey] !== '') {
                        $params[$tokenKey] = $message->patternParams[$tokenKey];
                    }
                }
                foreach ($params as $tokenKey=>$tokenValue) {
                    if (in_array($tokenKey, array('token','token2','token3','token10','token20'), true)) {
                        $validationError = $this->validateLookupToken($tokenKey, (string) $tokenValue);
                        if ($validationError !== '') {
                            ModuleLogger::event('kavenegar.send.validation', array('provider'=>'kavenegar','token'=>$tokenKey), array('error'=>$validationError));
                            return new SmsResult(false, $validationError);
                        }
                    }
                }
            } else {
                // Backward compatibility for early 0.1.0 free-form maps.
                if (isset($values[1])) { $params['token2'] = $values[1]; }
                if (isset($values[2])) { $params['token3'] = $values[2]; }
            }
            $url = $base . '/verify/lookup.json';
            $response = $this->http->request('POST', $url, array(
                'Content-Type'=>'application/x-www-form-urlencoded',
            ), http_build_query($params, '', '&'));
        } else {
            $params = array('receptor'=>$message->mobile, 'message'=>$message->text);
            if ($message->sender !== '') { $params['sender'] = $message->sender; }
            $url = $base . '/sms/send.json';
            $response = $this->http->request('POST', $url, array(
                'Content-Type'=>'application/x-www-form-urlencoded',
            ), http_build_query($params, '', '&'));
        }

        $status = isset($response['json']['return']['status']) ? (int) $response['json']['return']['status'] : 0;
        $detail = isset($response['json']['return']['message']) ? (string) $response['json']['return']['message'] : ($response['error'] ?: 'Kavenegar response received.');
        $id = isset($response['json']['entries'][0]['messageid']) ? (string) $response['json']['entries'][0]['messageid'] : (isset($response['json']['entries']['messageid']) ? (string) $response['json']['entries']['messageid'] : null);
        $ok = $response['ok'] && $status === 200 && $id !== null && $id !== '';
        ModuleLogger::providerCall('kavenegar', 'send', array(
            'method' => 'POST',
            'endpoint' => $url,
            'mode' => $message->mode,
            'params' => $params,
        ), $response, array(
            'provider_ok' => $ok,
            'provider_status' => $status,
            'provider_message_id' => $id,
            'provider_message' => $detail,
        ), ModuleLogger::smsSecrets($this->apiKey, $message));
        return new SmsResult($ok, $detail, $id, array('http_status'=>$response['status'], 'provider_status'=>$status));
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
        $url = 'https://api.kavenegar.com/v1/' . rawurlencode($this->apiKey) . '/sms/status.json?messageid=' . rawurlencode($id);
        $response = $this->http->request('GET', $url);
        $status = isset($response['json']['return']['status']) ? (int) $response['json']['return']['status'] : 0;
        $entry = isset($response['json']['entries'][0]) && is_array($response['json']['entries'][0])
            ? $response['json']['entries'][0]
            : (isset($response['json']['entries']) && is_array($response['json']['entries']) ? $response['json']['entries'] : null);
        if (!$response['ok'] || $status !== 200 || !$entry || !isset($entry['status'])) {
            ModuleLogger::providerCall('kavenegar', 'delivery_status', array(
                'method' => 'GET',
                'endpoint' => $url,
                'provider_message_id' => $id,
            ), $response, array('provider_ok'=>false,'provider_status'=>$status,'reason'=>'provider_error'), array('api_key'=>$this->apiKey));
            return new DeliveryStatusResult(false, 'unknown', '', 'provider_error', array('http_status'=>$response['status']));
        }
        $code = (int) $entry['status'];
        $map = array(
            1=>'queued', 2=>'scheduled', 4=>'sent_to_operator', 5=>'sent_to_operator',
            6=>'not_delivered', 10=>'delivered', 11=>'not_delivered', 13=>'cancelled',
            14=>'blacklisted', 100=>'unknown'
        );
        $normalized = isset($map[$code]) ? $map[$code] : 'unknown';
        $label = isset($entry['statustext']) ? (string) $entry['statustext'] : ('Kavenegar status ' . $code);
        ModuleLogger::providerCall('kavenegar', 'delivery_status', array(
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

    /**
     * Validate one rendered VerifyLookup token using Kavenegar limits.
     *
     * @param string $tokenKey Kavenegar token parameter.
     * @param string $value Rendered token value.
     * @return string Empty string when valid, otherwise a diagnostic message.
     */
    private function validateLookupToken($tokenKey, $value)
    {
        $length = function_exists('mb_strlen') ? mb_strlen((string) $value, 'UTF-8') : strlen((string) $value);
        if ($length > 100) {
            return 'Kavenegar ' . $tokenKey . ' exceeds 100 characters.';
        }
        if (preg_match('/[\r\n\t]/u', (string) $value)) {
            return 'Kavenegar ' . $tokenKey . ' contains unsupported whitespace.';
        }
        $maxSpaces = array('token'=>0,'token2'=>0,'token3'=>0,'token10'=>5,'token20'=>8);
        if (isset($maxSpaces[$tokenKey]) && substr_count((string) $value, ' ') > $maxSpaces[$tokenKey]) {
            return 'Kavenegar ' . $tokenKey . ' contains too many spaces.';
        }
        return '';
    }

    /** {@inheritdoc} */
    public function getBalance()
    {
        if ($this->apiKey === '') {
            return new BalanceResult(false, '', '', 'Kavenegar API key is empty.');
        }
        $url = 'https://api.kavenegar.com/v1/' . rawurlencode($this->apiKey) . '/account/info.json';
        $response = $this->http->request('GET', $url);
        $entries = isset($response['json']['entries']) ? $response['json']['entries'] : null;
        if (isset($entries[0]) && is_array($entries[0])) {
            $entries = $entries[0];
        }
        if (!$response['ok'] || !is_array($entries) || !isset($entries['remaincredit'])) {
            $detail = isset($response['json']['return']['message']) ? (string) $response['json']['return']['message'] : ($response['error'] ?: 'Unable to read Kavenegar credit.');
            ModuleLogger::providerCall('kavenegar', 'balance', array(
                'method' => 'GET',
                'endpoint' => $url,
            ), $response, array('provider_ok'=>false,'provider_message'=>$detail), array('api_key'=>$this->apiKey));
            return new BalanceResult(false, '', '', $detail);
        }
        ModuleLogger::providerCall('kavenegar', 'balance', array(
            'method' => 'GET',
            'endpoint' => $url,
        ), $response, array('provider_ok'=>true,'credit'=>$entries['remaincredit']), array('api_key'=>$this->apiKey));
        return new BalanceResult(true, $entries['remaincredit'], '', '');
    }
}
