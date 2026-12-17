<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Services\WhatsAppCloudApiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class WhatsAppInboxActionsTest extends TestCase
{
    use RefreshDatabase;

    private const APP_SECRET = 'test-webhook-secret';
    private const WABA_ID = '111111111111111';
    private const PHONE_NUMBER_ID = '222222222222222';
    private const SENDER = '6281111111111';
    private const ACCESS_TOKEN = 'test-access-token';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.whatsapp.app_secret' => self::APP_SECRET,
            'services.whatsapp.access_token' => self::ACCESS_TOKEN,
            'services.whatsapp.waba_id' => self::WABA_ID,
            'services.whatsapp.phone_number_id' => self::PHONE_NUMBER_ID,
            'services.whatsapp.api_version' => 'v27.0',
            'services.fastapi.url' => 'https://ai.test',
            'services.fastapi.key' => 'test-fastapi-key',
            'services.fastapi.timeout' => 5,
            'services.fastapi.confidence_threshold' => 0.6,
            'services.waha.base_url' => 'http://waha.test',
            'services.waha.api_key' => 'test-waha-api-key',
            'services.waha.session' => 'test-session',
        ]);
    }

    public function test_pengelola_can_send_waha_reply_without_meta_window_and_duplicate_click_is_idempotent(): void
    {
        $staff = $this->user('pengelola');
        $conversation = $this->humanConversation();
        $incoming = $this->incomingWahaMessage($conversation);
        $incoming->forceFill([
            'created_at' => now()->subHours(30),
            'metadata' => null,
        ])->save();
        Http::fake(function (ClientRequest $request) {
            if (str_contains($request->url(), '/api/contacts/check-exists?')) {
                return Http::response([
                    'numberExists' => true,
                    'chatId' => '6281111111111@c.us',
                ]);
            }

            if (str_ends_with($request->url(), '/api/sendText')) {
                return Http::response([
                    'id' => 'true_6282222222222@c.us_waha-reply-1',
                ]);
            }

            return Http::response([], 404);
        });
        $payload = [
            'message' => 'Balasan dikirim melalui WAHA.',
            'client_request_id' => (string) Str::uuid(),
        ];

        $response = $this->actingAs($staff)
            ->post(route('staff.whatsapp.reply', $conversation), $payload);

        $response->assertRedirect(route('staff.whatsapp.show', $conversation));
        $this->post(route('staff.whatsapp.reply', $conversation), $payload)
            ->assertRedirect(route('staff.whatsapp.show', $conversation))
            ->assertSessionHas('info');

        $message = Message::query()
            ->where('client_request_id', $payload['client_request_id'])
            ->firstOrFail();
        $this->assertSame(Message::STATUS_SENT, $message->status);
        $this->assertSame('true_6282222222222@c.us_waha-reply-1', $message->whatsapp_message_id);
        $this->assertSame('waha', $message->metadata['provider']);
        $this->assertStringNotContainsString('test-waha-api-key', $response->getContent());

        Http::assertSentCount(4);
        Http::assertSent(fn (ClientRequest $request): bool =>
            str_contains($request->url(), '/api/contacts/check-exists?')
            && ($request['phone'] ?? null) === '6281111111111'
        );
        Http::assertSent(fn (ClientRequest $request): bool =>
            str_ends_with($request->url(), '/api/sendText')
            && ($request['session'] ?? null) === 'test-session'
            && ($request['chatId'] ?? null) === '6281111111111@c.us'
            && ($request['text'] ?? null) === 'Balasan dikirim melalui WAHA.'
            && ($request->header('X-Api-Key')[0] ?? null) === 'test-waha-api-key'
        );
        Http::assertNotSent(fn (ClientRequest $request): bool =>
            str_contains($request->url(), 'graph.facebook.com')
        );

        $this->get(route('staff.whatsapp.show', $conversation))
            ->assertOk()
            ->assertSee('Balasan dikirim melalui WAHA.')
            ->assertSee('Terkirim ke WhatsApp');
    }

    public function test_manual_waha_reply_uses_the_original_lid_chat_id(): void
    {
        $staff = $this->user('pengelola');
        $conversation = $this->humanConversation();
        $incoming = $this->incomingWahaMessage($conversation);
        $incoming->forceFill([
            'metadata' => [
                'provider' => 'waha',
                'waha_chat_id' => '2087654321098@lid',
            ],
        ])->save();
        Http::fake([
            'http://waha.test/api/sendText' => Http::response([
                'id' => 'true_2087654321098@lid_admin-reply-1',
            ]),
        ]);

        $this->actingAs($staff)
            ->post(route('staff.whatsapp.reply', $conversation), [
                'message' => 'Balasan manual.',
                'client_request_id' => (string) Str::uuid(),
            ])
            ->assertRedirect(route('staff.whatsapp.show', $conversation));

        Http::assertSent(fn (ClientRequest $request): bool =>
            str_ends_with($request->url(), '/api/sendText')
            && ($request['chatId'] ?? null) === '2087654321098@lid'
        );
    }

    public function test_manual_reply_chat_resolution_failure_is_saved_as_failed_without_sending(): void
    {
        $staff = $this->user('pengelola');
        $conversation = $this->humanConversation();
        $incoming = $this->incomingWahaMessage($conversation);
        $incoming->forceFill(['metadata' => null])->save();
        Http::fake(function (ClientRequest $request) {
            if (str_contains($request->url(), '/api/contacts/check-exists?')) {
                return Http::response(['numberExists' => false]);
            }

            return Http::response([], 404);
        });

        $this->actingAs($staff)
            ->post(route('staff.whatsapp.reply', $conversation), [
                'message' => 'Balasan manual.',
                'client_request_id' => (string) Str::uuid(),
            ])
            ->assertRedirect(route('staff.whatsapp.show', $conversation))
            ->assertSessionHas('error');

        $message = Message::query()
            ->where('message_body', 'Balasan manual.')
            ->firstOrFail();
        $this->assertSame(Message::STATUS_FAILED, $message->status);
        $this->assertNull($message->whatsapp_message_id);
        Http::assertNotSent(fn (ClientRequest $request): bool =>
            str_ends_with($request->url(), '/api/sendText')
        );
    }

    public function test_waha_send_failure_is_saved_and_shown_in_the_conversation(): void
    {
        $staff = $this->user('pengelola');
        $conversation = $this->humanConversation();
        $this->incomingWahaMessage($conversation);
        Http::fake([
            'http://waha.test/api/sendText' => Http::response(['error' => 'private API detail'], 503),
        ]);

        $this->actingAs($staff)
            ->post(route('staff.whatsapp.reply', $conversation), [
                'message' => 'Balasan gagal.',
                'client_request_id' => (string) Str::uuid(),
            ])
            ->assertRedirect(route('staff.whatsapp.show', $conversation))
            ->assertSessionHas('error');

        $message = Message::query()
            ->where('message_body', 'Balasan gagal.')
            ->firstOrFail();
        $this->assertSame(Message::STATUS_FAILED, $message->status);
        $this->assertSame('waha', $message->metadata['provider']);
        $this->assertSame('WAHA rejected the sendText request.', $message->metadata['delivery_error']['title']);
        $this->assertSame('private API detail', $message->metadata['delivery_error']['response_reason']);
        $this->assertArrayNotHasKey('message', $message->metadata['delivery_error']);

        $this->get(route('staff.whatsapp.show', $conversation))
            ->assertOk()
            ->assertSee('Balasan gagal.')
            ->assertSee('Pengiriman gagal')
            ->assertSee('private API detail');
        Http::assertNotSent(fn (ClientRequest $request): bool =>
            str_contains($request->url(), 'graph.facebook.com')
        );
    }

    public function test_pengelola_can_manually_retry_a_confirmed_waha_rejection_after_resolving_recipient_again(): void
    {
        $staff = $this->user('pengelola');
        $conversation = $this->humanConversation();
        $this->incomingWahaMessage($conversation);
        $sendCount = 0;
        Http::fake(function (ClientRequest $request) use (&$sendCount) {
            if (str_ends_with($request->url(), '/api/sendText')) {
                $sendCount++;

                return $sendCount === 1
                    ? Http::response(['error' => 'No LID for user'], 500)
                    : Http::response(['id' => 'true_2087654321098@lid_manual-retry']);
            }

            if (str_ends_with($request->url(), '/api/test-session/lids/pn/6281111111111')) {
                return Http::response([
                    'lid' => '2087654321098@lid',
                    'pn' => '6281111111111@c.us',
                ]);
            }

            return Http::response([], 404);
        });

        $this->actingAs($staff)
            ->post(route('staff.whatsapp.reply', $conversation), [
                'message' => 'Coba kirim lagi.',
                'client_request_id' => (string) Str::uuid(),
            ])
            ->assertRedirect(route('staff.whatsapp.show', $conversation))
            ->assertSessionHas('error');

        $message = Message::query()->where('message_body', 'Coba kirim lagi.')->firstOrFail();
        $this->assertSame(Message::STATUS_FAILED, $message->status);
        $this->assertTrue($message->metadata['delivery_error']['safe_to_retry']);

        $this->post(route('staff.whatsapp.reply.retry', [$conversation, $message]))
            ->assertRedirect(route('staff.whatsapp.show', $conversation))
            ->assertSessionHas('success');

        $message->refresh();
        $this->assertSame(Message::STATUS_SENT, $message->status);
        $this->assertSame('true_2087654321098@lid_manual-retry', $message->whatsapp_message_id);
        $this->assertSame('2087654321098@lid', $message->metadata['waha_chat_id']);
        $this->assertSame(1, $message->metadata['retry_count']);
        $this->assertArrayNotHasKey('delivery_error', $message->metadata);
        Http::assertSentCount(4);
        Http::assertSent(fn (ClientRequest $request): bool =>
            str_ends_with($request->url(), '/api/sendText')
            && ($request['chatId'] ?? null) === '2087654321098@lid'
        );

        $this->post(route('staff.whatsapp.reply.retry', [$conversation, $message]))
            ->assertRedirect(route('staff.whatsapp.show', $conversation))
            ->assertSessionHas('error');
        Http::assertSentCount(4);
    }

    public function test_pengelola_can_send_manual_reply_and_store_provider_status(): void
    {
        $staff = $this->user('pengelola');
        $conversation = $this->humanConversation();
        $this->incomingMessage($conversation);
        Http::fake([
            'https://graph.facebook.com/*' => Http::response([
                'messages' => [['id' => 'wamid.admin-reply-1']],
            ]),
        ]);

        $response = $this->actingAs($staff)->post(
            route('staff.whatsapp.reply', $conversation),
            ['message' => 'Kami akan bantu cek.', 'client_request_id' => (string) Str::uuid()]
        );

        $response->assertRedirect(route('staff.whatsapp.show', $conversation));
        $this->assertDatabaseHas('messages', [
            'conversation_id' => $conversation->id,
            'direction' => Message::DIRECTION_OUTGOING,
            'sender_type' => Message::SENDER_ADMIN,
            'message_body' => 'Kami akan bantu cek.',
            'whatsapp_message_id' => 'wamid.admin-reply-1',
            'status' => Message::STATUS_SENT,
        ]);

        Http::assertSent(fn (ClientRequest $request): bool =>
            str_contains($request->url(), 'graph.facebook.com')
            && ($request->data()['to'] ?? null) === self::SENDER
            && ($request->data()['text']['body'] ?? null) === 'Kami akan bantu cek.'
        );
        $this->assertStringNotContainsString(self::ACCESS_TOKEN, $response->getContent());

        $this->postWebhook($this->statusPayload('wamid.admin-reply-1', 'delivered'))->assertOk();
        $this->assertDatabaseHas('messages', [
            'whatsapp_message_id' => 'wamid.admin-reply-1',
            'status' => Message::STATUS_DELIVERED,
        ]);
        $this->postWebhook($this->statusPayload('wamid.admin-reply-1', 'read'))->assertOk();
        $this->assertDatabaseHas('messages', [
            'whatsapp_message_id' => 'wamid.admin-reply-1',
            'status' => Message::STATUS_READ,
        ]);
    }

    public function test_pengelola_can_send_manual_reply_to_a_bsuid_only_conversation(): void
    {
        $staff = $this->user('pengelola');
        $recipient = 'US.ENT.123456789';
        $conversation = $this->humanConversation([
            'wa_id' => null,
            'user_id' => $recipient,
        ]);
        $this->incomingMessage($conversation);
        Http::fake([
            'https://graph.facebook.com/*' => Http::response([
                'messages' => [['id' => 'wamid.admin-bsuid-reply']],
            ]),
        ]);

        $this->actingAs($staff)
            ->post(route('staff.whatsapp.reply', $conversation), [
                'message' => 'Balasan untuk pelanggan BSUID.',
                'client_request_id' => (string) Str::uuid(),
            ])
            ->assertRedirect(route('staff.whatsapp.show', $conversation));

        Http::assertSent(fn (ClientRequest $request): bool =>
            ($request->data()['to'] ?? null) === $recipient
        );
        $this->assertDatabaseHas('messages', [
            'whatsapp_message_id' => 'wamid.admin-bsuid-reply',
            'message_body' => 'Balasan untuk pelanggan BSUID.',
            'status' => Message::STATUS_SENT,
        ]);
    }

    public function test_duplicate_manual_reply_request_is_sent_once(): void
    {
        $staff = $this->user('pengelola');
        $conversation = $this->humanConversation();
        $this->incomingMessage($conversation);
        Http::fake([
            'https://graph.facebook.com/*' => Http::response([
                'messages' => [['id' => 'wamid.admin-reply-duplicate']],
            ]),
        ]);
        $payload = [
            'message' => 'Balasan yang sama.',
            'client_request_id' => (string) Str::uuid(),
        ];

        $this->actingAs($staff)
            ->post(route('staff.whatsapp.reply', $conversation), $payload)
            ->assertRedirect(route('staff.whatsapp.show', $conversation));
        $this->post(route('staff.whatsapp.reply', $conversation), $payload)
            ->assertRedirect(route('staff.whatsapp.show', $conversation));

        $this->assertSame(
            1,
            Message::query()->where('client_request_id', $payload['client_request_id'])->count()
        );
        Http::assertSentCount(1);
    }

    public function test_free_form_reply_is_blocked_after_whatsapp_customer_window(): void
    {
        $staff = $this->user('pengelola');
        $conversation = $this->humanConversation();
        $incoming = $this->incomingMessage($conversation);
        $incoming->forceFill(['created_at' => now()->subHours(24)->subSecond()])->save();
        Http::fake();

        $this->actingAs($staff)
            ->from(route('staff.whatsapp.show', $conversation))
            ->post(route('staff.whatsapp.reply', $conversation), [
                'message' => 'Mohon dibalas.',
                'client_request_id' => (string) Str::uuid(),
            ])
            ->assertRedirect(route('staff.whatsapp.show', $conversation))
            ->assertSessionHas('error');

        $this->assertSame(1, Message::query()->count());
        Http::assertNothingSent();
    }

    public function test_manual_reply_requires_human_mode_and_nonempty_text(): void
    {
        $staff = $this->user('pengelola');
        $conversation = Conversation::create([
            'wa_id' => self::SENDER,
            'handling_mode' => Conversation::HANDLING_AI,
            'status' => Conversation::STATUS_OPEN,
        ]);
        $this->incomingMessage($conversation);
        Http::fake();

        $this->actingAs($staff)
            ->post(route('staff.whatsapp.reply', $conversation), [
                'message' => 'Should not send.',
                'client_request_id' => (string) Str::uuid(),
            ])
            ->assertRedirect(route('staff.whatsapp.show', $conversation))
            ->assertSessionHas('error');

        $this->assertSame(1, Message::query()->count());
        Http::assertNothingSent();

        $humanConversation = $this->humanConversation(['wa_id' => '6282222222222']);
        $this->incomingMessage($humanConversation);
        $this->from(route('staff.whatsapp.show', $humanConversation))
            ->post(route('staff.whatsapp.reply', $humanConversation), [
                'message' => '   ',
                'client_request_id' => (string) Str::uuid(),
            ])
            ->assertRedirect(route('staff.whatsapp.show', $humanConversation))
            ->assertSessionHasErrors('message');
        Http::assertNothingSent();
    }

    public function test_ai_queued_message_is_cancelled_if_human_mode_wins_before_send(): void
    {
        $conversation = $this->humanConversation();
        $message = $conversation->messages()->create([
            'direction' => Message::DIRECTION_OUTGOING,
            'sender_type' => Message::SENDER_AI,
            'message_type' => 'text',
            'message_body' => 'Pesan AI yang sudah antre.',
            'status' => Message::STATUS_QUEUED,
        ]);
        Http::fake();

        $sent = app(WhatsAppCloudApiService::class)->sendText(self::SENDER, $message);

        $this->assertFalse($sent);
        $this->assertSame(Message::STATUS_FAILED, $message->fresh()->status);
        $this->assertSame(
            'AI message cancelled after human takeover.',
            $message->fresh()->metadata['delivery_error']['title']
        );
        Http::assertNothingSent();
    }

    public function test_graph_api_rejection_persists_failed_admin_message_safely(): void
    {
        $staff = $this->user('pengelola');
        $conversation = $this->humanConversation();
        $this->incomingMessage($conversation);
        Http::fake([
            'https://graph.facebook.com/*' => Http::response([
                'error' => [
                    'code' => 130497,
                    'title' => 'Country restriction',
                    'message' => 'Private provider error content.',
                ],
            ], 400),
        ]);

        $this->actingAs($staff)
            ->post(route('staff.whatsapp.reply', $conversation), [
                'message' => 'Balasan admin.',
                'client_request_id' => (string) Str::uuid(),
            ])
            ->assertRedirect(route('staff.whatsapp.show', $conversation))
            ->assertSessionHas('error');

        $message = Message::query()
            ->where('sender_type', Message::SENDER_ADMIN)
            ->firstOrFail();
        $this->assertSame(Message::STATUS_FAILED, $message->status);
        $this->assertSame(130497, $message->metadata['delivery_error']['code']);
        $this->assertArrayNotHasKey('message', $message->metadata['delivery_error']);
    }

    public function test_takeover_and_return_to_ai_are_assigned_and_audited(): void
    {
        $staff = $this->user('pengelola');
        $conversation = $this->humanConversation([
            'handling_mode' => Conversation::HANDLING_AI,
            'status' => Conversation::STATUS_OPEN,
        ]);

        $this->actingAs($staff)
            ->post(route('staff.whatsapp.takeover', $conversation))
            ->assertRedirect(route('staff.whatsapp.show', $conversation));

        $conversation->refresh();
        $this->assertSame(Conversation::HANDLING_HUMAN, $conversation->handling_mode);
        $this->assertSame($staff->id, $conversation->assigned_to);
        $this->assertSame(Conversation::STATUS_PENDING, $conversation->status);
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'whatsapp_takeover',
            'subject_id' => $conversation->id,
            'user_id' => $staff->id,
        ]);

        $this->post(route('staff.whatsapp.return-to-ai', $conversation))
            ->assertRedirect(route('staff.whatsapp.show', $conversation));

        $conversation->refresh();
        $this->assertSame(Conversation::HANDLING_AI, $conversation->handling_mode);
        $this->assertNull($conversation->assigned_to);
        $this->assertSame(Conversation::STATUS_OPEN, $conversation->status);
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'whatsapp_return_to_ai',
            'subject_id' => $conversation->id,
            'user_id' => $staff->id,
        ]);
        $returnLog = \App\Models\ActivityLog::query()
            ->where('action', 'whatsapp_return_to_ai')
            ->where('subject_id', $conversation->id)
            ->firstOrFail();
        $this->assertSame($staff->id, $returnLog->properties['previous_assigned_to']);

        $this->get(route('staff.whatsapp.show', $conversation))
            ->assertOk()
            ->assertSee('Perubahan mode terakhir oleh')
            ->assertSee('Pengelola terakhir: '.ucfirst('pengelola'));
    }

    public function test_second_pengelola_cannot_reassign_an_active_takeover(): void
    {
        $firstStaff = $this->user('pengelola');
        $secondStaff = $this->user('pengelola');
        $conversation = $this->humanConversation([
            'handling_mode' => Conversation::HANDLING_AI,
            'status' => Conversation::STATUS_OPEN,
        ]);

        $this->actingAs($firstStaff)
            ->post(route('staff.whatsapp.takeover', $conversation))
            ->assertRedirect(route('staff.whatsapp.show', $conversation));
        $this->post(route('staff.whatsapp.takeover', $conversation))
            ->assertRedirect(route('staff.whatsapp.show', $conversation))
            ->assertSessionHas('info');
        $this->actingAs($secondStaff)
            ->post(route('staff.whatsapp.takeover', $conversation))
            ->assertRedirect(route('staff.whatsapp.show', $conversation))
            ->assertSessionHas('info');

        $conversation->refresh();
        $this->assertSame($firstStaff->id, $conversation->assigned_to);
        $this->assertSame(Conversation::HANDLING_HUMAN, $conversation->handling_mode);
        $this->assertSame(
            1,
            \App\Models\ActivityLog::query()
                ->where('action', 'whatsapp_takeover')
                ->where('subject_id', $conversation->id)
                ->count()
        );
    }

    public function test_takeover_waits_for_an_in_flight_ai_send_and_does_not_claim_it_was_cancelled(): void
    {
        $staff = $this->user('pengelola');
        $conversation = $this->humanConversation([
            'handling_mode' => Conversation::HANDLING_AI,
            'status' => Conversation::STATUS_OPEN,
        ]);

        Http::fake([
            'https://ai.test/api/v1/intent/classify' => Http::response([
                'intent' => 'tanya_info',
                'confidence' => 0.95,
                'entities' => [],
            ]),
            'https://ai.test/api/v1/rag/answer' => Http::response([
                'ok' => true,
                'found_in_docs' => true,
                'answer' => 'Jawaban chatbot.',
            ]),
            'https://graph.facebook.com/*' => function () use ($staff, $conversation) {
                $this->actingAs($staff)
                    ->post(route('staff.whatsapp.takeover', $conversation))
                    ->assertRedirect(route('staff.whatsapp.show', $conversation))
                    ->assertSessionHas('info');
                $this->assertSame(Conversation::HANDLING_AI, $conversation->fresh()->handling_mode);

                return Http::response([
                    'messages' => [['id' => 'wamid.ai-in-flight']],
                ]);
            },
        ]);

        $body = json_encode(
            $this->incomingPayload('wamid.incoming-during-takeover', 'Pertanyaan pelanggan'),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
        $this->postRawWebhook($body)->assertOk();

        $aiMessage = Message::query()
            ->where('whatsapp_message_id', 'wamid.ai-in-flight')
            ->firstOrFail();
        $this->assertSame(Message::STATUS_SENT, $aiMessage->status);

        $this->post(route('staff.whatsapp.takeover', $conversation))
            ->assertRedirect(route('staff.whatsapp.show', $conversation));

        $this->assertSame(Conversation::HANDLING_HUMAN, $conversation->fresh()->handling_mode);
        $this->assertSame(Message::STATUS_SENT, $aiMessage->fresh()->status);
    }

    public function test_returned_conversation_uses_ai_for_the_next_customer_message(): void
    {
        $staff = $this->user('pengelola');
        $conversation = $this->humanConversation();
        $this->incomingMessage($conversation, 'Pertanyaan sebelumnya');
        $this->actingAs($staff)
            ->post(route('staff.whatsapp.return-to-ai', $conversation))
            ->assertRedirect(route('staff.whatsapp.show', $conversation));
        Http::fake([
            'https://ai.test/api/v1/intent/classify' => Http::response([
                'intent' => 'tanya_info',
                'confidence' => 0.95,
                'entities' => [],
            ]),
            'https://ai.test/api/v1/rag/answer' => Http::response([
                'ok' => true,
                'found_in_docs' => true,
                'answer' => 'Jawaban chatbot.',
            ]),
            'https://graph.facebook.com/*' => Http::response([
                'messages' => [['id' => 'wamid.ai-after-return']],
            ]),
        ]);

        $payload = $this->incomingPayload('wamid.after-return', 'Pertanyaan baru');
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->postRawWebhook($body)->assertOk();

        $this->assertDatabaseHas('messages', [
            'conversation_id' => $conversation->id,
            'sender_type' => Message::SENDER_AI,
            'message_body' => 'Jawaban chatbot.',
        ]);
        Http::assertSent(fn (ClientRequest $request): bool =>
            str_contains($request->url(), 'graph.facebook.com')
        );
    }

    public function test_unread_polling_returns_only_unread_customer_messages_and_is_role_protected(): void
    {
        $staff = $this->user('pengelola');
        $conversation = $this->humanConversation();
        $this->incomingMessage($conversation);
        $conversation->messages()->create([
            'direction' => Message::DIRECTION_OUTGOING,
            'sender_type' => Message::SENDER_AI,
            'message_type' => 'text',
            'message_body' => 'AI reply',
            'status' => Message::STATUS_SENT,
        ]);

        $this->actingAs($staff)
            ->getJson(route('staff.whatsapp.unread'))
            ->assertOk()
            ->assertJsonPath('total_unread', 1)
            ->assertJsonPath('conversations.'.$conversation->id, 1);

        $this->actingAs($this->user('owner'))
            ->getJson(route('staff.whatsapp.unread'))
            ->assertForbidden();
    }

    public function test_non_pengelola_cannot_post_inbox_actions(): void
    {
        $conversation = $this->humanConversation();
        $payload = [
            'message' => 'Balasan tidak diizinkan.',
            'client_request_id' => (string) Str::uuid(),
        ];

        $this->post(route('staff.whatsapp.reply', $conversation), $payload)
            ->assertRedirect('/login');

        $this->actingAs($this->user('owner'))
            ->post(route('staff.whatsapp.reply', $conversation), $payload)
            ->assertForbidden();

        $this->actingAs($this->user('owner'))
            ->post(route('staff.whatsapp.takeover', $conversation))
            ->assertForbidden();

        $this->actingAs($this->user('owner'))
            ->post(route('staff.whatsapp.ai-mode.disable'))
            ->assertForbidden();
    }

    private function user(string $role): User
    {
        return User::create([
            'name' => ucfirst($role),
            'email' => $role.'-'.Str::random(8).'@example.test',
            'role' => $role,
            'is_active' => true,
            'password' => 'password',
        ]);
    }

    private function humanConversation(array $attributes = []): Conversation
    {
        return Conversation::create(array_merge([
            'wa_id' => self::SENDER,
            'status' => Conversation::STATUS_PENDING,
            'handling_mode' => Conversation::HANDLING_HUMAN,
        ], $attributes));
    }

    private function incomingMessage(Conversation $conversation, string $body = 'Halo'): Message
    {
        return $conversation->messages()->create([
            'direction' => Message::DIRECTION_INCOMING,
            'sender_type' => Message::SENDER_CUSTOMER,
            'message_type' => 'text',
            'message_body' => $body,
            'status' => Message::STATUS_RECEIVED,
        ]);
    }

    private function incomingWahaMessage(Conversation $conversation, string $body = 'Halo dari WAHA'): Message
    {
        return $conversation->messages()->create([
            'whatsapp_message_id' => 'true_'.self::SENDER.'@c.us_waha-incoming',
            'direction' => Message::DIRECTION_INCOMING,
            'sender_type' => Message::SENDER_CUSTOMER,
            'message_type' => 'text',
            'message_body' => $body,
            'status' => Message::STATUS_RECEIVED,
            'metadata' => [
                'provider' => 'waha',
                'waha_chat_id' => self::SENDER.'@c.us',
            ],
        ]);
    }

    private function incomingPayload(string $messageId, string $body): array
    {
        return [
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'id' => self::WABA_ID,
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'metadata' => ['phone_number_id' => self::PHONE_NUMBER_ID],
                        'messages' => [[
                            'id' => $messageId,
                            'from' => self::SENDER,
                            'timestamp' => (string) now()->timestamp,
                            'type' => 'text',
                            'text' => ['body' => $body],
                        ]],
                    ],
                ]],
            ]],
        ];
    }

    private function statusPayload(string $messageId, string $status): array
    {
        return [
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'id' => self::WABA_ID,
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'metadata' => ['phone_number_id' => self::PHONE_NUMBER_ID],
                        'statuses' => [[
                            'id' => $messageId,
                            'status' => $status,
                            'timestamp' => (string) now()->timestamp,
                            'errors' => [],
                        ]],
                    ],
                ]],
            ]],
        ];
    }

    private function postRawWebhook(string $body)
    {
        return $this->call('POST', '/webhooks/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, self::APP_SECRET),
        ], $body);
    }

    private function postWebhook(array $payload)
    {
        return $this->postRawWebhook(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
