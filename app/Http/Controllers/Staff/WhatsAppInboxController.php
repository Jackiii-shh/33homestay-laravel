<?php

namespace App\Http\Controllers\Staff;

use App\Exceptions\WahaApiException;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Models\WhatsAppAiSetting;
use App\Models\WhatsAppIntegration;
use App\Services\ChatbotService;
use App\Services\WahaApiService;
use App\Services\WhatsAppCloudApiService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class WhatsAppInboxController extends Controller
{
    public function index(Request $request)
    {
        if ($redirect = $this->redirectToCanonicalHttpsOrigin($request)) {
            return $redirect;
        }

        return $this->renderInbox($request);
    }

    public function show(Request $request, Conversation $conversation)
    {
        if ($redirect = $this->redirectToCanonicalHttpsOrigin($request)) {
            return $redirect;
        }

        DB::transaction(function () use ($conversation): void {
            $conversation->messages()
                ->where('direction', Message::DIRECTION_INCOMING)
                ->where('sender_type', Message::SENDER_CUSTOMER)
                ->whereNull('read_at')
                ->update(['read_at' => now()]);
        });

        $conversation->load([
            'assignedUser',
            'messages' => fn ($query) => $query
                ->orderBy('created_at')
                ->orderBy('id'),
        ]);

        return $this->renderInbox($request, $conversation);
    }

    private function redirectToCanonicalHttpsOrigin(Request $request): ?RedirectResponse
    {
        $appUrl = rtrim((string) config('app.url'), '/');
        $canonicalUrl = parse_url($appUrl);

        if (
            !\is_array($canonicalUrl) ||
            ($canonicalUrl['scheme'] ?? null) !== 'https' ||
            empty($canonicalUrl['host'])
        ) {
            return null;
        }

        if (
            strcasecmp($request->getHost(), $canonicalUrl['host']) === 0 &&
            $request->isSecure()
        ) {
            return null;
        }

        return redirect()->to($appUrl.$request->getRequestUri());
    }

    public function unread(): \Illuminate\Http\JsonResponse
    {
        $unreadCounts = Message::query()
            ->select('conversation_id')
            ->selectRaw('COUNT(*) as unread_count')
            ->where('direction', Message::DIRECTION_INCOMING)
            ->where('sender_type', Message::SENDER_CUSTOMER)
            ->whereNull('read_at')
            ->groupBy('conversation_id')
            ->pluck('unread_count', 'conversation_id');

        return response()->json([
            'total_unread' => (int) $unreadCounts->sum(),
            'conversations' => $unreadCounts,
            'latest_message_id' => (int) Message::query()->max('id'),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function aiStatus(ChatbotService $chatbot): JsonResponse
    {
        return response()->json([
            'enabled' => WhatsAppAiSetting::current()->enabled,
            'connected' => $chatbot->fastApiConnected(),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function toggleAiMode(Request $request, ChatbotService $chatbot): JsonResponse|RedirectResponse
    {
        $request->validate([
            'enabled' => ['required', 'boolean'],
        ]);
        $enabled = $request->boolean('enabled');

        if ($enabled && !$chatbot->fastApiConnected()) {
            $message = 'AI Mode tidak dapat diaktifkan: FastAPI belum terhubung atau konfigurasi URL/API key belum benar.';

            return $request->expectsJson()
                ? response()->json(['message' => $message], 422)
                : back()->with('error', $message);
        }

        return $this->persistAiMode($request, $enabled);
    }

    public function disableAiMode(Request $request): JsonResponse|RedirectResponse
    {
        return $this->persistAiMode($request, false);
    }

    private function persistAiMode(Request $request, bool $enabled): JsonResponse|RedirectResponse
    {
        DB::transaction(function () use ($request, $enabled): void {
            $setting = WhatsAppAiSetting::query()->lockForUpdate()->findOrFail(1);

            if ($setting->enabled === $enabled) {
                return;
            }

            $setting->enabled = $enabled;
            $setting->updated_by = $request->user()->id;
            $setting->save();

            ActivityLog::record(
                'whatsapp_ai_mode_changed',
                $setting,
                $enabled
                    ? 'Pengelola mengaktifkan AI Mode global untuk percakapan WAHA.'
                    : 'Pengelola menonaktifkan AI Mode global untuk percakapan WAHA.',
                ['enabled' => $enabled],
                (int) $request->user()->id
            );
        });

        $message = $enabled
            ? 'AI Mode global aktif. Percakapan manual tetap ditangani Pengelola.'
            : 'AI Mode global nonaktif. Pesan tetap masuk ke Inbox tanpa balasan otomatis.';

        return $request->expectsJson()
            ? response()->json(['enabled' => $enabled, 'message' => $message])
            : back()->with('success', $message);
    }

    public function reply(
        Request $request,
        Conversation $conversation,
        WhatsAppCloudApiService $whatsapp,
        WahaApiService $waha
    )
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:4096'],
            'client_request_id' => ['required', 'uuid'],
        ]);
        $body = trim($validated['message']);

        if ($body === '') {
            return back()->withErrors(['message' => 'Pesan tidak boleh kosong.'])->withInput();
        }

        try {
            $result = DB::transaction(function () use ($conversation, $body, $validated): array {
                $lockedConversation = Conversation::query()
                    ->lockForUpdate()
                    ->findOrFail($conversation->id);

                if ($lockedConversation->status === Conversation::STATUS_CLOSED) {
                    return ['error' => 'Percakapan sudah ditutup dan tidak dapat dibalas.'];
                }

                if ($lockedConversation->handling_mode !== Conversation::HANDLING_HUMAN) {
                    return ['error' => 'Ambil alih percakapan sebelum mengirim balasan manual.'];
                }

                $provider = $this->conversationProvider($lockedConversation);
                $existing = Message::query()
                    ->where('client_request_id', $validated['client_request_id'])
                    ->first();

                if ($existing !== null) {
                    if ($existing->conversation_id !== $lockedConversation->id) {
                        return ['error' => 'Permintaan balasan tidak valid.'];
                    }

                    return [
                        'message' => $existing,
                        'duplicate' => true,
                        'provider' => $this->messageProvider($existing, $provider),
                    ];
                }

                $lastCustomerMessage = $lockedConversation->messages()
                    ->where('direction', Message::DIRECTION_INCOMING)
                    ->where('sender_type', Message::SENDER_CUSTOMER)
                    ->orderByDesc('created_at')
                    ->first();

                if (
                    $provider !== 'waha'
                    && (
                        $lastCustomerMessage === null
                        || $lastCustomerMessage->created_at->lte(now()->subHours(24))
                    )
                ) {
                    return ['error' => 'Jendela balasan bebas 24 jam sudah berakhir. Template WhatsApp resmi belum dikonfigurasi.'];
                }

                $message = $lockedConversation->messages()->create([
                    'client_request_id' => $validated['client_request_id'],
                    'direction' => Message::DIRECTION_OUTGOING,
                    'sender_type' => Message::SENDER_ADMIN,
                    'message_type' => 'text',
                    'message_body' => $body,
                    'status' => Message::STATUS_QUEUED,
                    'metadata' => ['provider' => $provider],
                ]);
                $lockedConversation->last_message_at = now();
                $lockedConversation->save();

                return ['message' => $message, 'duplicate' => false, 'provider' => $provider];
            });
        } catch (UniqueConstraintViolationException $e) {
            $existing = Message::query()
                ->where('client_request_id', $validated['client_request_id'])
                ->first();

            if ($existing === null || $existing->conversation_id !== $conversation->id) {
                throw $e;
            }

            $result = [
                'message' => $existing,
                'duplicate' => true,
                'provider' => $this->messageProvider(
                    $existing,
                    $this->conversationProvider($conversation)
                ),
            ];
        }

        if (isset($result['error'])) {
            return redirect()->route('staff.whatsapp.show', $conversation)->with('error', $result['error']);
        }

        /** @var Message $message */
        $message = $result['message'];

        if ($result['provider'] === 'waha') {
            return $this->sendWahaReply($conversation, $message, $result['duplicate'], $waha);
        }

        $recipient = $conversation->recipientIdentifier();
        if ($recipient === null) {
            return redirect()->route('staff.whatsapp.show', $conversation)
                ->with('error', 'Identitas penerima belum tersedia sehingga pesan tidak dikirim.');
        }

        $accepted = $whatsapp->sendText($recipient, $message);
        $message->refresh();

        if ($message->status === Message::STATUS_FAILED) {
            return redirect()->route('staff.whatsapp.show', $conversation)
                ->with('error', 'WhatsApp gagal menerima pesan untuk diproses. Silakan periksa status pesan sebelum mencoba lagi.');
        }

        if ($message->status === Message::STATUS_SENDING) {
            return redirect()->route('staff.whatsapp.show', $conversation)
                ->with('info', 'Pengiriman sedang diproses. Hindari mengirim ulang pesan yang sama.');
        }

        if ($result['duplicate']) {
            return redirect()->route('staff.whatsapp.show', $conversation)->with(
                'info',
                'Permintaan duplikat tidak dikirim ulang. Status pesan saat ini: '.$message->status.'.'
            );
        }

        if (!$accepted) {
            return redirect()->route('staff.whatsapp.show', $conversation)
                ->with('error', 'Pesan belum dapat dipastikan diterima oleh WhatsApp. Periksa status pesan di riwayat.');
        }

        return redirect()->route('staff.whatsapp.show', $conversation)
            ->with('success', 'Pesan diterima oleh WhatsApp untuk proses pengiriman. Status delivery akan diperbarui melalui callback.');
    }

    private function sendWahaReply(
        Conversation $conversation,
        Message $message,
        bool $duplicate,
        WahaApiService $waha
    ): RedirectResponse {
        if ($duplicate) {
            $message->refresh();

            return redirect()->route('staff.whatsapp.show', $conversation)
                ->with('info', 'Permintaan duplikat tidak dikirim ulang. Status pesan saat ini: '.$message->status.'.');
        }

        $recipient = $conversation->wa_id;
        if (!is_string($recipient) || preg_match('/^\+?\d{6,32}$/D', $recipient) !== 1) {
            $this->failWahaMessage($message, ['title' => 'Recipient phone number is invalid.']);

            return redirect()->route('staff.whatsapp.show', $conversation)
                ->with('error', 'Nomor WhatsApp WAHA untuk percakapan ini tidak valid.');
        }

        $claimed = DB::transaction(function () use ($conversation, $message): bool {
            $lockedMessage = Message::query()->lockForUpdate()->findOrFail($message->id);

            if ($lockedMessage->status !== Message::STATUS_QUEUED) {
                return false;
            }

            $lockedConversation = Conversation::query()
                ->lockForUpdate()
                ->findOrFail($conversation->id);

            if (
                $lockedConversation->status === Conversation::STATUS_CLOSED
                || $lockedConversation->handling_mode !== Conversation::HANDLING_HUMAN
            ) {
                $lockedMessage->status = Message::STATUS_FAILED;
                $lockedMessage->metadata = array_merge($lockedMessage->metadata ?? [], [
                    'delivery_error' => [
                        'title' => 'Message cancelled because the conversation is no longer assigned to a human.',
                    ],
                ]);
                $lockedMessage->save();

                return false;
            }

            $lockedMessage->status = Message::STATUS_SENDING;
            $lockedMessage->save();

            return true;
        });

        if (!$claimed) {
            $message->refresh();

            $flashType = $message->status === Message::STATUS_FAILED ? 'error' : 'info';
            $messageText = $message->status === Message::STATUS_FAILED
                ? 'Pesan tidak dikirim karena percakapan berubah atau pengiriman sebelumnya gagal.'
                : 'Permintaan duplikat tidak dikirim ulang. Status pesan saat ini: '.$message->status.'.';

            return redirect()->route('staff.whatsapp.show', $conversation)->with($flashType, $messageText);
        }

        return $this->deliverWahaReply($conversation, $message, $waha);
    }

    public function retryWahaReply(
        Conversation $conversation,
        Message $message,
        WahaApiService $waha
    ): RedirectResponse {
        abort_unless($message->conversation_id === $conversation->id, 404);

        $claimed = DB::transaction(function () use ($conversation, $message): bool {
            $lockedConversation = Conversation::query()
                ->lockForUpdate()
                ->findOrFail($conversation->id);
            $lockedMessage = Message::query()
                ->lockForUpdate()
                ->findOrFail($message->id);
            $metadata = $lockedMessage->metadata ?? [];
            $deliveryError = $metadata['delivery_error'] ?? [];

            if (
                $lockedConversation->status === Conversation::STATUS_CLOSED
                || $lockedConversation->handling_mode !== Conversation::HANDLING_HUMAN
                || $lockedMessage->direction !== Message::DIRECTION_OUTGOING
                || $lockedMessage->sender_type !== Message::SENDER_ADMIN
                || ($metadata['provider'] ?? null) !== 'waha'
                || $lockedMessage->status !== Message::STATUS_FAILED
                || $lockedMessage->whatsapp_message_id !== null
                || ($deliveryError['safe_to_retry'] ?? false) !== true
                || (int) ($metadata['retry_count'] ?? 0) >= 3
            ) {
                return false;
            }

            $metadata['retry_count'] = (int) ($metadata['retry_count'] ?? 0) + 1;
            $lockedMessage->metadata = $metadata;
            $lockedMessage->status = Message::STATUS_SENDING;
            $lockedMessage->save();

            return true;
        });

        if (!$claimed) {
            return redirect()->route('staff.whatsapp.show', $conversation)
                ->with('error', 'Pesan ini tidak memenuhi syarat untuk dikirim ulang dengan aman.');
        }

        return $this->deliverWahaReply($conversation, $message, $waha, true);
    }

    private function deliverWahaReply(
        Conversation $conversation,
        Message $message,
        WahaApiService $waha,
        bool $manualRetry = false
    ): RedirectResponse {
        $recipient = $conversation->wa_id;
        $previousError = $message->metadata['delivery_error'] ?? [];
        $latestIncoming = $conversation->messages()
            ->where('direction', Message::DIRECTION_INCOMING)
            ->orderByDesc('id')
            ->first(['metadata']);
        $refreshRecipient = $manualRetry
            && ($previousError['response_reason'] ?? null) === 'No LID for user';
        $chatId = $refreshRecipient
            ? $recipient
            : ($latestIncoming?->metadata['waha_chat_id']
            ?? $message->metadata['waha_chat_id']
            ?? $recipient);
        $providerMessageId = null;
        $deliveryError = null;

        try {
            $resolvedChatId = $waha->resolveChatId(
                is_string($chatId) ? $chatId : (string) $recipient
            );
            $this->storeWahaChatId($message, $resolvedChatId);
            $providerMessageId = $waha->sendText($resolvedChatId, $message->message_body);
        } catch (WahaApiException $exception) {
            $deliveryError = $exception->deliveryError();
            Log::warning('WAHA manual reply was not confirmed.', [
                'message_id' => $message->id,
                'http_status' => $exception->httpStatus,
                'response_reason' => $exception->responseReason,
                'safe_to_retry' => $exception->safeToRetry,
                'delivery_unknown' => $exception->deliveryUnknown,
            ]);
        }

        if ($providerMessageId === null) {
            $message->refresh();

            if ($message->whatsapp_message_id !== null) {
                return redirect()->route('staff.whatsapp.show', $conversation)
                    ->with('info', 'Webhook WAHA mengonfirmasi pesan ini; status telah disinkronkan.');
            }

            if (($deliveryError['delivery_unknown'] ?? false) === true) {
                $this->recordWahaDeliveryError(
                    $message,
                    $deliveryError ?? ['title' => 'WAHA delivery outcome is unknown.']
                );

                return redirect()->route('staff.whatsapp.show', $conversation)
                    ->with('info', 'Hasil pengiriman belum dapat dipastikan. Periksa WhatsApp sebelum mengirim pesan lain.');
            }

            $this->failWahaMessage(
                $message,
                $deliveryError ?? [
                    'title' => 'WAHA did not confirm the message.',
                    'safe_to_retry' => false,
                    'delivery_unknown' => false,
                ]
            );

            return redirect()->route('staff.whatsapp.show', $conversation)
                ->with('error', 'WAHA menolak pengiriman. Lihat detail error pada pesan di riwayat.');
        }

        try {
            DB::transaction(function () use ($message, $providerMessageId): void {
                $lockedMessage = Message::query()->lockForUpdate()->findOrFail($message->id);

                if ($lockedMessage->whatsapp_message_id === null) {
                    $lockedMessage->whatsapp_message_id = $providerMessageId;
                } elseif ($lockedMessage->whatsapp_message_id !== $providerMessageId) {
                    Log::error('WAHA returned a message ID that differs from its webhook event.', [
                        'message_id' => $lockedMessage->id,
                    ]);
                }

                if ($lockedMessage->status !== Message::STATUS_FAILED) {
                    $lockedMessage->status = Message::STATUS_SENT;
                    $lockedMessage->sent_at ??= now();
                    $metadata = $lockedMessage->metadata ?? [];
                    unset($metadata['delivery_error']);
                    $lockedMessage->metadata = $metadata;
                }

                $lockedMessage->save();
            });
        } catch (UniqueConstraintViolationException $e) {
            $this->failWahaMessage($message, [
                'title' => 'WAHA returned a duplicate message ID.',
                'safe_to_retry' => false,
                'delivery_unknown' => false,
            ]);
            Log::error('WAHA message ID conflicts with an existing inbox message.', [
                'message_id' => $message->id,
                'error_type' => class_basename($e),
            ]);

            return redirect()->route('staff.whatsapp.show', $conversation)
                ->with('error', 'Pesan gagal disimpan dengan aman karena ID WAHA sudah digunakan.');
        }

        $message->refresh();

        if ($message->status === Message::STATUS_FAILED) {
            return redirect()->route('staff.whatsapp.show', $conversation)
                ->with('error', 'Pengiriman WAHA gagal. Status gagal tersimpan di riwayat.');
        }

        return redirect()->route('staff.whatsapp.show', $conversation)
            ->with('success', 'WAHA menerima pesan dan ID pesan tersimpan di riwayat.');
    }

    private function storeWahaChatId(Message $message, string $chatId): void
    {
        DB::transaction(function () use ($message, $chatId): void {
            $lockedMessage = Message::query()->lockForUpdate()->findOrFail($message->id);
            $metadata = $lockedMessage->metadata ?? [];
            $metadata['provider'] = 'waha';
            $metadata['waha_chat_id'] = $chatId;
            $lockedMessage->metadata = $metadata;
            $lockedMessage->save();
        });
    }

    private function recordWahaDeliveryError(Message $message, array $error): void
    {
        DB::transaction(function () use ($message, $error): void {
            $lockedMessage = Message::query()->lockForUpdate()->findOrFail($message->id);
            $metadata = $lockedMessage->metadata ?? [];
            $metadata['provider'] = 'waha';
            $metadata['delivery_error'] = $error;
            $lockedMessage->metadata = $metadata;
            $lockedMessage->save();
        });
    }

    private function failWahaMessage(Message $message, array $error): void
    {
        DB::transaction(function () use ($message, $error): void {
            $lockedMessage = Message::query()->lockForUpdate()->findOrFail($message->id);

            if (in_array($lockedMessage->status, [
                Message::STATUS_SENT,
                Message::STATUS_DELIVERED,
                Message::STATUS_READ,
            ], true)) {
                return;
            }

            $lockedMessage->status = Message::STATUS_FAILED;
            $metadata = $lockedMessage->metadata ?? [];
            $metadata['provider'] = 'waha';
            $metadata['delivery_error'] = $error;
            $lockedMessage->metadata = $metadata;
            $lockedMessage->save();
        });
    }

    private function conversationProvider(Conversation $conversation): string
    {
        $sourceMessage = $conversation->messages()
            ->where('direction', Message::DIRECTION_INCOMING)
            ->orderByDesc('id')
            ->first(['metadata', 'whatsapp_message_id']);

        if ($sourceMessage === null) {
            $sourceMessage = $conversation->messages()
                ->orderByDesc('id')
                ->first(['metadata', 'whatsapp_message_id']);
        }

        return $sourceMessage === null
            ? 'meta'
            : $this->messageProvider($sourceMessage, 'meta');
    }

    private function messageProvider(Message $message, string $fallback): string
    {
        $provider = $message->metadata['provider'] ?? null;

        if (in_array($provider, ['waha', 'meta'], true)) {
            return $provider;
        }

        $messageId = $message->whatsapp_message_id;

        if (is_string($messageId) && preg_match('/^(?:true|false)_.+@(?:c\.us|s\.whatsapp\.net)_/i', $messageId) === 1) {
            return 'waha';
        }

        if (is_string($messageId) && str_starts_with($messageId, 'wamid.')) {
            return 'meta';
        }

        return $fallback;
    }

    public function takeover(Request $request, Conversation $conversation)
    {
        return $this->changeHandlingMode($request, $conversation, Conversation::HANDLING_HUMAN);
    }

    public function returnToAi(Request $request, Conversation $conversation)
    {
        return $this->changeHandlingMode($request, $conversation, Conversation::HANDLING_AI);
    }

    private function changeHandlingMode(Request $request, Conversation $conversation, string $mode)
    {
        $result = DB::transaction(function () use ($request, $conversation, $mode): string {
            $lockedConversation = Conversation::query()
                ->lockForUpdate()
                ->findOrFail($conversation->id);

            if ($lockedConversation->status === Conversation::STATUS_CLOSED) {
                return 'closed';
            }

            $userId = (int) $request->user()->id;
            $oldMode = $lockedConversation->handling_mode;
            $oldAssignee = $lockedConversation->assigned_to;
            $newAssignee = $mode === Conversation::HANDLING_HUMAN ? $userId : null;

            if (
                $mode === Conversation::HANDLING_HUMAN &&
                $oldMode === Conversation::HANDLING_HUMAN &&
                $oldAssignee !== null &&
                $oldAssignee !== $userId
            ) {
                return 'assigned_elsewhere';
            }

            if ($oldMode === $mode && $oldAssignee === $newAssignee) {
                return 'unchanged';
            }

            if (
                $mode === Conversation::HANDLING_HUMAN &&
                $lockedConversation->messages()
                    ->where('direction', Message::DIRECTION_OUTGOING)
                    ->where('sender_type', Message::SENDER_AI)
                    ->where('status', Message::STATUS_SENDING)
                    ->exists()
            ) {
                return 'ai_sending';
            }

            $lockedConversation->handling_mode = $mode;
            $lockedConversation->assigned_to = $newAssignee;
            if ($mode === Conversation::HANDLING_HUMAN) {
                $lockedConversation->status = Conversation::STATUS_PENDING;
            } elseif ($lockedConversation->status === Conversation::STATUS_PENDING) {
                $lockedConversation->status = Conversation::STATUS_OPEN;
            }
            $lockedConversation->save();

            ActivityLog::record(
                $mode === Conversation::HANDLING_HUMAN ? 'whatsapp_takeover' : 'whatsapp_return_to_ai',
                $lockedConversation,
                $mode === Conversation::HANDLING_HUMAN
                    ? 'Pengelola mengambil alih percakapan WhatsApp.'
                    : 'Percakapan WhatsApp dikembalikan ke mode AI.',
                [
                    'previous_mode' => $oldMode,
                    'previous_assigned_to' => $oldAssignee,
                    'handling_mode' => $mode,
                    'assigned_to' => $newAssignee,
                ],
                $userId
            );

            return 'changed';
        });

        if ($result === 'closed') {
            return redirect()->route('staff.whatsapp.show', $conversation)
                ->with('error', 'Percakapan yang sudah ditutup tidak dapat diubah.');
        }

        if ($result === 'unchanged') {
            return redirect()->route('staff.whatsapp.show', $conversation)->with('info', 'Mode percakapan sudah sesuai.');
        }

        if ($result === 'assigned_elsewhere') {
            return redirect()->route('staff.whatsapp.show', $conversation)
                ->with('info', 'Percakapan sudah diambil alih oleh Pengelola lain.');
        }

        if ($result === 'ai_sending') {
            return redirect()->route('staff.whatsapp.show', $conversation)
                ->with('info', 'Balasan AI sedang dikirim. Tunggu statusnya selesai, lalu coba takeover kembali.');
        }

        return redirect()->route('staff.whatsapp.show', $conversation)->with(
            'success',
            $mode === Conversation::HANDLING_HUMAN
                ? 'Percakapan diambil alih dan ditugaskan kepada Anda.'
                : 'Percakapan dikembalikan ke mode AI.'
        );
    }

    private function renderInbox(Request $request, ?Conversation $selected = null)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in([
                Conversation::STATUS_OPEN,
                Conversation::STATUS_PENDING,
                Conversation::STATUS_CLOSED,
            ])],
            'mode' => ['nullable', Rule::in([
                Conversation::HANDLING_AI,
                Conversation::HANDLING_HUMAN,
            ])],
        ]);

        $query = Conversation::query()
            ->with(['assignedUser', 'latestMessage'])
            ->withCount([
                'messages as unread_count' => fn (Builder $messages) => $messages
                    ->where('direction', Message::DIRECTION_INCOMING)
                    ->where('sender_type', Message::SENDER_CUSTOMER)
                    ->whereNull('read_at'),
            ]);

        if (!empty($filters['q'])) {
            $search = trim($filters['q']);
            $query->where(function (Builder $builder) use ($search): void {
                $builder->where('customer_name', 'like', '%'.$search.'%')
                        ->orWhere('wa_id', 'like', '%'.$search.'%')
                        ->orWhere('user_id', 'like', '%'.$search.'%');
            });
        }

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (!empty($filters['mode'])) {
            $query->where('handling_mode', $filters['mode']);
        }

        $conversations = $query
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $lastCustomerMessage = $selected?->messages()
            ->where('direction', Message::DIRECTION_INCOMING)
            ->where('sender_type', Message::SENDER_CUSTOMER)
            ->orderByDesc('created_at')
            ->first();
        $replyProvider = $selected === null ? 'meta' : $this->conversationProvider($selected);
        $lastModeActivity = $selected === null
            ? null
            : ActivityLog::query()
                ->with('user')
                ->where('subject_type', Conversation::class)
                ->where('subject_id', $selected->id)
                ->whereIn('action', [
                    'whatsapp_takeover',
                    'whatsapp_return_to_ai',
                    'whatsapp_auto_handover',
                ])
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->first();
        $lastAssignedId = $lastModeActivity === null
            ? null
            : (in_array($lastModeActivity->action, [
                'whatsapp_return_to_ai',
                'whatsapp_auto_handover',
            ], true)
                ? ($lastModeActivity->properties['previous_assigned_to'] ?? null)
                : ($lastModeActivity->properties['assigned_to'] ?? null));
        $lastHumanAssignee = is_numeric($lastAssignedId)
            ? User::query()->find((int) $lastAssignedId)
            : null;
        $latestMessageId = (int) Message::query()->max('id');
        $customerWindowExpiresAt = $lastCustomerMessage?->created_at?->copy()->addHours(24);
        $canSendManualReply = $selected !== null
            && $selected->status !== Conversation::STATUS_CLOSED
            && $selected->handling_mode === Conversation::HANDLING_HUMAN
            && (
                $replyProvider === 'waha'
                || (
                    $lastCustomerMessage !== null
                    && $lastCustomerMessage->created_at->gt(now()->subHours(24))
                )
            );
        $integrationState = Str::random(64);
        $request->session()->put('whatsapp_embedded_signup_state', $integrationState);

        return view('staff.whatsapp.index', [
            'conversations' => $conversations,
            'selectedConversation' => $selected,
            'whatsappAiModeEnabled' => WhatsAppAiSetting::current()->enabled,
            'filters' => $filters,
            'latestMessageId' => $latestMessageId,
            'unreadTotal' => Message::query()
                ->where('direction', Message::DIRECTION_INCOMING)
                ->where('sender_type', Message::SENDER_CUSTOMER)
                ->whereNull('read_at')
                ->count(),
            'canSendManualReply' => $canSendManualReply,
            'replyProvider' => $replyProvider,
            'customerWindowExpiresAt' => $customerWindowExpiresAt,
            'replyRequestId' => (string) Str::uuid(),
            'lastModeActivity' => $lastModeActivity,
            'lastHumanAssignee' => $lastHumanAssignee,
            'whatsappIntegration' => WhatsAppIntegration::query()
                ->primary()
                ->first([
                    'id',
                    'integration_key',
                    'waba_id',
                    'phone_number_id',
                    'business_name',
                    'display_phone_number',
                    'platform_type',
                    'is_on_biz_app',
                    'status',
                    'coexistence_connected_at',
                    'last_checked_at',
                    'last_webhook_received_at',
                    'last_webhook_field',
                    'contacts_sync_status',
                    'history_sync_status',
                    'history_sync_progress',
                ]),
            'whatsappIntegrationState' => $integrationState,
            'whatsappEmbeddedSignupAppId' => config('services.whatsapp.app_id'),
            'whatsappEmbeddedSignupConfigId' => config('services.whatsapp.embedded_signup_config_id'),
            'whatsappGraphApiVersion' => config('services.whatsapp.api_version'),
        ]);
    }
}
