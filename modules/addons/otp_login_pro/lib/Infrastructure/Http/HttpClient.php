<?php
namespace OtpLoginPro\WhmcsOtp\Infrastructure\Http;

/**
 * Minimal cURL client used by SMS adapters to avoid external runtime dependencies.
 */
class HttpClient
{
    /**
     * Execute an HTTP request and decode JSON when possible.
     *
     * @param string $method GET|POST.
     * @param string $url Absolute HTTPS URL.
     * @param array<string,string> $headers HTTP headers.
     * @param string|null $body Encoded request body.
     * @param int $timeout Timeout seconds.
     * @return array{ok:bool,status:int,body:string,json:array,error:string}
     */
    public function request($method, $url, array $headers = array(), $body = null, $timeout = 10)
    {
        if (!function_exists('curl_init')) {
            return array('ok'=>false,'status'=>0,'body'=>'','json'=>array(),'error'=>'PHP cURL extension is not available.');
        }
        if (stripos((string) $url, 'https://') !== 0) {
            return array('ok'=>false,'status'=>0,'body'=>'','json'=>array(),'error'=>'Only HTTPS provider endpoints are allowed.');
        }

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, min(5, (int) $timeout));
        curl_setopt($ch, CURLOPT_TIMEOUT, (int) $timeout);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, strtoupper($method));
        if (!empty($headers)) {
            $lines = array();
            foreach ($headers as $key => $value) {
                $lines[] = $key . ': ' . $value;
            }
            curl_setopt($ch, CURLOPT_HTTPHEADER, $lines);
        }
        if ($body !== null && strtoupper($method) !== 'GET') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $response = curl_exec($ch);
        $error = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $response = $response === false ? '' : (string) $response;
        $decoded = json_decode($response, true);
        return array(
            'ok' => $error === '' && $status >= 200 && $status < 300,
            'status' => $status,
            'body' => $response,
            'json' => is_array($decoded) ? $decoded : array(),
            'error' => $error,
        );
    }
}
