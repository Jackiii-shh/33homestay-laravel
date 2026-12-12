<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Models\WhatsAppIntegration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use App\Services\WhatsAppCloudApiService;
use Tests\TestCase;

class WhatsAppIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private const APP_ID = '2419303838605496';
    private const APP_SECRET = 'test-meta-app-secret';
    private const CONFIG_ID = '1094420696959871';
    private const WABA_ID = '3941210292858326';
    private const PHONE_NUMBER_ID = '797185726802590';
    private const SIGNUP_STATE = 'ssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssss';
    private const BUSINESS_TOKEN = 'exchanged-business-token';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.whatsapp.app_id' => self::APP_ID,
            'services.whatsapp.app_secret' => self::APP_SECRET,
            'services.whatsapp.embedded_signup_config_id' => self::CONFIG_ID,
            'services.whatsapp.waba_id' => self::WABA_ID,
            'services.whatsapp.phone_number_id' => self::PHONE_NUMBER_ID,
            'services.whatsapp.access_token' => 'legacy-system-user-token',
            'services.whatsapp.api_version' => 'v27.0',
        ]);
    }

    public function test_pengelola_can_complete_coexistence_signup_and_activate_only_validated_token(): void
    {
        $staff = $this->pengelola();
        $this->prepareMetaSuccess();

        $response = $this->actingAs($staff)
            ->withSession(['whatsapp_embedded_signup_state' => self::SIGNUP_STATE])
            ->postJson(route('staff.whatsapp.integration.embedded-signup'), $this->signupPayload());

        $response->assertOk()
            ->assertJsonPath('status', WhatsAppIntegration::STATUS_CONNECTED)
            ->assertJsonPath('is_on_biz_app', true)
            ->assertJsonPath('platform_type', 'CLOUD_API');

        $integration = WhatsAppIntegration::query()->primary()->firstOrFail();
        $this->assertSame(self::BUSINESS_TOKEN, $integration->access_token);
        $this->assertSame(self::WABA_ID, $integration->waba_id);
        $this->assertSame(self::PHONE_NUMBER_ID, $integration->phone_number_id);
        $this->assertNotNull($integration->access_token_expires_at);
        $this->assertTrue($integration->access_token_expires_at->isFuture());
        $this->assertNotSame(
            self::BUSINESS_TOKEN,
            DB::table('whatsapp_integrations')->value('access_token')
        );
        $this->assertSame(
            'legacy-system-user-token',
            config('services.whatsapp.access_token')
        );

        Http::assertSent(fn (ClientRequest $request): bool =>
            $request->method() === 'GET'
            && str_contains($request->url(), '/oauth/access_token')
            && ($request['client_id'] ?? null) === self::APP_ID
            && ($request['code'] ?? null) === 'one-time-code'
        );
        Http::assertSent(fn (ClientRequest $request): bool =>
            $request->method() === 'POST'
            && str_contains($request->url(), '/'.self::WABA_ID.'/subscribed_apps')
        );
        Http::assertSentCount(4);
    }

    public function test_standard_embedded_signup_finish_is_rejected_without_meta_requests(): void
    {
        Http::fake();

        $this->actingAs($this->pengelola())
            ->withSession(['whatsapp_embedded_signup_state' => self::SIGNUP_STATE])
            ->postJson(route('staff.whatsapp.integration.embedded-signup'), array_merge(
                $this->signupPayload(),
                ['event' => 'FINISH']
            ))
            ->assertUnprocessable();

        Http::assertNothingSent();
        $this->assertDatabaseCount('whatsapp_integrations', 0);
    }

    public function test_invalid_state_does_not_exchange_code_or_change_credentials(): void
    {
        Http::fake();

        $this->actingAs($this->pengelola())
            ->withSession(['whatsapp_embedded_signup_state' => 'another-state-value'])
            ->postJson(route('staff.whatsapp.integration.embedded-signup'), $this->signupPayload())
            ->assertStatus(419);

        Http::assertNothingSent();
        $this->assertDatabaseCount('whatsapp_integrations', 0);
    }

    public function test_embedded_signup_diagnostics_log_only_safe_presence_metadata(): void
    {
        Log::spy();

        $this->actingAs($this->pengelola())
            ->withSession(['whatsapp_embedded_signup_state' => 'different-state'])
            ->postJson(route('staff.whatsapp.integration.embedded-signup'), $this->signupPayload())
            ->assertStatus(419);

        Log::shouldHaveReceived('info')
            ->with('WhatsApp Embedded Signup callback received.', \Mockery::on(
                function (array $context): bool {
                    return ($context['has_authorization_code'] ?? false) === true
                        && ($context['has_waba_id'] ?? false) === true
                        && ($context['has_phone_number_id'] ?? false) === true
                        && ($context['event'] ?? null) === 'FINISH_WHATSAPP_BUSINESS_APP_ONBOARDING'
                        && !array_key_exists('code', $context)
                        && !array_key_exists('state', $context);
                }
            ));

        Log::shouldHaveReceived('warning')
            ->with('WhatsApp Embedded Signup callback rejected.', [
                'reason' => 'session_state_mismatch',
            ]);
    }

    public function test_integration_endpoints_require_pengelola_authentication(): void
    {
        $this->postJson(route('staff.whatsapp.integration.check'))
            ->assertUnauthorized();
        $this->postJson(route('staff.whatsapp.integration.sync'), [
            'sync_type' => 'contacts',
            'consent' => true,
        ])->assertUnauthorized();

        $owner = User::create([
            'name' => 'Owner',
            'email' => 'owner-whatsapp@example.test',
            'role' => User::ROLE_OWNER,
            'is_active' => true,
            'password' => 'password',
        ]);

        $this->actingAs($owner)
            ->postJson(route('staff.whatsapp.integration.check'))
            ->assertForbidden();
        $this->postJson(route('staff.whatsapp.integration.sync'), [
            'sync_type' => 'contacts',
            'consent' => true,
        ])->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_pengelola_must_explicitly_consent_before_starting_a_contacts_sync(): void
    {
        $this->connectedIntegration(self::BUSINESS_TOKEN);
        Http::fake([
            'https://graph.facebook.com/v27.0/'.self::PHONE_NUMBER_ID.'/smb_app_data' => Http::response([
                'request_id' => 'sync-request-contacts',
            ]),
        ]);
        $staff = $this->pengelola();

        $this->actingAs($staff)
            ->postJson(route('staff.whatsapp.integration.sync'), [
                'sync_type' => 'contacts',
                'consent' => false,
            ])
            ->assertUnprocessable();
        Http::assertNothingSent();

        $this->actingAs($staff)
            ->postJson(route('staff.whatsapp.integration.sync'), [
                'sync_type' => 'contacts',
                'consent' => true,
            ])
            ->assertOk()
            ->assertJsonPath('sync_type', 'contacts')
            ->assertJsonPath('status', 'requested');

        $this->assertSame(
            'requested',
            WhatsAppIntegration::query()->primary()->value('contacts_sync_status')
        );
        Http::assertSent(fn (ClientRequest $request): bool =>
            $request->method() === 'POST'
            && str_contains($request->url(), '/'.self::PHONE_NUMBER_ID.'/smb_app_data')
            && ($request['sync_type'] ?? null) === 'smb_app_state_sync'
            && $request->hasHeader('Authorization', 'Bearer '.self::BUSINESS_TOKEN)
        );
    }

    public function test_sync_attempt_is_one_time_even_when_meta_response_is_ambiguous(): void
    {
        $integration = $this->connectedIntegration(self::BUSINESS_TOKEN);
        $integration->forceFill(['history_sync_status' => 'not_requested'])->save();
        Http::fake(fn () => throw new ConnectionException('Do not expose transport details.'));
        $staff = $this->pengelola();
        $payload = ['sync_type' => 'history', 'consent' => true];

        $firstResponse = $this->actingAs($staff)
            ->postJson(route('staff.whatsapp.integration.sync'), $payload)
            ->assertUnprocessable()
            ->assertJsonPath('sync_status', 'unknown');
        $this->assertStringNotContainsString('Do not expose transport details.', $firstResponse->getContent());

        $this->postJson(route('staff.whatsapp.integration.sync'), $payload)
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Permintaan sinkronisasi ini sudah pernah dimulai dan tidak dapat diulang.');

        $this->assertSame(
            'unknown',
            WhatsAppIntegration::query()->primary()->value('history_sync_status')
        );
        Http::assertSentCount(0);
    }

    public function test_history_sync_is_rejected_after_the_meta_24_hour_window(): void
    {
        $integration = $this->connectedIntegration(self::BUSINESS_TOKEN);
        $integration->forceFill([
            'coexistence_connected_at' => now()->subHours(25),
        ])->save();
        Http::fake();

        $this->actingAs($this->pengelola())
            ->postJson(route('staff.whatsapp.integration.sync'), [
                'sync_type' => 'history',
                'consent' => true,
            ])
            ->assertUnprocessable()
            ->assertJsonPath(
                'message',
                'Batas 24 jam untuk meminta sinkronisasi riwayat setelah Coexistence selesai sudah lewat. Kontak dan pesan baru tetap dapat diterima.'
            )
            ->assertJsonPath('sync_status', 'not_requested');

        Http::assertNothingSent();
    }

    public function test_wrong_onboarding_assets_are_rejected_before_exchanging_code(): void
    {
        Http::fake();

        $payload = $this->signupPayload();
        $payload['phone_number_id'] = '123456123';

        $this->actingAs($this->pengelola())
            ->withSession(['whatsapp_embedded_signup_state' => self::SIGNUP_STATE])
            ->postJson(route('staff.whatsapp.integration.embedded-signup'), $payload)
            ->assertUnprocessable();

        Http::assertNothingSent();
        $this->assertDatabaseCount('whatsapp_integrations', 0);
    }

    public function test_code_exchange_failure_does_not_replace_existing_connected_token(): void
    {
        $existing = $this->connectedIntegration('old-verified-business-token');
        Http::fake([
            'https://graph.facebook.com/v27.0/oauth/access_token*' => Http::response([
                'error' => ['code' => 190],
            ], 400),
        ]);

        $this->actingAs($this->pengelola())
            ->withSession(['whatsapp_embedded_signup_state' => self::SIGNUP_STATE])
            ->postJson(route('staff.whatsapp.integration.embedded-signup'), $this->signupPayload())
            ->assertUnprocessable();

        $this->assertSame('old-verified-business-token', $existing->fresh()->access_token);
        $this->assertDatabaseCount('whatsapp_integrations', 1);
        Http::assertSentCount(1);
    }

    public function test_meta_connection_failure_is_reported_without_exposing_transport_details(): void
    {
        Http::fake(fn () => throw new ConnectionException('Sensitive transport details'));

        $response = $this->actingAs($this->pengelola())
            ->withSession(['whatsapp_embedded_signup_state' => self::SIGNUP_STATE])
            ->postJson(route('staff.whatsapp.integration.embedded-signup'), $this->signupPayload())
            ->assertUnprocessable()
            ->assertJsonPath(
                'message',
                'Meta gagal merespons. Periksa koneksi server lalu coba kembali.'
            );

        $this->assertStringNotContainsString('Sensitive transport details', $response->getContent());
        $this->assertDatabaseCount('whatsapp_integrations', 0);
    }

    public function test_on_premise_phone_is_not_activated_or_subscribed(): void
    {
        Http::fake([
            'https://graph.facebook.com/v27.0/oauth/access_token*' => Http::response([
                'access_token' => self::BUSINESS_TOKEN,
            ]),
            'https://graph.facebook.com/v27.0/'.self::PHONE_NUMBER_ID.'*' => Http::response([
                'id' => self::PHONE_NUMBER_ID,
                'is_on_biz_app' => true,
                'platform_type' => 'ON_PREMISE',
                'status' => 'DISCONNECTED',
            ]),
        ]);

        $this->actingAs($this->pengelola())
            ->withSession(['whatsapp_embedded_signup_state' => self::SIGNUP_STATE])
            ->postJson(route('staff.whatsapp.integration.embedded-signup'), $this->signupPayload())
            ->assertUnprocessable();

        $this->assertDatabaseCount('whatsapp_integrations', 0);
        Http::assertSentCount(2);
    }

    public function test_missing_phone_connection_status_is_not_treated_as_connected(): void
    {
        Http::fake([
            'https://graph.facebook.com/v27.0/oauth/access_token*' => Http::response([
                'access_token' => self::BUSINESS_TOKEN,
            ]),
            'https://graph.facebook.com/v27.0/'.self::PHONE_NUMBER_ID.'*' => Http::response([
                'id' => self::PHONE_NUMBER_ID,
                'is_on_biz_app' => true,
                'platform_type' => 'CLOUD_API',
            ]),
        ]);

        $this->actingAs($this->pengelola())
            ->withSession(['whatsapp_embedded_signup_state' => self::SIGNUP_STATE])
            ->postJson(route('staff.whatsapp.integration.embedded-signup'), $this->signupPayload())
            ->assertUnprocessable()
            ->assertJsonPath(
                'message',
                'Meta belum mengonfirmasi nomor sebagai Cloud API yang tetap terhubung ke WhatsApp Business App.'
            );

        $this->assertDatabaseCount('whatsapp_integrations', 0);
        Http::assertSentCount(2);
    }

    public function test_connection_check_reports_actual_disconnected_status(): void
    {
        $integration = $this->connectedIntegration(self::BUSINESS_TOKEN);
        Http::fake([
            'https://graph.facebook.com/v27.0/'.self::PHONE_NUMBER_ID.'*' => Http::response([
                'id' => self::PHONE_NUMBER_ID,
                'display_phone_number' => '+62 822-1396-8778',
                'verified_name' => '33HomeStay',
                'is_on_biz_app' => false,
                'platform_type' => 'CLOUD_API',
                'status' => 'DISCONNECTED',
                'code_verification_status' => 'VERIFIED',
            ]),
        ]);

        $this->actingAs($this->pengelola())
            ->postJson(route('staff.whatsapp.integration.check'))
            ->assertOk()
            ->assertJsonPath('status', WhatsAppIntegration::STATUS_DISCONNECTED)
            ->assertJsonPath('is_on_biz_app', false);

        $this->assertSame(
            WhatsAppIntegration::STATUS_DISCONNECTED,
            $integration->fresh()->status
        );
    }

    public function test_outgoing_cloud_api_uses_new_token_only_after_verified_onboarding(): void
    {
        $integration = $this->connectedIntegration(self::BUSINESS_TOKEN);
        Http::fake([
            'https://graph.facebook.com/v27.0/*/messages' => Http::response([
                'messages' => [['id' => 'wamid.active-token']],
            ]),
        ]);
        $conversation = Conversation::query()->create([
            'wa_id' => '6281111111111',
            'status' => Conversation::STATUS_OPEN,
            'handling_mode' => Conversation::HANDLING_HUMAN,
        ]);
        $message = $conversation->messages()->create([
            'direction' => Message::DIRECTION_OUTGOING,
            'sender_type' => Message::SENDER_ADMIN,
            'message_type' => 'text',
            'message_body' => 'Reply from verified credentials',
            'status' => Message::STATUS_QUEUED,
        ]);

        $this->assertTrue(
            app(WhatsAppCloudApiService::class)->sendText($conversation->wa_id, $message)
        );

        Http::assertSent(fn (ClientRequest $request): bool =>
            $request->method() === 'POST'
            && str_contains($request->url(), '/'.self::PHONE_NUMBER_ID.'/messages')
            && $request->hasHeader('Authorization', 'Bearer '.self::BUSINESS_TOKEN)
        );
        $this->assertSame(
            'legacy-system-user-token',
            config('services.whatsapp.access_token')
        );
        $this->assertSame(self::BUSINESS_TOKEN, $integration->fresh()->access_token);
    }

    public function test_invalid_meta_token_is_reported_without_exposing_provider_response(): void
    {
        $this->connectedIntegration(self::BUSINESS_TOKEN);
        Http::fake([
            'https://graph.facebook.com/v27.0/'.self::PHONE_NUMBER_ID.'*' => Http::response([
                'error' => [
                    'code' => 190,
                    'message' => 'Sensitive provider details must not be returned.',
                ],
            ], 401),
        ]);

        $response = $this->actingAs($this->pengelola())
            ->postJson(route('staff.whatsapp.integration.check'))
            ->assertUnprocessable()
            ->assertJsonPath('status', 'ERROR');

        $this->assertStringNotContainsString(
            'Sensitive provider details',
            $response->getContent()
        );
        $this->assertSame(
            WhatsAppIntegration::STATUS_ERROR,
            WhatsAppIntegration::query()->primary()->value('status')
        );
    }

    private function prepareMetaSuccess(): void
    {
        Http::fake([
            'https://graph.facebook.com/v27.0/oauth/access_token*' => Http::response([
                'access_token' => self::BUSINESS_TOKEN,
                'token_type' => 'bearer',
                'expires_in' => 5184000,
            ]),
            'https://graph.facebook.com/v27.0/'.self::PHONE_NUMBER_ID.'*' => Http::response([
                'id' => self::PHONE_NUMBER_ID,
                'display_phone_number' => '+62 822-1396-8778',
                'verified_name' => '33HomeStay',
                'is_on_biz_app' => true,
                'platform_type' => 'CLOUD_API',
                'status' => 'CONNECTED',
                'code_verification_status' => 'VERIFIED',
            ]),
            'https://graph.facebook.com/v27.0/'.self::WABA_ID.'/phone_numbers*' => Http::response([
                'data' => [['id' => self::PHONE_NUMBER_ID]],
            ]),
            'https://graph.facebook.com/v27.0/'.self::WABA_ID.'/subscribed_apps' => Http::response([
                'success' => true,
            ]),
        ]);
    }

    private function signupPayload(): array
    {
        return [
            'code' => 'one-time-code',
            'waba_id' => self::WABA_ID,
            'phone_number_id' => self::PHONE_NUMBER_ID,
            'event' => 'FINISH_WHATSAPP_BUSINESS_APP_ONBOARDING',
            'state' => self::SIGNUP_STATE,
        ];
    }

    private function pengelola(): User
    {
        return User::create([
            'name' => 'Pengelola',
            'email' => 'pengelola-whatsapp@example.test',
            'role' => User::ROLE_PENGELOLA,
            'is_active' => true,
            'password' => 'password',
        ]);
    }

    private function connectedIntegration(string $accessToken): WhatsAppIntegration
    {
        return WhatsAppIntegration::query()->create([
            'integration_key' => WhatsAppIntegration::PRIMARY_KEY,
            'waba_id' => self::WABA_ID,
            'phone_number_id' => self::PHONE_NUMBER_ID,
            'business_name' => '33HomeStay',
            'display_phone_number' => '+62 822-1396-8778',
            'platform_type' => 'CLOUD_API',
            'is_on_biz_app' => true,
            'status' => WhatsAppIntegration::STATUS_CONNECTED,
            'access_token' => $accessToken,
            'coexistence_connected_at' => now(),
            'last_checked_at' => now(),
        ]);
    }
}
