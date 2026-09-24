<?php
namespace OtpLoginPro\WhmcsOtp\Application;

use OtpLoginPro\WhmcsOtp\Contracts\SettingsRepositoryInterface;
use OtpLoginPro\WhmcsOtp\Domain\SmsMessage;
use OtpLoginPro\WhmcsOtp\Infrastructure\Persistence\AuditRepository;
use OtpLoginPro\WhmcsOtp\Infrastructure\Persistence\ChallengeRepository;
use OtpLoginPro\WhmcsOtp\Infrastructure\Persistence\MessageRepository;
use OtpLoginPro\WhmcsOtp\Infrastructure\Persistence\ProfileRepository;
use OtpLoginPro\WhmcsOtp\Infrastructure\Sms\SmsProviderFactory;
use OtpLoginPro\WhmcsOtp\Support\Lang;
use OtpLoginPro\WhmcsOtp\Support\ModuleLogger;
use OtpLoginPro\WhmcsOtp\Support\Phone;
use OtpLoginPro\WhmcsOtp\Support\PatternVariables;
use OtpLoginPro\WhmcsOtp\Support\Template;
use OtpLoginPro\WhmcsOtp\Support\Crypto;

/**
 * Core OTP use-cases: mobile lookup, request, rate-limit, verify and audit.
 */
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

    /**
     * @param SettingsRepositoryInterface $settings Settings.
     * @param ClientResolver $resolver Client resolver.
     * @param ChallengeRepository $challenges Challenge repository.
     * @param AuditRepository $audit Audit log.
     * @param MessageRepository $messages SMS archive.
     * @param SmsProviderFactory $providers Provider factory.
     * @param AuthService $auth SSO service.
     * @param RegistrationService $registration Verified-mobile registration service.
     * @param ProfileRepository $profiles Profile completion state.
     * @param Crypto $crypto WHMCS encryption wrapper.
     */
    public function __construct($settings, ClientResolver $resolver, ChallengeRepository $challenges, AuditRepository $audit, MessageRepository $messages, SmsProviderFactory $providers, AuthService $auth, RegistrationService $registration, ProfileRepository $profiles, Crypto $crypto)
    {
        $this->settings = $settings;
        $this->resolver = $resolver;
        $this->challenges = $challenges;
        $this->audit = $audit;
        $this->messages = $messages;
        $this->providers = $providers;
        $this->auth = $auth;
        $this->registration = $registration;
        $this->profiles = $profiles;
        $this->crypto = $crypto;
    }

    /**
     * Request a new OTP using the mobile number as the login identifier.
     *
     * @param string $submittedMobile Mobile entered by the user.
     * @param string $ip Request IP.
     * @return array<string,mixed>
     */
    public function request($submittedMobile, $ip)
    {
        if ($this->settings->get('enabled', '0') !== '1') {
            return array('ok'=>false,'code'=>'OTP-AUTH-001','message'=>Lang::t('error_otp_disabled'));
        }

        $mobile = Phone::normalizeIranMobile($submittedMobile);
        $ipHash = hash('sha256', (string) $ip);
        if ($mobile === '') {
            $this->audit->log('otp_request','failure',null,'',$ipHash,'invalid_mobile');
            return array('ok'=>false,'code'=>'OTP-REQ-001','message'=>Lang::t('error_invalid_mobile'));
        }

        $identityHash = hash('sha256', $mobile);
        $since = date('Y-m-d H:i:s', time() - 3600);
        $identityLimit = max(1, (int) $this->settings->get('hourly_identity_limit', '5'));
        $ipLimit = max(1, (int) $this->settings->get('hourly_ip_limit', '20'));
        if ($this->audit->countRequestsSince('identity_hash',$identityHash,$since) >= $identityLimit || $this->audit->countRequestsSince('ip_hash',$ipHash,$since) >= $ipLimit) {
            $this->audit->log('otp_request','failure',null,$identityHash,$ipHash,'rate_limited');
            return array('ok'=>false,'code'=>'OTP-REQ-002','message'=>Lang::t('error_rate_limited'));
        }

        $latest = $this->challenges->latestForIdentity($identityHash);
        if ($latest && strtotime($latest->resend_available_at) > time()) {
            $wait = max(1, strtotime($latest->resend_available_at) - time());
            return array('ok'=>false,'code'=>'OTP-REQ-003','message'=>Lang::t('error_wait_resend'),'resend_after'=>$wait);
        }

        $resolution = $this->resolver->resolve($mobile);
        $identity = isset($resolution['identity']) ? $resolution['identity'] : null;
        $status = isset($resolution['status']) ? (string) $resolution['status'] : 'not_found';
        if (!$identity && $status === 'not_found') {
            // Do not create the WHMCS account yet. Ownership of the mobile is
            // first proven by the OTP; registration happens only in verify().
            $identity = new \OtpLoginPro\WhmcsOtp\Domain\ClientIdentity(0, $mobile, '', '');
            ModuleLogger::event('auth.otp.mobile_lookup', array(
                'mobile'=>$mobile,
            ), array(
                'result'=>'not_found_registration_pending',
            ), array('mobile'=>$mobile));
        } elseif (!$identity) {
            $this->audit->log('otp_request','failure',null,$identityHash,$ipHash,'mobile_' . $status);
            ModuleLogger::event('auth.otp.mobile_lookup', array(
                'mobile'=>$mobile,
            ), array(
                'result'=>$status,
            ), array('mobile'=>$mobile));
            return array('ok'=>false,'code'=>$status === 'ambiguous' ? 'OTP-REQ-004' : 'OTP-REQ-005','message'=>Lang::t('error_identity_not_found'));
        } else {
            ModuleLogger::event('auth.otp.mobile_lookup', array(
                'client_id'=>$identity->clientId,
                'mobile'=>$identity->mobile,
            ), array('result'=>'found'), array('mobile'=>$identity->mobile));
        }

        $length = min(8, max(4, (int) $this->settings->get('otp_length', '6')));
        $min = (int) pow(10, $length - 1);
        $max = (int) pow(10, $length) - 1;
        $otp = (string) random_int($min, $max);
        $context = array(
            'otp'=>$otp,
            'mobile'=>Phone::mask($identity->mobile),
            'client_id'=>$identity->clientId,
            'firstname'=>$identity->firstName,
            'lastname'=>$identity->lastName,
        );
        $mode = $this->settings->get('sms_mode','pattern');
        $patternParams = $this->buildPatternParams($context);
        $textTemplate = (string) $this->settings->get('text_message','');
        if ($textTemplate === '') { $textTemplate = Lang::t('default_sms_text'); }
        $text = Template::render($textTemplate, $context);
        $message = new SmsMessage(
            $identity->mobile,
            $mode,
            $text,
            $this->settings->get('pattern_id',''),
            $patternParams,
            $this->settings->get('sender',''),
            $otp
        );

        try {
            $provider = $this->providers->make();
            $result = $provider->send($message);
            $providerKey = $provider->key();
        } catch (\Exception $e) {
            $result = null;
            $providerKey = (string) $this->settings->get('provider', '');
            ModuleLogger::event('provider.exception', array(
                'provider'=>$providerKey,
                'operation'=>'otp_send',
                'client_id'=>$identity->clientId,
                'mobile'=>$identity->mobile,
            ), array(
                'exception_class'=>get_class($e),
                'message'=>$e->getMessage(),
            ), array(
                'otp'=>$otp,
                'mobile'=>$identity->mobile,
            ));
            $this->audit->log('otp_request','failure',$identity->clientId,$identityHash,$ipHash,'provider_exception');
            $this->messages->log(array(
                'client_id'=>$identity->clientId,
                'mobile_masked'=>Phone::mask($identity->mobile),
                'provider'=>$providerKey,
                'mode'=>$mode,
                'purpose'=>'otp',
                'status'=>'failure',
                'pattern_id'=>$mode === 'pattern' ? $this->settings->get('pattern_id','') : '',
                'detail'=>'provider_exception',
            ));
            return array('ok'=>false,'code'=>'OTP-SMS-001','message'=>Lang::t('error_sms_send'));
        }

        $this->messages->log(array(
            'client_id'=>$identity->clientId,
            'mobile_masked'=>Phone::mask($identity->mobile),
            'provider'=>$providerKey,
            'mode'=>$mode,
            'purpose'=>'otp',
            'status'=>$result->success ? 'success' : 'failure',
            'pattern_id'=>$mode === 'pattern' ? $this->settings->get('pattern_id','') : '',
            'provider_message_id'=>$result->providerMessageId,
            'detail'=>$this->sanitizeProviderDetail($result->message),
        ));

        if (!$result->success) {
            $this->audit->log('otp_request','failure',$identity->clientId,$identityHash,$ipHash,'provider_error');
            return array('ok'=>false,'code'=>'OTP-SMS-002','message'=>Lang::t('error_sms_send'));
        }

        $token = bin2hex(random_bytes(24));
        $ttl = min(600, max(60, (int) $this->settings->get('otp_ttl_seconds','180')));
        $cooldown = min(600, max(15, (int) $this->settings->get('resend_cooldown_seconds','60')));
        $maxAttempts = min(10, max(2, (int) $this->settings->get('max_verify_attempts','5')));
        $this->challenges->create(array(
            'challenge_token'=>hash('sha256',$token),
            'client_id'=>$identity->clientId,
            'identity_hash'=>$identityHash,
            'phone_hash'=>hash('sha256',$identity->mobile),
            'mobile_cipher'=>$identity->clientId <= 0 ? $this->crypto->encrypt($identity->mobile) : null,
            'otp_hash'=>password_hash($otp,PASSWORD_DEFAULT),
            'expires_at'=>date('Y-m-d H:i:s',time()+$ttl),
            'resend_available_at'=>date('Y-m-d H:i:s',time()+$cooldown),
            'attempts'=>0,
            'max_attempts'=>$maxAttempts,
            'status'=>'pending',
            'ip_hash'=>$ipHash,
            'provider'=>$providerKey,
            'provider_message_id'=>$result->providerMessageId,
            'created_at'=>date('Y-m-d H:i:s'),
            'verified_at'=>null,
        ));
        $this->audit->log('otp_request','success',$identity->clientId,$identityHash,$ipHash,'sent');
        if (random_int(1,20) === 1) {
            $this->challenges->cleanup(date('Y-m-d H:i:s', time()-2592000));
        }

        return array(
            'ok'=>true,
            'message'=>Lang::t('success_otp_sent'),
            'challenge'=>$token,
            'masked_mobile'=>Phone::mask($identity->mobile),
            'resend_after'=>$cooldown,
            'otp_length'=>$length,
        );
    }

    /**
     * Verify an OTP challenge and create a WHMCS SSO URL.
     *
     * @param string $challengeToken Public challenge token.
     * @param string $otp Submitted OTP.
     * @param string $ip Request IP.
     * @return array<string,mixed>
     */
    public function verify($challengeToken, $otp, $ip)
    {
        $row = $this->challenges->findActiveByToken($challengeToken);
        $ipHash = hash('sha256',(string)$ip);
        if (!$row) {
            return array('ok'=>false,'code'=>'OTP-VER-001','message'=>Lang::t('error_invalid_challenge'));
        }
        if (strtotime($row->expires_at) < time()) {
            $this->challenges->markExpired((int)$row->id);
            $this->audit->log('otp_verify','failure',(int)$row->client_id,$row->identity_hash,$ipHash,'expired');
            return array('ok'=>false,'code'=>'OTP-VER-002','message'=>Lang::t('error_otp_expired'));
        }
        if ((int)$row->attempts >= (int)$row->max_attempts) {
            $this->challenges->markExpired((int)$row->id);
            return array('ok'=>false,'code'=>'OTP-VER-003','message'=>Lang::t('error_attempt_limit'));
        }
        $otp = preg_replace('/\D+/','',\OtpLoginPro\WhmcsOtp\Support\Digits::toEnglish((string)$otp));
        if (!password_verify($otp,(string)$row->otp_hash)) {
            $this->challenges->incrementAttempts((int)$row->id);
            $this->audit->log('otp_verify','failure',(int)$row->client_id,$row->identity_hash,$ipHash,'invalid_code');
            return array('ok'=>false,'code'=>'OTP-VER-004','message'=>Lang::t('error_invalid_otp'));
        }

        $clientId = (int) $row->client_id;
        $newlyRegistered = false;

        if ($clientId <= 0) {
            try {
                $mobile = !empty($row->mobile_cipher) ? $this->crypto->decrypt((string) $row->mobile_cipher) : '';
                $mobile = Phone::normalizeIranMobile($mobile);
                if ($mobile === '' || !hash_equals((string) $row->phone_hash, hash('sha256', $mobile))) {
                    throw new \RuntimeException('Challenge mobile binding is invalid.');
                }

                // Re-resolve immediately before registration to avoid creating
                // a duplicate account when another request registered the same
                // mobile while this OTP challenge was pending.
                $resolution = $this->resolver->resolve($mobile);
                $resolvedIdentity = isset($resolution['identity']) ? $resolution['identity'] : null;
                if ($resolvedIdentity) {
                    $clientId = (int) $resolvedIdentity->clientId;
                } elseif ((isset($resolution['status']) ? (string) $resolution['status'] : '') === 'not_found') {
                    $clientId = $this->registration->registerVerifiedMobile($mobile, $ip);
                    $newlyRegistered = true;
                } else {
                    throw new \RuntimeException('Mobile resolution became ambiguous during registration.');
                }

                $this->challenges->assignClient((int) $row->id, $clientId);
            } catch (\Exception $e) {
                ModuleLogger::event('auth.registration.failed', array(
                    'challenge_id'=>(int) $row->id,
                ), array(
                    'result'=>'failure',
                    'message'=>$e->getMessage(),
                ));
                $this->audit->log('otp_verify','failure',null,$row->identity_hash,$ipHash,'registration_error');
                return array('ok'=>false,'code'=>'OTP-REG-001','message'=>Lang::t('error_registration'));
            } catch (\Throwable $e) {
                ModuleLogger::event('auth.registration.failed', array(
                    'challenge_id'=>(int) $row->id,
                ), array(
                    'result'=>'failure',
                    'message'=>$e->getMessage(),
                ));
                $this->audit->log('otp_verify','failure',null,$row->identity_hash,$ipHash,'registration_error');
                return array('ok'=>false,'code'=>'OTP-REG-001','message'=>Lang::t('error_registration'));
            }
        }

        $this->challenges->markVerified((int)$row->id);
        $needsProfile = $newlyRegistered || $this->profiles->isPending($clientId);
        try {
            $url = $needsProfile
                ? $this->auth->createRedirectUrl($clientId, 'sso:custom_redirect', 'clientarea.php?action=details')
                : $this->auth->createRedirectUrl($clientId);
        } catch (\Exception $e) {
            ModuleLogger::event('auth.otp_handoff_failed', array(
                'client_id'=>$clientId,
                'challenge_id'=>(int)$row->id,
            ), array(
                'result'=>'failure',
                'exception'=>get_class($e),
                'message'=>$e->getMessage(),
            ));
            $this->audit->log('otp_verify','failure',$clientId,$row->identity_hash,$ipHash,'sso_error');
            return array('ok'=>false,'code'=>'OTP-SSO-001','message'=>Lang::t('error_sso'));
        } catch (\Throwable $e) {
            ModuleLogger::event('auth.otp_handoff_failed', array(
                'client_id'=>$clientId,
                'challenge_id'=>(int)$row->id,
            ), array(
                'result'=>'failure',
                'exception'=>get_class($e),
                'message'=>$e->getMessage(),
            ));
            $this->audit->log('otp_verify','failure',$clientId,$row->identity_hash,$ipHash,'sso_error');
            return array('ok'=>false,'code'=>'OTP-SSO-001','message'=>Lang::t('error_sso'));
        }
        $this->audit->log('otp_verify','success',$clientId,$row->identity_hash,$ipHash,$newlyRegistered ? 'registered_verified' : 'verified');
        return array('ok'=>true,'message'=>Lang::t('success_verified'),'redirect'=>$url,'profile_required'=>$needsProfile ? 1 : 0);
    }

    /**
     * Convert JSON pattern variable mapping into rendered variables.
     *
     * @param array<string,string|int> $context Replacement context.
     * @return array<string,string>
     */
    private function buildPatternParams(array $context)
    {
        $json = $this->settings->get('pattern_variables_json','{"code":"{otp}"}');
        $map = PatternVariables::decode($json);
        if (!$map) {
            $map = array('code'=>'{otp}');
        }
        $result = array();
        foreach ($map as $key=>$value) {
            $result[(string)$key] = Template::render((string)$value,$context);
        }
        return $result;
    }

    /**
     * Keep provider detail useful while avoiding accidental secret/value storage.
     *
     * @param string $detail Provider response detail.
     * @return string
     */
    private function sanitizeProviderDetail($detail)
    {
        $detail = preg_replace('/[0-9\x{06F0}-\x{06F9}\x{0660}-\x{0669}]{4,}/u', '[number]', (string) $detail);
        return substr((string) $detail, 0, 500);
    }
}
