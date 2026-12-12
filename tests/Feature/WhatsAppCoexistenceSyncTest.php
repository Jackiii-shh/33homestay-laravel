<?php

namespace Tests\Feature;

use App\Jobs\ProcessWhatsAppCoexistenceWebhook;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\WhatsAppContact;
use App\Models\WhatsAppIntegration;
use App\Models\WhatsAppWebhookBatch;
use App\Services\WhatsAppCoexistenceWebhookService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WhatsAppCoexistenceSyncTest extends TestCase
{
    use RefreshDatabase;

    private const APP_SECRET = 'coexistence-test-app-secret';
    private const WABA_ID = '3941210292858326';
    private const PHONE_NUMBER_ID = '797185726802590';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.whatsapp.app_secret' => self::APP_SECRET,
            'services.whatsapp.waba_id' => self::WABA_ID,
            'services.whatsapp.phone_number_id' => self::PHONE_NUMBER_ID,
        ]);

        WhatsAppIntegration::query()->create([
            'integration_key' => WhatsAppIntegration::PRIMARY_KEY,
            'waba_id' => self::WABA_ID,
            'phone_number_id' => self::PHONE_NUMBER_ID,
            'business_name' => '33HomeStay',
            'display_phone_number' => '+62 822-1396-8778',
            'platform_type' => 'CLOUD_API',
            'is_on_biz_app' => true,
            'status' => WhatsAppIntegration::STATUS_CONNECTED,
            'access_token' => 'encrypted-test-token',
        ]);
    }

    public function test_contact_sync_webhook_is_queued_encrypted_and_processed(): void
    {
        $contactName = 'Sensitive Contact Name';
        $response = $this->postWebhook([
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'id' => self::WABA_ID,
                'changes' => [[
                    'field' => 'smb_app_state_sync',
                    'value' => [
                        'metadata' => ['phone_number_id' => self::PHONE_NUMBER_ID],
                        'state_sync' => [[
                            'type' => 'contact',
                            'action' => 'add',
                            'contact' => [
                                'user_id' => 'US.ENT.123456789',
                                'parent_user_id' => 'US.ENT.987654321',
                                'phone_number' => '+62 811-2222-3333',
                                'full_name' => $contactName,
                                'username' => 'sensitive-handle',
                            ],
                        ]],
                    ],
                ]],
            ]],
        ]);

        $response->assertOk();
        $batch = WhatsAppWebhookBatch::query()->firstOrFail();
        $this->assertSame('queued', $batch->status);
        $this->assertStringNotContainsString(
            $contactName,
            DB::table('whatsapp_webhook_batches')->value('payload')
        );
        $this->assertDatabaseCount('jobs', 1);

        (new ProcessWhatsAppCoexistenceWebhook($batch->id))
            ->handle(app(WhatsAppCoexistenceWebhookService::class));

        $contact = WhatsAppContact::query()->firstOrFail();
        $this->assertSame('US.ENT.123456789', $contact->user_id);
        $this->assertSame($contactName, $contact->full_name);
        $this->assertSame('6281122223333', $contact->phone_number);
        $this->assertNull($batch->fresh()->payload);
        $this->assertSame('processed', $batch->fresh()->status);
    }

    public function test_history_sync_imports_bsuid_messages_idempotently(): void
    {
        $message = [
            'id' => 'wamid.history-bsuid-1',
            'from_user_id' => 'US.ENT.123456789',
            'timestamp' => (string) now()->timestamp,
            'type' => 'text',
            'text' => ['body' => 'Historical message'],
        ];
        $batch = WhatsAppWebhookBatch::query()->create([
            'waba_id' => self::WABA_ID,
            'phone_number_id' => self::PHONE_NUMBER_ID,
            'field' => 'history',
            'payload' => [
                'history' => [[
                    'metadata' => [
                        'progress' => 100,
                        'phase' => 1,
                        'chunk_order' => 2,
                    ],
                    'threads' => [[
                        'context' => ['user_id' => 'US.ENT.123456789'],
                        'messages' => [$message, $message],
                    ]],
                ]],
            ],
            'status' => 'queued',
        ]);

        $processed = app(WhatsAppCoexistenceWebhookService::class)->process($batch);

        $this->assertSame(1, $processed);
        $this->assertDatabaseCount('conversations', 1);
        $this->assertDatabaseCount('messages', 1);
        $this->assertSame('US.ENT.123456789', Conversation::query()->firstOrFail()->user_id);
        $this->assertSame('Historical message', Message::query()->firstOrFail()->message_body);
        $this->assertSame(
            'completed',
            WhatsAppIntegration::query()->primary()->value('history_sync_status')
        );
    }

    public function test_history_denial_does_not_get_overwritten_by_completion_progress(): void
    {
        $integration = WhatsAppIntegration::query()->primary()->firstOrFail();
        $integration->forceFill(['history_sync_status' => 'requested'])->save();
        $batch = WhatsAppWebhookBatch::query()->create([
            'waba_id' => self::WABA_ID,
            'phone_number_id' => self::PHONE_NUMBER_ID,
            'field' => 'history',
            'payload' => [
                'history' => [[
                    'errors' => [['code' => 2593109]],
                    'metadata' => ['progress' => 100],
                    'threads' => [[
                        'context' => ['user_id' => 'US.ENT.123456789'],
                        'messages' => [[
                            'id' => 'wamid.should-not-import',
                            'type' => 'text',
                            'text' => ['body' => 'Not shared'],
                        ]],
                    ]],
                ]],
            ],
            'status' => 'queued',
        ]);

        $processed = app(WhatsAppCoexistenceWebhookService::class)->process($batch);

        $this->assertSame(0, $processed);
        $this->assertSame(
            'not_shared',
            WhatsAppIntegration::query()->primary()->value('history_sync_status')
        );
        $this->assertDatabaseCount('messages', 0);
    }

    private function postWebhook(array $payload)
    {
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $signature = 'sha256='.hash_hmac('sha256', $body, self::APP_SECRET);

        return $this->call('POST', '/webhooks/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $signature,
        ], $body);
    }
}
