<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Models\WhatsAppIntegration;
use App\Services\WhatsAppCloudApiService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
        ]);
    }

    public function reply(Request $request, Conversation $conversation, WhatsAppCloudApiService $whatsapp)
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

                $existing = Message::query()
                    ->where('client_request_id', $validated['client_request_id'])
                    ->first();

                if ($existing !== null) {
                    if ($existing->conversation_id !== $lockedConversation->id) {
                        return ['error' => 'Permintaan balasan tidak valid.'];
                    }

                    return ['message' => $existing, 'duplicate' => true];
                }

                $lastCustomerMessage = $lockedConversation->messages()
                    ->where('direction', Message::DIRECTION_INCOMING)
                    ->where('sender_type', Message::SENDER_CUSTOMER)
                    ->orderByDesc('created_at')
                    ->first();

                if (
                    $lastCustomerMessage === null ||
                    $lastCustomerMessage->created_at->lte(now()->subHours(24))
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
                ]);
                $lockedConversation->last_message_at = now();
                $lockedConversation->save();

                return ['message' => $message, 'duplicate' => false];
            });
        } catch (UniqueConstraintViolationException $e) {
            $existing = Message::query()
                ->where('client_request_id', $validated['client_request_id'])
                ->first();

            if ($existing === null || $existing->conversation_id !== $conversation->id) {
                throw $e;
            }

            $result = ['message' => $existing, 'duplicate' => true];
        }

        if (isset($result['error'])) {
            return redirect()->route('staff.whatsapp.show', $conversation)->with('error', $result['error']);
        }

        /** @var Message $message */
        $message = $result['message'];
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
        $customerWindowExpiresAt = $lastCustomerMessage?->created_at?->copy()->addHours(24);
        $canSendManualReply = $selected !== null
            && $selected->status !== Conversation::STATUS_CLOSED
            && $selected->handling_mode === Conversation::HANDLING_HUMAN
            && $lastCustomerMessage !== null
            && $lastCustomerMessage->created_at->gt(now()->subHours(24));
        $integrationState = Str::random(64);
        $request->session()->put('whatsapp_embedded_signup_state', $integrationState);

        return view('staff.whatsapp.index', [
            'conversations' => $conversations,
            'selectedConversation' => $selected,
            'filters' => $filters,
            'unreadTotal' => Message::query()
                ->where('direction', Message::DIRECTION_INCOMING)
                ->where('sender_type', Message::SENDER_CUSTOMER)
                ->whereNull('read_at')
                ->count(),
            'canSendManualReply' => $canSendManualReply,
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
