<?php
namespace OtpLoginPro\WhmcsOtp\Application;

if (!defined('WHMCS')) {
    http_response_code(403);
    exit;
}

use OtpLoginPro\WhmcsOtp\Infrastructure\Persistence\ProfileRepository;
use OtpLoginPro\WhmcsOtp\Support\ModuleLogger;

/**
 * Finalizes automatically-created client profiles after a successful edit.
 */
class ProfileCompletionService
{
    /** @var ProfileRepository */
    private $profiles;

    /** @param ProfileRepository $profiles Profile repository. */
    public function __construct(ProfileRepository $profiles)
    {
        $this->profiles = $profiles;
    }

    /**
     * Handle WHMCS ClientEdit hook payload for pending OTP registrations.
     *
     * A profile is considered complete once first name, last name, and a real
     * (non-placeholder) email are saved successfully by WHMCS. The owner User
     * is then synchronized so the normal email/password recovery path works.
     *
     * @param array<string,mixed> $vars ClientEdit hook variables.
     * @return void
     */
    public function handleClientEdit(array $vars)
    {
        $clientId = isset($vars['userid']) ? (int) $vars['userid'] : 0;
        if ($clientId <= 0 || !$this->profiles->isPending($clientId)) {
            return;
        }

        $firstName = trim(isset($vars['firstname']) ? (string) $vars['firstname'] : '');
        $lastName = trim(isset($vars['lastname']) ? (string) $vars['lastname'] : '');
        $email = trim(isset($vars['email']) ? (string) $vars['email'] : '');

        $hasRealName = $this->isRealName($firstName, $lastName);
        if (!$hasRealName || !$this->isRealEmail($email)) {
            ModuleLogger::event('auth.profile_completion.pending', array(
                'client_id'=>$clientId,
            ), array(
                'result'=>'incomplete',
                'has_firstname'=>$firstName !== '' ? '1' : '0',
                'has_lastname'=>$lastName !== '' ? '1' : '0',
                'has_real_name'=>$hasRealName ? '1' : '0',
                'has_real_email'=>$this->isRealEmail($email) ? '1' : '0',
            ));
            return;
        }

        $this->syncOwnerUser($clientId, $firstName, $lastName, $email);
        $this->profiles->markCompleted($clientId);

        // Keep the existing authenticated WHMCS session and hand the next
        // profile-page render back to the client dashboard. No new OTP is
        // required after a successful profile completion.
        if (isset($_SESSION) && is_array($_SESSION)) {
            $_SESSION['otp_login_pro_profile_completed_redirect'] = array(
                'client_id'=>$clientId,
                'created_at'=>time(),
            );
        }

        ModuleLogger::event('auth.profile_completion.completed', array(
            'client_id'=>$clientId,
        ), array('result'=>'success','redirect'=>'clientarea.php'));
    }

    /**
     * Determine whether the temporary registration names were replaced.
     *
     * @param string $firstName First name.
     * @param string $lastName Last name.
     * @return bool
     */
    private function isRealName($firstName, $lastName)
    {
        if ($firstName === '' || $lastName === '') {
            return false;
        }

        return !(strcasecmp($firstName, 'OTP') === 0 && strcasecmp($lastName, 'User') === 0);
    }

    /** @param string $email Email address. @return bool */
    private function isRealEmail($email)
    {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        return stripos($email, '@otp.invalid') === false;
    }

    /**
     * Synchronize the WHMCS owner User with completed client identity fields.
     *
     * @param int $clientId Client ID.
     * @param string $firstName First name.
     * @param string $lastName Last name.
     * @param string $email Email.
     * @return void
     */
    private function syncOwnerUser($clientId, $firstName, $lastName, $email)
    {
        if (!class_exists('\\WHMCS\\User\\Client')) {
            return;
        }

        try {
            $client = \WHMCS\User\Client::find((int) $clientId);
            if (!$client || !method_exists($client, 'owner')) {
                return;
            }
            $owner = $client->owner();
            if (!$owner || empty($owner->id)) {
                return;
            }

            $result = localAPI('UpdateUser', array(
                'user_id'=>(int) $owner->id,
                'firstname'=>$firstName,
                'lastname'=>$lastName,
                'email'=>$email,
            ));

            ModuleLogger::event('auth.profile_completion.user_sync', array(
                'client_id'=>(int) $clientId,
                'user_id'=>(int) $owner->id,
            ), is_array($result) ? $result : array('result'=>'invalid_response'));
        } catch (\Exception $e) {
            ModuleLogger::event('auth.profile_completion.user_sync', array(
                'client_id'=>(int) $clientId,
            ), array('result'=>'warning','message'=>$e->getMessage()));
        } catch (\Throwable $e) {
            ModuleLogger::event('auth.profile_completion.user_sync', array(
                'client_id'=>(int) $clientId,
            ), array('result'=>'warning','message'=>$e->getMessage()));
        }
    }
}
