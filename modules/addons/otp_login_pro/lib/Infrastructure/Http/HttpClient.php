<?php
namespace OtpLoginPro\WhmcsOtp\Infrastructure\Http;

if (!defined('WHMCS')) {
    http_response_code(403);
    exit;
}

use OtpLoginPro\WhmcsOtp\Support\UrlSecurity;

/** Minimal SSRF-hardened cURL client for SMS adapters. */
class HttpClient
{
    /** @return array{ok:bool,status:int,body:string,json:array,error:string} */
    public function request($method,$url,array $headers=array(),$body=null,$timeout=10)
    {
        if(!function_exists('curl_init')){return $this->failure('PHP cURL extension is not available.');}
        try{$validated=UrlSecurity::validatePublicHttps((string)$url);}catch(\Exception $e){return $this->failure('Provider endpoint rejected by security policy.');}catch(\Throwable $e){return $this->failure('Provider endpoint rejected by security policy.');}
        $method=strtoupper((string)$method);
        if(!in_array($method,array('GET','POST'),true)){return $this->failure('Unsupported HTTP method.');}
        $timeout=max(2,min(20,(int)$timeout));
        $ch=curl_init();
        curl_setopt($ch,CURLOPT_URL,(string)$url);
        curl_setopt($ch,CURLOPT_RETURNTRANSFER,true);
        curl_setopt($ch,CURLOPT_CONNECTTIMEOUT,min(5,$timeout));
        curl_setopt($ch,CURLOPT_TIMEOUT,$timeout);
        curl_setopt($ch,CURLOPT_FOLLOWLOCATION,false);
        curl_setopt($ch,CURLOPT_MAXREDIRS,0);
        curl_setopt($ch,CURLOPT_SSL_VERIFYPEER,true);
        curl_setopt($ch,CURLOPT_SSL_VERIFYHOST,2);
        curl_setopt($ch,CURLOPT_CUSTOMREQUEST,$method);
        if(defined('CURLOPT_PROTOCOLS')&&defined('CURLPROTO_HTTPS')){curl_setopt($ch,CURLOPT_PROTOCOLS,CURLPROTO_HTTPS);}
        if(defined('CURLOPT_REDIR_PROTOCOLS')&&defined('CURLPROTO_HTTPS')){curl_setopt($ch,CURLOPT_REDIR_PROTOCOLS,CURLPROTO_HTTPS);}
        // Pin the validated DNS result so a second resolution cannot rebind the
        // hostname to loopback/private metadata infrastructure after validation.
        if(empty($validated['is_ip'])&&!empty($validated['ips'][0])&&defined('CURLOPT_RESOLVE')){
            $ip=(string)$validated['ips'][0]; if(strpos($ip,':')!==false){$ip='['.$ip.']';}
            curl_setopt($ch,CURLOPT_RESOLVE,array($validated['host'].':'.(int)$validated['port'].':'.$ip));
        }
        if($headers){$lines=array();foreach($headers as $key=>$value){
            $key=(string)$key;$value=(string)$value;
            if(!preg_match('/^[A-Za-z0-9-]{1,64}$/D',$key)||preg_match('/[\r\n]/',$value)){curl_close($ch);return $this->failure('Invalid HTTP header.');}
            if(in_array(strtolower($key),array('host','content-length','transfer-encoding','connection','proxy-connection','proxy-authorization'),true)){curl_close($ch);return $this->failure('Forbidden HTTP header.');}
            $lines[]=$key.': '.$value;
        }curl_setopt($ch,CURLOPT_HTTPHEADER,$lines);}
        if($body!==null&&$method!=='GET'){curl_setopt($ch,CURLOPT_POSTFIELDS,(string)$body);}
        $response=curl_exec($ch);$error=curl_error($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
        $response=$response===false?'':(string)$response;
        // Bound provider data retained in memory/logging paths.
        if(strlen($response)>1048576){return array('ok'=>false,'status'=>$status,'body'=>'','json'=>array(),'error'=>'Provider response exceeded 1 MiB.');}
        $decoded=json_decode($response,true);
        return array('ok'=>$error===''&&$status>=200&&$status<300,'status'=>$status,'body'=>$response,'json'=>is_array($decoded)?$decoded:array(),'error'=>$error);
    }

    /** @param string $message @return array{ok:bool,status:int,body:string,json:array,error:string} */
    private function failure($message){return array('ok'=>false,'status'=>0,'body'=>'','json'=>array(),'error'=>(string)$message);}
}
