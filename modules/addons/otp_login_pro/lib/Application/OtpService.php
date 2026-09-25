<?php
namespace OtpLoginPro\WhmcsOtp\Application;

if (!defined('WHMCS')) {
    http_response_code(403);
    exit;
}

use OtpLoginPro\WhmcsOtp\Contracts\SettingsRepositoryInterface;
use OtpLoginPro\WhmcsOtp\Domain\ClientIdentity;
use OtpLoginPro\WhmcsOtp\Domain\SmsMessage;
use OtpLoginPro\WhmcsOtp\Infrastructure\Persistence\AuditRepository;
use OtpLoginPro\WhmcsOtp\Infrastructure\Persistence\ChallengeRepository;
use OtpLoginPro\WhmcsOtp\Infrastructure\Persistence\MessageRepository;
use OtpLoginPro\WhmcsOtp\Infrastructure\Persistence\ProfileRepository;
use OtpLoginPro\WhmcsOtp\Infrastructure\Persistence\RateLimiterRepository;
use OtpLoginPro\WhmcsOtp\Infrastructure\Sms\SmsProviderFactory;
use OtpLoginPro\WhmcsOtp\Support\Crypto;
use OtpLoginPro\WhmcsOtp\Support\DatabaseLock;
use OtpLoginPro\WhmcsOtp\Support\Digits;
use OtpLoginPro\WhmcsOtp\Support\Lang;
use OtpLoginPro\WhmcsOtp\Support\ModuleLogger;
use OtpLoginPro\WhmcsOtp\Support\PatternVariables;
use OtpLoginPro\WhmcsOtp\Support\Phone;
use OtpLoginPro\WhmcsOtp\Support\SecurityHasher;
use OtpLoginPro\WhmcsOtp\Support\Template;

/** Core OTP authentication use-cases with fail-closed, server-side controls. */
class OtpService
{
    /** @var SettingsRepositoryInterface */ private $settings;
    /** @var ClientResolver */ private $resolver;
    /** @var ChallengeRepository */ private $challenges;
    /** @var AuditRepository */ private $audit;
    /** @var MessageRepository */ private $messages;
    /** @var SmsProviderFactory */ private $providers;
    /** @var AuthService */ private $auth;
    /** @var RegistrationService */ private $registration;
    /** @var ProfileRepository */ private $profiles;
    /** @var Crypto */ private $crypto;
    /** @var SecurityHasher */ private $hasher;
    /** @var RateLimiterRepository */ private $limits;

    public function __construct($settings, ClientResolver $resolver, ChallengeRepository $challenges, AuditRepository $audit, MessageRepository $messages, SmsProviderFactory $providers, AuthService $auth, RegistrationService $registration, ProfileRepository $profiles, Crypto $crypto, SecurityHasher $hasher, RateLimiterRepository $limits)
    {
        $this->settings=$settings; $this->resolver=$resolver; $this->challenges=$challenges; $this->audit=$audit;
        $this->messages=$messages; $this->providers=$providers; $this->auth=$auth; $this->registration=$registration;
        $this->profiles=$profiles; $this->crypto=$crypto; $this->hasher=$hasher; $this->limits=$limits;
    }

    /** @return array<string,mixed> */
    public function request($submittedMobile, $ip, $sessionId = '')
    {
        if ($this->settings->get('enabled','0') !== '1') {
            return array('ok'=>false,'code'=>'OTP-AUTH-001','message'=>Lang::t('error_otp_disabled'));
        }

        $ipHash=$this->hasher->hash('ip',(string)$ip);
        $sessionHash=$this->hasher->hash('session',(string)$sessionId);
        if (!$this->consume('request:global:minute', $this->settingInt('global_request_minute_limit',600,60,5000), 60)
            || !$this->consume('request:global:hour', $this->settingInt('global_request_hourly_limit',10000,500,50000), 3600)
            || !$this->consume('request:ip:'.$ipHash, $this->settingInt('hourly_ip_limit',20,5,60), 3600)
            || !$this->consume('request:session:'.$sessionHash, $this->settingInt('request_session_hourly_limit',10,3,30), 3600)) {
            $this->audit->log('otp_request','failure',null,'',$ipHash,'rate_limited',$sessionHash);
            return $this->rateLimited();
        }

        $mobile=Phone::normalizeIranMobile($submittedMobile);
        if ($mobile==='') {
            $this->audit->log('otp_request','failure',null,'',$ipHash,'invalid_mobile',$sessionHash);
            return array('ok'=>false,'code'=>'OTP-REQ-001','message'=>Lang::t('error_invalid_mobile'));
        }

        $identityHash=$this->hasher->hash('identity',$mobile);
        $legacyIdentity=SecurityHasher::legacySha256($mobile);
        if (!$this->consume('request:identity:'.$identityHash, $this->settingInt('hourly_identity_limit',5,1,10), 3600)) {
            $this->audit->log('otp_request','failure',null,$identityHash,$ipHash,'rate_limited',$sessionHash);
            return $this->rateLimited();
        }

        $locks=DatabaseLock::acquireMany(array('identity:'.$identityHash,'identity:'.$legacyIdentity),2);
        try {
            $latest=$this->challenges->latestForIdentities(array($identityHash,$legacyIdentity));
            if ($latest && in_array((string)$latest->status,array('pending','verifying'),true) && strtotime((string)$latest->resend_available_at)>time()) {
                $wait=max(1,strtotime((string)$latest->resend_available_at)-time());
                return array('ok'=>false,'code'=>'OTP-REQ-003','message'=>Lang::t('error_wait_resend'),'resend_after'=>$wait);
            }
            $isResend=(bool)$latest;
            if ($isResend && (!$this->consume('resend:identity:'.$identityHash,$this->settingInt('resend_identity_hourly_limit',3,1,10),3600)
                || !$this->consume('resend:ip:'.$ipHash,$this->settingInt('resend_ip_hourly_limit',12,3,50),3600)
                || !$this->consume('resend:session:'.$sessionHash,$this->settingInt('resend_session_hourly_limit',6,2,20),3600))) {
                $this->audit->log('otp_resend','failure',null,$identityHash,$ipHash,'rate_limited',$sessionHash);
                return $this->rateLimited();
            }

            $resolution=$this->resolver->resolve($mobile);
            $identity=isset($resolution['identity'])?$resolution['identity']:null;
            $status=isset($resolution['status'])?(string)$resolution['status']:'configuration_error';
            if (!$identity && $status==='not_found') {
                $identity=new ClientIdentity(0,$mobile,'','');
                ModuleLogger::event('auth.otp.mobile_lookup',array('mobile'=>$mobile),array('result'=>'not_found_registration_pending'),array('mobile'=>$mobile));
            } elseif (!$identity) {
                $this->audit->log('otp_request','failure',null,$identityHash,$ipHash,'mobile_'.$status,$sessionHash);
                ModuleLogger::event('auth.otp.mobile_lookup',array('mobile'=>$mobile),array('result'=>$status),array('mobile'=>$mobile));
                if (in_array($status,array('ambiguous','blocked'),true)) {
                    return $this->genericSentResponse($mobile);
                }
                return array('ok'=>false,'code'=>'OTP-REQ-005','message'=>Lang::t('error_server_connection'));
            }

            if ($identity->clientId>0 && !$this->consume('request:client:'.$identity->clientId,$this->settingInt('request_client_hourly_limit',5,1,10),3600)) {
                $this->audit->log('otp_request','failure',$identity->clientId,$identityHash,$ipHash,'client_rate_limited',$sessionHash);
                return $this->rateLimited();
            }
            if (!$this->consume('send:global:minute',$this->settingInt('global_send_minute_limit',120,10,1000),60)
                || !$this->consume('send:global:hour',$this->settingInt('global_send_hourly_limit',1000,50,10000),3600)) {
                $this->audit->log('otp_request','failure',$identity->clientId,$identityHash,$ipHash,'global_rate_limited',$sessionHash);
                return $this->rateLimited();
            }

            $length=$this->settingInt('otp_length',6,6,8);
            $min=(int)pow(10,$length-1); $max=(int)pow(10,$length)-1;
            $otp=(string)random_int($min,$max);
            $context=array('otp'=>$otp,'mobile'=>Phone::mask($identity->mobile),'client_id'=>$identity->clientId,'firstname'=>$identity->firstName,'lastname'=>$identity->lastName);
            $mode=(string)$this->settings->get('sms_mode','pattern');
            $textTemplate=(string)$this->settings->get('text_message','');
            if ($textTemplate==='') { $textTemplate=Lang::t('default_sms_text'); }
            $message=new SmsMessage($identity->mobile,$mode,Template::render($textTemplate,$context),(string)$this->settings->get('pattern_id',''),$this->buildPatternParams($context),(string)$this->settings->get('sender',''),$otp);

            try {
                $provider=$this->providers->make();
                $result=$provider->send($message);
                $providerKey=$provider->key();
            } catch (\Exception $e) {
                $providerKey=(string)$this->settings->get('provider','');
                ModuleLogger::event('provider.exception',array('provider'=>$providerKey,'operation'=>'otp_send','client_id'=>$identity->clientId,'mobile'=>$identity->mobile),array('exception_class'=>get_class($e),'message'=>$e->getMessage()),array('otp'=>$otp,'mobile'=>$identity->mobile));
                $this->audit->log('otp_request','failure',$identity->clientId,$identityHash,$ipHash,'provider_exception',$sessionHash);
                $this->messages->log(array('client_id'=>$identity->clientId,'mobile_masked'=>Phone::mask($identity->mobile),'provider'=>$providerKey,'mode'=>$mode,'purpose'=>'otp','status'=>'failure','pattern_id'=>$mode==='pattern'?$this->settings->get('pattern_id',''):'','detail'=>'provider_exception'));
                return array('ok'=>false,'code'=>'OTP-SMS-001','message'=>Lang::t('error_sms_send'));
            } catch (\Throwable $e) {
                $providerKey=(string)$this->settings->get('provider','');
                ModuleLogger::event('provider.throwable',array('provider'=>$providerKey,'operation'=>'otp_send','client_id'=>$identity->clientId,'mobile'=>$identity->mobile),array('exception_class'=>get_class($e),'message'=>$e->getMessage()),array('otp'=>$otp,'mobile'=>$identity->mobile));
                $this->audit->log('otp_request','failure',$identity->clientId,$identityHash,$ipHash,'provider_exception',$sessionHash);
                $this->messages->log(array('client_id'=>$identity->clientId,'mobile_masked'=>Phone::mask($identity->mobile),'provider'=>$providerKey,'mode'=>$mode,'purpose'=>'otp','status'=>'failure','pattern_id'=>$mode==='pattern'?$this->settings->get('pattern_id',''):'','detail'=>'provider_exception'));
                return array('ok'=>false,'code'=>'OTP-SMS-001','message'=>Lang::t('error_sms_send'));
            }

            $this->messages->log(array('client_id'=>$identity->clientId,'mobile_masked'=>Phone::mask($identity->mobile),'provider'=>$providerKey,'mode'=>$mode,'purpose'=>'otp','status'=>$result->success?'success':'failure','pattern_id'=>$mode==='pattern'?$this->settings->get('pattern_id',''):'','provider_message_id'=>$result->providerMessageId,'detail'=>$this->sanitizeProviderDetail($result->message)));
            if (!$result->success) {
                $this->audit->log('otp_request','failure',$identity->clientId,$identityHash,$ipHash,'provider_error',$sessionHash);
                return array('ok'=>false,'code'=>'OTP-SMS-002','message'=>Lang::t('error_sms_send'));
            }

            // A successful resend supersedes every older live challenge before
            // the new challenge becomes visible. The identity lock prevents a
            // concurrent verify from racing this state transition.
            $this->challenges->invalidatePendingForIdentities(array($identityHash,$legacyIdentity));
            $token=bin2hex(random_bytes(24));
            $ttl=$this->settingInt('otp_ttl_seconds',180,60,300);
            $cooldown=$this->settingInt('resend_cooldown_seconds',60,30,600);
            $maxAttempts=$this->settingInt('max_verify_attempts',5,2,5);
            $this->challenges->create(array(
                'challenge_token'=>hash('sha256',$token),'client_id'=>$identity->clientId,
                'identity_hash'=>$identityHash,'phone_hash'=>$this->hasher->hash('phone',$identity->mobile),
                'session_hash'=>$sessionHash,'otp_length'=>$length,'mobile_cipher'=>$this->crypto->encrypt($identity->mobile),
                'otp_hash'=>$this->hasher->otpHash($otp),'expires_at'=>date('Y-m-d H:i:s',time()+$ttl),
                'resend_available_at'=>date('Y-m-d H:i:s',time()+$cooldown),'attempts'=>0,'max_attempts'=>$maxAttempts,
                'status'=>'pending','ip_hash'=>$ipHash,'provider'=>$providerKey,'provider_message_id'=>$result->providerMessageId,
                'created_at'=>date('Y-m-d H:i:s'),'verified_at'=>null,
            ));
            $this->audit->log($isResend?'otp_resend':'otp_request','success',$identity->clientId,$identityHash,$ipHash,'sent',$sessionHash);
            return array('ok'=>true,'message'=>Lang::t('success_otp_sent'),'challenge'=>$token,'masked_mobile'=>Phone::mask($identity->mobile),'resend_after'=>$cooldown,'otp_length'=>$length);
        } finally {
            DatabaseLock::releaseMany($locks);
        }
    }

    /** @return array<string,mixed> */
    public function verify($challengeToken, $otp, $ip, $sessionId = '')
    {
        $ipHash=$this->hasher->hash('ip',(string)$ip);
        $sessionHash=$this->hasher->hash('session',(string)$sessionId);
        if (!$this->consume('verify:global:minute',$this->settingInt('global_verify_minute_limit',900,100,10000),60)
            || !$this->consume('verify:global:hour',$this->settingInt('global_verify_hourly_limit',15000,1000,100000),3600)
            || !$this->consume('verify:ip:'.$ipHash,$this->settingInt('verify_ip_10m_limit',60,10,120),600)
            || !$this->consume('verify:session:'.$sessionHash,$this->settingInt('verify_session_10m_limit',30,5,60),600)) {
            return $this->rateLimited('OTP-VER-429');
        }

        $row=$this->challenges->findActiveByToken((string)$challengeToken);
        if (!$row) { return array('ok'=>false,'code'=>'OTP-VER-001','message'=>Lang::t('error_invalid_challenge')); }
        if (!$this->consume('verify:identity:'.(string)$row->identity_hash,$this->settingInt('verify_identity_10m_limit',12,5,30),600)) {
            $this->audit->log('otp_verify','failure',(int)$row->client_id,(string)$row->identity_hash,$ipHash,'rate_limited',$sessionHash);
            return $this->rateLimited('OTP-VER-429');
        }

        $lock=DatabaseLock::acquire('identity:'.(string)$row->identity_hash,2);
        try {
            $row=$this->challenges->findActiveByToken((string)$challengeToken);
            if (!$row) { return array('ok'=>false,'code'=>'OTP-VER-001','message'=>Lang::t('error_invalid_challenge')); }
            if (!empty($row->session_hash) && !hash_equals((string)$row->session_hash,$sessionHash)) {
                $this->audit->log('otp_verify','failure',(int)$row->client_id,(string)$row->identity_hash,$ipHash,'session_mismatch',$sessionHash);
                return array('ok'=>false,'code'=>'OTP-VER-001','message'=>Lang::t('error_invalid_challenge'));
            }
            if (strtotime((string)$row->expires_at)<time()) {
                $this->challenges->markExpired((int)$row->id);
                $this->audit->log('otp_verify','failure',(int)$row->client_id,(string)$row->identity_hash,$ipHash,'expired',$sessionHash);
                return array('ok'=>false,'code'=>'OTP-VER-002','message'=>Lang::t('error_otp_expired'));
            }
            if ((int)$row->attempts >= (int)$row->max_attempts) {
                $this->challenges->markExpired((int)$row->id);
                return array('ok'=>false,'code'=>'OTP-VER-003','message'=>Lang::t('error_attempt_limit'));
            }

            $expectedLength=!empty($row->otp_length)?max(6,min(8,(int)$row->otp_length)):0;
            $normalizedOtp=Digits::normalizeOtp((string)$otp,$expectedLength>0?$expectedLength:4,$expectedLength>0?$expectedLength:8);
            if ($normalizedOtp==='' || !$this->hasher->verifyOtp((string)$row->otp_hash,$normalizedOtp)) {
                $attempts=$this->challenges->incrementAttempts((int)$row->id);
                if ($attempts >= (int)$row->max_attempts) { $this->challenges->markExpired((int)$row->id); }
                $this->audit->log('otp_verify','failure',(int)$row->client_id,(string)$row->identity_hash,$ipHash,'invalid_code',$sessionHash);
                return array('ok'=>false,'code'=>'OTP-VER-004','message'=>Lang::t('error_invalid_otp'));
            }
            if (!$this->challenges->claimForVerification((int)$row->id)) {
                return array('ok'=>false,'code'=>'OTP-VER-001','message'=>Lang::t('error_invalid_challenge'));
            }

            $clientId=(int)$row->client_id; $newlyRegistered=false;
            try {
                if (!empty($row->mobile_cipher)) {
                    $mobile=Phone::normalizeIranMobile($this->crypto->decrypt((string)$row->mobile_cipher));
                    if ($mobile==='') { throw new \RuntimeException('MOBILE_BINDING_INVALID'); }
                    $currentPhoneHash=$this->hasher->hash('phone',$mobile);
                    $legacyPhoneHash=SecurityHasher::legacySha256($mobile);
                    if (!hash_equals((string)$row->phone_hash,$currentPhoneHash) && !hash_equals((string)$row->phone_hash,$legacyPhoneHash)) {
                        throw new \RuntimeException('MOBILE_BINDING_INVALID');
                    }
                    $resolution=$this->resolver->resolve($mobile);
                    $resolved=isset($resolution['identity'])?$resolution['identity']:null;
                    $resolutionStatus=isset($resolution['status'])?(string)$resolution['status']:'configuration_error';
                    if ($clientId>0) {
                        if (!$resolved || (int)$resolved->clientId !== $clientId) { throw new \RuntimeException('ACCOUNT_MAPPING_CHANGED'); }
                    } elseif ($resolved) {
                        $clientId=(int)$resolved->clientId;
                    } elseif ($resolutionStatus==='not_found') {
                        if (!$this->consume('registration:global:hour',$this->settingInt('global_registration_hourly_limit',100,10,1000),3600)
                            || !$this->consume('registration:global:day',$this->settingInt('global_registration_daily_limit',500,50,5000),86400)) {
                            $this->audit->log('otp_registration','failure',null,(string)$row->identity_hash,$ipHash,'rate_limited',$sessionHash);
                            throw new \RuntimeException('REGISTRATION_RATE_LIMITED');
                        }
                        $clientId=$this->registration->registerVerifiedMobile($mobile,$ip);
                        $newlyRegistered=true;
                    } else {
                        throw new \RuntimeException('ACCOUNT_MAPPING_AMBIGUOUS');
                    }
                    if ((int)$row->client_id<=0 && !$this->challenges->assignClient((int)$row->id,$clientId)) {
                        throw new \RuntimeException('CHALLENGE_ASSIGN_FAILED');
                    }
                } elseif ($clientId<=0) {
                    throw new \RuntimeException('MOBILE_BINDING_MISSING');
                }

                $needsProfile=$newlyRegistered || $this->profiles->isPending($clientId);
                $url=$needsProfile
                    ? $this->auth->createRedirectUrl($clientId,'sso:custom_redirect','clientarea.php?action=details')
                    : $this->auth->createRedirectUrl($clientId);
                if (!$this->challenges->markVerified((int)$row->id)) { throw new \RuntimeException('CHALLENGE_FINALIZE_FAILED'); }
            } catch (\Exception $e) {
                $this->challenges->markFailed((int)$row->id);
                ModuleLogger::event('auth.otp.handoff_failed',array('client_id'=>$clientId),array('result'=>'failure','exception'=>get_class($e),'message'=>$e->getMessage()));
                $this->audit->log('otp_verify','failure',$clientId?:null,(string)$row->identity_hash,$ipHash,'handoff_error',$sessionHash);
                return array('ok'=>false,'code'=>'OTP-SSO-001','message'=>Lang::t('error_sso'));
            } catch (\Throwable $e) {
                $this->challenges->markFailed((int)$row->id);
                ModuleLogger::event('auth.otp.handoff_failed',array('client_id'=>$clientId),array('result'=>'failure','exception'=>get_class($e),'message'=>$e->getMessage()));
                return array('ok'=>false,'code'=>'OTP-SSO-001','message'=>Lang::t('error_sso'));
            }

            $this->audit->log('otp_verify','success',$clientId,(string)$row->identity_hash,$ipHash,$newlyRegistered?'registered_verified':'verified',$sessionHash);
            return array('ok'=>true,'message'=>Lang::t('success_verified'),'redirect'=>$url,'profile_required'=>$needsProfile?1:0);
        } finally {
            DatabaseLock::release($lock);
        }
    }

    /** @param string $bucket @param int $limit @param int $window @return bool */
    private function consume($bucket,$limit,$window)
    {
        $r=$this->limits->consume((string)$bucket,(int)$limit,(int)$window);
        return !empty($r['allowed']);
    }

    /** @param string $code @return array<string,mixed> */
    private function rateLimited($code='OTP-REQ-002')
    {
        return array('ok'=>false,'code'=>$code,'message'=>Lang::t('error_rate_limited'));
    }

    /** @param string $mobile @return array<string,mixed> */
    private function genericSentResponse($mobile)
    {
        return array('ok'=>true,'message'=>Lang::t('success_otp_sent'),'challenge'=>bin2hex(random_bytes(24)),'masked_mobile'=>Phone::mask($mobile),'resend_after'=>$this->settingInt('resend_cooldown_seconds',60,30,600),'otp_length'=>$this->settingInt('otp_length',6,6,8));
    }

    /** @param string $key @param int $default @param int $min @param int $max @return int */
    private function settingInt($key,$default,$min,$max)
    {
        $raw=(string)$this->settings->get($key,(string)$default);
        if (!preg_match('/^[0-9]+$/D',$raw)) { return (int)$default; }
        return min((int)$max,max((int)$min,(int)$raw));
    }

    /** @param array<string,string|int> $context @return array<string,string> */
    private function buildPatternParams(array $context)
    {
        $map=PatternVariables::decode($this->settings->get('pattern_variables_json','{"code":"{otp}"}'));
        if (!$map) { $map=array('code'=>'{otp}'); }
        $result=array(); foreach($map as $key=>$value){$result[(string)$key]=Template::render((string)$value,$context);} return $result;
    }

    /** @param string $detail @return string */
    private function sanitizeProviderDetail($detail)
    {
        $detail=preg_replace('/[0-9\x{06F0}-\x{06F9}\x{0660}-\x{0669}]{4,}/u','[number]',(string)$detail);
        $detail=preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',' ',(string)$detail);
        return substr((string)$detail,0,500);
    }
}
