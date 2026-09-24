<?php
namespace OtpLoginPro\WhmcsOtp\Support;

if (!defined('WHMCS')) {
    http_response_code(403);
    exit;
}

use OtpLoginPro\WhmcsOtp\Application\AuthService;
use OtpLoginPro\WhmcsOtp\Application\BalanceService;
use OtpLoginPro\WhmcsOtp\Application\ClientResolver;
use OtpLoginPro\WhmcsOtp\Application\DeliveryStatusService;
use OtpLoginPro\WhmcsOtp\Application\OtpService;
use OtpLoginPro\WhmcsOtp\Application\RegistrationService;
use OtpLoginPro\WhmcsOtp\Application\SupportMailer;
use OtpLoginPro\WhmcsOtp\Application\SupportStorage;
use OtpLoginPro\WhmcsOtp\Application\SupportDiagnostics;
use OtpLoginPro\WhmcsOtp\Application\UpdateManager;
use OtpLoginPro\WhmcsOtp\Application\ProfileCompletionService;
use OtpLoginPro\WhmcsOtp\Infrastructure\Http\HttpClient;
use OtpLoginPro\WhmcsOtp\Infrastructure\Persistence\AuditRepository;
use OtpLoginPro\WhmcsOtp\Infrastructure\Persistence\ChallengeRepository;
use OtpLoginPro\WhmcsOtp\Infrastructure\Persistence\MessageRepository;
use OtpLoginPro\WhmcsOtp\Infrastructure\Persistence\ProfileRepository;
use OtpLoginPro\WhmcsOtp\Infrastructure\Persistence\RateLimiterRepository;
use OtpLoginPro\WhmcsOtp\Infrastructure\Persistence\SettingsRepository;
use OtpLoginPro\WhmcsOtp\Infrastructure\Persistence\SupportRequestRepository;
use OtpLoginPro\WhmcsOtp\Infrastructure\Sms\SmsProviderFactory;

/**
 * Small composition root that centralizes dependency construction.
 */
final class Container
{
    /** @var SettingsRepository|null */ private static $settings;

    /** @return SettingsRepository */
    public static function settings()
    {
        if (!self::$settings) {
            self::$settings = new SettingsRepository(new Crypto());
        }
        return self::$settings;
    }

    /** @return AuditRepository */
    public static function audit() { return new AuditRepository(); }

    /** @return MessageRepository */
    public static function messages() { return new MessageRepository(); }

    /** @return RateLimiterRepository */
    public static function rateLimits() { return new RateLimiterRepository(); }

    /** @return SmsProviderFactory */
    public static function providers()
    {
        return new SmsProviderFactory(self::settings(), new HttpClient());
    }

    /** @return BalanceService */
    public static function balance()
    {
        return new BalanceService(self::providers(), self::settings());
    }

    /** @return DeliveryStatusService */
    public static function deliveryStatus()
    {
        return new DeliveryStatusService(self::providers(), new MessageRepository());
    }

    /** @return ProfileRepository */
    public static function profiles() { return new ProfileRepository(); }

    /** @return SupportMailer */
    public static function supportMailer() { return new SupportMailer(); }

    /** @return SupportRequestRepository */
    public static function supportRequests() { return new SupportRequestRepository(); }

    /** @return SupportStorage */
    public static function supportStorage() { return new SupportStorage(); }

    /** @return SupportDiagnostics */
    public static function supportDiagnostics() { return new SupportDiagnostics(); }

    /** @return UpdateManager */
    public static function updater() { return new UpdateManager(); }

    /** @return ProfileCompletionService */
    public static function profileCompletion()
    {
        return new ProfileCompletionService(new ProfileRepository());
    }

    /** @return OtpService */
    public static function otp()
    {
        $settings = self::settings();
        return new OtpService(
            $settings,
            new ClientResolver($settings),
            new ChallengeRepository(),
            new AuditRepository(),
            new MessageRepository(),
            self::providers(),
            new AuthService(),
            new RegistrationService($settings, new ProfileRepository()),
            new ProfileRepository(),
            new Crypto(),
            new SecurityHasher($settings),
            new RateLimiterRepository()
        );
    }
}
