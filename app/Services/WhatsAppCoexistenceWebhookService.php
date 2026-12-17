<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\WhatsAppContact;
use App\Models\WhatsAppIntegration;
use App\Models\WhatsAppWebhookBatch;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class WhatsAppCoexistenceWebhookService
{
    public function process(WhatsAppWebhookBatch $batch): int
    {
        $integration = WhatsAppIntegration::query()
            ->primary()
            ->where('waba_id', $batch->waba_id)
            ->where('phone_number_id', $batch->phone_number_id)
            ->first();

        if ($integration === null) {
            throw new RuntimeException('WhatsApp integration for sync batch was not found.');
        }

        if (!is_array($batch->payload)) {
            throw new RuntimeException('WhatsApp sync batch payload is invalid.');
        }

        return match ($batch->field) {
            'smb_app_state_sync' => $this->processContacts($integration, $batch->payload),
            'history' => $this->processHistory($integration, $batch->payload),
            default => throw new RuntimeException('Unsupported WhatsApp sync batch field.'),
        };
    }

    /**
     * @param array<string,mixed> $payload
     */
    private function processContacts(WhatsAppIntegration $integration, array $payload): int
    {
        $items = $payload['state_sync'] ?? null;

        if (!is_array($items)) {
            throw new RuntimeException('WhatsApp contact sync payload is invalid.');
        }

        $processed = 0;
        foreach ($items as $item) {
            if (!is_array($item) || ($item['type'] ?? null) !== 'contact') {
                continue;
            }

            $contact = is_array($item['contact'] ?? null) ? $item['contact'] : [];
            $userId = $this->businessScopedId($contact['user_id'] ?? null)
                ?? $this->businessScopedId($contact['parent_user_id'] ?? null);

            if ($userId === null) {
                Log::notice('WhatsApp coexistence sync: Contact without a supported user ID was skipped.');
                continue;
            }

            if (($item['action'] ?? null) === 'remove') {
                WhatsAppContact::query()
                    ->where('waba_id', $integration->waba_id)
                    ->where('phone_number_id', $integration->phone_number_id)
                    ->where('user_id', $userId)
                    ->delete();
                $processed++;

                continue;
            }

            if (!in_array($item['action'] ?? null, ['add', 'edit'], true)) {
                continue;
            }

            $this->saveContact($integration, $userId, $contact);
            $processed++;
        }

        return $processed;
    }

    /**
     * @param array<string,mixed> $payload
     */
    private function processHistory(WhatsAppIntegration $integration, array $payload): int
    {
        $historyPages = $payload['history'] ?? null;
        if (!is_array($historyPages)) {
            throw new RuntimeException('WhatsApp history payload is invalid.');
        }

        $processed = 0;
        foreach ($historyPages as $page) {
            if (!is_array($page)) {
                continue;
            }

            $errors = $page['errors'] ?? [];
            $historyErrorStatus = null;
            foreach (is_array($errors) ? $errors : [] as $error) {
                if (!is_array($error)) {
                    continue;
                }

                $errorCode = $error['code'] ?? null;
                if ((string) $errorCode === '2593109') {
                    $historyErrorStatus = 'not_shared';
                } else {
                    $historyErrorStatus = 'failed';
                }

                Log::warning('WhatsApp coexistence sync: History sharing response received.', [
                    'error_code' => is_numeric($errorCode) ? (int) $errorCode : null,
                ]);
            }

            if ($historyErrorStatus !== null) {
                $integration->forceFill(['history_sync_status' => $historyErrorStatus])->save();
                continue;
            }

            $metadata = is_array($page['metadata'] ?? null) ? $page['metadata'] : [];
            $progress = filter_var($metadata['progress'] ?? null, FILTER_VALIDATE_INT);
            if ($progress !== false && $progress >= 0 && $progress <= 100) {
                $this->updateHistoryProgress($integration, $progress);
            }

            $threads = $page['threads'] ?? [];
            if (!is_array($threads)) {
                continue;
            }

            foreach ($threads as $thread) {
                if (!is_array($thread)) {
                    continue;
                }

                $context = is_array($thread['context'] ?? null) ? $thread['context'] : [];
                $userId = $this->businessScopedId($context['user_id'] ?? null)
                    ?? $this->businessScopedId($context['parent_user_id'] ?? null);
                $phoneNumber = $this->phoneNumber($context['wa_id'] ?? $thread['id'] ?? null);
                $username = $this->safeText($context['username'] ?? null, 255);

                if ($userId === null && $phoneNumber === null) {
                    Log::notice('WhatsApp coexistence sync: History thread without a contact ID was skipped.');
                    continue;
                }

                if ($userId !== null) {
                    $this->saveContact($integration, $userId, [
                        'user_id' => $userId,
                        'parent_user_id' => $context['parent_user_id'] ?? null,
                        'phone_number' => $phoneNumber,
                        'username' => $username,
                    ]);
                }

                $messages = $thread['messages'] ?? [];
                if (!is_array($messages)) {
                    continue;
                }

                foreach ($messages as $message) {
                    if (!is_array($message)) {
                        continue;
                    }

                    if ($this->storeHistoryMessage(
                        $integration,
                        $userId,
                        $phoneNumber,
                        $username,
                        $message,
                        (int) ($metadata['phase'] ?? -1),
                        (int) ($metadata['chunk_order'] ?? -1)
                    )) {
                        $processed++;
                    }
                }
            }
        }

        return $processed;
    }

    /**
     * @param array<string,mixed> $contact
     */
    private function saveContact(
        WhatsAppIntegration $integration,
        string $userId,
        array $contact
    ): WhatsAppContact {
        return WhatsAppContact::query()->updateOrCreate(
            [
                'waba_id' => $integration->waba_id,
                'phone_number_id' => $integration->phone_number_id,
                'user_id' => $userId,
            ],
            [
                'parent_user_id' => $this->businessScopedId($contact['parent_user_id'] ?? null),
                'phone_number' => $this->phoneNumber($contact['phone_number'] ?? $contact['wa_id'] ?? null),
                'first_name' => $this->safeText($contact['first_name'] ?? null, 255),
                'full_name' => $this->safeText($contact['full_name'] ?? null, 255),
                'username' => $this->safeText(
                    $contact['username'] ?? ($contact['profile']['username'] ?? null),
                    255
                ),
                'synced_at' => now(),
            ]
        );
    }

    /**
     * @param array<string,mixed> $message
     */
    private function storeHistoryMessage(
        WhatsAppIntegration $integration,
        ?string $userId,
        ?string $phoneNumber,
        ?string $username,
        array $message,
        int $phase,
        int $chunkOrder
    ): bool {
        $messageId = $message['id'] ?? null;
        if (!is_string($messageId) || $messageId === '' || strlen($messageId) > 255) {
            return false;
        }

        $fromPhone = $this->phoneNumber($message['from'] ?? null);
        $businessPhone = $this->phoneNumber($integration->display_phone_number);
        $outgoing = $fromPhone !== null && $businessPhone !== null && $fromPhone === $businessPhone;
        $contactId = $userId
            ?? $this->businessScopedId($message['from_user_id'] ?? null)
            ?? $this->businessScopedId($message['from_parent_user_id'] ?? null);

        if ($phoneNumber === null && $contactId === null) {
            return false;
        }

        $timestamp = $this->sentAt($message['timestamp'] ?? null);
        $type = is_string($message['type'] ?? null) ? $message['type'] : 'other';
        $content = is_array($message[$type] ?? null) ? $message[$type] : [];
        $storedType = in_array($type, ['text', 'image', 'document', 'audio', 'video'], true)
            ? $type
            : 'other';
        $body = $storedType === 'text'
            ? $this->safeText($content['body'] ?? null, 65535)
            : $this->safeText($content['caption'] ?? null, 65535);
        $historyStatus = is_array($message['history_context'] ?? null)
            ? strtoupper((string) ($message['history_context']['status'] ?? ''))
            : '';
        $status = match ($historyStatus) {
            'DELIVERED' => Message::STATUS_DELIVERED,
            'READ', 'PLAYED' => Message::STATUS_READ,
            'ERROR' => Message::STATUS_FAILED,
            'PENDING' => Message::STATUS_QUEUED,
            default => Message::STATUS_SENT,
        };

        $metadata = [
            'source' => 'coexistence_history',
            'history_phase' => $phase >= 0 ? $phase : null,
            'history_chunk_order' => $chunkOrder >= 0 ? $chunkOrder : null,
            'history_status' => $historyStatus !== '' ? $historyStatus : null,
            'contact_user_id' => $contactId,
            'message_source_type' => $storedType === 'other' ? substr($type, 0, 40) : null,
        ];
        foreach (['id' => 'media_id', 'mime_type' => 'mime_type', 'filename' => 'filename', 'sha256' => 'sha256'] as $source => $target) {
            if (is_string($content[$source] ?? null) && $content[$source] !== '') {
                $metadata[$target] = substr($content[$source], 0, 255);
            }
        }
        $metadata = array_filter($metadata, static fn (mixed $value): bool => $value !== null);

        return DB::transaction(function () use (
            $integration,
            $userId,
            $phoneNumber,
            $username,
            $contactId,
            $messageId,
            $timestamp,
            $storedType,
            $body,
            $outgoing,
            $status,
            $metadata
        ): bool {
            if (Message::query()->where('whatsapp_message_id', $messageId)->exists()) {
                return false;
            }

            $conversation = $this->findOrCreateConversation(
                $integration,
                $phoneNumber,
                $userId ?? $contactId,
                $username
            );
            $existingTimestamp = $conversation->last_message_at;
            $lastMessageAt = $timestamp !== null && (
                $existingTimestamp === null || $timestamp->gt($existingTimestamp)
            )
                ? $timestamp
                : ($existingTimestamp ?? $timestamp);

            try {
                $conversation->messages()->create([
                    'whatsapp_message_id' => $messageId,
                    'direction' => $outgoing ? Message::DIRECTION_OUTGOING : Message::DIRECTION_INCOMING,
                    'sender_type' => $outgoing ? Message::SENDER_ADMIN : Message::SENDER_CUSTOMER,
                    'message_type' => $storedType,
                    'message_body' => $body,
                    'status' => $status,
                    'sent_at' => $timestamp,
                    'read_at' => $status === Message::STATUS_READ ? $timestamp : null,
                    'metadata' => $metadata,
                    'created_at' => $timestamp ?? now(),
                    'updated_at' => now(),
                ]);
            } catch (UniqueConstraintViolationException) {
                return false;
            }

            if ($lastMessageAt !== null) {
                $conversation->last_message_at = $lastMessageAt;
                $conversation->save();
            }

            return true;
        });
    }

    private function findOrCreateConversation(
        WhatsAppIntegration $integration,
        ?string $phoneNumber,
        ?string $userId,
        ?string $username
    ): Conversation {
        $conversation = null;

        if ($userId !== null) {
            $conversation = Conversation::query()
                ->where('user_id', $userId)
                ->where('status', '<>', Conversation::STATUS_CLOSED)
                ->lockForUpdate()
                ->first();
        }

        if ($conversation === null && $phoneNumber !== null) {
            $conversation = Conversation::query()
                ->where('wa_id', $phoneNumber)
                ->where('status', '<>', Conversation::STATUS_CLOSED)
                ->lockForUpdate()
                ->first();
        }

        if ($conversation === null) {
            $conversation = Conversation::query()->create([
                'wa_id' => $phoneNumber,
                'user_id' => $userId,
                'customer_name' => $username,
                'status' => Conversation::STATUS_OPEN,
                'handling_mode' => Conversation::HANDLING_HUMAN,
            ]);

            return $conversation;
        }

        if ($conversation->user_id === null && $userId !== null) {
            $conversation->user_id = $userId;
        }
        if ($conversation->wa_id === null && $phoneNumber !== null) {
            $conversation->wa_id = $phoneNumber;
        }
        if ($conversation->customer_name === null && $username !== null) {
            $conversation->customer_name = $username;
        }
        $conversation->save();

        return $conversation;
    }

    private function updateHistoryProgress(WhatsAppIntegration $integration, int $progress): void
    {
        DB::transaction(function () use ($integration, $progress): void {
            $locked = WhatsAppIntegration::query()
                ->lockForUpdate()
                ->findOrFail($integration->id);
            $currentProgress = $locked->history_sync_progress ?? 0;
            $nextProgress = max($currentProgress, $progress);

            $locked->forceFill([
                'history_sync_progress' => $nextProgress,
                'history_sync_status' => $nextProgress >= 100 ? 'completed' : 'processing',
            ])->save();
        });
    }

    private function businessScopedId(mixed $value): ?string
    {
        if (!is_string($value) || strlen($value) > 160) {
            return null;
        }

        return preg_match('/^[A-Z]{2}(?:\.ENT)?\.[A-Za-z0-9]{1,128}$/D', $value)
            ? $value
            : null;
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

    private function safeText(mixed $value, int $maxLength): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $text = trim($value);

        return $text === '' ? null : mb_substr($text, 0, $maxLength);
    }

    private function sentAt(mixed $timestamp): ?CarbonImmutable
    {
        if (
            (!is_string($timestamp) && !is_int($timestamp)) ||
            !preg_match('/^\d{1,12}$/D', (string) $timestamp)
        ) {
            return null;
        }

        try {
            return CarbonImmutable::createFromTimestamp(
                (int) $timestamp,
                (string) config('app.timezone')
            );
        } catch (\Throwable) {
            return null;
        }
    }
}
