<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class WhatsAppCloudApiService
{
    public function __construct(
        private readonly WhatsAppIntegrationService $integration
    ) {
    }

    public function sendText(
        string $recipient,
        Message $message,
        bool $allowHumanHandoverNotice = false
    ): bool
    {
        $credentials = $this->integration->credentials();
        $accessToken = $credentials['access_token'];
        $phoneNumberId = $credentials['phone_number_id'];
        $apiVersion = $credentials['api_version'];

        if (
            !is_string($accessToken) || $accessToken === '' ||
            !is_string($phoneNumberId) || $phoneNumberId === '' ||
            !is_string($apiVersion) || $apiVersion === ''
        ) {
            $this->failMessage($message, ['title' => 'WhatsApp API configuration is missing.']);
            Log::error('WhatsApp API: Required configuration is missing.');

            return false;
        }

        $rawRecipient = $recipient;
        $digits = preg_match('/^\+?[\d\s().-]{6,40}$/D', $rawRecipient)
            ? preg_replace('/\D+/', '', $rawRecipient)
            : null;
        $recipient = is_string($digits) && preg_match('/^\d{6,32}$/D', $digits)
            ? $digits
            : ($this->businessScopedId($rawRecipient) ? $rawRecipient : null);

        if ($recipient === null) {
            $this->failMessage($message, ['title' => 'Recipient identifier is invalid.']);
            Log::error('WhatsApp API: Recipient identifier is invalid.');

            return false;
        }

        if (!$this->claimMessage($message, $allowHumanHandoverNotice)) {
            return false;
        }

        $url = "https://graph.facebook.com/{$apiVersion}/{$phoneNumberId}/messages";

        try {
            $response = Http::withToken($accessToken)
                ->acceptJson()
                ->timeout(20)
                ->post($url, [
                    'messaging_product' => 'whatsapp',
                    'recipient_type' => 'individual',
                    'to' => $recipient,
                    'type' => 'text',
                    'text' => [
                        'preview_url' => false,
                        'body' => $message->message_body,
                    ],
                ]);
        } catch (Throwable $e) {
            $this->failMessage($message, ['transport_error' => class_basename($e)]);
            Log::error('WhatsApp API: Message request failed.', [
                'error_type' => class_basename($e),
            ]);

            return false;
        }

        if ($response->failed()) {
            $error = $response->json('error', []);
            $safeError = is_array($error) ? $this->safeErrorDetails($error) : [];
            $safeError['http_status'] = $response->status();
            $this->failMessage($message, $safeError);

            Log::error('WhatsApp API: Message sending failed.', [
                'http_status' => $response->status(),
                'error_code' => $safeError['code'] ?? null,
            ]);

            return false;
        }

        $providerMessageId = $response->json('messages.0.id');

        if (!is_string($providerMessageId) || $providerMessageId === '') {
            $this->failMessage($message, [
                'http_status' => $response->status(),
                'title' => 'WhatsApp API response did not contain a message ID.',
            ]);
            Log::error('WhatsApp API: Successful response missing message ID.');

            return false;
        }

        try {
            DB::transaction(function () use ($message, $providerMessageId): void {
                $lockedMessage = Message::query()
                    ->lockForUpdate()
                    ->findOrFail($message->id);

                $lockedMessage->whatsapp_message_id = $providerMessageId;

                if (
                    $lockedMessage->status !== Message::STATUS_FAILED &&
                    $this->statusRank($lockedMessage->status) < $this->statusRank(Message::STATUS_SENT)
                ) {
                    $lockedMessage->status = Message::STATUS_SENT;
                }

                $lockedMessage->sent_at ??= now();
                $lockedMessage->save();
            });
        } catch (UniqueConstraintViolationException $e) {
            $this->failMessage($message, ['title' => 'WhatsApp API returned a duplicate message ID.']);
            Log::error('WhatsApp API: Provider message ID conflict.', [
                'error_type' => class_basename($e),
            ]);

            return false;
        }

        $pendingStatus = Cache::pull('whatsapp_pending_status_'.$providerMessageId);

        if (
            is_array($pendingStatus) &&
            is_string($pendingStatus['status'] ?? null)
        ) {
            $this->transitionMessageStatus(
                $message,
                $pendingStatus['status'],
                is_array($pendingStatus['error'] ?? null) ? $pendingStatus['error'] : null
            );
        }

        Log::info('WhatsApp API: Message accepted for delivery.', [
            'http_status' => $response->status(),
            'message_id_present' => true,
        ]);

        return $message->fresh()?->status !== Message::STATUS_FAILED;
    }

    private function claimMessage(Message $message, bool $allowHumanHandoverNotice): bool
    {
        return DB::transaction(function () use ($message, $allowHumanHandoverNotice): bool {
            $lockedMessage = Message::query()
                ->lockForUpdate()
                ->findOrFail($message->id);

            if ($lockedMessage->status !== Message::STATUS_QUEUED) {
                return false;
            }

            $conversation = Conversation::query()
                ->lockForUpdate()
                ->findOrFail($lockedMessage->conversation_id);
            $aiSuppressedByHumanMode = $lockedMessage->sender_type === Message::SENDER_AI
                && $conversation->handling_mode !== Conversation::HANDLING_AI
                && !$allowHumanHandoverNotice;

            if ($conversation->status === Conversation::STATUS_CLOSED || $aiSuppressedByHumanMode) {
                $lockedMessage->status = Message::STATUS_FAILED;
                $lockedMessage->metadata = array_merge($lockedMessage->metadata ?? [], [
                    'delivery_error' => [
                        'title' => $conversation->status === Conversation::STATUS_CLOSED
                            ? 'Message cancelled because the conversation is closed.'
                            : 'AI message cancelled after human takeover.',
                    ],
                ]);
                $lockedMessage->save();

                Log::info('WhatsApp API: Queued message cancelled before sending.', [
                    'sender_type' => $lockedMessage->sender_type,
                    'conversation_closed' => $conversation->status === Conversation::STATUS_CLOSED,
                ]);

                return false;
            }

            $lockedMessage->status = Message::STATUS_SENDING;
            $lockedMessage->save();

            return true;
        });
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

    private function failMessage(Message $message, array $error): void
    {
        $this->transitionMessageStatus($message, Message::STATUS_FAILED, $error);
    }

    private function statusRank(string $status): int
    {
        return match ($status) {
            Message::STATUS_QUEUED => 0,
            Message::STATUS_SENDING => 1,
            Message::STATUS_SENT => 2,
            Message::STATUS_DELIVERED => 3,
            Message::STATUS_READ => 4,
            default => -1,
        };
    }

    private function businessScopedId(string $recipient): bool
    {
        return preg_match('/^[A-Z]{2}(?:\.ENT)?\.[A-Za-z0-9]{1,128}$/D', $recipient) === 1;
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
