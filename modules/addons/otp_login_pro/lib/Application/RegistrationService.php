<?php
namespace OtpLoginPro\WhmcsOtp\Application;

use OtpLoginPro\WhmcsOtp\Contracts\SettingsRepositoryInterface;
use OtpLoginPro\WhmcsOtp\Infrastructure\Persistence\ProfileRepository;
use OtpLoginPro\WhmcsOtp\Support\ModuleLogger;
use OtpLoginPro\WhmcsOtp\Support\Phone;

/**
 * Creates a minimal WHMCS client only after the mobile OTP has been verified.
 *
 * WHMCS AddClient still requires a unique email address and user password when
 * it creates the owner User. Temporary values are generated here and the new
 * client is marked for profile completion immediately after SSO.
 */
class RegistrationService
{
    /** @var SettingsRepositoryInterface */
    private $settings;
    /** @var ProfileRepository */
    private $profiles;

    /**
     * @param SettingsRepositoryInterface $settings Addon settings.
     * @param ProfileRepository $profiles Profile state repository.
     */
    public function __construct(SettingsRepositoryInterface $settings, ProfileRepository $profiles)
    {
        $this->settings = $settings;
        $this->profiles = $profiles;
    }

    /**
     * Register one verified mobile number as a new WHMCS client.
     *
     * @param string $mobile Canonical Iranian E.164 mobile.
     * @param string $ip Originating client IP.
     * @return int Newly-created client ID.
     * @throws \RuntimeException When WHMCS rejects the registration.
     */
    public function registerVerifiedMobile($mobile, $ip)
    {
        $mobile = Phone::normalizeIranMobile($mobile);
        if ($mobile === '') {
            throw new \RuntimeException('Verified mobile is invalid.');
        }

        $mobileHash = hash('sha256', $mobile);
        $placeholderEmail = 'otp-' . substr($mobileHash, 0, 24) . '-' . bin2hex(random_bytes(3)) . '@otp.invalid';
        $password = bin2hex(random_bytes(20)) . 'Aa1!';

        $postData = array(
            'firstname'=>'OTP',
            'lastname'=>'User',
            'email'=>$placeholderEmail,
            'phonenumber'=>$mobile,
            'password2'=>$password,
            'clientip'=>(string) $ip,
            'noemail'=>true,
            'skipvalidation'=>true,
            'notes'=>'Created by SMS OTP Login Pro after successful mobile verification. Profile completion required.',
        );

        if ($this->settings->get('mobile_source', 'client_phone') === 'custom_field') {
            $fieldId = (int) $this->settings->get('mobile_field_id', '0');
            if ($fieldId > 0) {
                $postData['customfields'] = base64_encode(serialize(array($fieldId=>$mobile)));
            }
        }

        ModuleLogger::event('auth.registration.request', array(
            'mobile'=>Phone::mask($mobile),
            'mobile_source'=>$this->settings->get('mobile_source', 'client_phone'),
            'skipvalidation'=>'1',
            'noemail'=>'1',
        ), array('result'=>'attempt'));

        try {
            $result = localAPI('AddClient', $postData);
        } catch (\Exception $e) {
            ModuleLogger::event('auth.registration.exception', array(
                'mobile'=>Phone::mask($mobile),
            ), array(
                'result'=>'exception',
                'message'=>$e->getMessage(),
            ));
            throw new \RuntimeException('WHMCS client registration failed: ' . $e->getMessage(), 0, $e);
        } catch (\Throwable $e) {
            ModuleLogger::event('auth.registration.exception', array(
                'mobile'=>Phone::mask($mobile),
            ), array(
                'result'=>'throwable',
                'message'=>$e->getMessage(),
            ));
            throw new \RuntimeException('WHMCS client registration failed: ' . $e->getMessage(), 0, $e);
        }

        ModuleLogger::event('auth.registration.response', array(
            'mobile'=>Phone::mask($mobile),
        ), is_array($result) ? $result : array('result'=>'invalid_response'));

        if (!is_array($result) || (string) (isset($result['result']) ? $result['result'] : '') !== 'success' || empty($result['clientid'])) {
            $message = is_array($result) && !empty($result['message']) ? (string) $result['message'] : 'Unknown AddClient error.';
            throw new \RuntimeException('WHMCS client registration failed: ' . $message);
        }

        $clientId = (int) $result['clientid'];
        $this->profiles->markPending($clientId, $mobileHash, $placeholderEmail);

        if (function_exists('logActivity')) {
            try {
                logActivity('SMS OTP Login Pro: Client ID ' . $clientId . ' auto-created after verified mobile OTP; profile completion is pending.', $clientId);
            } catch (\Exception $e) {
                // Audit logging must never interrupt registration.
            } catch (\Throwable $e) {
                // Audit logging must never interrupt registration.
            }
        }

        return $clientId;
    }
}
