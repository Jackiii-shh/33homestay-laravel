<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Models\WhatsAppIntegration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class WhatsAppWebhookInboxTest extends TestCase
{
    use RefreshDatabase;

    private const APP_SECRET = 'test-webhook-secret';
    private const PHONE_NUMBER_ID = '222222222222222';
    private const WABA_ID = '111111111111111';
    private const BUSINESS_WABA_ID = '3941210292858326';
    private const BUSINESS_PHONE_NUMBER_ID = '797185726802590';
    private const SENDER = '6281111111111';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.whatsapp.app_secret' => self::APP_SECRET,
            'services.whatsapp.access_token' => 'test-access-token',
            'services.whatsapp.waba_id' => self::WABA_ID,
            'services.whatsapp.phone_number_id' => self::PHONE_NUMBER_ID,
            'services.whatsapp.api_version' => 'v27.0',
            'services.fastapi.url' => 'https://ai.test',
            'services.fastapi.key' => 'test-fastapi-key',
            'services.fastapi.timeout' => 5,
            'services.fastapi.confidence_threshold' => 0.6,
        ]);
    }

    public function test_meta_webhook_verification_returns_the_challenge_for_the_configured_token(): void
    {
        config(['services.whatsapp.verify_token' => 'configured-verify-token']);

        $this->get('/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=configured-verify-token&hub.challenge=challenge-123')
            ->assertOk()
            ->assertSeeText('challenge-123');
    }

    public function test_meta_webhook_verification_rejects_an_invalid_token(): void
    {
        config(['services.whatsapp.verify_token' => 'configured-verify-token']);

        $this->get('/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=wrong-token&hub.challenge=challenge-123')
            ->assertForbidden();
    }

    public function test_incoming_message_creates_conversation_and_saves_ai_reply(): void
    {
        $this->fakeServices();

        $this->postWebhook($this->incomingPayload('wamid.incoming-1'))
            ->assertOk();

        $this->assertDatabaseCount('conversations', 1);
        $this->assertDatabaseCount('messages', 2);

        $incoming = Message::query()
            ->where('direction', Message::DIRECTION_INCOMING)
            ->firstOrFail();
        $outgoing = Message::query()
            ->where('direction', Message::DIRECTION_OUTGOING)
            ->firstOrFail();

        $this->assertSame(self::SENDER, $incoming->conversation->wa_id);
        $this->assertSame('Nama Pelanggan', $incoming->conversation->customer_name);
        $this->assertSame('wamid.incoming-1', $incoming->whatsapp_message_id);
        $this->assertSame('text', $incoming->message_type);
        $this->assertSame('Halo', $incoming->message_body);
        $this->assertSame(Message::SENDER_CUSTOMER, $incoming->sender_type);
        $this->assertSame('Jawaban FastAPI', $outgoing->message_body);
        $this->assertSame(Message::SENDER_AI, $outgoing->sender_type);
        $this->assertSame('wamid.outgoing-1', $outgoing->whatsapp_message_id);
        $this->assertSame(Message::STATUS_SENT, $outgoing->status);

        Http::assertSent(fn (ClientRequest $request): bool =>
            str_contains($request->url(), 'graph.facebook.com')
            && ($request->data()['to'] ?? null) === self::SENDER
        );
    }

    public function test_connected_embedded_signup_assets_are_accepted_by_the_webhook(): void
    {
        Http::fake();
        config([
            'services.whatsapp.waba_id' => '111111111111111',
            'services.whatsapp.phone_number_id' => '222222222222222',
        ]);
        WhatsAppIntegration::query()->create([
            'integration_key' => WhatsAppIntegration::PRIMARY_KEY,
            'waba_id' => self::BUSINESS_WABA_ID,
            'phone_number_id' => self::BUSINESS_PHONE_NUMBER_ID,
            'business_name' => '33HomeStay',
            'display_phone_number' => '+62 822-1396-8778',
            'platform_type' => 'CLOUD_API',
            'is_on_biz_app' => true,
            'status' => WhatsAppIntegration::STATUS_CONNECTED,
            'access_token' => 'verified-business-token',
        ]);
        $conversation = Conversation::query()->create([
            'wa_id' => self::SENDER,
            'status' => Conversation::STATUS_PENDING,
            'handling_mode' => Conversation::HANDLING_HUMAN,
        ]);

        $this->postWebhook($this->incomingPayload(
            'wamid.embedded-signup',
            phoneNumberId: self::BUSINESS_PHONE_NUMBER_ID,
            wabaId: self::BUSINESS_WABA_ID
        ))->assertOk();

        $this->assertDatabaseHas('messages', [
            'conversation_id' => $conversation->id,
            'whatsapp_message_id' => 'wamid.embedded-signup',
            'direction' => Message::DIRECTION_INCOMING,
            'message_body' => 'Halo',
        ]);
        $this->assertNotNull(
            WhatsAppIntegration::query()->primary()->value('last_webhook_received_at')
        );
        Http::assertNothingSent();
    }

    public function test_second_incoming_message_reuses_the_active_conversation(): void
    {
        $this->fakeServices();

        $this->postWebhook($this->incomingPayload('wamid.incoming-1'))->assertOk();
        $secondPayload = $this->incomingPayload(
            'wamid.incoming-2',
            body: 'Pertanyaan kedua'
        );
        $secondPayload['entry'][0]['changes'][0]['value']['contacts'][0]['profile']['name'] = 'Nama Terbaru';
        $this->postWebhook($secondPayload)->assertOk();

        $this->assertDatabaseCount('conversations', 1);
        $this->assertSame('Nama Terbaru', Conversation::query()->firstOrFail()->customer_name);
        $this->assertDatabaseCount('messages', 4);
        $this->assertSame(
            1,
            Message::query()
                ->where('direction', Message::DIRECTION_INCOMING)
                ->distinct('conversation_id')
                ->count('conversation_id')
        );
    }

    public function test_duplicate_webhook_does_not_store_or_send_the_message_twice(): void
    {
        $this->fakeServices();
        $payload = $this->incomingPayload('wamid.incoming-duplicate');

        $this->postWebhook($payload)->assertOk();
        $this->postWebhook($payload)->assertOk();

        $this->assertDatabaseCount('conversations', 1);
        $this->assertDatabaseCount('messages', 2);
        Http::assertSentCount(3);
    }

    public function test_human_mode_stores_incoming_message_without_calling_ai_or_graph(): void
    {
        Http::fake();
        $conversation = Conversation::create([
            'wa_id' => self::SENDER,
            'status' => Conversation::STATUS_PENDING,
            'handling_mode' => Conversation::HANDLING_HUMAN,
        ]);

        $this->postWebhook($this->incomingPayload('wamid.human-mode'))
            ->assertOk();

        $this->assertDatabaseCount('messages', 1);
        $this->assertSame($conversation->id, Message::query()->firstOrFail()->conversation_id);
        Http::assertNothingSent();
    }

    public function test_admin_action_hands_conversation_to_human_and_is_saved_with_ai_reply(): void
    {
        $this->fakeServices(intent: 'hubungi_admin');

        $this->postWebhook($this->incomingPayload('wamid.handover'))
            ->assertOk();

        $conversation = Conversation::query()->firstOrFail();
        $outgoing = Message::query()
            ->where('direction', Message::DIRECTION_OUTGOING)
            ->firstOrFail();

        $this->assertSame(Conversation::HANDLING_HUMAN, $conversation->handling_mode);
        $this->assertSame(Conversation::STATUS_PENDING, $conversation->status);
        $this->assertNotEmpty($outgoing->metadata['ai_actions']);
        $this->assertSame('whatsapp', $outgoing->metadata['ai_actions'][0]['type']);
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'whatsapp_auto_handover',
            'subject_id' => $conversation->id,
        ]);
        Http::assertSentCount(2);
    }

    public function test_non_text_message_is_stored_with_type_and_media_metadata(): void
    {
        Http::fake();

        $this->postWebhook($this->incomingPayload(
            'wamid.image-1',
            type: 'image',
            body: 'Kondisi kamar'
        ))->assertOk();

        $message = Message::query()->firstOrFail();

        $this->assertSame('image', $message->message_type);
        $this->assertSame('Kondisi kamar', $message->message_body);
        $this->assertSame('media-id-1', $message->metadata['media_id']);
        $this->assertSame(Conversation::HANDLING_HUMAN, $message->conversation->handling_mode);
        $this->assertSame(Conversation::STATUS_PENDING, $message->conversation->status);
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'whatsapp_auto_handover',
            'subject_id' => $message->conversation_id,
        ]);
        Http::assertNothingSent();
    }

    public function test_status_callbacks_update_sent_delivered_and_read_in_order(): void
    {
        $message = $this->createOutgoingMessage('wamid.status-1');

        $this->postWebhook($this->statusPayload('wamid.status-1', 'sent'))->assertOk();
        $this->assertSame(Message::STATUS_SENT, $message->fresh()->status);

        $this->postWebhook($this->statusPayload('wamid.status-1', 'delivered'))->assertOk();
        $this->assertSame(Message::STATUS_DELIVERED, $message->fresh()->status);

        $this->postWebhook($this->statusPayload('wamid.status-1', 'read'))->assertOk();
        $this->assertSame(Message::STATUS_READ, $message->fresh()->status);
    }

    public function test_early_status_callback_is_applied_after_graph_returns_the_message_id(): void
    {
        $outgoingId = 'wamid.outgoing-early-status';

        Http::fake([
            'https://ai.test/api/v1/intent/classify' => Http::response([
                'intent' => 'tanya_info',
                'confidence' => 0.95,
                'entities' => [],
            ]),
            'https://ai.test/api/v1/rag/answer' => Http::response([
                'ok' => true,
                'found_in_docs' => true,
                'answer' => 'Jawaban FastAPI',
            ]),
            'https://graph.facebook.com/*' => function () use ($outgoingId) {
                $this->postWebhook($this->statusPayload($outgoingId, 'delivered'))
                    ->assertOk();

                return Http::response([
                    'messages' => [['id' => $outgoingId]],
                ]);
            },
        ]);

        $this->postWebhook($this->incomingPayload('wamid.early-status'))
            ->assertOk();

        $outgoing = Message::query()
            ->where('whatsapp_message_id', $outgoingId)
            ->firstOrFail();

        $this->assertSame(Message::STATUS_DELIVERED, $outgoing->status);
    }

    public function test_failed_status_callback_saves_only_safe_error_details(): void
    {
        $message = $this->createOutgoingMessage('wamid.status-failed', Message::STATUS_SENT);
        $payload = $this->statusPayload('wamid.status-failed', 'failed');
        $payload['entry'][0]['changes'][0]['value']['statuses'][0]['errors'] = [[
            'code' => 131030,
            'title' => 'Recipient not allowed',
            'message' => 'Do not persist this full error message.',
            'error_data' => ['details' => 'Private detail'],
        ]];

        $this->postWebhook($payload)->assertOk();

        $message->refresh();
        $this->assertSame(Message::STATUS_FAILED, $message->status);
        $this->assertSame(131030, $message->metadata['delivery_error']['code']);
        $this->assertSame('Recipient not allowed', $message->metadata['delivery_error']['title']);
        $this->assertArrayNotHasKey('message', $message->metadata['delivery_error']);
        $this->assertArrayNotHasKey('error_data', $message->metadata['delivery_error']);
    }

    public function test_graph_api_failure_marks_ai_reply_failed_without_persisting_raw_error(): void
    {
        $this->fakeServices(graphStatus: 400);

        $this->postWebhook($this->incomingPayload('wamid.graph-failure'))
            ->assertOk();

        $outgoing = Message::query()
            ->where('direction', Message::DIRECTION_OUTGOING)
            ->firstOrFail();

        $this->assertSame(Message::STATUS_FAILED, $outgoing->status);
        $this->assertSame(131030, $outgoing->metadata['delivery_error']['code']);
        $this->assertArrayNotHasKey('message', $outgoing->metadata['delivery_error']);
    }

    public function test_invalid_signature_is_rejected_without_storing_messages(): void
    {
        $this->fakeServices();

        $this->postWebhook(
            $this->incomingPayload('wamid.invalid-signature'),
            'sha256=invalid'
        )->assertForbidden();

        $this->assertDatabaseCount('conversations', 0);
        $this->assertDatabaseCount('messages', 0);
        Http::assertNothingSent();
    }

    public function test_configured_business_phone_number_id_is_accepted_and_message_is_stored(): void
    {
        config([
            'services.whatsapp.waba_id' => self::BUSINESS_WABA_ID,
            'services.whatsapp.phone_number_id' => self::BUSINESS_PHONE_NUMBER_ID,
        ]);
        $this->fakeServices();

        $messageId = 'wamid.configured-business-phone';
        $this->postWebhook($this->incomingPayload(
            $messageId,
            phoneNumberId: self::BUSINESS_PHONE_NUMBER_ID,
            timestamp: '1760000000',
            wabaId: self::BUSINESS_WABA_ID
        ))->assertOk();

        $this->assertDatabaseCount('conversations', 1);
        $this->assertDatabaseHas('messages', [
            'whatsapp_message_id' => $messageId,
            'direction' => Message::DIRECTION_INCOMING,
            'sender_type' => Message::SENDER_CUSTOMER,
            'message_body' => 'Halo',
        ]);
        $incoming = Message::query()
            ->where('whatsapp_message_id', $messageId)
            ->firstOrFail();
        $this->assertSame(self::SENDER, $incoming->conversation->wa_id);
        $this->assertSame('Nama Pelanggan', $incoming->conversation->customer_name);
        $this->assertSame(1760000000, $incoming->sent_at->timestamp);

        $pengelola = User::create([
            'name' => 'Pengelola Test',
            'email' => 'pengelola-webhook@example.test',
            'role' => User::ROLE_PENGELOLA,
            'is_active' => true,
            'password' => 'password',
        ]);
        $conversation = Conversation::query()->firstOrFail();

        $this->actingAs($pengelola)
            ->get(route('staff.whatsapp.index'))
            ->assertOk()
            ->assertSee('1 belum dibaca');

        $this->get(route('staff.whatsapp.show', $conversation))
            ->assertOk()
            ->assertSee('Halo');
    }

    public function test_phone_number_id_with_surrounding_whitespace_is_normalized(): void
    {
        config(['services.whatsapp.phone_number_id' => self::BUSINESS_PHONE_NUMBER_ID]);
        $this->fakeServices();

        $messageId = 'wamid.whitespace-business-phone';
        $this->postWebhook($this->incomingPayload(
            $messageId,
            phoneNumberId: ' '.self::BUSINESS_PHONE_NUMBER_ID." \t"
        ))->assertOk();

        $this->assertDatabaseHas('messages', [
            'whatsapp_message_id' => $messageId,
            'message_body' => 'Halo',
        ]);
    }

    public function test_mismatched_phone_number_id_is_rejected_without_storing_messages(): void
    {
        config([
            'services.whatsapp.waba_id' => self::BUSINESS_WABA_ID,
            'services.whatsapp.phone_number_id' => self::BUSINESS_PHONE_NUMBER_ID,
        ]);
        $this->fakeServices();
        $logger = Log::spy();
        $payload = $this->incomingPayload(
            'wamid.wrong-phone-id',
            phoneNumberId: '797185726802591',
            wabaId: self::BUSINESS_WABA_ID
        );
        $payload['entry'][0]['changes'][0]['value']['metadata']['display_phone_number'] = '6281234567890';

        $this->postWebhook($payload)->assertForbidden();

        $this->assertDatabaseCount('conversations', 0);
        $this->assertDatabaseCount('messages', 0);
        Http::assertNothingSent();

        $logger->shouldHaveReceived('warning')
            ->with(
                'WhatsApp webhook: Phone Number ID validation failed.',
                \Mockery::on(function (array $context): bool {
                    $diagnostics = json_encode($context) ?: '';

                    return $context['phone_number_id_source'] === 'entry[].changes[].value.metadata.phone_number_id'
                        && $context['entry_index'] === 0
                        && $context['change_index'] === 0
                        && $context['change_field'] === 'messages'
                        && $context['entry_id'] === '3941210292858326'
                        && $context['metadata_phone_number_id'] === '797185726802591'
                        && $context['metadata_display_phone_number_masked'] === '*********7890'
                        && $context['message_count'] === 1
                        && $context['first_message_id'] === 'wamid.wrong-phone-id'
                        && $context['sender_masked'] === '*********1111'
                        && $context['entry_id_present'] === true
                        && $context['metadata_keys'] === ['phone_number_id', 'display_phone_number']
                        && $context['incoming_phone_number_id_raw_length'] === 15
                        && $context['incoming_phone_number_id_raw_suffix'] === '2591'
                        && $context['incoming_phone_number_id_normalized_length'] === 15
                        && !array_key_exists('signature', $context)
                        && !str_contains($diagnostics, 'sha256=')
                        && !str_contains($diagnostics, 'test-access-token')
                        && !str_contains($diagnostics, '6281234567890')
                        && !str_contains($diagnostics, self::SENDER)
                        && !str_contains($diagnostics, 'Halo');
                })
            )
            ->once();
    }

    public function test_sample_phone_number_id_is_rejected_without_storing_messages(): void
    {
        config([
            'services.whatsapp.waba_id' => self::BUSINESS_WABA_ID,
            'services.whatsapp.phone_number_id' => self::BUSINESS_PHONE_NUMBER_ID,
        ]);
        Log::spy();
        Http::fake();

        $this->postWebhook(
            $this->incomingPayload(
                'wamid.sample-phone-id',
                phoneNumberId: '123456123',
                wabaId: self::BUSINESS_WABA_ID
            )
        )->assertForbidden();

        $this->assertDatabaseCount('conversations', 0);
        $this->assertDatabaseCount('messages', 0);
        Http::assertNothingSent();
    }

    public function test_mismatched_waba_id_is_rejected_without_storing_messages(): void
    {
        config([
            'services.whatsapp.waba_id' => self::BUSINESS_WABA_ID,
            'services.whatsapp.phone_number_id' => self::BUSINESS_PHONE_NUMBER_ID,
        ]);
        Log::spy();
        Http::fake();

        $this->postWebhook(
            $this->incomingPayload(
                'wamid.wrong-waba',
                phoneNumberId: self::BUSINESS_PHONE_NUMBER_ID,
                wabaId: '123456789'
            )
        )->assertForbidden();

        $this->assertDatabaseCount('conversations', 0);
        $this->assertDatabaseCount('messages', 0);
        Http::assertNothingSent();
    }

    public function test_contact_name_is_ignored_when_contact_wa_id_does_not_match_sender(): void
    {
        $this->fakeServices();
        $payload = $this->incomingPayload('wamid.contact-mismatch');
        $payload['entry'][0]['changes'][0]['value']['contacts'][0]['wa_id'] = '6282222222222';

        $this->postWebhook($payload)->assertOk();

        $this->assertNull(Conversation::query()->firstOrFail()->customer_name);
    }

    public function test_business_app_message_echo_is_saved_as_an_admin_message_without_ai_reply(): void
    {
        Http::fake();
        $payload = $this->incomingPayload('wamid.business-app-echo');
        $value = &$payload['entry'][0]['changes'][0]['value'];
        $echo = $value['messages'][0];
        unset($echo['from']);
        $echo['to'] = self::SENDER;
        $echo['text']['body'] = 'Pesan dari aplikasi bisnis';
        unset($value['messages']);
        $payload['entry'][0]['changes'][0]['field'] = 'smb_message_echoes';
        $value['message_echoes'] = [$echo];

        $this->postWebhook($payload)->assertOk();

        $message = Message::query()->firstOrFail();
        $this->assertSame(Message::DIRECTION_OUTGOING, $message->direction);
        $this->assertSame(Message::SENDER_ADMIN, $message->sender_type);
        $this->assertSame('Pesan dari aplikasi bisnis', $message->message_body);
        $this->assertSame('whatsapp_business_app', $message->metadata['source']);
        $this->assertDatabaseCount('conversations', 1);
        $this->assertDatabaseCount('messages', 1);
        Http::assertNothingSent();
    }

    public function test_bsuid_only_incoming_message_is_saved_deduplicated_and_replied_to_by_bsuid(): void
    {
        $this->fakeServices();
        $userId = 'US.ENT.987654321';
        $payload = $this->incomingPayload('wamid.bsuid-incoming');
        $value = &$payload['entry'][0]['changes'][0]['value'];
        $value['messages'][0]['from_user_id'] = $userId;
        unset($value['messages'][0]['from']);
        $value['contacts'] = [[
            'user_id' => $userId,
            'profile' => ['name' => 'Pelanggan BSUID'],
        ]];

        $this->postWebhook($payload)->assertOk();
        $this->postWebhook($payload)->assertOk();

        $conversation = Conversation::query()->firstOrFail();
        $incoming = Message::query()
            ->where('direction', Message::DIRECTION_INCOMING)
            ->firstOrFail();

        $this->assertNull($conversation->wa_id);
        $this->assertSame($userId, $conversation->user_id);
        $this->assertSame('Pelanggan BSUID', $conversation->customer_name);
        $this->assertSame('Halo', $incoming->message_body);
        $this->assertDatabaseCount('messages', 2);
        $this->assertSame('Pelanggan BSUID', \App\Models\WhatsAppContact::query()->firstOrFail()->full_name);
        $this->assertNotSame(
            'Pelanggan BSUID',
            \Illuminate\Support\Facades\DB::table('whatsapp_contacts')->value('full_name')
        );

        Http::assertSent(fn (ClientRequest $request): bool =>
            str_contains($request->url(), '/messages')
            && ($request->data()['to'] ?? null) === $userId
        );
        Http::assertSentCount(3);

        $pengelola = User::create([
            'name' => 'Pengelola BSUID',
            'email' => 'pengelola-bsuid@example.test',
            'role' => User::ROLE_PENGELOLA,
            'is_active' => true,
            'password' => 'password',
        ]);
        $this->actingAs($pengelola)
            ->get(route('staff.whatsapp.index'))
            ->assertOk()
            ->assertSee('Pelanggan BSUID');
    }

    public function test_business_app_echo_can_be_matched_by_bsuid_without_creating_a_duplicate(): void
    {
        Http::fake();
        $userId = 'US.ENT.123456789';
        $payload = $this->incomingPayload('wamid.bsuid-echo');
        $value = &$payload['entry'][0]['changes'][0]['value'];
        unset($value['messages']);
        $payload['entry'][0]['changes'][0]['field'] = 'smb_message_echoes';
        $value['message_echoes'] = [[
            'id' => 'wamid.bsuid-echo',
            'to_user_id' => $userId,
            'timestamp' => (string) now()->timestamp,
            'type' => 'text',
            'text' => ['body' => 'Dikirim dari aplikasi bisnis'],
        ]];
        $value['contacts'] = [[
            'user_id' => $userId,
            'profile' => ['name' => 'Pelanggan Echo'],
        ]];

        $this->postWebhook($payload)->assertOk();
        $this->postWebhook($payload)->assertOk();

        $message = Message::query()->firstOrFail();
        $this->assertSame(Message::DIRECTION_OUTGOING, $message->direction);
        $this->assertSame('Dikirim dari aplikasi bisnis', $message->message_body);
        $this->assertSame($userId, $message->conversation->user_id);
        $this->assertSame('Pelanggan Echo', $message->conversation->customer_name);
        $this->assertDatabaseCount('conversations', 1);
        $this->assertDatabaseCount('messages', 1);
        Http::assertNothingSent();
    }

    public function test_invalid_json_payload_is_rejected(): void
    {
        Http::fake();

        $this->postRawWebhook('{invalid-json')
            ->assertBadRequest();

        $this->assertDatabaseCount('conversations', 0);
        $this->assertDatabaseCount('messages', 0);
        Http::assertNothingSent();
    }

    private function fakeServices(string $intent = 'tanya_info', int $graphStatus = 200): void
    {
        $outgoingId = 0;

        Http::fake([
            'https://ai.test/api/v1/intent/classify' => Http::response([
                'intent' => $intent,
                'confidence' => 0.95,
                'entities' => [],
            ]),
            'https://ai.test/api/v1/rag/answer' => Http::response([
                'ok' => true,
                'found_in_docs' => true,
                'answer' => 'Jawaban FastAPI',
            ]),
            'https://graph.facebook.com/*' => function () use (&$outgoingId, $graphStatus) {
                if ($graphStatus !== 200) {
                    return Http::response([
                        'error' => [
                            'code' => 131030,
                            'error_subcode' => 0,
                            'type' => 'OAuthException',
                            'title' => 'Recipient not allowed',
                            'message' => 'Do not persist this full error message.',
                        ],
                    ], $graphStatus);
                }

                $outgoingId++;

                return Http::response([
                    'messages' => [
                        ['id' => 'wamid.outgoing-'.$outgoingId],
                    ],
                ]);
            },
        ]);
    }

    private function incomingPayload(
        string $messageId,
        string $body = 'Halo',
        string $type = 'text',
        string $phoneNumberId = self::PHONE_NUMBER_ID,
        ?string $timestamp = null,
        string $wabaId = self::WABA_ID
    ): array {
        $message = [
            'id' => $messageId,
            'from' => self::SENDER,
            'timestamp' => $timestamp ?? (string) now()->timestamp,
            'type' => $type,
            $type => $type === 'text'
                ? ['body' => $body]
                : [
                    'id' => 'media-id-1',
                    'mime_type' => 'image/jpeg',
                    'caption' => $body,
                ],
        ];

        return [
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'id' => $wabaId,
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'metadata' => ['phone_number_id' => $phoneNumberId],
                        'contacts' => [[
                            'profile' => ['name' => 'Nama Pelanggan'],
                            'wa_id' => self::SENDER,
                        ]],
                        'messages' => [$message],
                    ],
                ]],
            ]],
        ];
    }

    private function statusPayload(
        string $messageId,
        string $status,
        string $phoneNumberId = self::PHONE_NUMBER_ID
    ): array {
        return [
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'id' => self::WABA_ID,
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'metadata' => ['phone_number_id' => $phoneNumberId],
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

    private function createOutgoingMessage(string $messageId, string $status = Message::STATUS_QUEUED): Message
    {
        $conversation = Conversation::create(['wa_id' => self::SENDER]);

        return $conversation->messages()->create([
            'whatsapp_message_id' => $messageId,
            'direction' => Message::DIRECTION_OUTGOING,
            'sender_type' => Message::SENDER_AI,
            'message_type' => 'text',
            'message_body' => 'Status test',
            'status' => $status,
        ]);
    }

    private function postWebhook(array $payload, ?string $signature = null)
    {
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return $this->postRawWebhook($body, $signature);
    }

    private function postRawWebhook(string $body, ?string $signature = null)
    {
        $signature ??= 'sha256='.hash_hmac('sha256', $body, self::APP_SECRET);

        return $this->call('POST', '/webhooks/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $signature,
        ], $body);
    }
}
