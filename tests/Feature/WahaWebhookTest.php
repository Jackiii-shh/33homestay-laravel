<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Models\WhatsAppAiSetting;
use App\Services\WahaApiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WahaWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const WEBHOOK_SECRET = 'test-waha-webhook-secret-0123456789abcdef';
    private const SESSION = '33homestay-test';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.waha.webhook_secret' => self::WEBHOOK_SECRET,
            'services.waha.session' => self::SESSION,
            'services.waha.base_url' => 'http://waha.test',
            'services.waha.api_key' => 'test-waha-api-key',
            'services.waha.webhook_url' => 'https://homestay-example.trycloudflare.com/webhooks/waha',
            'services.fastapi.url' => 'http://ai.test',
            'services.fastapi.key' => 'test-fastapi-api-key',
            'services.fastapi.timeout' => 5,
            'services.fastapi.confidence_threshold' => 0.6,
        ]);
    }

    public function test_ai_mode_off_saves_incoming_message_without_calling_any_ai_or_waha_send_api(): void
    {
        Http::fake();

        $this->postWahaEvent($this->messageEvent('ai-off-incoming', false))
            ->assertOk();

        $conversation = Conversation::query()->firstOrFail();
        $this->assertSame(Conversation::HANDLING_HUMAN, $conversation->handling_mode);
        $this->assertDatabaseCount('messages', 1);
        Http::assertNothingSent();
    }

    public function test_ai_mode_uses_classifier_and_rag_then_sends_one_waha_reply_for_duplicate_events(): void
    {
        WhatsAppAiSetting::current()->forceFill(['enabled' => true])->save();
        Http::fake([
            'http://ai.test/api/v1/intent/classify' => Http::response([
                'ok' => true,
                'intent' => 'tanya_info',
                'confidence' => 0.95,
                'escalate' => false,
                'entities' => [],
            ]),
            'http://ai.test/api/v1/rag/answer' => Http::response([
                'ok' => true,
                'found_in_docs' => true,
                'answer' => 'Check-in mulai pukul 14.00.',
                'reply' => 'Check-in mulai pukul 14.00.',
            ]),
            'http://waha.test/api/sendText' => Http::response([
                'id' => 'true_6282222222222@c.us_ai-reply-1',
            ]),
        ]);

        $event = $this->messageEvent('ai-rag-incoming', false);
        $this->postWahaEvent($event)->assertOk();
        $event['event'] = 'message.any';
        $this->postWahaEvent($event)->assertOk();

        $this->assertDatabaseCount('messages', 2);
        $this->assertDatabaseHas('messages', [
            'whatsapp_message_id' => 'ai-rag-incoming',
            'direction' => Message::DIRECTION_INCOMING,
        ]);
        $reply = Message::query()
            ->where('sender_type', Message::SENDER_AI)
            ->firstOrFail();
        $this->assertSame('Check-in mulai pukul 14.00.', $reply->message_body);
        $this->assertSame(Message::STATUS_SENT, $reply->status);
        $this->assertSame('true_6282222222222@c.us_ai-reply-1', $reply->whatsapp_message_id);
        $this->assertSame('ai-rag-incoming', $reply->metadata['trigger_message_id']);

        Http::assertSentCount(3);
        Http::assertSent(fn (ClientRequest $request): bool =>
            str_ends_with($request->url(), '/api/v1/intent/classify')
            && ($request['text'] ?? null) === 'Halo dari WAHA'
            && ($request->header('X-API-Key')[0] ?? null) === 'test-fastapi-api-key'
        );
        Http::assertSent(fn (ClientRequest $request): bool =>
            str_ends_with($request->url(), '/api/v1/rag/answer')
            && ($request['question'] ?? null) === 'Halo dari WAHA'
            && ($request['history'] ?? null) === []
        );
        Http::assertSent(fn (ClientRequest $request): bool =>
            str_ends_with($request->url(), '/api/sendText')
            && ($request['session'] ?? null) === self::SESSION
            && ($request['chatId'] ?? null) === '6282222222222@c.us'
            && ($request['text'] ?? null) === 'Check-in mulai pukul 14.00.'
        );
        Http::assertNotSent(fn (ClientRequest $request): bool =>
            str_contains($request->url(), 'graph.facebook.com')
        );
    }

    public function test_ai_reply_preserves_the_original_lid_chat_id_from_waha(): void
    {
        WhatsAppAiSetting::current()->forceFill(['enabled' => true])->save();
        Http::fake([
            'http://ai.test/api/v1/intent/classify' => Http::response([
                'ok' => true,
                'intent' => 'tanya_info',
                'confidence' => 0.95,
                'escalate' => false,
                'entities' => [],
            ]),
            'http://ai.test/api/v1/rag/answer' => Http::response([
                'ok' => true,
                'found_in_docs' => true,
                'answer' => 'Check-in mulai pukul 14.00.',
                'reply' => 'Check-in mulai pukul 14.00.',
            ]),
            'http://waha.test/api/sendText' => Http::response([
                'id' => 'true_2087654321098@lid_ai-reply-1',
            ]),
        ]);
        $event = $this->messageEvent('lid-incoming', false);
        $event['payload']['from'] = '2087654321098@lid';

        $this->postWahaEvent($event)->assertOk();

        $incoming = Message::query()
            ->where('whatsapp_message_id', 'lid-incoming')
            ->firstOrFail();
        $reply = Message::query()->where('sender_type', Message::SENDER_AI)->firstOrFail();
        $this->assertSame('2087654321098@lid', $incoming->metadata['waha_chat_id']);
        $this->assertSame(Message::STATUS_SENT, $reply->status);
        Http::assertSent(fn (ClientRequest $request): bool =>
            str_ends_with($request->url(), '/api/sendText')
            && ($request['chatId'] ?? null) === '2087654321098@lid'
        );
    }

    public function test_phone_only_recipient_uses_phone_to_lid_lookup_before_send_text(): void
    {
        Http::fake(function (ClientRequest $request) {
            if (str_ends_with($request->url(), '/api/'.self::SESSION.'/lids/pn/6282222222222')) {
                return Http::response([
                    'lid' => '2087654321098@lid',
                    'pn' => '6282222222222@c.us',
                ]);
            }

            if (str_ends_with($request->url(), '/api/sendText')) {
                return Http::response(['id' => 'true_2087654321098@lid_reply-1']);
            }

            return Http::response([], 404);
        });

        $messageId = app(WahaApiService::class)->sendText('6282222222222', 'Halo');

        $this->assertSame('true_2087654321098@lid_reply-1', $messageId);
        Http::assertSentCount(3);
        Http::assertSent(fn (ClientRequest $request): bool =>
            str_ends_with($request->url(), '/api/'.self::SESSION.'/lids/pn/6282222222222')
        );
        Http::assertSent(fn (ClientRequest $request): bool =>
            str_ends_with($request->url(), '/api/sendText')
            && ($request['chatId'] ?? null) === '2087654321098@lid'
        );
    }

    public function test_lid_only_recipient_resolves_by_lid_without_converting_to_phone(): void
    {
        Http::fake(function (ClientRequest $request) {
            if (str_ends_with($request->url(), '/api/'.self::SESSION.'/lids/2087654321098')) {
                return Http::response([
                    'lid' => '2087654321098@lid',
                    'pn' => '6282222222222@c.us',
                ]);
            }

            if (str_ends_with($request->url(), '/api/sendText')) {
                return Http::response(['id' => 'true_2087654321098@lid_reply-lid']);
            }

            return Http::response([], 404);
        });

        $messageId = app(WahaApiService::class)->sendText('2087654321098', 'Balas ke LID');

        $this->assertSame('true_2087654321098@lid_reply-lid', $messageId);
        Http::assertSentCount(2);
        Http::assertNotSent(fn (ClientRequest $request): bool =>
            str_ends_with($request->url(), '/api/'.self::SESSION.'/lids/pn/2087654321098')
        );
        Http::assertSent(fn (ClientRequest $request): bool =>
            str_ends_with($request->url(), '/api/sendText')
            && ($request['chatId'] ?? null) === '2087654321098@lid'
        );
        Http::assertNotSent(fn (ClientRequest $request): bool =>
            str_ends_with($request->url(), '/api/sendText')
            && ($request['chatId'] ?? null) === '2087654321098@c.us'
        );
    }

    public function test_failed_ai_send_is_not_marked_sent_and_duplicate_webhook_does_not_retry_it(): void
    {
        WhatsAppAiSetting::current()->forceFill(['enabled' => true])->save();
        Http::fake([
            'http://ai.test/api/v1/intent/classify' => Http::response([
                'ok' => true,
                'intent' => 'tanya_info',
                'confidence' => 0.95,
                'escalate' => false,
                'entities' => [],
            ]),
            'http://ai.test/api/v1/rag/answer' => Http::response([
                'ok' => true,
                'found_in_docs' => true,
                'answer' => 'Check-in mulai pukul 14.00.',
                'reply' => 'Check-in mulai pukul 14.00.',
            ]),
            'http://waha.test/api/sendText' => Http::response(['error' => 'No LID for user'], 500),
        ]);
        $event = $this->messageEvent('failed-send-incoming', false);

        $this->postWahaEvent($event)->assertOk();
        $event['event'] = 'message.any';
        $this->postWahaEvent($event)->assertOk();

        $conversation = Conversation::query()->firstOrFail();
        $reply = Message::query()->where('sender_type', Message::SENDER_AI)->firstOrFail();
        $this->assertSame(Message::STATUS_FAILED, $reply->status);
        $this->assertNull($reply->whatsapp_message_id);
        $this->assertSame(Conversation::HANDLING_HUMAN, $conversation->fresh()->handling_mode);
        $this->assertDatabaseCount('messages', 2);
        Http::assertSentCount(3);
    }

    public function test_ambiguous_ai_send_stays_pending_and_hands_over_without_retrying(): void
    {
        WhatsAppAiSetting::current()->forceFill(['enabled' => true])->save();
        $sendAttempts = 0;
        Http::fake(function (ClientRequest $request) use (&$sendAttempts) {
            if (str_ends_with($request->url(), '/api/v1/intent/classify')) {
                return Http::response([
                    'ok' => true,
                    'intent' => 'tanya_info',
                    'confidence' => 0.95,
                    'escalate' => false,
                    'entities' => [],
                ]);
            }

            if (str_ends_with($request->url(), '/api/v1/rag/answer')) {
                return Http::response([
                    'ok' => true,
                    'found_in_docs' => true,
                    'answer' => 'Check-in mulai pukul 14.00.',
                    'reply' => 'Check-in mulai pukul 14.00.',
                ]);
            }

            if (str_ends_with($request->url(), '/api/sendText')) {
                $sendAttempts++;
                throw new ConnectionException('Sensitive connection detail');
            }

            return Http::response([], 404);
        });
        $event = $this->messageEvent('ambiguous-send-incoming', false);

        $this->postWahaEvent($event)->assertOk();
        $event['event'] = 'message.any';
        $this->postWahaEvent($event)->assertOk();

        $conversation = Conversation::query()->firstOrFail();
        $reply = Message::query()->where('sender_type', Message::SENDER_AI)->firstOrFail();
        $this->assertSame(Message::STATUS_SENDING, $reply->status);
        $this->assertNull($reply->whatsapp_message_id);
        $this->assertTrue($reply->metadata['delivery_error']['delivery_unknown']);
        $this->assertSame(Conversation::HANDLING_HUMAN, $conversation->fresh()->handling_mode);
        $this->assertArrayNotHasKey('message', $reply->metadata['delivery_error']);
        $this->assertSame(1, $sendAttempts);
        Http::assertSentCount(2);
    }

    public function test_manual_conversation_is_not_replied_to_when_global_ai_mode_is_on(): void
    {
        WhatsAppAiSetting::current()->forceFill(['enabled' => true])->save();
        Conversation::query()->create([
            'wa_id' => '6282222222222',
            'handling_mode' => Conversation::HANDLING_HUMAN,
            'status' => Conversation::STATUS_PENDING,
        ]);
        Http::fake();

        $this->postWahaEvent($this->messageEvent('manual-mode-incoming', false))
            ->assertOk();

        $this->assertDatabaseCount('messages', 1);
        Http::assertNothingSent();
    }

    public function test_outgoing_waha_event_is_not_sent_to_the_ai_service_as_an_incoming_message(): void
    {
        WhatsAppAiSetting::current()->forceFill(['enabled' => true])->save();
        Http::fake();

        $this->postWahaEvent($this->messageEvent('ai-outgoing-event', true))
            ->assertOk();

        $this->assertDatabaseCount('messages', 1);
        $this->assertDatabaseHas('messages', [
            'whatsapp_message_id' => 'ai-outgoing-event',
            'direction' => Message::DIRECTION_OUTGOING,
        ]);
        Http::assertNothingSent();
    }

    public function test_escalated_intent_is_handed_to_pengelola_without_an_automatic_reply(): void
    {
        WhatsAppAiSetting::current()->forceFill(['enabled' => true])->save();
        Http::fake([
            'http://ai.test/api/v1/intent/classify' => Http::response([
                'ok' => true,
                'intent' => 'hubungi_admin',
                'confidence' => 0.99,
                'escalate' => true,
                'entities' => [],
            ]),
        ]);

        $this->postWahaEvent($this->messageEvent('escalate-incoming', false))
            ->assertOk();

        $conversation = Conversation::query()->firstOrFail();
        $this->assertSame(Conversation::HANDLING_HUMAN, $conversation->handling_mode);
        $this->assertSame(Conversation::STATUS_PENDING, $conversation->status);
        $this->assertDatabaseCount('messages', 1);
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'whatsapp_auto_handover',
            'subject_id' => $conversation->id,
        ]);
        Http::assertSentCount(1);
        Http::assertNotSent(fn (ClientRequest $request): bool =>
            str_ends_with($request->url(), '/api/sendText')
        );
    }

    public function test_escalate_flag_on_an_information_intent_hands_over_without_calling_rag_or_waha(): void
    {
        WhatsAppAiSetting::current()->forceFill(['enabled' => true])->save();
        Http::fake([
            'http://ai.test/api/v1/intent/classify' => Http::response([
                'ok' => true,
                'intent' => 'tanya_info',
                'confidence' => 0.99,
                'escalate' => true,
                'alasan_dialih' => 'Membutuhkan konfirmasi Pengelola.',
                'entities' => [],
            ]),
        ]);

        $this->postWahaEvent($this->messageEvent('explicit-escalate-incoming', false))
            ->assertOk();

        $conversation = Conversation::query()->firstOrFail();
        $this->assertSame(Conversation::HANDLING_HUMAN, $conversation->handling_mode);
        $this->assertSame(Conversation::STATUS_PENDING, $conversation->status);
        $this->assertDatabaseCount('messages', 1);
        Http::assertSentCount(1);
        Http::assertNotSent(fn (ClientRequest $request): bool =>
            str_ends_with($request->url(), '/api/v1/rag/answer')
            || str_ends_with($request->url(), '/api/sendText')
        );
    }

    public function test_reservation_intent_calls_booking_extractor_and_is_escalated_without_auto_reply(): void
    {
        WhatsAppAiSetting::current()->forceFill(['enabled' => true])->save();
        Http::fake([
            'http://ai.test/api/v1/intent/classify' => Http::response([
                'ok' => true,
                'intent' => 'reservasi',
                'confidence' => 0.98,
                'escalate' => false,
                'entities' => [],
            ]),
            'http://ai.test/api/v1/booking/extract' => Http::response([
                'ok' => true,
                'data' => [
                    'guest_name' => 'Budi',
                    'guest_city' => null,
                    'check_in' => '2026-12-24',
                    'check_out' => '2026-12-26',
                    'guest_count' => 2,
                ],
                'missing_fields' => [],
            ]),
        ]);

        $this->postWahaEvent($this->messageEvent('reservation-incoming', false))
            ->assertOk();

        $conversation = Conversation::query()->firstOrFail();
        $this->assertSame(Conversation::HANDLING_HUMAN, $conversation->handling_mode);
        $this->assertSame(Conversation::STATUS_PENDING, $conversation->status);
        $this->assertDatabaseCount('messages', 1);
        $this->assertDatabaseHas('ai_logs', [
            'service_type' => 'booking_extract',
            'status' => 'success',
        ]);
        Http::assertSent(fn (ClientRequest $request): bool =>
            str_ends_with($request->url(), '/api/v1/booking/extract')
            && ($request['text'] ?? null) === 'Halo dari WAHA'
        );
        Http::assertNotSent(fn (ClientRequest $request): bool =>
            str_ends_with($request->url(), '/api/sendText')
        );
    }

    public function test_ai_service_failure_hands_conversation_to_admin_without_sending_fallback_text(): void
    {
        WhatsAppAiSetting::current()->forceFill(['enabled' => true])->save();
        Http::fake([
            'http://ai.test/api/v1/intent/classify' => Http::response([
                'ok' => false,
                'kode_galat' => 503,
                'pesan' => 'model unavailable',
            ], 503),
        ]);

        $this->postWahaEvent($this->messageEvent('ai-failure-incoming', false))
            ->assertOk();

        $conversation = Conversation::query()->firstOrFail();
        $this->assertSame(Conversation::HANDLING_HUMAN, $conversation->handling_mode);
        $this->assertSame(Conversation::STATUS_PENDING, $conversation->status);
        $this->assertDatabaseCount('messages', 1);
        Http::assertSentCount(1);
        Http::assertNotSent(fn (ClientRequest $request): bool =>
            str_ends_with($request->url(), '/api/sendText')
        );
    }

    public function test_ai_service_timeout_hands_conversation_to_admin_without_sending_fallback_text(): void
    {
        WhatsAppAiSetting::current()->forceFill(['enabled' => true])->save();
        $classifyRequests = 0;
        Http::fake([
            'http://ai.test/api/v1/intent/classify' => static function (ClientRequest $request) use (&$classifyRequests): never {
                $classifyRequests++;
                throw new ConnectionException('AI classify timed out.');
            },
        ]);

        $this->postWahaEvent($this->messageEvent('ai-timeout-incoming', false))
            ->assertOk();

        $conversation = Conversation::query()->firstOrFail();
        $this->assertSame(Conversation::HANDLING_HUMAN, $conversation->handling_mode);
        $this->assertSame(Conversation::STATUS_PENDING, $conversation->status);
        $this->assertDatabaseCount('messages', 1);
        $this->assertDatabaseHas('ai_logs', [
            'service_type' => 'intent_classify',
            'status' => 'fallback',
        ]);
        $this->assertSame(1, $classifyRequests);
        Http::assertNotSent(fn (ClientRequest $request): bool =>
            str_contains($request->url(), 'waha.test')
        );
    }

    public function test_fastapi_rate_limit_hands_conversation_to_admin_without_calling_waha(): void
    {
        WhatsAppAiSetting::current()->forceFill(['enabled' => true])->save();
        Http::fake([
            'http://ai.test/api/v1/intent/classify' => Http::response([
                'ok' => false,
                'kode_galat' => 429,
                'pesan' => 'terlalu banyak permintaan',
            ], 429),
        ]);

        $this->postWahaEvent($this->messageEvent('ai-rate-limit-incoming', false))
            ->assertOk();

        $conversation = Conversation::query()->firstOrFail();
        $this->assertSame(Conversation::HANDLING_HUMAN, $conversation->handling_mode);
        $this->assertSame(Conversation::STATUS_PENDING, $conversation->status);
        $this->assertDatabaseCount('messages', 1);
        Http::assertSentCount(1);
        Http::assertNotSent(fn (ClientRequest $request): bool =>
            str_contains($request->url(), 'waha.test')
        );
    }

    public function test_rag_answer_not_found_is_escalated_without_an_automatic_answer(): void
    {
        WhatsAppAiSetting::current()->forceFill(['enabled' => true])->save();
        Http::fake([
            'http://ai.test/api/v1/intent/classify' => Http::response([
                'ok' => true,
                'intent' => 'tanya_info',
                'confidence' => 0.95,
                'escalate' => false,
                'entities' => [],
            ]),
            'http://ai.test/api/v1/rag/answer' => Http::response([
                'ok' => true,
                'found_in_docs' => false,
                'answer' => '',
                'reply' => '',
            ]),
        ]);

        $this->postWahaEvent($this->messageEvent('rag-not-found-incoming', false))
            ->assertOk();

        $conversation = Conversation::query()->firstOrFail();
        $this->assertSame(Conversation::HANDLING_HUMAN, $conversation->handling_mode);
        $this->assertDatabaseCount('messages', 1);
        Http::assertSentCount(2);
        Http::assertNotSent(fn (ClientRequest $request): bool =>
            str_ends_with($request->url(), '/api/sendText')
        );
    }

    public function test_rag_failure_hands_conversation_to_admin_without_sending_a_generic_answer(): void
    {
        WhatsAppAiSetting::current()->forceFill(['enabled' => true])->save();
        Http::fake([
            'http://ai.test/api/v1/intent/classify' => Http::response([
                'ok' => true,
                'intent' => 'tanya_info',
                'confidence' => 0.95,
                'escalate' => false,
                'entities' => [],
            ]),
            'http://ai.test/api/v1/rag/answer' => Http::response([
                'ok' => false,
                'kode_galat' => 503,
                'pesan' => 'retrieval unavailable',
            ], 503),
        ]);

        $this->postWahaEvent($this->messageEvent('rag-failure-incoming', false))
            ->assertOk();

        $conversation = Conversation::query()->firstOrFail();
        $this->assertSame(Conversation::HANDLING_HUMAN, $conversation->handling_mode);
        $this->assertSame(Conversation::STATUS_PENDING, $conversation->status);
        $this->assertDatabaseCount('messages', 1);
        Http::assertSentCount(2);
        Http::assertNotSent(fn (ClientRequest $request): bool =>
            str_ends_with($request->url(), '/api/sendText')
        );
    }

    public function test_pengelola_can_toggle_global_ai_mode_after_fastapi_health_check(): void
    {
        Http::fake([
            'http://ai.test/api/v1/health' => Http::response([
                'status' => 'ok',
                'versi_model' => 'test-model',
            ]),
        ]);
        $staff = $this->pengelola();

        $this->actingAs($staff)
            ->post(route('staff.whatsapp.ai-mode'), ['enabled' => '1'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertTrue(WhatsAppAiSetting::current()->enabled);
        $this->assertSame($staff->id, WhatsAppAiSetting::current()->updated_by);
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'whatsapp_ai_mode_changed',
            'user_id' => $staff->id,
        ]);

        $this->getJson(route('staff.whatsapp.ai-status'))
            ->assertOk()
            ->assertJsonPath('enabled', true)
            ->assertJsonPath('connected', true);
    }

    public function test_ajax_ai_mode_toggle_returns_json_for_success_and_missing_configuration(): void
    {
        Http::fake([
            'http://ai.test/api/v1/health' => Http::response(['status' => 'ok']),
        ]);
        $staff = $this->pengelola();

        $this->actingAs($staff)
            ->postJson(route('staff.whatsapp.ai-mode'), ['enabled' => '1'])
            ->assertOk()
            ->assertJsonPath('enabled', true);

        $this->assertTrue(WhatsAppAiSetting::current()->enabled);

        $this->postJson(route('staff.whatsapp.ai-mode'), ['enabled' => '0'])
            ->assertOk()
            ->assertJsonPath('enabled', false);
        config(['services.fastapi.key' => '']);
        $this->postJson(route('staff.whatsapp.ai-mode'), ['enabled' => '1'])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'AI Mode tidak dapat diaktifkan: FastAPI belum terhubung atau konfigurasi URL/API key belum benar.');

        $this->assertFalse(WhatsAppAiSetting::current()->enabled);
    }

    public function test_ai_mode_on_form_posts_to_the_dedicated_disable_route(): void
    {
        WhatsAppAiSetting::current()->forceFill(['enabled' => true])->save();

        $this->actingAs($this->pengelola())
            ->get(route('staff.whatsapp.index'))
            ->assertOk()
            ->assertSee('action="'.route('staff.whatsapp.ai-mode.disable').'"', false);
    }

    public function test_global_ai_mode_cannot_be_enabled_when_fastapi_is_disconnected(): void
    {
        Http::fake([
            'http://ai.test/api/v1/health' => Http::response(['status' => 'unavailable'], 503),
        ]);

        $this->actingAs($this->pengelola())
            ->from(route('staff.whatsapp.index'))
            ->post(route('staff.whatsapp.ai-mode'), ['enabled' => '1'])
            ->assertRedirect(route('staff.whatsapp.index'))
            ->assertSessionHas('error');

        $this->assertFalse(WhatsAppAiSetting::current()->enabled);
    }

    public function test_ai_mode_route_keeps_its_rate_limit_for_repeated_submissions(): void
    {
        Http::fake([
            'http://ai.test/api/v1/health' => Http::response(['status' => 'ok']),
        ]);
        $staff = $this->pengelola();
        $this->actingAs($staff);

        for ($attempt = 0; $attempt < 30; $attempt++) {
            $this->post(route('staff.whatsapp.ai-mode'), [
                'enabled' => $attempt % 2 === 0 ? '1' : '0',
            ])->assertRedirect();
        }

        $this->post(route('staff.whatsapp.ai-mode'), ['enabled' => '1'])
            ->assertStatus(429);

        Http::assertSentCount(15);
    }

    public function test_dedicated_disable_route_bypasses_the_exhausted_toggle_limiter_safely(): void
    {
        Http::fake([
            'http://ai.test/api/v1/health' => Http::response(['status' => 'ok']),
        ]);
        $staff = $this->pengelola();
        $this->actingAs($staff);

        for ($attempt = 0; $attempt < 30; $attempt++) {
            $this->postJson(route('staff.whatsapp.ai-mode'), [
                'enabled' => $attempt % 2 === 0 ? '1' : '0',
            ])->assertOk();
        }

        $this->postJson(route('staff.whatsapp.ai-mode'), ['enabled' => '1'])
            ->assertStatus(429);

        $this->postJson(route('staff.whatsapp.ai-mode.disable'))
            ->assertOk()
            ->assertJsonPath('enabled', false);

        $this->assertFalse(WhatsAppAiSetting::current()->fresh()->enabled);
        $this->get(route('staff.whatsapp.index'))
            ->assertOk()
            ->assertSee('<strong>OFF</strong>', false)
            ->assertSee('action="'.route('staff.whatsapp.ai-mode').'"', false);
        Http::assertSentCount(15);
    }

    public function test_authenticated_incoming_and_outgoing_events_are_saved_with_correct_direction(): void
    {
        $this->postWahaEvent($this->messageEvent('incoming-1', false))
            ->assertOk()
            ->assertJsonPath('status', 'ok');

        $this->postWahaEvent($this->messageEvent('outgoing-1', true))
            ->assertOk()
            ->assertJsonPath('status', 'ok');

        $this->assertDatabaseCount('conversations', 1);
        $this->assertDatabaseCount('messages', 2);
        $this->assertDatabaseHas('messages', [
            'whatsapp_message_id' => 'incoming-1',
            'direction' => Message::DIRECTION_INCOMING,
            'sender_type' => Message::SENDER_CUSTOMER,
            'message_body' => 'Halo dari WAHA',
        ]);
        $this->assertDatabaseHas('messages', [
            'whatsapp_message_id' => 'outgoing-1',
            'direction' => Message::DIRECTION_OUTGOING,
            'sender_type' => Message::SENDER_ADMIN,
            'message_body' => 'Halo dari WAHA',
        ]);
    }

    public function test_waha_messages_appear_in_existing_pengelola_inbox_with_name_content_and_time(): void
    {
        $incoming = $this->messageEvent('inbox-incoming', false);
        $incoming['payload']['body'] = 'Pertanyaan masuk dari WAHA';
        $incoming['payload']['_data']['notifyName'] = 'Nadia';
        $this->postWahaEvent($incoming)->assertOk();

        $outgoing = $this->messageEvent('inbox-outgoing', true);
        $outgoing['payload']['body'] = 'Pesan keluar dari WAHA';
        $this->postWahaEvent($outgoing)->assertOk();

        $conversation = Conversation::query()->firstOrFail();
        $incomingMessage = $conversation->messages()
            ->where('whatsapp_message_id', 'inbox-incoming')
            ->firstOrFail();

        $this->actingAs($this->pengelola())
            ->get(route('staff.whatsapp.show', $conversation))
            ->assertOk()
            ->assertSee('Nadia')
            ->assertSee('Pertanyaan masuk dari WAHA')
            ->assertSee('Pesan keluar dari WAHA')
            ->assertSee($incomingMessage->sent_at->translatedFormat('d M Y, H:i'))
            ->assertDontSee('6282222222222');
    }

    public function test_outgoing_webhook_event_updates_the_pending_inbox_reply_instead_of_duplicating_it(): void
    {
        $this->postWahaEvent($this->messageEvent('race-incoming', false))->assertOk();
        $conversation = Conversation::query()->firstOrFail();
        $pendingReply = $conversation->messages()->create([
            'direction' => Message::DIRECTION_OUTGOING,
            'sender_type' => Message::SENDER_ADMIN,
            'message_type' => 'text',
            'message_body' => 'Halo dari WAHA',
            'status' => Message::STATUS_SENDING,
            'metadata' => ['provider' => 'waha'],
        ]);

        $this->postWahaEvent($this->messageEvent('race-outgoing', true))->assertOk();

        $pendingReply->refresh();
        $this->assertSame('race-outgoing', $pendingReply->whatsapp_message_id);
        $this->assertSame(Message::STATUS_SENT, $pendingReply->status);
        $this->assertSame(2, Message::query()->count());
    }

    public function test_duplicate_message_ids_are_only_saved_once(): void
    {
        $event = $this->messageEvent('same-id', false);

        $this->postWahaEvent($event)->assertOk();
        $event['event'] = 'message.any';
        $this->postWahaEvent($event)->assertOk();

        $this->assertDatabaseCount('conversations', 1);
        $this->assertDatabaseCount('messages', 1);
    }

    public function test_text_message_body_is_saved_when_waha_omits_optional_type(): void
    {
        $event = $this->messageEvent('text-without-type', false);
        unset($event['payload']['type']);
        $event['payload']['body'] = 'WAHA-7B-20261216-0052';

        $this->postWahaEvent($event)
            ->assertOk()
            ->assertJsonPath('status', 'ok');

        $this->assertDatabaseHas('messages', [
            'whatsapp_message_id' => 'text-without-type',
            'direction' => Message::DIRECTION_INCOMING,
            'message_type' => 'text',
            'message_body' => 'WAHA-7B-20261216-0052',
        ]);
    }

    public function test_validly_signed_events_from_another_session_are_ignored(): void
    {
        $event = $this->messageEvent('other-session-message', false);
        $event['session'] = 'another-session';

        $this->postWahaEvent($event)
            ->assertOk()
            ->assertJsonPath('status', 'ignored_session');

        $this->assertDatabaseCount('messages', 0);
    }

    public function test_webhook_rejects_missing_or_invalid_hmac_signatures(): void
    {
        $body = json_encode($this->messageEvent('unauthenticated', false), JSON_THROW_ON_ERROR);

        $this->call('POST', '/webhooks/waha', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], $body)->assertUnauthorized();

        $this->call('POST', '/webhooks/waha', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_HMAC' => 'invalid',
            'HTTP_X_WEBHOOK_HMAC_ALGORITHM' => 'sha512',
        ], $body)->assertUnauthorized();

        $this->assertDatabaseCount('messages', 0);
    }

    public function test_session_status_event_is_logged_and_cached(): void
    {
        $this->postWahaEvent([
            'id' => 'event-qr-status-1',
            'event' => 'session.status',
            'session' => self::SESSION,
            'payload' => ['status' => 'WORKING'],
        ])->assertOk();

        $this->assertSame('WORKING', Cache::get('waha_session_status'));
        $this->assertNull(Cache::get('waha_qr_revision'));
    }

    public function test_scan_status_event_revision_caches_qr_until_waha_emits_a_new_qr(): void
    {
        Cache::flush();
        $qrRequests = 0;
        $sessionStatus = 'SCAN_QR_CODE';
        Http::fake(function (ClientRequest $request) use (&$qrRequests, &$sessionStatus) {
            if (str_contains($request->url(), '/auth/qr?')) {
                $qrRequests++;

                return Http::response([
                    'mimetype' => 'image/png',
                    'data' => 'qr-image-'.$qrRequests,
                ]);
            }

            return Http::response([
                'name' => self::SESSION,
                'status' => $sessionStatus,
                'me' => null,
            ]);
        });

        $staff = $this->pengelola();
        $firstQr = $this->actingAs($staff)
            ->getJson(route('staff.waha.qr'))
            ->assertOk()
            ->assertJsonPath('qr_revision', 'initial')
            ->json('qr');
        $sameQr = $this->getJson(route('staff.waha.qr'))
            ->assertOk()
            ->json('qr');

        $this->assertSame($firstQr, $sameQr);
        $this->assertSame(1, $qrRequests);

        $newQrEvent = [
            'id' => 'event-qr-status-2',
            'event' => 'session.status',
            'session' => self::SESSION,
            'payload' => ['status' => 'SCAN_QR_CODE'],
        ];
        $this->postWahaEvent($newQrEvent)->assertOk();
        $this->postWahaEvent($newQrEvent)->assertOk();
        $this->getJson(route('staff.waha.status'))
            ->assertOk()
            ->assertJsonPath('qr_revision', 'event-qr-status-2');

        $refreshedQr = $this->getJson(route('staff.waha.qr'))
            ->assertOk()
            ->assertJsonPath('qr_revision', 'event-qr-status-2')
            ->json('qr');
        $sameRefreshedQr = $this->getJson(route('staff.waha.qr'))
            ->assertOk()
            ->json('qr');

        $this->assertNotSame($firstQr, $refreshedQr);
        $this->assertSame($refreshedQr, $sameRefreshedQr);
        $this->assertSame(2, $qrRequests);

        $sessionStatus = 'WORKING';
        $this->getJson(route('staff.waha.qr'))
            ->assertOk()
            ->assertJsonPath('connected', true)
            ->assertJsonPath('qr', null);
        $this->assertSame(2, $qrRequests);
    }

    public function test_connect_creates_session_with_cloudflare_webhook_and_hmac_configuration(): void
    {
        Http::fake([
            'http://waha.test/api/sessions/'.self::SESSION => Http::response([], 404),
            'http://waha.test/api/sessions' => Http::response([
                'name' => self::SESSION,
                'status' => 'STARTING',
                'me' => null,
                'config' => [
                    'webhooks' => [[
                        'url' => 'https://homestay-example.trycloudflare.com/webhooks/waha',
                        'events' => ['message', 'message.any', 'session.status'],
                        'hmac' => ['key' => self::WEBHOOK_SECRET],
                    ]],
                ],
            ], 201),
        ]);

        $this->actingAs($this->pengelola())
            ->postJson(route('staff.waha.connect'))
            ->assertOk()
            ->assertJsonPath('status', 'STARTING')
            ->assertJsonPath('connected', false);

        Http::assertSent(fn (ClientRequest $request): bool =>
            $request->method() === 'POST'
            && str_ends_with($request->url(), '/api/sessions')
            && ($request['config']['webhooks'][0]['url'] ?? null)
                === 'https://homestay-example.trycloudflare.com/webhooks/waha'
            && ($request['config']['webhooks'][0]['hmac']['key'] ?? null) === self::WEBHOOK_SECRET
            && ($request['config']['webhooks'][0]['events'] ?? []) === [
                'message',
                'message.any',
                'session.status',
            ]
        );
        Http::assertSentCount(2);
    }

    public function test_existing_session_is_updated_in_place_without_creating_a_duplicate(): void
    {
        Http::fake(function (ClientRequest $request) {
            if ($request->method() === 'GET') {
                return Http::response([
                    'name' => self::SESSION,
                    'status' => 'STARTING',
                    'me' => null,
                    'config' => ['debug' => true, 'webhooks' => []],
                ]);
            }

            if ($request->method() === 'PUT') {
                return Http::response([
                    'name' => self::SESSION,
                    'status' => 'STARTING',
                    'me' => null,
                    'config' => $request['config'],
                ]);
            }

            return Http::response([], 500);
        });

        $this->actingAs($this->pengelola())
            ->postJson(route('staff.waha.connect'))
            ->assertOk()
            ->assertJsonPath('status', 'STARTING');

        Http::assertSent(fn (ClientRequest $request): bool =>
            $request->method() === 'PUT'
            && str_ends_with($request->url(), '/api/sessions/'.self::SESSION)
            && ($request['config']['debug'] ?? null) === true
            && ($request['config']['webhooks'][0]['url'] ?? null)
                === 'https://homestay-example.trycloudflare.com/webhooks/waha'
        );
        Http::assertNotSent(fn (ClientRequest $request): bool =>
            $request->method() === 'POST'
            && str_ends_with($request->url(), '/api/sessions')
        );
    }

    public function test_existing_session_with_current_webhook_is_not_restarted(): void
    {
        Http::fake([
            'http://waha.test/api/sessions/'.self::SESSION => Http::response([
                'name' => self::SESSION,
                'status' => 'WORKING',
                'me' => ['id' => '6281111111111@c.us'],
                'config' => [
                    'webhooks' => [[
                        'url' => 'https://homestay-example.trycloudflare.com/webhooks/waha',
                        'events' => ['message', 'message.any', 'session.status'],
                        'hmac' => ['key' => self::WEBHOOK_SECRET],
                    ]],
                ],
            ]),
        ]);

        $this->actingAs($this->pengelola())
            ->postJson(route('staff.waha.connect'))
            ->assertOk()
            ->assertJsonPath('status', 'WORKING')
            ->assertJsonPath('connected', true);

        Http::assertSentCount(1);
    }

    public function test_status_reports_missing_webhook_without_masking_session_status(): void
    {
        Http::fake([
            'http://waha.test/api/sessions/'.self::SESSION => Http::response([
                'name' => self::SESSION,
                'status' => 'FAILED',
                'me' => null,
                'config' => ['webhooks' => []],
            ]),
        ]);

        $this->actingAs($this->pengelola())
            ->getJson(route('staff.waha.status'))
            ->assertOk()
            ->assertJsonPath('status', 'FAILED')
            ->assertJsonPath('webhook_configured', false);
    }

    public function test_connect_can_start_existing_session_without_webhook_configuration(): void
    {
        config(['services.waha.webhook_secret' => '']);
        $sessionReads = 0;
        Http::fake(function (ClientRequest $request) use (&$sessionReads) {
            if ($request->method() === 'GET') {
                $sessionReads++;

                return Http::response([
                    'name' => self::SESSION,
                    'status' => $sessionReads === 1 ? 'FAILED' : 'SCAN_QR_CODE',
                    'me' => null,
                    'config' => ['webhooks' => []],
                ]);
            }

            if (
                $request->method() === 'POST'
                && str_ends_with($request->url(), '/api/sessions/'.self::SESSION.'/start')
            ) {
                return Http::response([], 200);
            }

            return Http::response([], 500);
        });

        $this->actingAs($this->pengelola())
            ->postJson(route('staff.waha.connect'))
            ->assertOk()
            ->assertJsonPath('status', 'SCAN_QR_CODE')
            ->assertJsonPath('connected', false)
            ->assertJsonPath('webhook_configured', false);

        Http::assertSent(fn (ClientRequest $request): bool =>
            $request->method() === 'POST'
            && str_ends_with($request->url(), '/api/sessions/'.self::SESSION.'/start')
        );
        Http::assertNotSent(fn (ClientRequest $request): bool =>
            $request->method() === 'PUT'
            || ($request->method() === 'POST' && str_ends_with($request->url(), '/api/sessions'))
        );
    }

    private function postWahaEvent(array $payload)
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR);

        return $this->call('POST', '/webhooks/waha', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_HMAC' => hash_hmac('sha512', $body, self::WEBHOOK_SECRET),
            'HTTP_X_WEBHOOK_HMAC_ALGORITHM' => 'sha512',
        ], $body);
    }

    private function messageEvent(string $messageId, bool $fromMe): array
    {
        return [
            'event' => $fromMe ? 'message.any' : 'message',
            'session' => self::SESSION,
            'payload' => [
                'id' => $messageId,
                'fromMe' => $fromMe,
                'from' => $fromMe ? '6281111111111@c.us' : '6282222222222@c.us',
                'to' => $fromMe ? '6282222222222@c.us' : '6281111111111@c.us',
                'type' => 'text',
                'body' => 'Halo dari WAHA',
                'timestamp' => 1_767_000_000,
            ],
        ];
    }

    private function pengelola(): User
    {
        return User::create([
            'name' => 'Pengelola',
            'email' => 'pengelola-waha-webhook@example.test',
            'role' => User::ROLE_PENGELOLA,
            'is_active' => true,
            'password' => 'password',
        ]);
    }
}
