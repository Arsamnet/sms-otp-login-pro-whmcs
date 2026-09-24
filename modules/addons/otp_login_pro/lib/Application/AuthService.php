<?php
namespace OtpLoginPro\WhmcsOtp\Application;

if (!defined('WHMCS')) {
    http_response_code(403);
    exit;
}

use OtpLoginPro\WhmcsOtp\Support\ModuleLogger;
use WHMCS\Database\Capsule;

/** Creates official WHMCS one-time SSO links after OTP verification. */
class AuthService
{
    /** @return string @throws \RuntimeException */
    public function createRedirectUrl($clientId, $destination = null, $redirectPath = null)
    {
        $clientId=(int)$clientId;
        if($clientId<=0){throw new \RuntimeException('SSO_INVALID_CLIENT');}
        if($destination!==null && $destination!==''){
            if($destination!=='sso:custom_redirect' || (string)$redirectPath!=='clientarea.php?action=details'){
                throw new \RuntimeException('SSO_DESTINATION_REJECTED');
            }
        } elseif($redirectPath!==null && $redirectPath!==''){
            throw new \RuntimeException('SSO_REDIRECT_REJECTED');
        }

        $clientContext=$this->resolveClientContext($clientId);
        if(isset($clientContext['status']) && strcasecmp((string)$clientContext['status'],'Closed')===0){throw new \RuntimeException('SSO_CLIENT_BLOCKED');}
        if(array_key_exists('allow_sso',$clientContext) && $clientContext['allow_sso']===false){throw new \RuntimeException('SSO_NOT_ALLOWED');}

        $postData=array('client_id'=>$clientId);
        if($destination==='sso:custom_redirect'){$postData['destination']='sso:custom_redirect';$postData['sso_redirect_path']='clientarea.php?action=details';}
        if(!empty($clientContext['owner_user_id'])){$postData['user_id']=(int)$clientContext['owner_user_id'];}
        $requestLog=array('command'=>'CreateSsoToken','client_id'=>$clientId,'user_id'=>isset($postData['user_id'])?(int)$postData['user_id']:null,'destination'=>isset($postData['destination'])?$postData['destination']:'(default)','client_status'=>$clientContext['status']);
        ModuleLogger::event('auth.sso.request',$requestLog,array('result'=>'attempt'));
        try{$result=localAPI('CreateSsoToken',$postData);}catch(\Exception $e){$this->logFailure($requestLog,$e->getMessage());throw new \RuntimeException('SSO_PROVISION_FAILED',0,$e);}catch(\Throwable $e){$this->logFailure($requestLog,$e->getMessage());throw new \RuntimeException('SSO_PROVISION_FAILED',0,$e);}
        $secrets=array(); if(is_array($result)&&!empty($result['access_token'])){$secrets['sso_token']=(string)$result['access_token'];}
        if(!is_array($result)||!isset($result['result'])||(string)$result['result']!=='success'||empty($result['redirect_url'])){
            ModuleLogger::event('auth.sso.response',$requestLog,is_array($result)?$result:array('result'=>'invalid_response'),$secrets);
            $this->logActivityFailure($clientId,is_array($result)&&isset($result['message'])?(string)$result['message']:'invalid response');
            throw new \RuntimeException('SSO_PROVISION_FAILED');
        }
        $redirect=(string)$result['redirect_url'];
        if(!$this->sameOriginRedirect($redirect)){
            ModuleLogger::event('auth.sso.redirect_rejected',$requestLog,array('result'=>'failure','redirect_host'=>parse_url($redirect,PHP_URL_HOST)),$secrets);
            throw new \RuntimeException('SSO_REDIRECT_REJECTED');
        }
        ModuleLogger::event('auth.sso.response',$requestLog,$result,$secrets);
        return $redirect;
    }

    /** @return array<string,mixed> */
    private function resolveClientContext($clientId)
    {
        $row=Capsule::table('tblclients')->select('id','status')->where('id',(int)$clientId)->first();
        if(!$row){throw new \RuntimeException('SSO_CLIENT_NOT_FOUND');}
        $context=array('owner_user_id'=>null,'status'=>(string)$row->status);
        if(class_exists('\\WHMCS\\User\\Client')){
            try{
                $client=\WHMCS\User\Client::find((int)$clientId);
                if($client){
                    if(method_exists($client,'hasSingleSignOnPermission')){$context['allow_sso']=(bool)$client->hasSingleSignOnPermission();}
                    if(method_exists($client,'owner')){$owner=$client->owner();if($owner&&isset($owner->id)){$context['owner_user_id']=(int)$owner->id;}}
                }
            }catch(\Exception $e){ModuleLogger::event('auth.client_context',array('client_id'=>$clientId),array('result'=>'warning','message'=>$e->getMessage()));}catch(\Throwable $e){ModuleLogger::event('auth.client_context',array('client_id'=>$clientId),array('result'=>'warning','message'=>$e->getMessage()));}
        }
        return $context;
    }

    /** @param string $redirect URL. @return bool */
    private function sameOriginRedirect($redirect)
    {
        $systemUrl=(string)Capsule::table('tblconfiguration')->where('setting','SystemURL')->value('value');
        $target=parse_url((string)$redirect); $base=parse_url($systemUrl);
        if(!is_array($target)||!is_array($base)||empty($target['scheme'])||empty($target['host'])||empty($base['scheme'])||empty($base['host'])){return false;}
        $targetPort=isset($target['port'])?(int)$target['port']:(strtolower((string)$target['scheme'])==='https'?443:80);
        $basePort=isset($base['port'])?(int)$base['port']:(strtolower((string)$base['scheme'])==='https'?443:80);
        return strtolower((string)$target['scheme'])===strtolower((string)$base['scheme'])
            && strtolower(rtrim((string)$target['host'],'.'))===strtolower(rtrim((string)$base['host'],'.'))
            && $targetPort===$basePort;
    }

    /** @return void */
    private function logFailure(array $requestLog,$message)
    {
        ModuleLogger::event('auth.sso.exception',$requestLog,array('result'=>'failure','message'=>(string)$message));
        $this->logActivityFailure(isset($requestLog['client_id'])?(int)$requestLog['client_id']:0,(string)$message);
    }

    /** @return void */
    private function logActivityFailure($clientId,$message)
    {
        if(!function_exists('logActivity')){return;}
        $message=ModuleLogger::redactText((string)$message);
        try{logActivity('SMS OTP Login Pro: WHMCS SSO handoff failed for Client ID '.(int)$clientId.': '.substr($message,0,300),(int)$clientId);}catch(\Exception $e){}catch(\Throwable $e){}
    }
}
