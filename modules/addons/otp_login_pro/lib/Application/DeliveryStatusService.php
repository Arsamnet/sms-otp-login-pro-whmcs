<?php
namespace OtpLoginPro\WhmcsOtp\Application;

if (!defined('WHMCS')) {
    http_response_code(403);
    exit;
}

use OtpLoginPro\WhmcsOtp\Contracts\DeliveryStatusProviderInterface;
use OtpLoginPro\WhmcsOtp\Domain\DeliveryStatusResult;
use OtpLoginPro\WhmcsOtp\Infrastructure\Persistence\MessageRepository;
use OtpLoginPro\WhmcsOtp\Infrastructure\Sms\SmsProviderFactory;
use OtpLoginPro\WhmcsOtp\Support\ModuleLogger;

/**
 * Coordinates delivery-status lookups and persists the latest safe snapshot.
 */
final class DeliveryStatusService
{
    /** @var SmsProviderFactory */ private $providers;
    /** @var MessageRepository */ private $messages;

    /**
     * @param SmsProviderFactory $providers Provider factory.
     * @param MessageRepository $messages Message archive repository.
     */
    public function __construct(SmsProviderFactory $providers, MessageRepository $messages)
    {
        $this->providers = $providers;
        $this->messages = $messages;
    }

    /**
     * Refresh one archived message delivery status.
     *
     * The archived provider key is used to select its own scoped credential,
     * allowing historical messages to be checked even after the active gateway
     * changes without cross-provider credential reuse.
     *
     * @param int $messageId Local archive row ID.
     * @return DeliveryStatusResult
     */
    public function refresh($messageId)
    {
        $row = $this->messages->find((int) $messageId);
        if (!$row) {
            return new DeliveryStatusResult(false, 'unknown', '', 'message_not_found');
        }
        if (trim((string) $row->provider_message_id) === '') {
            return new DeliveryStatusResult(false, 'unavailable', '', 'message_id_unavailable');
        }
        try {
            $provider = $this->providers->makeFor((string) $row->provider);
            if (!($provider instanceof DeliveryStatusProviderInterface)) {
                return new DeliveryStatusResult(false, 'unsupported', '', 'delivery_status_unsupported');
            }
            $result = $provider->getDeliveryStatus((string) $row->provider_message_id);
        } catch (\Exception $e) {
            ModuleLogger::event('provider.exception', array(
                'provider' => (string) $row->provider,
                'operation' => 'delivery_status',
                'provider_message_id' => (string) $row->provider_message_id,
            ), array('exception_class'=>get_class($e),'message'=>$e->getMessage()));
            $result = new DeliveryStatusResult(false, 'unknown', '', 'provider_exception');
        }

        $this->messages->updateDeliveryStatus((int) $messageId, $result);
        return $result;
    }
}
