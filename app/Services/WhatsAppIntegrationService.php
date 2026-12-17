<?php

namespace App\Services;

use App\Exceptions\WhatsAppIntegrationException;
use App\Models\WhatsAppIntegration;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WhatsAppIntegrationService
{
    public const COEXISTENCE_FINISH_EVENT = 'FINISH_WHATSAPP_BUSINESS_APP_ONBOARDING';

    /**
     * @return array{access_token:string,phone_number_id:string,api_version:string}
     */
    public function credentials(): array
    {
        $integration = WhatsAppIntegration::query()
            ->primary()
            ->connected()
            ->where(function ($query): void {
                $query->whereNull('access_token_expires_at')
                    ->orWhere('access_token_expires_at', '>', now());
            })
            ->first();

        if ($integration !== null) {
            return [
                'access_token' => $integration->access_token,
                'phone_number_id' => $integration->phone_number_id,
                'api_version' => (string) config('services.whatsapp.api_version'),
            ];
        }

        return [
            'access_token' => (string) config('services.whatsapp.access_token'),
            'phone_number_id' => (string) config('services.whatsapp.phone_number_id'),
            'api_version' => (string) config('services.whatsapp.api_version'),
        ];
    }

    /**
     * @return array<int,array{waba_id:string,phone_number_id:string}>
     */
    public function acceptedAccounts(): array
    {
        $accounts = [];
        $configuredWabaId = $this->identifier(config('services.whatsapp.waba_id'));
        $configuredPhoneNumberId = $this->identifier(config('services.whatsapp.phone_number_id'));

        if ($configuredWabaId !== null && $configuredPhoneNumberId !== null) {
            $accounts[] = [
                'waba_id' => $configuredWabaId,
                'phone_number_id' => $configuredPhoneNumberId,
            ];
        }

        $integration = WhatsAppIntegration::query()
            ->primary()
            ->connected()
            ->first();

        if ($integration !== null) {
            $accounts[] = [
                'waba_id' => $integration->waba_id,
                'phone_number_id' => $integration->phone_number_id,
            ];
        }

        return array_values(array_unique($accounts, SORT_REGULAR));
    }

    public function completeCoexistenceOnboarding(
        string $code,
        string $wabaId,
        string $phoneNumberId,
        string $event
    ): WhatsAppIntegration {
        if ($event !== self::COEXISTENCE_FINISH_EVENT) {
            throw new WhatsAppIntegrationException('coexistence_flow_not_completed');
        }

        $expectedWabaId = $this->identifier(config('services.whatsapp.waba_id'));
        $expectedPhoneNumberId = $this->identifier(config('services.whatsapp.phone_number_id'));
        $wabaId = $this->identifier($wabaId);
        $phoneNumberId = $this->identifier($phoneNumberId);

        if (
            $expectedWabaId === null ||
            $expectedPhoneNumberId === null ||
            $wabaId === null ||
            $phoneNumberId === null ||
            !hash_equals($expectedWabaId, $wabaId) ||
            !hash_equals($expectedPhoneNumberId, $phoneNumberId)
        ) {
            throw new WhatsAppIntegrationException('onboarding_asset_mismatch');
        }

        $appId = config('services.whatsapp.app_id');
        $appSecret = config('services.whatsapp.app_secret');
        $apiVersion = config('services.whatsapp.api_version');

        if (
            !is_string($appId) || $appId === '' ||
            !is_string($appSecret) || $appSecret === '' ||
            !is_string($apiVersion) || $apiVersion === '' ||
            !is_string(config('app.key')) || config('app.key') === ''
        ) {
            throw new WhatsAppIntegrationException(
                is_string(config('app.key')) && config('app.key') !== ''
                    ? 'meta_oauth_configuration_missing'
                    : 'encryption_key_missing'
            );
        }

        $exchange = $this->sendRequest(
            fn (): Response => Http::acceptJson()
                ->timeout(20)
                ->get($this->graphUrl($apiVersion, 'oauth/access_token'), [
                'client_id' => $appId,
                'client_secret' => $appSecret,
                'code' => $code,
                ]),
            'token_exchange'
        );

        $accessToken = $exchange->json('access_token');

        if (!$exchange->successful() || !is_string($accessToken) || $accessToken === '') {
            $this->logGraphFailure('token_exchange', $exchange);
            throw new WhatsAppIntegrationException('meta_token_exchange_failed');
        }

        $phone = $this->getPhoneDetails($apiVersion, $phoneNumberId, $accessToken);
        $this->assertCoexistencePhone($phone, $phoneNumberId);
        $this->assertPhoneBelongsToWaba($apiVersion, $wabaId, $phoneNumberId, $accessToken);
        $this->subscribeWaba($apiVersion, $wabaId, $accessToken);

        $status = $this->connectionStatus($phone);

        return DB::transaction(function () use (
            $wabaId,
            $phoneNumberId,
            $phone,
            $status,
            $accessToken,
            $exchange
        ): WhatsAppIntegration {
            $expiresIn = $exchange->json('expires_in');

            return WhatsAppIntegration::query()->updateOrCreate(
                ['integration_key' => WhatsAppIntegration::PRIMARY_KEY],
                [
                    'waba_id' => $wabaId,
                    'phone_number_id' => $phoneNumberId,
                    'business_name' => $this->nullableString($phone['verified_name'] ?? null),
                    'display_phone_number' => $this->nullableString($phone['display_phone_number'] ?? null),
                    'platform_type' => $this->nullableString($phone['platform_type'] ?? null),
                    'is_on_biz_app' => ($phone['is_on_biz_app'] ?? false) === true,
                    'status' => $status,
                    'access_token' => $accessToken,
                    'access_token_expires_at' => is_numeric($expiresIn) && (int) $expiresIn > 0
                        ? now()->addSeconds((int) $expiresIn)
                        : null,
                    'coexistence_connected_at' => now(),
                    'last_checked_at' => now(),
                ]
            );
        });
    }

    /**
     * @return array<string,mixed>
     */
    public function checkConnection(): array
    {
        $integration = WhatsAppIntegration::query()->primary()->first();
        $credentials = $integration !== null
            ? [
                'access_token' => $integration->access_token,
                'phone_number_id' => $integration->phone_number_id,
            ]
            : [
                'access_token' => config('services.whatsapp.access_token'),
                'phone_number_id' => config('services.whatsapp.phone_number_id'),
            ];
        $apiVersion = config('services.whatsapp.api_version');

        if (
            !is_string($credentials['access_token']) || $credentials['access_token'] === '' ||
            !is_string($credentials['phone_number_id']) || $credentials['phone_number_id'] === '' ||
            !is_string($apiVersion) || $apiVersion === ''
        ) {
            throw new WhatsAppIntegrationException('whatsapp_connection_configuration_missing');
        }

        $response = $this->graphGet(
            $apiVersion,
            $credentials['phone_number_id'],
            $credentials['access_token'],
            [
                'fields' => 'id,display_phone_number,verified_name,is_on_biz_app,platform_type,status,code_verification_status',
            ]
        );

        if (!$response->successful()) {
            $this->logGraphFailure('connection_check', $response);

            if ($integration !== null) {
                $integration->forceFill([
                    'status' => WhatsAppIntegration::STATUS_ERROR,
                    'last_checked_at' => now(),
                ])->save();
            }

            throw new WhatsAppIntegrationException('meta_connection_check_failed');
        }

        $phone = $response->json();
        if (!is_array($phone) || ($phone['id'] ?? null) !== $credentials['phone_number_id']) {
            throw new WhatsAppIntegrationException('meta_phone_number_identity_mismatch');
        }

        $status = $this->connectionStatus($phone);

        if ($integration !== null) {
            $integration->forceFill([
                'business_name' => $this->nullableString($phone['verified_name'] ?? null),
                'display_phone_number' => $this->nullableString($phone['display_phone_number'] ?? null),
                'platform_type' => $this->nullableString($phone['platform_type'] ?? null),
                'is_on_biz_app' => ($phone['is_on_biz_app'] ?? false) === true,
                'status' => $status,
                'last_checked_at' => now(),
            ])->save();
        }

        return [
            'status' => $status,
            'business_name' => $this->nullableString($phone['verified_name'] ?? null),
            'display_phone_number' => $this->nullableString($phone['display_phone_number'] ?? null),
            'waba_id' => $integration?->waba_id ?? (string) config('services.whatsapp.waba_id'),
            'phone_number_id' => $credentials['phone_number_id'],
            'platform_type' => $this->nullableString($phone['platform_type'] ?? null),
            'is_on_biz_app' => ($phone['is_on_biz_app'] ?? false) === true,
            'code_verification_status' => $this->nullableString($phone['code_verification_status'] ?? null),
            'last_checked_at' => now()->toIso8601String(),
            'last_webhook_received_at' => $integration?->last_webhook_received_at?->toIso8601String(),
            'active_embedded_signup_token' => $integration !== null,
            'access_token_expires_at' => $integration?->access_token_expires_at?->toIso8601String(),
            'contacts_sync_status' => $integration?->contacts_sync_status ?? 'not_requested',
            'history_sync_status' => $integration?->history_sync_status ?? 'not_requested',
            'history_sync_progress' => $integration?->history_sync_progress,
        ];
    }

    /**
     * @return array{sync_type:string,status:string,request_id:string}
     */
    public function requestBusinessAppDataSync(string $syncType, int $userId): array
    {
        $syncDetails = match ($syncType) {
            'contacts' => [
                'api_type' => 'smb_app_state_sync',
                'status_column' => 'contacts_sync_status',
                'request_id_column' => 'contacts_sync_request_id',
                'requested_at_column' => 'contacts_sync_requested_at',
                'consented_at_column' => 'contacts_sync_consented_at',
                'consented_by_column' => 'contacts_sync_consented_by',
            ],
            'history' => [
                'api_type' => 'history',
                'status_column' => 'history_sync_status',
                'request_id_column' => 'history_sync_request_id',
                'requested_at_column' => 'history_sync_requested_at',
                'consented_at_column' => 'history_sync_consented_at',
                'consented_by_column' => 'history_sync_consented_by',
            ],
            default => throw new WhatsAppIntegrationException('invalid_sync_type'),
        };
        $apiVersion = config('services.whatsapp.api_version');

        if (!is_string($apiVersion) || $apiVersion === '') {
            throw new WhatsAppIntegrationException('whatsapp_connection_configuration_missing');
        }

        $integration = DB::transaction(function () use (
            $syncDetails,
            $syncType,
            $userId
        ): WhatsAppIntegration {
            $integration = WhatsAppIntegration::query()
                ->primary()
                ->lockForUpdate()
                ->first();

            if (
                $integration === null ||
                $integration->status !== WhatsAppIntegration::STATUS_CONNECTED ||
                $integration->is_on_biz_app !== true ||
                $integration->platform_type !== 'CLOUD_API'
            ) {
                throw new WhatsAppIntegrationException('coexistence_not_connected');
            }

            if (
                $integration->access_token_expires_at !== null &&
                $integration->access_token_expires_at->isPast()
            ) {
                throw new WhatsAppIntegrationException('business_access_token_expired');
            }

            if ($integration->{$syncDetails['status_column']} !== 'not_requested') {
                throw new WhatsAppIntegrationException('sync_already_requested');
            }

            if (
                $syncType === 'history' &&
                (
                    $integration->coexistence_connected_at === null ||
                    $integration->coexistence_connected_at->lt(now()->subHours(24))
                )
            ) {
                throw new WhatsAppIntegrationException('history_sync_window_expired');
            }

            $integration->forceFill([
                $syncDetails['status_column'] => 'requesting',
                $syncDetails['requested_at_column'] => now(),
                $syncDetails['consented_at_column'] => now(),
                $syncDetails['consented_by_column'] => $userId,
            ])->save();

            return $integration;
        });

        try {
            $response = $this->sendRequest(
                fn (): Response => Http::withToken($integration->access_token)
                    ->acceptJson()
                    ->timeout(30)
                    ->post(
                        $this->graphUrl(
                            $apiVersion,
                            $integration->phone_number_id.'/smb_app_data'
                        ),
                        [
                            'messaging_product' => 'whatsapp',
                            'sync_type' => $syncDetails['api_type'],
                            'coexistence_connected_at' => $integration?->coexistence_connected_at?->toIso8601String(),
                        ]
                    ),
                'coexistence_'.$syncType.'_sync'
            );
        } catch (WhatsAppIntegrationException) {
            $this->setSyncRequestState($integration, $syncDetails['status_column'], 'unknown');
            throw new WhatsAppIntegrationException('meta_sync_request_unknown');
        }

        if (!$response->successful()) {
            $this->logGraphFailure('coexistence_'.$syncType.'_sync', $response);
            $this->setSyncRequestState($integration, $syncDetails['status_column'], 'failed');
            throw new WhatsAppIntegrationException('meta_sync_request_failed');
        }

        $requestId = $response->json('request_id');
        if (!is_string($requestId) || $requestId === '') {
            $this->setSyncRequestState($integration, $syncDetails['status_column'], 'unknown');
            throw new WhatsAppIntegrationException('meta_sync_request_unknown');
        }

        $integration->forceFill([
            $syncDetails['status_column'] => 'requested',
            $syncDetails['request_id_column'] => substr($requestId, 0, 255),
        ])->save();

        return [
            'sync_type' => $syncType,
            'status' => 'requested',
            'request_id' => substr($requestId, 0, 255),
        ];
    }

    public function markWebhookReceived(string $wabaId, ?string $phoneNumberId, string $field): void
    {
        $integration = WhatsAppIntegration::query()
            ->primary()
            ->connected()
            ->where('waba_id', $wabaId)
            ->when($phoneNumberId !== null, fn ($query) => $query->where('phone_number_id', $phoneNumberId))
            ->first();

        if ($integration !== null) {
            $integration->forceFill([
                'last_webhook_received_at' => now(),
                'last_webhook_field' => $field,
            ])->save();
        }
    }

    public function markAccountUpdate(string $wabaId, ?string $event): void
    {
        $integration = WhatsAppIntegration::query()
            ->primary()
            ->where('waba_id', $wabaId)
            ->first();

        if ($integration === null) {
            return;
        }

        $status = in_array($event, [
            'PARTNER_REMOVED',
            'ACCOUNT_OFFBOARDED',
            'ACCOUNT_DELETED',
        ], true)
            ? WhatsAppIntegration::STATUS_DISCONNECTED
            : $integration->status;

        $integration->forceFill([
            'status' => $status,
            'last_webhook_received_at' => now(),
            'last_webhook_field' => 'account_update',
        ])->save();
    }

    /**
     * @return array<string,mixed>
     */
    private function getPhoneDetails(string $apiVersion, string $phoneNumberId, string $accessToken): array
    {
        $response = $this->graphGet($apiVersion, $phoneNumberId, $accessToken, [
            'fields' => 'id,display_phone_number,verified_name,is_on_biz_app,platform_type,status,code_verification_status',
        ]);

        if (!$response->successful()) {
            $this->logGraphFailure('phone_validation', $response);
            throw new WhatsAppIntegrationException('meta_phone_validation_failed');
        }

        $phone = $response->json();
        if (!is_array($phone) || ($phone['id'] ?? null) !== $phoneNumberId) {
            throw new WhatsAppIntegrationException('meta_phone_number_identity_mismatch');
        }

        return $phone;
    }

    /**
     * @param array<string,mixed> $phone
     */
    private function assertCoexistencePhone(array $phone, string $phoneNumberId): void
    {
        $status = $this->nullableString($phone['status'] ?? null);
        $isOnBusinessApp = ($phone['is_on_biz_app'] ?? false) === true;
        $platformType = $this->nullableString($phone['platform_type'] ?? null);

        if (
            !$isOnBusinessApp ||
            $platformType !== 'CLOUD_API' ||
            strtoupper((string) $status) !== WhatsAppIntegration::STATUS_CONNECTED
        ) {
            Log::warning('WhatsApp coexistence onboarding: Number is not connected for coexistence.', [
                'phone_number_id_suffix' => substr($phoneNumberId, -4),
                'is_on_biz_app' => $isOnBusinessApp,
                'platform_type' => $platformType,
                'status' => $status,
            ]);

            throw new WhatsAppIntegrationException('phone_not_connected_for_coexistence');
        }
    }

    private function assertPhoneBelongsToWaba(
        string $apiVersion,
        string $wabaId,
        string $phoneNumberId,
        string $accessToken
    ): void {
        $response = $this->graphGet($apiVersion, $wabaId.'/phone_numbers', $accessToken, [
            'fields' => 'id',
            'limit' => 100,
        ]);

        if (!$response->successful()) {
            $this->logGraphFailure('waba_phone_number_validation', $response);
            throw new WhatsAppIntegrationException('meta_waba_validation_failed');
        }

        $phoneNumbers = $response->json('data');
        if (
            !is_array($phoneNumbers) ||
            !in_array($phoneNumberId, array_column($phoneNumbers, 'id'), true)
        ) {
            throw new WhatsAppIntegrationException('phone_number_not_in_configured_waba');
        }
    }

    private function subscribeWaba(string $apiVersion, string $wabaId, string $accessToken): void
    {
        $response = $this->sendRequest(
            fn (): Response => Http::withToken($accessToken)
                ->acceptJson()
                ->timeout(20)
                ->post($this->graphUrl($apiVersion, $wabaId.'/subscribed_apps')),
            'waba_webhook_subscription'
        );

        if (!$response->successful() || $response->json('success') !== true) {
            $this->logGraphFailure('waba_webhook_subscription', $response);
            throw new WhatsAppIntegrationException('meta_waba_subscription_failed');
        }
    }

    private function graphGet(
        string $apiVersion,
        string $path,
        string $accessToken,
        array $query = []
    ): Response {
        return $this->sendRequest(
            fn (): Response => Http::withToken($accessToken)
                ->acceptJson()
                ->timeout(20)
                ->get($this->graphUrl($apiVersion, $path), $query),
            'graph_api'
        );
    }

    private function sendRequest(callable $request, string $stage): Response
    {
        try {
            return $request();
        } catch (ConnectionException $exception) {
            Log::warning('WhatsApp integration: Meta Graph API connection failed.', [
                'stage' => $stage,
                'error_type' => class_basename($exception),
            ]);

            throw new WhatsAppIntegrationException('meta_network_request_failed');
        }
    }

    private function graphUrl(string $apiVersion, string $path): string
    {
        return 'https://graph.facebook.com/'.rawurlencode($apiVersion).'/'.$path;
    }

    /**
     * @param array<string,mixed> $phone
     */
    private function connectionStatus(array $phone): string
    {
        $status = $this->nullableString($phone['status'] ?? null);
        $connected = ($phone['is_on_biz_app'] ?? false) === true
            && ($phone['platform_type'] ?? null) === 'CLOUD_API'
            && strtoupper((string) $status) === WhatsAppIntegration::STATUS_CONNECTED;

        return $connected
            ? WhatsAppIntegration::STATUS_CONNECTED
            : WhatsAppIntegration::STATUS_DISCONNECTED;
    }

    private function identifier(mixed $value): ?string
    {
        if (!is_string($value) && !is_int($value)) {
            return null;
        }

        $identifier = trim((string) $value);

        return $identifier !== '' && ctype_digit($identifier) ? $identifier : null;
    }

    private function nullableString(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private function logGraphFailure(string $stage, Response $response): void
    {
        $error = $response->json('error', []);
        Log::warning('WhatsApp integration: Meta Graph API request failed.', [
            'stage' => $stage,
            'http_status' => $response->status(),
            'error_code' => is_array($error) && is_numeric($error['code'] ?? null)
                ? (int) $error['code']
                : null,
            'error_subcode' => is_array($error) && is_numeric($error['error_subcode'] ?? null)
                ? (int) $error['error_subcode']
                : null,
        ]);
    }

    private function setSyncRequestState(
        WhatsAppIntegration $integration,
        string $column,
        string $state
    ): void {
        $integration->forceFill([$column => $state])->save();
    }
}
