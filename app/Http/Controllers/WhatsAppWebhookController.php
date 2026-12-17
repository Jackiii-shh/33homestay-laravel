<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessWhatsAppCoexistenceWebhook;
use App\Models\ActivityLog;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\WhatsAppContact;
use App\Models\WhatsAppIntegration;
use App\Models\WhatsAppWebhookBatch;
use App\Services\ChatbotService;
use App\Services\WhatsAppCloudApiService;
use App\Services\WhatsAppIntegrationService;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class WhatsAppWebhookController extends Controller
{
    /**
     * Verifikasi webhook Meta.
     */
    public function verify(Request $request)
    {
        $mode = $request->query('hub_mode');
        $token = $request->query('hub_verify_token');
        $challenge = $request->query('hub_challenge');
        $verifyToken = config('services.whatsapp.verify_token');

        if (
            $mode === 'subscribe' &&
            !empty($verifyToken) &&
            is_string($token) &&
            hash_equals((string) $verifyToken, $token) &&
            is_string($challenge)
        ) {
            Log::info('WhatsApp webhook: Verification successful.');

            return response($challenge, 200)
                ->header('Content-Type', 'text/plain');
        }

        Log::warning('WhatsApp webhook: Verification failed.', [
            'mode_received' => $mode,
            'token_configured' => !empty($verifyToken),
        ]);

        return response('Forbidden', 403);
    }

    /**
     * Menerima pesan masuk dan status pengiriman dari Meta.
     */
    public function receive(
        Request $request,
        ChatbotService $chatbot,
        WhatsAppCloudApiService $whatsapp,
        WhatsAppIntegrationService $integration
    ): JsonResponse
    {
        Log::info('WhatsApp webhook: POST request received.', [
            'method' => $request->method(),
            'has_signature' => $request->hasHeader('X-Hub-Signature-256'),
        ]);

        $appSecret = config('services.whatsapp.app_secret');
        $signature = $request->header('X-Hub-Signature-256');

        if (!is_string($appSecret) || $appSecret === '' || !is_string($signature) || $signature === '') {
            Log::warning('WhatsApp webhook: Missing signature configuration or header.');

            return response()->json(['message' => 'Webhook signature configuration is missing.'], 403);
        }

        $expectedSignature = 'sha256='.hash_hmac('sha256', $request->getContent(), $appSecret);

        if (!hash_equals($expectedSignature, $signature)) {
            Log::warning('WhatsApp webhook: Invalid signature.');

            return response()->json(['message' => 'Invalid signature.'], 403);
        }

        $payload = json_decode($request->getContent(), true);

        if (json_last_error() !== JSON_ERROR_NONE || !is_array($payload)) {
            Log::warning('WhatsApp webhook: Invalid JSON payload.');

            return response()->json(['message' => 'Invalid webhook payload.'], 400);
        }

        if (!array_key_exists('object', $payload)) {
            return response()->json(['message' => 'Invalid webhook payload.'], 400);
        }

        if ($payload['object'] !== 'whatsapp_business_account') {
            return response()->json(['status' => 'ignored']);
        }

        $acceptedAccounts = $integration->acceptedAccounts();
        if ($acceptedAccounts === []) {
            Log::error('WhatsApp webhook: No WABA and Phone Number ID pairs are configured.');

            return response()->json(['message' => 'WhatsApp account configuration is missing.'], 500);
        }

        $entries = $payload['entry'] ?? [];

        if (!is_array($entries)) {
            return response()->json(['message' => 'Invalid webhook payload.'], 400);
        }

        $messageValues = [];
        $echoValues = [];

        foreach ($entries as $entryIndex => $entry) {
            if (!is_array($entry) || !is_array($entry['changes'] ?? [])) {
                return response()->json(['message' => 'Invalid webhook payload.'], 400);
            }

            foreach ($entry['changes'] ?? [] as $changeIndex => $change) {
                if (!is_array($change)) {
                    return response()->json(['message' => 'Invalid webhook payload.'], 400);
                }

                $field = $change['field'] ?? null;
                if (!is_string($field)) {
                    continue;
                }

                $value = $change['value'] ?? null;

                if (!is_array($value)) {
                    return response()->json(['message' => 'Invalid webhook payload.'], 400);
                }

                $entryWabaId = $this->normalizeIdentifier($entry['id'] ?? null);
                $metadata = $value['metadata'] ?? [];
                $rawIncomingPhoneNumberId = is_array($metadata)
                    ? ($metadata['phone_number_id'] ?? null)
                    : null;
                $incomingPhoneNumberId = $this->normalizeIdentifier($rawIncomingPhoneNumberId);
                $matchedAccount = null;

                foreach ($acceptedAccounts as $account) {
                    if (
                        $entryWabaId !== null &&
                        $incomingPhoneNumberId !== null &&
                        hash_equals($account['waba_id'], $entryWabaId) &&
                        hash_equals($account['phone_number_id'], $incomingPhoneNumberId)
                    ) {
                        $matchedAccount = $account;
                        break;
                    }
                }

                if ($field !== 'messages') {
                    if (in_array($field, [
                        'account_update',
                        'history',
                        'smb_app_state_sync',
                        'smb_message_echoes',
                    ], true)) {
                        $accountUpdateWabaId = $field === 'account_update'
                            ? $this->normalizeIdentifier($value['waba_info']['waba_id'] ?? null)
                                ?? $entryWabaId
                            : $entryWabaId;
                        $wabaAllowed = $accountUpdateWabaId !== null && collect($acceptedAccounts)
                            ->contains(fn (array $account): bool => hash_equals(
                                $account['waba_id'],
                                $accountUpdateWabaId
                            ));

                        $requiresPhoneMatch = in_array($field, [
                            'history',
                            'smb_app_state_sync',
                            'smb_message_echoes',
                        ], true);
                        if (
                            !$wabaAllowed ||
                            ($incomingPhoneNumberId !== null && $matchedAccount === null) ||
                            ($requiresPhoneMatch && $matchedAccount === null)
                        ) {
                            Log::warning('WhatsApp webhook: Coexistence event account validation failed.', [
                                'field' => $field,
                                'entry_id' => $this->safeDiagnosticScalar($entry['id'] ?? null, 64),
                                'phone_number_id_present' => $incomingPhoneNumberId !== null,
                            ]);

                            return response()->json(['message' => 'WhatsApp account mismatch.'], 403);
                        }

                        if ($field === 'account_update') {
                            $integration->markAccountUpdate(
                                $accountUpdateWabaId,
                                is_string($value['event'] ?? null) ? $value['event'] : null
                            );
                        } else {
                            $integration->markWebhookReceived(
                                $accountUpdateWabaId,
                                $incomingPhoneNumberId,
                                $field
                            );
                        }
                        if ($field === 'smb_message_echoes') {
                            $echoValues[] = ['value' => $value, 'account' => $matchedAccount];
                        } elseif (in_array($field, ['history', 'smb_app_state_sync'], true)) {
                            $connectedIntegration = WhatsAppIntegration::query()
                                ->primary()
                                ->connected()
                                ->where('waba_id', $accountUpdateWabaId)
                                ->where('phone_number_id', $incomingPhoneNumberId)
                                ->exists();
                            if (!$connectedIntegration) {
                                Log::warning('WhatsApp webhook: Coexistence sync event arrived without an active integration.', [
                                    'field' => $field,
                                ]);

                                return response()->json(['message' => 'WhatsApp integration is not active.'], 403);
                            }

                            $batch = WhatsAppWebhookBatch::query()->create([
                                'waba_id' => $accountUpdateWabaId,
                                'phone_number_id' => $incomingPhoneNumberId,
                                'field' => $field,
                                'payload' => $value,
                                'status' => 'queued',
                            ]);
                            ProcessWhatsAppCoexistenceWebhook::dispatch($batch->id)
                                ->onConnection('database')
                                ->onQueue('whatsapp-coexistence');
                        }
                        Log::info('WhatsApp webhook: Coexistence event received.', [
                            'field' => $field,
                        ]);
                    }

                    continue;
                }

                $messages = $value['messages'] ?? [];
                $statuses = $value['statuses'] ?? [];

                if (!is_array($messages) || !is_array($statuses)) {
                    return response()->json(['message' => 'Invalid webhook payload.'], 400);
                }

                if ($messages === [] && $statuses === []) {
                    continue;
                }

                foreach ($messages as $message) {
                    $messageId = is_array($message) ? ($message['id'] ?? null) : null;
                    $senderPhone = is_array($message)
                        ? $this->phoneNumber($message['from'] ?? null)
                        : null;
                    $senderUserId = is_array($message)
                        ? $this->businessScopedId($message['from_user_id'] ?? null)
                            ?? $this->businessScopedId($message['from_parent_user_id'] ?? null)
                        : null;

                    if (
                        !is_string($messageId) ||
                        $messageId === '' ||
                        strlen($messageId) > 255 ||
                        ($senderPhone === null && $senderUserId === null)
                    ) {
                        return response()->json(['message' => 'Invalid incoming message payload.'], 400);
                    }
                }

                foreach ($statuses as $status) {
                    if (
                        !is_array($status) ||
                        !is_string($status['id'] ?? null) ||
                        ($status['id'] ?? '') === ''
                    ) {
                        return response()->json(['message' => 'Invalid message status payload.'], 400);
                    }
                }

                $phoneNumberIdMatches = $matchedAccount !== null;
                $entryIdDiagnostic = $this->safeNumericIdentifierDiagnostic($entry['id'] ?? null);
                $rawPhoneNumberIdDiagnostic = $this->safeNumericIdentifierDiagnostic(
                    $rawIncomingPhoneNumberId
                );
                $metadataKeys = \is_array($metadata)
                    ? \array_values(\array_intersect(
                        ['phone_number_id', 'display_phone_number'],
                        \array_keys($metadata)
                    ))
                    : [];
                $phoneNumberIdDiagnostic = [
                    'payload_object' => $payload['object'],
                    'payload_entry_count' => \count($entries),
                    'entry_index' => \is_int($entryIndex) ? $entryIndex : null,
                    'entry_id_present' => \array_key_exists('id', $entry),
                    'entry_id_type' => $entryIdDiagnostic['type'],
                    'entry_id_length' => $entryIdDiagnostic['normalized_length'],
                    'entry_id_suffix' => $entryIdDiagnostic['normalized_suffix'],
                    'entry_change_count' => \count($entry['changes'] ?? []),
                    'change_index' => \is_int($changeIndex) ? $changeIndex : null,
                    'change_field' => 'messages',
                    'value_type' => \get_debug_type($value),
                    'value_keys' => \array_values(\array_intersect(
                        ['messaging_product', 'metadata', 'contacts', 'messages', 'statuses'],
                        \array_keys($value)
                    )),
                    'metadata_type' => \get_debug_type($metadata),
                    'metadata_keys' => $metadataKeys,
                    'metadata_phone_number_id_present' => \is_array($metadata)
                        && \array_key_exists('phone_number_id', $metadata),
                    'phone_number_id_source' => 'entry[].changes[].value.metadata.phone_number_id',
                    'phone_number_id_present' => $incomingPhoneNumberId !== null,
                    'phone_number_id_matches' => $phoneNumberIdMatches,
                    'configured_phone_number_id_suffix' => substr(
                        $acceptedAccounts[0]['phone_number_id'],
                        -4
                    ),
                    'configured_phone_number_id_length' => strlen(
                        $acceptedAccounts[0]['phone_number_id']
                    ),
                    'incoming_phone_number_id_suffix' => $incomingPhoneNumberId !== null
                        && \ctype_digit($incomingPhoneNumberId)
                        ? substr($incomingPhoneNumberId, -4)
                        : null,
                    'incoming_phone_number_id_length' => $incomingPhoneNumberId !== null
                        ? strlen($incomingPhoneNumberId)
                        : null,
                    'incoming_phone_number_id_type' => \get_debug_type($rawIncomingPhoneNumberId),
                    'incoming_phone_number_id_raw_length' => $rawPhoneNumberIdDiagnostic['raw_length'],
                    'incoming_phone_number_id_normalized_length' => $rawPhoneNumberIdDiagnostic['normalized_length'],
                    'incoming_phone_number_id_raw_prefix' => $rawPhoneNumberIdDiagnostic['raw_prefix'],
                    'incoming_phone_number_id_raw_suffix' => $rawPhoneNumberIdDiagnostic['raw_suffix'],
                    'incoming_phone_number_id_normalized_prefix' => $rawPhoneNumberIdDiagnostic['normalized_prefix'],
                    'incoming_phone_number_id_normalized_suffix' => $rawPhoneNumberIdDiagnostic['normalized_suffix'],
                    'incoming_phone_number_id_raw_is_numeric' => $rawPhoneNumberIdDiagnostic['raw_is_numeric'],
                    'incoming_phone_number_id_normalized_is_numeric' => $rawPhoneNumberIdDiagnostic['normalized_is_numeric'],
                    'message_count' => \count($messages),
                    'status_count' => \count($statuses),
                ];

                if (!$phoneNumberIdMatches) {
                    $firstMessage = $messages[0] ?? null;
                    $failureDiagnostic = array_merge($phoneNumberIdDiagnostic, [
                        'entry_id' => $this->safeDiagnosticScalar($entry['id'] ?? null, 64),
                        'metadata_phone_number_id' => $this->safeDiagnosticScalar(
                            $rawIncomingPhoneNumberId,
                            64
                        ),
                        'metadata_display_phone_number_masked' => $this->maskedPhoneNumber(
                            is_array($metadata)
                                ? ($metadata['display_phone_number'] ?? null)
                                : null
                        ),
                        'first_message_id' => is_array($firstMessage)
                            ? $this->safeDiagnosticScalar($firstMessage['id'] ?? null, 255)
                            : null,
                        'sender_masked' => is_array($firstMessage)
                            ? $this->maskedPhoneNumber($firstMessage['from'] ?? null)
                                ?? $this->maskedBusinessScopedId(
                                    $firstMessage['from_user_id'] ?? null
                                )
                            : null,
                    ]);

                    Log::warning(
                        'WhatsApp webhook: Phone Number ID validation failed.',
                        $failureDiagnostic
                    );

                    return response()->json(['message' => 'Phone Number ID mismatch.'], 403);
                }

                Log::info('WhatsApp webhook: Phone Number ID validated.', $phoneNumberIdDiagnostic);
                $integration->markWebhookReceived(
                    $matchedAccount['waba_id'],
                    $matchedAccount['phone_number_id'],
                    $field
                );
                $messageValues[] = ['value' => $value, 'account' => $matchedAccount];
            }
        }

        foreach ($messageValues as $messageEvent) {
            $value = $messageEvent['value'];
            $matchedAccount = $messageEvent['account'];
            foreach ($value['statuses'] ?? [] as $status) {
                if (is_array($status)) {
                    $this->updateMessageStatus($status);
                }
            }

            foreach ($value['messages'] ?? [] as $incoming) {
                if (!is_array($incoming)) {
                    Log::warning('WhatsApp webhook: Invalid incoming message structure.');

                    continue;
                }

                $messageId = $incoming['id'] ?? null;
                $senderPhone = $this->phoneNumber($incoming['from'] ?? null);
                $senderUserId = $this->businessScopedId($incoming['from_user_id'] ?? null)
                    ?? $this->businessScopedId($incoming['from_parent_user_id'] ?? null);
                $sender = $senderUserId ?? $senderPhone;

                if (
                    !is_string($messageId) ||
                    $messageId === '' ||
                    strlen($messageId) > 255 ||
                    $sender === null
                ) {
                    Log::warning('WhatsApp webhook: Incoming message is missing valid identifiers.', [
                        'message_id_present' => is_string($messageId) && $messageId !== '',
                        'sender_present' => $sender !== null,
                    ]);

                    continue;
                }

                [$messageType, $messageBody, $messageMetadata] = $this->incomingMessageDetails($incoming);
                $contact = $this->contactForSender(
                    $value['contacts'] ?? [],
                    $senderPhone,
                    $senderUserId
                );
                $customerName = $this->contactNameForSender(
                    $value['contacts'] ?? [],
                    $senderPhone,
                    $senderUserId
                );
                $messageSentAt = $this->incomingMessageSentAt($incoming);

                try {
                    $stored = $this->storeIncomingMessage(
                        $messageId,
                        $senderPhone,
                        $senderUserId,
                        $matchedAccount['waba_id'],
                        $matchedAccount['phone_number_id'],
                        $contact,
                        $customerName,
                        $messageType,
                        $messageBody,
                        $messageSentAt,
                        $messageMetadata
                    );
                } catch (Throwable $e) {
                    Log::error('WhatsApp webhook: Incoming message persistence failed.', [
                        'message_id_present' => true,
                        'error_type' => class_basename($e),
                    ]);

                    return response()->json(['message' => 'Message persistence failed.'], 500);
                }

                if (!$stored['created']) {
                    Log::info('WhatsApp webhook: Duplicate message ignored.', [
                        'message_id_present' => true,
                    ]);

                    continue;
                }

                /** @var Conversation $conversation */
                $conversation = $stored['conversation'];

                if ($conversation->handling_mode !== Conversation::HANDLING_AI) {
                    continue;
                }

                if (
                    $messageType !== 'text' ||
                    !is_string($messageBody) ||
                    trim($messageBody) === ''
                ) {
                    $this->handoverToHuman($conversation, 'unsupported_message');

                    Log::notice('WhatsApp webhook: Unsupported message routed to human handling.', [
                        'message_type' => $messageType,
                    ]);

                    continue;
                }

                try {
                    $result = $chatbot->reply([], $messageBody);
                } catch (Throwable $e) {
                    $this->handoverToHuman($conversation, 'chatbot_processing_failed');

                    Log::error('WhatsApp webhook: Chatbot processing failed.', [
                        'error_type' => class_basename($e),
                    ]);

                    continue;
                }

                $reply = trim((string) ($result['reply'] ?? ''));
                $actions = is_array($result['actions'] ?? null)
                    ? array_values(array_filter($result['actions'], 'is_array'))
                    : [];
                $intent = $result['intent'] ?? null;
                $requiresHuman = $intent === 'hubungi_admin'
                    || $this->actionsRequireHuman($actions)
                    || $reply === '';

                try {
                    $outgoing = $this->storeAiReply($conversation, $reply, $actions, $requiresHuman);
                } catch (Throwable $e) {
                    Log::error('WhatsApp webhook: AI reply persistence failed.', [
                        'error_type' => class_basename($e),
                    ]);

                    return response()->json(['message' => 'Reply persistence failed.'], 500);
                }

                if ($outgoing !== null) {
                    $whatsapp->sendText($sender, $outgoing, $requiresHuman);
                }
            }
        }

        foreach ($echoValues as $echoEvent) {
            $value = $echoEvent['value'];
            $matchedAccount = $echoEvent['account'];
            foreach ($value['message_echoes'] ?? [] as $echo) {
                if (!is_array($echo)) {
                    continue;
                }

                $messageId = $echo['id'] ?? null;
                $rawRecipient = $echo['to'] ?? null;
                $recipientPhone = $this->phoneNumber($rawRecipient);
                $recipientUserId = $this->businessScopedId($echo['to_user_id'] ?? null)
                    ?? $this->businessScopedId($echo['to_parent_user_id'] ?? null);
                $recipient = $recipientUserId ?? $recipientPhone;

                if (
                    !is_string($messageId) ||
                    $messageId === '' ||
                    strlen($messageId) > 255 ||
                    $recipient === null
                ) {
                    Log::notice('WhatsApp webhook: Coexistence message echo could not be mapped to a phone number.', [
                        'message_id_present' => is_string($messageId) && $messageId !== '',
                    ]);

                    continue;
                }

                [$messageType, $messageBody, $messageMetadata] = $this->incomingMessageDetails($echo);
                $messageMetadata['source'] = 'whatsapp_business_app';
                $contact = $this->contactForSender(
                    $value['contacts'] ?? [],
                    $recipientPhone,
                    $recipientUserId
                );
                $customerName = $this->contactNameForSender(
                    $value['contacts'] ?? [],
                    $recipientPhone,
                    $recipientUserId
                );
                $messageSentAt = $this->incomingMessageSentAt($echo);

                try {
                    $this->storeCoexistenceEcho(
                        $messageId,
                        $recipientPhone,
                        $recipientUserId,
                        $matchedAccount['waba_id'],
                        $matchedAccount['phone_number_id'],
                        $contact,
                        $customerName,
                        $messageType,
                        $messageBody,
                        $messageSentAt,
                        $messageMetadata
                    );
                } catch (Throwable $e) {
                    Log::error('WhatsApp webhook: Coexistence message echo persistence failed.', [
                        'error_type' => class_basename($e),
                    ]);

                    return response()->json(['message' => 'Message persistence failed.'], 500);
                }
            }
        }

        return response()->json(['status' => 'success'], 200);
    }

    private function storeCoexistenceEcho(
        string $messageId,
        ?string $recipientPhone,
        ?string $recipientUserId,
        string $wabaId,
        string $phoneNumberId,
        ?array $contact,
        ?string $customerName,
        string $messageType,
        ?string $messageBody,
        ?string $messageSentAt,
        array $metadata
    ): void {
        DB::transaction(function () use (
            $messageId,
            $recipientPhone,
            $recipientUserId,
            $wabaId,
            $phoneNumberId,
            $contact,
            $customerName,
            $messageType,
            $messageBody,
            $messageSentAt,
            $metadata
        ): void {
            $existing = Message::query()
                ->where('whatsapp_message_id', $messageId)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                return;
            }

            $conversation = null;
            if ($recipientUserId !== null) {
                $conversation = Conversation::query()
                    ->where('user_id', $recipientUserId)
                    ->where('status', '<>', Conversation::STATUS_CLOSED)
                    ->lockForUpdate()
                    ->first();
            }

            if ($conversation === null && $recipientPhone !== null) {
                $conversation = Conversation::query()
                    ->where('status', '<>', Conversation::STATUS_CLOSED)
                    ->where('wa_id', $recipientPhone)
                    ->lockForUpdate()
                    ->first();
            }

            if ($conversation === null) {
                $conversation = Conversation::create([
                    'wa_id' => $recipientPhone,
                    'user_id' => $recipientUserId,
                    'customer_name' => $customerName,
                    'status' => Conversation::STATUS_PENDING,
                    'handling_mode' => Conversation::HANDLING_HUMAN,
                ]);
            } else {
                $conversation->fill([
                    'wa_id' => $conversation->wa_id ?? $recipientPhone,
                    'user_id' => $conversation->user_id ?? $recipientUserId,
                ]);
                if ($customerName !== null && $conversation->customer_name !== $customerName) {
                    $conversation->customer_name = $customerName;
                }
            }

            $this->storeWebhookContact(
                $wabaId,
                $phoneNumberId,
                $recipientPhone,
                $recipientUserId,
                $customerName,
                $contact
            );

            $conversation->messages()->create([
                'whatsapp_message_id' => $messageId,
                'direction' => Message::DIRECTION_OUTGOING,
                'sender_type' => Message::SENDER_ADMIN,
                'message_type' => $messageType,
                'message_body' => $messageBody,
                'status' => Message::STATUS_SENT,
                'sent_at' => $messageSentAt,
                'metadata' => $metadata,
            ]);
            $conversation->last_message_at = $messageSentAt ?? now();
            $conversation->save();
        });
    }

    private function storeWebhookContact(
        string $wabaId,
        string $phoneNumberId,
        ?string $phoneNumber,
        ?string $userId,
        ?string $fullName,
        ?array $contact = null
    ): void {
        if ($userId === null) {
            return;
        }

        $profile = is_array($contact['profile'] ?? null) ? $contact['profile'] : [];
        $name = is_string($profile['name'] ?? null) ? trim($profile['name']) : $fullName;
        $username = is_string($contact['username'] ?? null)
            ? trim($contact['username'])
            : null;

        WhatsAppContact::query()->updateOrCreate(
            [
                'waba_id' => $wabaId,
                'phone_number_id' => $phoneNumberId,
                'user_id' => $userId,
            ],
            [
                'user_id' => $userId,
                'parent_user_id' => $this->businessScopedId($contact['parent_user_id'] ?? null),
                'phone_number' => $phoneNumber,
                'full_name' => is_string($name) && $name !== '' ? mb_substr($name, 0, 255) : null,
                'username' => $username !== null && $username !== ''
                    ? mb_substr($username, 0, 255)
                    : null,
                'synced_at' => now(),
            ]
        );
    }

    private function normalizeIdentifier(mixed $value): ?string
    {
        if (!is_string($value) && !is_int($value)) {
            return null;
        }

        $identifier = trim((string) $value);

        return $identifier !== '' ? $identifier : null;
    }

    private function phoneNumber(mixed $value): ?string
    {
        if (!is_string($value) && !is_int($value)) {
            return null;
        }

        $rawValue = trim((string) $value);
        if ($rawValue === '' || !preg_match('/^\+?[\d\s().-]{6,40}$/D', $rawValue)) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $rawValue);

        return is_string($digits) && preg_match('/^\d{6,32}$/D', $digits)
            ? $digits
            : null;
    }

    private function businessScopedId(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $identifier = trim($value);

        return preg_match('/^[A-Z]{2}(?:\.ENT)?\.[A-Za-z0-9]{1,128}$/D', $identifier)
            ? $identifier
            : null;
    }

    private function safeDiagnosticScalar(mixed $value, int $maxLength): ?string
    {
        if (!is_string($value) && !is_int($value)) {
            return null;
        }

        $safeValue = preg_replace('/[\x00-\x1F\x7F]/', '', (string) $value);
        if (!is_string($safeValue)) {
            return null;
        }

        $safeValue = substr($safeValue, 0, $maxLength);

        return $safeValue !== '' ? $safeValue : null;
    }

    private function maskedPhoneNumber(mixed $value): ?string
    {
        $digits = $this->phoneNumber($value);
        if ($digits === null) {
            return null;
        }

        return str_repeat('*', max(3, strlen($digits) - 4)).substr($digits, -4);
    }

    private function maskedBusinessScopedId(mixed $value): ?string
    {
        $identifier = $this->businessScopedId($value);
        if ($identifier === null) {
            return null;
        }

        $parts = explode('.', $identifier);
        $last = array_pop($parts);

        return implode('.', $parts).'.***'.substr($last, -4);
    }

    private function contactNameForSender(
        mixed $contacts,
        ?string $senderPhone,
        ?string $senderUserId
    ): ?string
    {
        $contact = $this->contactForSender($contacts, $senderPhone, $senderUserId);
        $profile = is_array($contact['profile'] ?? null) ? $contact['profile'] : [];
        $name = is_string($profile['name'] ?? null) ? trim($profile['name']) : '';

        return $name !== '' ? mb_substr($name, 0, 255) : null;
    }

    private function contactForSender(
        mixed $contacts,
        ?string $senderPhone,
        ?string $senderUserId
    ): ?array {
        if (!is_array($contacts)) {
            return null;
        }

        foreach ($contacts as $contact) {
            if (!is_array($contact)) {
                continue;
            }

            $contactPhone = $this->phoneNumber($contact['wa_id'] ?? null);
            $contactUserId = $this->businessScopedId($contact['user_id'] ?? null)
                ?? $this->businessScopedId($contact['id'] ?? null);
            if (
                ($senderPhone !== null && $contactPhone === $senderPhone) ||
                ($senderUserId !== null && $contactUserId === $senderUserId)
            ) {
                return $contact;
            }
        }

        return null;
    }

    private function incomingMessageSentAt(array $message): ?string
    {
        $rawTimestamp = $message['timestamp'] ?? null;
        if ($rawTimestamp === null) {
            return null;
        }

        if (
            (!is_string($rawTimestamp) && !is_int($rawTimestamp)) ||
            !preg_match('/^\d{1,12}$/D', (string) $rawTimestamp)
        ) {
            Log::warning('WhatsApp webhook: Invalid incoming message timestamp.', [
                'timestamp_present' => true,
                'timestamp_type' => \get_debug_type($rawTimestamp),
            ]);

            return null;
        }

        $date = DateTimeImmutable::createFromFormat('U', (string) $rawTimestamp);
        if ($date === false) {
            Log::warning('WhatsApp webhook: Invalid incoming message timestamp.', [
                'timestamp_present' => true,
                'timestamp_type' => \get_debug_type($rawTimestamp),
            ]);

            return null;
        }

        return $date
            ->setTimezone(new DateTimeZone((string) config('app.timezone')))
            ->format('Y-m-d H:i:s');
    }

    /**
     * @return array{
     *     type:string,
     *     raw_length:?int,
     *     normalized_length:?int,
     *     raw_is_numeric:bool,
     *     normalized_is_numeric:bool,
     *     raw_prefix:?string,
     *     raw_suffix:?string,
     *     normalized_prefix:?string,
     *     normalized_suffix:?string
     * }
     */
    private function safeNumericIdentifierDiagnostic(mixed $value): array
    {
        if (!is_string($value) && !is_int($value)) {
            return [
                'type' => \get_debug_type($value),
                'raw_length' => null,
                'normalized_length' => null,
                'raw_is_numeric' => false,
                'normalized_is_numeric' => false,
                'raw_prefix' => null,
                'raw_suffix' => null,
                'normalized_prefix' => null,
                'normalized_suffix' => null,
            ];
        }

        $rawValue = (string) $value;
        $normalizedValue = \trim($rawValue);
        $isNumeric = $normalizedValue !== '' && \ctype_digit($normalizedValue);
        $rawIsNumeric = $rawValue !== '' && \ctype_digit($rawValue);

        return [
            'type' => \get_debug_type($value),
            'raw_length' => \strlen($rawValue),
            'normalized_length' => \strlen($normalizedValue),
            'raw_is_numeric' => $rawIsNumeric,
            'normalized_is_numeric' => $isNumeric,
            'raw_prefix' => $rawIsNumeric ? \substr($rawValue, 0, 2) : null,
            'raw_suffix' => $rawIsNumeric ? \substr($rawValue, -4) : null,
            'normalized_prefix' => $isNumeric ? \substr($normalizedValue, 0, 2) : null,
            'normalized_suffix' => $isNumeric ? \substr($normalizedValue, -4) : null,
        ];
    }

    /**
     * @return array{0:string,1:?string,2:array<string,string>}
     */
    private function incomingMessageDetails(array $message): array
    {
        $sourceType = is_string($message['type'] ?? null)
            ? $message['type']
            : 'other';
        $supportedTypes = ['text', 'image', 'document', 'audio', 'video'];
        $messageType = in_array($sourceType, $supportedTypes, true)
            ? $sourceType
            : 'other';
        $content = is_array($message[$sourceType] ?? null)
            ? $message[$sourceType]
            : [];
        $bodyField = $messageType === 'text' ? 'body' : 'caption';
        $body = is_string($content[$bodyField] ?? null)
            ? $content[$bodyField]
            : null;
        $metadata = [];

        if ($messageType === 'other') {
            $metadata['source_type'] = substr($sourceType, 0, 40);
        }

        foreach (['id' => 'media_id', 'mime_type' => 'mime_type', 'filename' => 'filename', 'sha256' => 'sha256'] as $source => $target) {
            if (is_string($content[$source] ?? null) && $content[$source] !== '') {
                $metadata[$target] = substr($content[$source], 0, 255);
            }
        }

        return [$messageType, $body, $metadata];
    }

    /**
     * @param  array<string,string>  $metadata
     * @return array{conversation:Conversation,message:Message,created:bool}
     */
    private function storeIncomingMessage(
        string $messageId,
        ?string $senderPhone,
        ?string $senderUserId,
        string $wabaId,
        string $phoneNumberId,
        ?array $contact,
        ?string $customerName,
        string $messageType,
        ?string $messageBody,
        ?string $messageSentAt,
        array $metadata
    ): array {
        $cacheKey = 'whatsapp_message_'.$messageId;

        if (Cache::has($cacheKey)) {
            $cachedMessage = Message::query()
                ->where('whatsapp_message_id', $messageId)
                ->first();

            if ($cachedMessage !== null) {
                return [
                    'conversation' => $cachedMessage->conversation,
                    'message' => $cachedMessage,
                    'created' => false,
                ];
            }

            Cache::forget($cacheKey);
        }

        for ($attempt = 0; $attempt < 3; $attempt++) {
            try {
                $stored = DB::transaction(function () use (
                    $messageId,
                    $senderPhone,
                    $senderUserId,
                    $wabaId,
                    $phoneNumberId,
                    $contact,
                    $customerName,
                    $messageType,
                    $messageBody,
                    $messageSentAt,
                    $metadata
                ): array {
                    $existing = Message::query()
                        ->where('whatsapp_message_id', $messageId)
                        ->lockForUpdate()
                        ->first();

                    if ($existing !== null) {
                        return [
                            'conversation' => $existing->conversation,
                            'message' => $existing,
                            'created' => false,
                        ];
                    }

                    $conversation = null;
                    if ($senderUserId !== null) {
                        $conversation = Conversation::query()
                            ->where('user_id', $senderUserId)
                            ->where('status', '<>', Conversation::STATUS_CLOSED)
                            ->lockForUpdate()
                            ->first();
                    }

                    if ($conversation === null && $senderPhone !== null) {
                        $conversation = Conversation::query()
                            ->where('status', '<>', Conversation::STATUS_CLOSED)
                            ->where('wa_id', $senderPhone)
                            ->lockForUpdate()
                            ->first();
                    }

                    if ($conversation === null) {
                        $conversation = Conversation::create([
                            'wa_id' => $senderPhone,
                            'user_id' => $senderUserId,
                            'customer_name' => $customerName,
                            'status' => Conversation::STATUS_OPEN,
                            'handling_mode' => Conversation::HANDLING_AI,
                        ]);
                    } else {
                        $conversation->wa_id = $conversation->wa_id ?? $senderPhone;
                        $conversation->user_id = $conversation->user_id ?? $senderUserId;
                        if (
                            $customerName !== null &&
                            $conversation->customer_name !== $customerName
                        ) {
                            $conversation->customer_name = $customerName;
                        }
                        $conversation->save();
                    }

                    $this->storeWebhookContact(
                        $wabaId,
                        $phoneNumberId,
                        $senderPhone,
                        $senderUserId,
                        $customerName,
                        $contact
                    );

                    $message = $conversation->messages()->create([
                        'whatsapp_message_id' => $messageId,
                        'direction' => Message::DIRECTION_INCOMING,
                        'sender_type' => Message::SENDER_CUSTOMER,
                        'message_type' => $messageType,
                        'message_body' => $messageBody,
                        'status' => Message::STATUS_RECEIVED,
                        'sent_at' => $messageSentAt,
                        'metadata' => $metadata !== [] ? $metadata : null,
                    ]);

                    $conversation->forceFill(['last_message_at' => now()])->save();

                    return [
                        'conversation' => $conversation,
                        'message' => $message,
                        'created' => true,
                    ];
                });

                Cache::add($cacheKey, true, now()->addDays(2));

                return $stored;
            } catch (UniqueConstraintViolationException $e) {
                $existing = Message::query()
                    ->where('whatsapp_message_id', $messageId)
                    ->first();

                if ($existing !== null) {
                    Cache::add($cacheKey, true, now()->addDays(2));

                    return [
                        'conversation' => $existing->conversation,
                        'message' => $existing,
                        'created' => false,
                    ];
                }

                if ($attempt === 2) {
                    throw $e;
                }
            }
        }

        throw new \RuntimeException('Unable to persist incoming WhatsApp message.');
    }

    private function storeAiReply(
        Conversation $conversation,
        string $reply,
        array $actions,
        bool $requiresHuman
    ): ?Message {
        return DB::transaction(function () use ($conversation, $reply, $actions, $requiresHuman): ?Message {
            $lockedConversation = Conversation::query()
                ->lockForUpdate()
                ->findOrFail($conversation->id);

            if ($lockedConversation->handling_mode !== Conversation::HANDLING_AI) {
                return null;
            }

            if ($requiresHuman) {
                $previousMode = $lockedConversation->handling_mode;
                $previousAssignee = $lockedConversation->assigned_to;
                $lockedConversation->handling_mode = Conversation::HANDLING_HUMAN;
                $lockedConversation->status = Conversation::STATUS_PENDING;
                ActivityLog::record(
                    'whatsapp_auto_handover',
                    $lockedConversation,
                    'AI mengarahkan percakapan WhatsApp ke mode Pengelola.',
                    [
                        'previous_mode' => $previousMode,
                        'previous_assigned_to' => $previousAssignee,
                        'handling_mode' => Conversation::HANDLING_HUMAN,
                        'assigned_to' => $previousAssignee,
                        'trigger' => 'ai_intent_or_action',
                    ]
                );
            }

            if ($reply === '') {
                $lockedConversation->save();

                return null;
            }

            $outgoing = $lockedConversation->messages()->create([
                'direction' => Message::DIRECTION_OUTGOING,
                'sender_type' => Message::SENDER_AI,
                'message_type' => 'text',
                'message_body' => $reply,
                'status' => Message::STATUS_QUEUED,
                'metadata' => $actions !== [] ? ['ai_actions' => $actions] : null,
            ]);

            $lockedConversation->last_message_at = now();
            $lockedConversation->save();

            return $outgoing;
        });
    }

    private function actionsRequireHuman(array $actions): bool
    {
        foreach ($actions as $action) {
            if (($action['type'] ?? null) === 'whatsapp') {
                return true;
            }
        }

        return false;
    }

    private function handoverToHuman(Conversation $conversation, string $reason): void
    {
        DB::transaction(function () use ($conversation, $reason): void {
            $lockedConversation = Conversation::query()
                ->lockForUpdate()
                ->find($conversation->id);

            if (
                $lockedConversation !== null &&
                $lockedConversation->status !== Conversation::STATUS_CLOSED
            ) {
                $previousMode = $lockedConversation->handling_mode;
                $previousAssignee = $lockedConversation->assigned_to;
                $lockedConversation->handling_mode = Conversation::HANDLING_HUMAN;
                $lockedConversation->status = Conversation::STATUS_PENDING;
                $lockedConversation->save();

                if ($previousMode !== Conversation::HANDLING_HUMAN) {
                    ActivityLog::record(
                        'whatsapp_auto_handover',
                        $lockedConversation,
                        'Webhook mengarahkan percakapan WhatsApp ke mode Pengelola.',
                        [
                            'previous_mode' => $previousMode,
                            'previous_assigned_to' => $previousAssignee,
                            'handling_mode' => Conversation::HANDLING_HUMAN,
                            'assigned_to' => $previousAssignee,
                            'trigger' => $reason,
                        ]
                    );
                }
            }
        });
    }

    private function updateMessageStatus(array $status): void
    {
        $messageId = $status['id'] ?? null;
        $newStatus = $status['status'] ?? null;
        $allowedStatuses = [
            Message::STATUS_SENT,
            Message::STATUS_DELIVERED,
            Message::STATUS_READ,
            Message::STATUS_FAILED,
        ];

        if (
            !is_string($messageId) ||
            $messageId === '' ||
            strlen($messageId) > 255 ||
            !is_string($newStatus) ||
            !in_array($newStatus, $allowedStatuses, true)
        ) {
            Log::warning('WhatsApp webhook: Invalid message status event.', [
                'message_id_present' => is_string($messageId) && $messageId !== '',
                'status' => is_string($newStatus) ? $newStatus : null,
            ]);

            return;
        }

        $message = Message::query()
            ->where('whatsapp_message_id', $messageId)
            ->where('direction', Message::DIRECTION_OUTGOING)
            ->first();

        $error = null;
        if ($newStatus === Message::STATUS_FAILED) {
            $firstError = $status['errors'][0] ?? null;
            $error = is_array($firstError) ? $this->safeErrorDetails($firstError) : [];
        }

        if ($message === null) {
            $this->storePendingStatus($messageId, $newStatus, $error);

            Log::notice('WhatsApp webhook: Status event has no matching outgoing message.', [
                'message_id_present' => true,
                'status' => $newStatus,
            ]);

            return;
        }

        $this->transitionMessageStatus($message, $newStatus, $error);
    }

    private function storePendingStatus(string $messageId, string $status, ?array $error): void
    {
        $cacheKey = 'whatsapp_pending_status_'.$messageId;
        $current = Cache::get($cacheKey);
        $currentStatus = is_array($current) && is_string($current['status'] ?? null)
            ? $current['status']
            : null;

        if ($currentStatus === Message::STATUS_FAILED) {
            return;
        }

        if (
            $status === Message::STATUS_FAILED &&
            in_array($currentStatus, [Message::STATUS_DELIVERED, Message::STATUS_READ], true)
        ) {
            return;
        }

        if (
            $status !== Message::STATUS_FAILED &&
            $currentStatus !== null &&
            $this->statusRank($status) < $this->statusRank($currentStatus)
        ) {
            return;
        }

        Cache::put($cacheKey, [
            'status' => $status,
            'error' => $error,
        ], now()->addDays(2));
    }

    private function transitionMessageStatus(Message $message, string $newStatus, ?array $error = null): void
    {
        DB::transaction(function () use ($message, $newStatus, $error): void {
            $lockedMessage = Message::query()
                ->lockForUpdate()
                ->find($message->id);

            if ($lockedMessage === null) {
                return;
            }

            $currentStatus = $lockedMessage->status;

            if ($newStatus === Message::STATUS_FAILED) {
                if (in_array($currentStatus, [Message::STATUS_DELIVERED, Message::STATUS_READ], true)) {
                    return;
                }

                $lockedMessage->status = Message::STATUS_FAILED;
                $metadata = $lockedMessage->metadata ?? [];
                $metadata['delivery_error'] = $error ?? [];
                $lockedMessage->metadata = $metadata;
                $lockedMessage->save();

                return;
            }

            if (
                $currentStatus === Message::STATUS_FAILED ||
                $this->statusRank($newStatus) < $this->statusRank($currentStatus)
            ) {
                return;
            }

            $lockedMessage->status = $newStatus;
            $lockedMessage->sent_at ??= now();
            $lockedMessage->save();
        });
    }

    private function statusRank(string $status): int
    {
        return match ($status) {
            Message::STATUS_QUEUED => 0,
            Message::STATUS_SENT => 1,
            Message::STATUS_DELIVERED => 2,
            Message::STATUS_READ => 3,
            default => -1,
        };
    }

    /**
     * @return array<string,int|string>
     */
    private function safeErrorDetails(array $error): array
    {
        $safe = [];

        foreach (['code', 'error_subcode', 'type', 'title', 'fbtrace_id'] as $key) {
            $value = $error[$key] ?? null;

            if (is_int($value)) {
                $safe[$key] = $value;
            } elseif (is_string($value) && $value !== '') {
                $safe[$key] = substr($value, 0, 200);
            }
        }

        return $safe;
    }
}
