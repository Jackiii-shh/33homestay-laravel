<?php

namespace App\Http\Controllers;

use App\Exceptions\WahaApiException;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\ActivityLog;
use App\Models\WhatsAppAiSetting;
use App\Services\ChatbotService;
use App\Services\WhatsAppExtractorService;
use App\Services\WahaApiService;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Menerima event terautentikasi dari WAHA Docker.
 */
class WahaWebhookController extends Controller
{
    // -------------------------------------------------------------------------
    // POST /webhooks/waha
    // -------------------------------------------------------------------------
    public function receive(
        Request $request,
        ChatbotService $chatbot,
        WhatsAppExtractorService $extractor,
        WahaApiService $waha
    ): JsonResponse
    {
        $secret = (string) config('services.waha.webhook_secret', '');

        if ($secret === '') {
            Log::error('WAHA webhook ditolak: secret belum dikonfigurasi.');
            return response()->json(['status' => 'webhook_not_configured'], 503);
        }

        $signature = $request->header('X-Webhook-Hmac');
        $algorithm = strtolower((string) $request->header('X-Webhook-Hmac-Algorithm', ''));

        if (
            !is_string($signature)
            || $algorithm !== 'sha512'
            || !hash_equals(hash_hmac('sha512', $request->getContent(), $secret), $signature)
        ) {
            Log::warning('WAHA webhook ditolak: autentikasi HMAC tidak valid.', [
                'request_id' => $request->header('X-Webhook-Request-Id'),
            ]);

            return response()->json(['status' => 'unauthorized'], 401);
        }

        $payload = json_decode($request->getContent(), true);

        if (!is_array($payload)) {
            Log::warning('WAHA webhook ditolak: payload JSON tidak valid.');
            return response()->json(['status' => 'invalid_payload'], 400);
        }

        $event   = $payload['event'] ?? null;
        $session = $payload['session'] ?? null;

        Log::debug('WAHA webhook received.', [
            'event'   => is_string($event) ? $event : 'unknown',
            'session' => is_string($session) ? $session : 'unknown',
        ]);

        // Hanya proses event dari session yang dikonfigurasi.
        $configuredSession = (string) config('services.waha.session', '33homestay');
        if (!is_string($session) || $session === '') {
            Log::warning('WAHA webhook ditolak: nama session tidak valid.');
            return response()->json(['status' => 'invalid_session'], 422);
        }

        if ($session !== $configuredSession) {
            Log::notice('WAHA webhook event diabaikan dari session lain.', [
                'event' => is_string($event) ? $event : 'unknown',
            ]);
            return response()->json(['status' => 'ignored_session']);
        }

        try {
            if ($event === 'message' || $event === 'message.any') {
                if (!$this->handleMessage($payload, $chatbot, $extractor, $waha)) {
                    return response()->json(['status' => 'invalid_message_event'], 422);
                }
            } elseif ($event === 'session.status') {
                $this->handleSessionStatus($payload);
            } else {
                Log::debug('WAHA webhook event diabaikan.', [
                    'event' => is_string($event) ? $event : 'unknown',
                ]);
            }
        } catch (QueryException $e) {
            Log::error('WAHA webhook gagal menyimpan event.', [
                'event'      => is_string($event) ? $event : 'unknown',
                'error_type' => class_basename($e),
            ]);

            return response()->json(['status' => 'processing_failed'], 500);
        }

        return response()->json(['status' => 'ok']);
    }

    // -------------------------------------------------------------------------
    // Handler: pesan masuk
    // -------------------------------------------------------------------------
    private function handleMessage(
        array $payload,
        ChatbotService $chatbot,
        WhatsAppExtractorService $extractor,
        WahaApiService $waha
    ): bool
    {
        $p = $payload['payload'] ?? null;

        if (!is_array($p)) {
            Log::warning('WAHA webhook: message payload tidak valid.');
            return false;
        }

        $messageId = $p['id'] ?? null;
        $fromMe    = $p['fromMe'] ?? null;

        if (!is_string($messageId) || trim($messageId) === '' || !is_bool($fromMe)) {
            Log::warning('WAHA webhook: ID atau arah pesan tidak valid.', [
                'payload_keys' => array_keys($p),
            ]);
            return false;
        }

        // Ambil nomor pengirim atau penerima.
        $rawFrom   = $p['from'] ?? null;
        $rawTo     = $p['to'] ?? null;
        $chatId    = $fromMe ? $rawTo : $rawFrom;

        if (!is_string($chatId) || $chatId === '') {
            Log::warning('WAHA webhook: chat ID tidak ditemukan.');
            return false;
        }

        // Normalisasi: "628xxx@c.us" → "628xxx"
        $waId = $this->normalizeWaId($chatId);

        if ($waId === null) {
            Log::warning('WAHA webhook: wa_id tidak dapat dinormalisasi.', [
                'message_id_present' => true,
            ]);
            return false;
        }

        // Nama kontak (opsional, bisa null)
        $customerName = null;
        $pushName     = $payload['me']['pushName'] ?? ($p['_data']['notifyName'] ?? null);
        if (!$fromMe && is_string($pushName) && $pushName !== '') {
            $customerName = mb_substr(trim($pushName), 0, 255);
        }

        // Tipe dan isi pesan
        [$messageType, $messageBody, $metadata] = $this->parseMessageContent($p);
        $metadata['provider'] = 'waha';
        $wahaChatId = WahaApiService::normalizeChatId($chatId);
        if ($wahaChatId !== null) {
            $metadata['waha_chat_id'] = $wahaChatId;
        }

        // Waktu pesan
        $sentAt = $this->parseSentAt($p['timestamp'] ?? null);

        // Arah pesan
        $direction  = $fromMe ? Message::DIRECTION_OUTGOING : Message::DIRECTION_INCOMING;
        $senderType = $fromMe ? Message::SENDER_ADMIN : Message::SENDER_CUSTOMER;
        $status     = $fromMe ? Message::STATUS_SENT : Message::STATUS_RECEIVED;

        $this->storeMessage(
            $messageId,
            $waId,
            $customerName,
            $direction,
            $senderType,
            $messageType,
            $messageBody,
            $status,
            $sentAt,
            $metadata,
        );

        if (!$fromMe) {
            $incoming = Message::query()
                ->with('conversation')
                ->where('whatsapp_message_id', $messageId)
                ->first();

            if ($incoming !== null) {
                $this->maybeReplyWithAi($incoming, $chatbot, $extractor, $waha);
            }
        }

        return true;
    }

    private function maybeReplyWithAi(
        Message $incoming,
        ChatbotService $chatbot,
        WhatsAppExtractorService $extractor,
        WahaApiService $waha
    ): void {
        $conversation = $incoming->conversation;

        if (
            !WhatsAppAiSetting::current()->enabled
            || $conversation->handling_mode !== Conversation::HANDLING_AI
            || $conversation->status === Conversation::STATUS_CLOSED
        ) {
            return;
        }

        $sourceMessageId = $incoming->whatsapp_message_id;

        if (
            !is_string($sourceMessageId)
            || $sourceMessageId === ''
            || Message::query()
                ->where('conversation_id', $conversation->id)
                ->where('sender_type', Message::SENDER_AI)
                ->where('metadata->trigger_message_id', $sourceMessageId)
                ->exists()
        ) {
            return;
        }

        if (
            $incoming->message_type !== 'text'
            || !is_string($incoming->message_body)
            || trim($incoming->message_body) === ''
        ) {
            $this->handoverToHuman($conversation, 'unsupported_message');

            return;
        }

        try {
            $result = $chatbot->reply(
                $this->conversationHistory($conversation, $incoming),
                $incoming->message_body
            );
        } catch (Throwable $e) {
            $this->handoverToHuman($conversation, 'chatbot_processing_failed');
            Log::error('WAHA AI: pemrosesan pesan gagal.', [
                'error_type' => class_basename($e),
            ]);

            return;
        }

        if (($result['mode'] ?? null) !== 'fastapi') {
            $this->handoverToHuman($conversation, 'ai_service_unavailable');
            Log::warning('WAHA AI: tidak ada balasan otomatis karena FastAPI tidak berhasil digunakan.', [
                'mode' => is_string($result['mode'] ?? null) ? $result['mode'] : 'unknown',
            ]);

            return;
        }

        $intent = is_string($result['intent'] ?? null) ? $result['intent'] : 'unknown';
        $actions = is_array($result['actions'] ?? null) ? $result['actions'] : [];
        $reply = trim((string) ($result['reply'] ?? ''));
        $requiresHuman = in_array($intent, ['reservasi', 'hubungi_admin'], true)
            || $actions !== []
            || $reply === '';

        if ($requiresHuman) {
            if ($intent === 'reservasi') {
                try {
                    $extractor->extract($incoming->message_body);
                } catch (Throwable $e) {
                    Log::warning('WAHA AI: ekstraksi data reservasi gagal; pesan tetap dialihkan ke Pengelola.', [
                        'error_type' => class_basename($e),
                    ]);
                }
            }

            $this->handoverToHuman($conversation, 'ai_intent_or_escalation', [
                'intent' => $intent,
                'booking_extraction_requested' => $intent === 'reservasi',
            ]);

            return;
        }

        $outgoing = $this->storeAiReply($conversation, $incoming, $reply, $intent);

        if ($outgoing !== null) {
            $this->sendAiReply($conversation, $outgoing, $waha);
        }
    }

    /**
     * @return array<int, array{role: string, content: string}>
     */
    private function conversationHistory(Conversation $conversation, Message $incoming): array
    {
        return $conversation->messages()
            ->where('id', '<', $incoming->id)
            ->whereNotNull('message_body')
            ->where('message_body', '<>', '')
            ->orderByDesc('id')
            ->limit(8)
            ->get(['direction', 'message_body'])
            ->reverse()
            ->map(static fn (Message $message): array => [
                'role' => $message->direction === Message::DIRECTION_INCOMING ? 'user' : 'assistant',
                'content' => $message->message_body,
            ])
            ->values()
            ->all();
    }

    private function storeAiReply(
        Conversation $conversation,
        Message $incoming,
        string $reply,
        string $intent
    ): ?Message {
        return DB::transaction(function () use ($conversation, $incoming, $reply, $intent): ?Message {
            $lockedSetting = WhatsAppAiSetting::query()->lockForUpdate()->findOrFail(1);
            $lockedConversation = Conversation::query()->lockForUpdate()->findOrFail($conversation->id);

            if (
                !$lockedSetting->enabled
                || $lockedConversation->handling_mode !== Conversation::HANDLING_AI
                || $lockedConversation->status === Conversation::STATUS_CLOSED
            ) {
                return null;
            }

            $existing = Message::query()
                ->where('conversation_id', $lockedConversation->id)
                ->where('sender_type', Message::SENDER_AI)
                ->where('metadata->trigger_message_id', $incoming->whatsapp_message_id)
                ->first();

            if ($existing !== null) {
                return null;
            }

            $outgoing = $lockedConversation->messages()->create([
                'client_request_id' => (string) Str::uuid(),
                'direction' => Message::DIRECTION_OUTGOING,
                'sender_type' => Message::SENDER_AI,
                'message_type' => 'text',
                'message_body' => $reply,
                'status' => Message::STATUS_SENDING,
                'metadata' => [
                    'provider' => 'waha',
                    'trigger_message_id' => $incoming->whatsapp_message_id,
                    'intent' => $intent,
                    'waha_chat_id' => $incoming->metadata['waha_chat_id'] ?? null,
                ],
            ]);

            $lockedConversation->forceFill(['last_message_at' => now()])->save();

            return $outgoing;
        });
    }

    private function sendAiReply(
        Conversation $conversation,
        Message $message,
        WahaApiService $waha
    ): void {
        $messageId = null;
        $chatId = $message->metadata['waha_chat_id'] ?? $conversation->wa_id;

        try {
            $resolvedChatId = $waha->resolveChatId(
                is_string($chatId) ? $chatId : (string) $conversation->wa_id
            );
            DB::transaction(function () use ($message, $resolvedChatId): void {
                $lockedMessage = Message::query()->lockForUpdate()->findOrFail($message->id);
                $metadata = $lockedMessage->metadata ?? [];
                $metadata['provider'] = 'waha';
                $metadata['waha_chat_id'] = $resolvedChatId;
                $lockedMessage->metadata = $metadata;
                $lockedMessage->save();
            });

            $message->refresh();
            if ($message->whatsapp_message_id !== null) {
                return;
            }

            $messageId = $waha->sendText($resolvedChatId, (string) $message->message_body);
        } catch (WahaApiException $e) {
            $deliveryError = $e->deliveryError();
            Log::warning('WAHA AI: delivery was not confirmed.', [
                'message_id' => $message->id,
                'http_status' => $e->httpStatus,
                'response_reason' => $e->responseReason,
                'safe_to_retry' => $e->safeToRetry,
                'delivery_unknown' => $e->deliveryUnknown,
            ]);
        } catch (Throwable $e) {
            $deliveryError = [
                'title' => 'WAHA delivery outcome could not be confirmed.',
                'safe_to_retry' => false,
                'delivery_unknown' => true,
            ];
            Log::error('WAHA AI: unexpected delivery failure.', [
                'message_id' => $message->id,
                'error_type' => class_basename($e),
            ]);
        }

        $message->refresh();

        if ($message->whatsapp_message_id !== null) {
            return;
        }

        if ($messageId !== null) {
            DB::transaction(function () use ($message, $messageId): void {
                $lockedMessage = Message::query()->lockForUpdate()->findOrFail($message->id);

                if ($lockedMessage->whatsapp_message_id === null) {
                    $lockedMessage->whatsapp_message_id = $messageId;
                } elseif ($lockedMessage->whatsapp_message_id !== $messageId) {
                    Log::error('WAHA AI returned a message ID that differs from its webhook event.', [
                        'message_id' => $lockedMessage->id,
                    ]);
                }

                if (!in_array($lockedMessage->status, [
                    Message::STATUS_FAILED,
                    Message::STATUS_DELIVERED,
                    Message::STATUS_READ,
                ], true)) {
                    $lockedMessage->status = Message::STATUS_SENT;
                    $lockedMessage->sent_at ??= now();
                    $metadata = $lockedMessage->metadata ?? [];
                    unset($metadata['delivery_error']);
                    $lockedMessage->metadata = $metadata;
                }

                $lockedMessage->save();
            });

            return;
        }

        $deliveryError ??= [
            'title' => 'WAHA did not confirm the message.',
            'safe_to_retry' => false,
            'delivery_unknown' => false,
        ];
        $deliveryUnknown = ($deliveryError['delivery_unknown'] ?? false) === true;

        DB::transaction(function () use ($message, $deliveryError, $deliveryUnknown): void {
            $lockedMessage = Message::query()->lockForUpdate()->findOrFail($message->id);
            if ($lockedMessage->whatsapp_message_id !== null) {
                return;
            }

            $metadata = $lockedMessage->metadata ?? [];
            $metadata['provider'] = 'waha';
            $metadata['delivery_error'] = $deliveryError;
            $lockedMessage->metadata = $metadata;

            if (!$deliveryUnknown && !in_array($lockedMessage->status, [
                Message::STATUS_DELIVERED,
                Message::STATUS_READ,
            ], true)) {
                $lockedMessage->status = Message::STATUS_FAILED;
            }

            $lockedMessage->save();
        });

        $this->handoverToHuman(
            $conversation,
            $deliveryUnknown ? 'waha_send_unconfirmed' : 'waha_send_failed'
        );
        Log::warning('WAHA AI: reply was not confirmed; handed to admin without an automatic retry.', [
            'message_id' => $message->id,
            'delivery_unknown' => $deliveryUnknown,
        ]);
    }

    /**
     * @param array<string, mixed> $details
     */
    private function handoverToHuman(
        Conversation $conversation,
        string $reason,
        array $details = []
    ): void {
        DB::transaction(function () use ($conversation, $reason, $details): void {
            $lockedConversation = Conversation::query()
                ->lockForUpdate()
                ->find($conversation->id);

            if (
                $lockedConversation === null
                || $lockedConversation->status === Conversation::STATUS_CLOSED
                || $lockedConversation->handling_mode === Conversation::HANDLING_HUMAN
            ) {
                return;
            }

            $previousAssignee = $lockedConversation->assigned_to;
            $lockedConversation->handling_mode = Conversation::HANDLING_HUMAN;
            $lockedConversation->status = Conversation::STATUS_PENDING;
            $lockedConversation->save();

            ActivityLog::record(
                'whatsapp_auto_handover',
                $lockedConversation,
                'AI mengarahkan percakapan WAHA ke mode Pengelola.',
                [
                    'previous_mode' => Conversation::HANDLING_AI,
                    'previous_assigned_to' => $previousAssignee,
                    'handling_mode' => Conversation::HANDLING_HUMAN,
                    'assigned_to' => $previousAssignee,
                    'trigger' => $reason,
                ] + $details
            );
        });
    }

    // -------------------------------------------------------------------------
    // Handler: perubahan status session
    // -------------------------------------------------------------------------
    private function handleSessionStatus(array $payload): void
    {
        $status = $payload['payload']['status'] ?? null;
        $eventId = $payload['id'] ?? $payload['timestamp'] ?? null;

        Log::info('WAHA session status changed.', [
            'status' => is_string($status) ? $status : 'unknown',
        ]);

        Cache::put(
            'waha_session_status',
            is_string($status) ? $status : 'UNKNOWN',
            now()->addMinutes(10)
        );

        if ($status === WahaApiService::STATUS_SCAN_QR) {
            if (is_string($eventId) && $eventId !== '') {
                Cache::put('waha_qr_revision', $eventId, now()->addHours(2));
            } elseif (is_int($eventId) || is_float($eventId)) {
                Cache::put('waha_qr_revision', (string) $eventId, now()->addHours(2));
            }

            return;
        }

        Cache::forget('waha_qr_revision');
    }

    // -------------------------------------------------------------------------
    // Simpan pesan ke conversations + messages (idempoten)
    // -------------------------------------------------------------------------
    private function storeMessage(
        string  $messageId,
        string  $waId,
        ?string $customerName,
        string  $direction,
        string  $senderType,
        string  $messageType,
        ?string $messageBody,
        string  $status,
        ?string $sentAt,
        array   $metadata,
    ): void {
        for ($attempt = 0; $attempt < 3; $attempt++) {
            try {
                DB::transaction(function () use (
                    $messageId, $waId, $customerName,
                    $direction, $senderType, $messageType, $messageBody,
                    $status, $sentAt, $metadata
                ): void {
                    // Double-check di dalam transaksi (database-level)
                    $existing = Message::query()
                        ->where('whatsapp_message_id', $messageId)
                        ->lockForUpdate()
                        ->first();

                    if ($existing !== null) {
                        return;
                    }

                    // Cari atau buat conversation
                    $conversation = Conversation::query()
                        ->where('wa_id', $waId)
                        ->where('status', '<>', Conversation::STATUS_CLOSED)
                        ->lockForUpdate()
                        ->first();

                    if ($conversation === null) {
                        $conversation = Conversation::create([
                            'wa_id'          => $waId,
                            'customer_name'  => $customerName,
                            'status'         => Conversation::STATUS_OPEN,
                            'handling_mode'  => WhatsAppAiSetting::current()->enabled
                                ? Conversation::HANDLING_AI
                                : Conversation::HANDLING_HUMAN,
                        ]);
                    } elseif ($customerName !== null && $conversation->customer_name !== $customerName) {
                        $conversation->customer_name = $customerName;
                        $conversation->save();
                    }

                    if (
                        $direction === Message::DIRECTION_OUTGOING
                        && in_array($senderType, [Message::SENDER_ADMIN, Message::SENDER_AI], true)
                    ) {
                        $pendingMessage = $conversation->messages()
                            ->where('direction', Message::DIRECTION_OUTGOING)
                            ->whereIn('sender_type', [Message::SENDER_ADMIN, Message::SENDER_AI])
                            ->where('status', Message::STATUS_SENDING)
                            ->whereNull('whatsapp_message_id')
                            ->where('message_body', $messageBody)
                            ->where('metadata->provider', 'waha')
                            ->orderBy('id')
                            ->lockForUpdate()
                            ->first();

                        if ($pendingMessage !== null) {
                            $pendingMessage->whatsapp_message_id = $messageId;
                            $pendingMessage->status = Message::STATUS_SENT;
                            $pendingMessage->sent_at ??= $sentAt;
                            $pendingMessage->save();

                            $conversation->forceFill(['last_message_at' => now()])->save();

                            return;
                        }
                    }

                    $conversation->messages()->create([
                        'whatsapp_message_id' => $messageId,
                        'direction'           => $direction,
                        'sender_type'         => $senderType,
                        'message_type'        => $messageType,
                        'message_body'        => $messageBody,
                        'status'              => $status,
                        'sent_at'             => $sentAt,
                        'metadata'            => $metadata !== [] ? $metadata : null,
                    ]);

                    $conversation->forceFill(['last_message_at' => now()])->save();
                });

                return;
            } catch (UniqueConstraintViolationException $e) {
                if (Message::query()->where('whatsapp_message_id', $messageId)->exists()) {
                    return;
                }

                if ($attempt === 2) {
                    throw $e;
                }
            }
        }
    }

    // -------------------------------------------------------------------------
    // Helper: normalisasi chatId → wa_id digits only
    // -------------------------------------------------------------------------
    private function normalizeWaId(string $chatId): ?string
    {
        // Format WAHA: "628xxx@c.us" atau "628xxx@s.whatsapp.net"
        $bare = explode('@', $chatId)[0];
        $bare = preg_replace('/\D+/', '', $bare) ?? '';
        return ($bare !== '') ? $bare : null;
    }

    // -------------------------------------------------------------------------
    // Helper: parse tipe dan isi pesan
    // -------------------------------------------------------------------------
    private function parseMessageContent(array $p): array
    {
        $sourceType    = is_string($p['type'] ?? null) ? $p['type'] : 'unknown';
        $supportedTypes = ['text', 'image', 'document', 'audio', 'video'];
        $messageType   = in_array($sourceType, $supportedTypes, true) ? $sourceType : 'other';
        $metadata      = [];

        if (
            $messageType === 'text'
            || ($messageType === 'other' && is_string($p['body'] ?? null) && $p['body'] !== '')
        ) {
            $messageType = 'text';
            $body = $p['body'] ?? null;
        } else {
            // Untuk media, caption jadi body jika ada
            $body = $p['caption'] ?? null;
            $media = $p['media'] ?? [];
            if (is_array($media)) {
                foreach (['mimetype', 'filename', 'url'] as $key) {
                    if (is_string($media[$key] ?? null) && $media[$key] !== '') {
                        $metadata[$key] = substr($media[$key], 0, 255);
                    }
                }
            }
            if ($messageType === 'other') {
                $metadata['source_type'] = substr($sourceType, 0, 40);
            }
        }

        return [
            $messageType,
            is_string($body) && $body !== '' ? $body : null,
            $metadata,
        ];
    }

    // -------------------------------------------------------------------------
    // Helper: parse timestamp UNIX → datetime string
    // -------------------------------------------------------------------------
    private function parseSentAt(mixed $timestamp): ?string
    {
        if ($timestamp === null) {
            return null;
        }

        // WAHA kirim timestamp dalam detik (integer) atau milliseconds (integer > 1e12)
        if (!is_int($timestamp) && !is_string($timestamp)) {
            return null;
        }

        $ts = (int) $timestamp;
        // Kalau dalam milidetik, konversi ke detik
        if ($ts > 1_000_000_000_000) {
            $ts = intdiv($ts, 1000);
        }

        $date = DateTimeImmutable::createFromFormat('U', (string) $ts);
        if ($date === false) {
            return null;
        }

        return $date
            ->setTimezone(new DateTimeZone((string) config('app.timezone', 'Asia/Jakarta')))
            ->format('Y-m-d H:i:s');
    }
}
