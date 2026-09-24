<?php
namespace OtpLoginPro\WhmcsOtp\Application;

use OtpLoginPro\WhmcsOtp\Support\ModuleLogger;

/**
 * Creates official WHMCS one-time SSO links after OTP verification.
 *
 * The WHMCS CreateSsoToken API uses the Client Area homepage when the
 * destination parameter is omitted. The addon deliberately relies on that
 * documented default instead of sending a non-existent `clientarea:home`
 * destination scope.
 */
class AuthService
{
    /**
     * Create a client-area SSO redirect URL.
     *
     * @param int $clientId WHMCS client ID.
     * @param string|null $destination Optional WHMCS SSO destination.
     * @param string|null $redirectPath Relative redirect path for sso:custom_redirect.
     * @return string
     * @throws \RuntimeException When SSO cannot be provisioned.
     */
    public function createRedirectUrl($clientId, $destination = null, $redirectPath = null)
    {
        $clientId = (int) $clientId;
        if ($clientId <= 0) {
            ModuleLogger::event(
                'auth.sso.validation',
                array('client_id' => $clientId),
                array('result' => 'error', 'message' => 'Invalid client ID')
            );
            throw new \RuntimeException('WHMCS SSO token creation failed: Invalid client ID.');
        }

        $clientContext = $this->resolveClientContext($clientId);
        $postData = array('client_id' => $clientId);

        if ($destination !== null && $destination !== '') {
            $postData['destination'] = (string) $destination;
            if ($destination === 'sso:custom_redirect' && $redirectPath !== null && $redirectPath !== '') {
                $postData['sso_redirect_path'] = ltrim((string) $redirectPath, '/');
            }
        }

        // WHMCS 8+ separates Users from Client Accounts. Supplying the owner
        // explicitly avoids ambiguity when an account has multiple users.
        if (!empty($clientContext['owner_user_id'])) {
            $postData['user_id'] = (int) $clientContext['owner_user_id'];
        }

        $requestLog = array(
            'command' => 'CreateSsoToken',
            'client_id' => $clientId,
            'user_id' => isset($postData['user_id']) ? (int) $postData['user_id'] : null,
            'destination' => isset($postData['destination']) ? $postData['destination'] : '(WHMCS default Client Area home)',
            'sso_redirect_path' => isset($postData['sso_redirect_path']) ? $postData['sso_redirect_path'] : null,
            'client_status' => isset($clientContext['status']) ? $clientContext['status'] : null,
            'allow_sso' => array_key_exists('allow_sso', $clientContext) ? $clientContext['allow_sso'] : null,
        );

        ModuleLogger::event(
            'auth.sso.request',
            $requestLog,
            array('result' => 'attempt')
        );

        try {
            // Existing clients omit destination and use the WHMCS Client Area home.
            // Newly-created clients can explicitly use sso:custom_redirect to
            // reach the native account-details page for profile completion.
            $result = localAPI('CreateSsoToken', $postData);
        } catch (\Exception $e) {
            $this->logFailure($requestLog, array('result' => 'exception', 'message' => $e->getMessage()));
            throw new \RuntimeException('WHMCS SSO token creation failed: ' . $e->getMessage(), 0, $e);
        } catch (\Throwable $e) {
            $this->logFailure($requestLog, array('result' => 'throwable', 'message' => $e->getMessage()));
            throw new \RuntimeException('WHMCS SSO token creation failed: ' . $e->getMessage(), 0, $e);
        }

        $secrets = array();
        if (is_array($result) && !empty($result['access_token'])) {
            $secrets['sso_token'] = (string) $result['access_token'];
        }

        if (!is_array($result)
            || !isset($result['result'])
            || (string) $result['result'] !== 'success'
            || empty($result['redirect_url'])) {
            $message = is_array($result) && !empty($result['message'])
                ? (string) $result['message']
                : 'Unknown SSO error.';

            ModuleLogger::event('auth.sso.response', $requestLog, is_array($result) ? $result : array(
                'result' => 'invalid_response',
                'response_type' => gettype($result),
            ), $secrets);
            $this->logActivityFailure($clientId, $message);

            throw new \RuntimeException('WHMCS SSO token creation failed: ' . $message);
        }

        ModuleLogger::event('auth.sso.response', $requestLog, $result, $secrets);

        return (string) $result['redirect_url'];
    }

    /**
     * Resolve safe account context and, on WHMCS 8+, the account owner User ID.
     *
     * This method intentionally fails soft so older WHMCS versions can still
     * rely on CreateSsoToken's documented client_id-only behavior.
     *
     * @param int $clientId WHMCS client ID.
     * @return array<string,mixed>
     */
    private function resolveClientContext($clientId)
    {
        $context = array(
            'owner_user_id' => null,
            'status' => null,
        );

        if (!class_exists('\\WHMCS\\User\\Client')) {
            return $context;
        }

        try {
            $client = \WHMCS\User\Client::find((int) $clientId);
            if (!$client) {
                return $context;
            }

            if (isset($client->status)) {
                $context['status'] = (string) $client->status;
            }

            // hasSingleSignOnPermission() exists on supported WHMCS Client
            // models. It is diagnostic only; this addon never overrides a
            // customer's SSO security preference.
            if (method_exists($client, 'hasSingleSignOnPermission')) {
                try {
                    $context['allow_sso'] = (bool) $client->hasSingleSignOnPermission();
                } catch (\Exception $e) {
                    // Diagnostics are best effort only.
                } catch (\Throwable $e) {
                    // Diagnostics are best effort only.
                }
            }

            if (method_exists($client, 'owner')) {
                $owner = $client->owner();
                if ($owner && isset($owner->id)) {
                    $context['owner_user_id'] = (int) $owner->id;
                }
            }
        } catch (\Exception $e) {
            ModuleLogger::event(
                'auth.client_context',
                array('client_id' => (int) $clientId),
                array('result' => 'warning', 'message' => $e->getMessage())
            );
        } catch (\Throwable $e) {
            ModuleLogger::event(
                'auth.client_context',
                array('client_id' => (int) $clientId),
                array('result' => 'warning', 'message' => $e->getMessage())
            );
        }

        return $context;
    }

    /**
     * Log an exception occurring before a normal Local API response exists.
     *
     * @param array<string,mixed> $requestLog Sanitized request context.
     * @param array<string,mixed> $result Failure result.
     * @return void
     */
    private function logFailure(array $requestLog, array $result)
    {
        ModuleLogger::event('auth.sso.exception', $requestLog, $result);
        $message = isset($result['message']) ? (string) $result['message'] : 'Unknown SSO exception.';
        $clientId = isset($requestLog['client_id']) ? (int) $requestLog['client_id'] : 0;
        $this->logActivityFailure($clientId, $message);
    }

    /**
     * Add a concise fallback diagnostic to WHMCS Activity Log.
     *
     * Module Log entries are only persisted while WHMCS Module Log debugging
     * is enabled. A failed authentication handoff is important enough to leave
     * a sanitized Activity Log breadcrumb as well.
     *
     * @param int $clientId WHMCS client ID.
     * @param string $message Error message from WHMCS.
     * @return void
     */
    private function logActivityFailure($clientId, $message)
    {
        if (!function_exists('logActivity')) {
            return;
        }

        $message = preg_replace('/access[_ -]?token\s*[:=]\s*[^\s,]+/i', 'access_token=[redacted]', (string) $message);
        $message = substr((string) $message, 0, 350);

        try {
            logActivity(
                'SMS OTP Login Pro: WHMCS SSO handoff failed for Client ID '
                . (int) $clientId . ': ' . $message,
                (int) $clientId
            );
        } catch (\Exception $e) {
            // Logging must not interrupt authentication.
        } catch (\Throwable $e) {
            // Logging must not interrupt authentication.
        }
    }
}
