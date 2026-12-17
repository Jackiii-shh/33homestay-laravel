<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WhatsAppInboxDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_pengelola_can_open_inbox_and_see_conversation_preview(): void
    {
        $staff = $this->user('pengelola');
        $conversation = $this->conversation([
            'customer_name' => 'Nadia',
            'assigned_to' => $staff->id,
        ]);
        $this->message($conversation, 'Pertanyaan tentang kamar');

        $this->actingAs($staff)
            ->get(route('staff.whatsapp.index'))
            ->assertOk()
            ->assertSee('WhatsApp Inbox')
            ->assertSee('Nadia')
            ->assertSee('Pertanyaan tentang kamar')
            ->assertSee('Mode AI')
            ->assertSee('Pengelola')
            ->assertSee('Hubungkan WhatsApp')
            ->assertSee('Periksa Status')
            ->assertSee('1094420696959871')
            ->assertSee('whatsapp_business_app_onboarding')
            ->assertDontSee('6281234567890');
    }

    public function test_embedded_signup_uses_same_origin_urls_and_shows_safe_diagnostics(): void
    {
        config(['app.url' => 'https://deutsch-musicians-liver-floors.trycloudflare.com']);

        $this->actingAs($this->user('pengelola'))
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeaders([
                'X-Forwarded-Host' => 'deutsch-musicians-liver-floors.trycloudflare.com',
                'X-Forwarded-Proto' => 'https',
            ])
            ->get('/pengelola/whatsapp')
            ->assertOk()
            ->assertSee('data-app-url="https://deutsch-musicians-liver-floors.trycloudflare.com"', false)
            ->assertSee('data-onboarding-url="/pengelola/whatsapp/integration/embedded-signup"', false)
            ->assertSee('data-check-url="/pengelola/whatsapp/integration/check"', false)
            ->assertSee('data-sync-url="/pengelola/whatsapp/integration/sync"', false)
            ->assertSee('Origin halaman')
            ->assertSee('Facebook SDK')
            ->assertSee('Pemanggilan FB.login()')
            ->assertSee('data-app-id="2419303838605496"', false)
            ->assertSee('data-config-id="1094420696959871"', false)
            ->assertSee('Urutan diagnostik sementara', false)
            ->assertSee("FB.login(", false)
            ->assertSee("response_type: 'code'", false)
            ->assertSee('override_default_response_type: true', false)
            ->assertSee("featureType: 'whatsapp_business_app_onboarding'", false)
            ->assertSee("sessionInfoVersion: '3'", false)
            ->assertSee('FB.login callback received', false)
            ->assertSee('message event received', false)
            ->assertSee('message event rejected', false)
            ->assertSee('WA_EMBEDDED_SIGNUP message accepted', false)
            ->assertSee('message listener registered', false)
            ->assertSee('backend request sent', false)
            ->assertSee('backend response received', false);
    }

    public function test_whatsapp_page_redirects_local_requests_to_configured_public_https_origin(): void
    {
        config(['app.url' => 'https://deutsch-musicians-liver-floors.trycloudflare.com']);

        $this->actingAs($this->user('pengelola'))
            ->get('/pengelola/whatsapp?q=reservasi')
            ->assertRedirect('https://deutsch-musicians-liver-floors.trycloudflare.com/pengelola/whatsapp?q=reservasi');
    }

    public function test_whatsapp_page_accepts_https_origin_from_trusted_local_tunnel_proxy(): void
    {
        config(['app.url' => 'https://deutsch-musicians-liver-floors.trycloudflare.com']);

        $this->actingAs($this->user('pengelola'))
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeaders([
                'X-Forwarded-Host' => 'deutsch-musicians-liver-floors.trycloudflare.com',
                'X-Forwarded-Proto' => 'https',
            ])
            ->get('/pengelola/whatsapp')
            ->assertOk()
            ->assertSee('src="https://deutsch-musicians-liver-floors.trycloudflare.com/images/logo.jpg"', false)
            ->assertSee('window.location.origin', false);
    }

    public function test_conversation_detail_shows_messages_chronologically_and_masks_phone_number(): void
    {
        $staff = $this->user('pengelola');
        $conversation = $this->conversation(['customer_name' => null]);
        $first = $this->message($conversation, 'Pesan pertama', Message::SENDER_CUSTOMER);
        $second = $this->message($conversation, 'Balasan AI', Message::SENDER_AI);
        $third = $this->message($conversation, 'Balasan admin', Message::SENDER_ADMIN);

        Message::query()->whereKey($first->id)->update(['created_at' => now()->subMinutes(3)]);
        Message::query()->whereKey($second->id)->update(['created_at' => now()->subMinutes(2)]);
        Message::query()->whereKey($third->id)->update(['created_at' => now()->subMinute()]);

        $response = $this->actingAs($staff)
            ->get(route('staff.whatsapp.show', $conversation));

        $response->assertOk()
            ->assertSee('Pelanggan WhatsApp')
            ->assertSee('Pesan pertama')
            ->assertSee('Balasan AI')
            ->assertSee('Balasan admin')
            ->assertSee('Diterima')
            ->assertDontSee('6281234567890');

        $content = $response->getContent();
        $this->assertLessThan(
            strpos($content, 'Balasan AI'),
            strpos($content, 'Pesan pertama')
        );
        $this->assertLessThan(
            strrpos($content, 'Balasan admin'),
            strpos($content, 'Balasan AI')
        );
    }

    public function test_inbox_search_and_status_and_mode_filters_work(): void
    {
        $staff = $this->user('pengelola');
        $target = $this->conversation([
            'customer_name' => 'Nadia',
            'status' => Conversation::STATUS_PENDING,
            'handling_mode' => Conversation::HANDLING_HUMAN,
        ]);
        $other = $this->conversation([
            'wa_id' => '6289876543210',
            'customer_name' => 'Budi',
        ]);
        $this->message($target, 'Butuh bantuan admin');
        $this->message($other, 'Tanya kamar');

        $this->actingAs($staff)
            ->get(route('staff.whatsapp.index', [
                'q' => 'Nadia',
                'status' => Conversation::STATUS_PENDING,
                'mode' => Conversation::HANDLING_HUMAN,
            ]))
            ->assertOk()
            ->assertSee('Nadia')
            ->assertDontSee('Budi')
            ->assertSee('Butuh bantuan admin');

        $this->get(route('staff.whatsapp.index', ['q' => '6289876543210']))
            ->assertOk()
            ->assertSee('Budi')
            ->assertDontSee('Nadia');
    }

    public function test_unread_count_includes_only_unread_incoming_customer_messages(): void
    {
        $staff = $this->user('pengelola');
        $conversation = $this->conversation(['customer_name' => 'Nadia']);

        $firstIncoming = $this->message($conversation, 'Pesan belum dibaca 1');
        $this->message($conversation, 'Balasan AI', Message::SENDER_AI);
        $this->message($conversation, 'Balasan admin', Message::SENDER_ADMIN);
        $readIncoming = $this->message($conversation, 'Pesan sudah dibaca');
        $readIncoming->forceFill(['read_at' => now()])->save();
        $secondIncoming = $this->message($conversation, 'Pesan belum dibaca 2');

        $this->actingAs($staff)
            ->get(route('staff.whatsapp.index'))
            ->assertOk()
            ->assertSee('2 belum dibaca');

        $this->assertNull($firstIncoming->fresh()->read_at);
        $this->assertNull($secondIncoming->fresh()->read_at);

        $this->getJson(route('staff.whatsapp.unread'))
            ->assertOk()
            ->assertJsonPath('total_unread', 2)
            ->assertJsonPath('latest_message_id', $secondIncoming->id);
    }

    public function test_inbox_polls_for_new_messages_and_unread_counts(): void
    {
        $this->actingAs($this->user('pengelola'))
            ->get(route('staff.whatsapp.index'))
            ->assertOk()
            ->assertSee('data-whatsapp-inbox-poll', false)
            ->assertSee('data-whatsapp-unread-url="'.route('staff.whatsapp.unread').'"', false)
            ->assertSee('setInterval(refreshInbox, 5_000)', false);
    }

    public function test_opening_conversation_marks_only_customer_messages_as_read(): void
    {
        $staff = $this->user('pengelola');
        $conversation = $this->conversation();
        $incoming = $this->message($conversation, 'Pertanyaan pelanggan');
        $aiReply = $this->message($conversation, 'Balasan AI', Message::SENDER_AI);
        $adminReply = $this->message($conversation, 'Balasan admin', Message::SENDER_ADMIN);

        $this->actingAs($staff)
            ->get(route('staff.whatsapp.show', $conversation))
            ->assertOk()
            ->assertDontSee('1 belum dibaca');

        $this->assertNotNull($incoming->fresh()->read_at);
        $this->assertNull($aiReply->fresh()->read_at);
        $this->assertNull($adminReply->fresh()->read_at);

        $newIncoming = $this->message($conversation, 'Pesan baru setelah dibuka');

        $this->get(route('staff.whatsapp.index'))
            ->assertOk()
            ->assertSee('1 belum dibaca');
        $this->assertNull($newIncoming->fresh()->read_at);
    }

    public function test_conversations_are_paginated(): void
    {
        $staff = $this->user('pengelola');

        for ($i = 1; $i <= 16; $i++) {
            $conversation = $this->conversation([
                'wa_id' => '62812345'.str_pad((string) $i, 5, '0', STR_PAD_LEFT),
                'customer_name' => 'Tamu '.$i,
            ]);
            $this->message($conversation, 'Pesan '.$i);
        }

        $this->actingAs($staff)
            ->get(route('staff.whatsapp.index'))
            ->assertOk()
            ->assertSee('Tamu 16')
            ->assertDontSee('Tamu 1</p>');
    }

    public function test_empty_state_and_media_and_failed_status_are_rendered(): void
    {
        $staff = $this->user('pengelola');
        $this->actingAs($staff)
            ->get(route('staff.whatsapp.index'))
            ->assertOk()
            ->assertSee('Belum ada percakapan');

        $conversation = $this->conversation();
        $media = $conversation->messages()->create([
            'direction' => Message::DIRECTION_INCOMING,
            'sender_type' => Message::SENDER_CUSTOMER,
            'message_type' => 'image',
            'message_body' => null,
            'status' => Message::STATUS_RECEIVED,
        ]);
        $failed = $conversation->messages()->create([
            'direction' => Message::DIRECTION_OUTGOING,
            'sender_type' => Message::SENDER_AI,
            'message_type' => 'text',
            'message_body' => 'Balasan gagal',
            'status' => Message::STATUS_FAILED,
        ]);
        foreach ([
            Message::STATUS_QUEUED => 'Balasan antre',
            Message::STATUS_SENT => 'Balasan terkirim',
            Message::STATUS_DELIVERED => 'Balasan diterima',
            Message::STATUS_READ => 'Balasan dibaca',
        ] as $status => $body) {
            $conversation->messages()->create([
                'direction' => Message::DIRECTION_OUTGOING,
                'sender_type' => Message::SENDER_AI,
                'message_type' => 'text',
                'message_body' => $body,
                'status' => $status,
            ]);
        }

        $this->get(route('staff.whatsapp.show', $conversation))
            ->assertOk()
            ->assertSee('Gambar')
            ->assertSee('Isi media tidak ditampilkan dan belum dianalisis.')
            ->assertSee('Pengiriman gagal')
            ->assertSee('Balasan gagal')
            ->assertSee('Dalam antrean')
            ->assertSee('Terkirim ke WhatsApp')
            ->assertSee('Dibaca')
            ->assertSee('Diterima perangkat');

        $this->assertNotNull($media->fresh()->read_at);
        $this->assertNull($failed->fresh()->read_at);
    }

    public function test_guests_and_owners_cannot_open_whatsapp_inbox(): void
    {
        $this->get(route('staff.whatsapp.index'))->assertRedirect('/login');
        $this->get(route('staff.whatsapp.unread'))->assertRedirect('/login');

        $owner = $this->user('owner');
        $conversation = $this->conversation();

        $this->actingAs($owner)
            ->get(route('staff.whatsapp.index'))
            ->assertForbidden();

        $this->get(route('staff.whatsapp.unread'))
            ->assertForbidden();

        $this->get(route('staff.whatsapp.show', $conversation))
            ->assertForbidden();
    }

    public function test_missing_conversation_returns_not_found(): void
    {
        $this->actingAs($this->user('pengelola'))
            ->get('/pengelola/whatsapp/99999')
            ->assertNotFound();
    }

    private function user(string $role): User
    {
        return User::create([
            'name' => ucfirst($role),
            'email' => $role.'@example.test',
            'role' => $role,
            'is_active' => true,
            'password' => 'password',
        ]);
    }

    private function conversation(array $attributes = []): Conversation
    {
        return Conversation::create(array_merge([
            'wa_id' => '6281234567890',
            'status' => Conversation::STATUS_OPEN,
            'handling_mode' => Conversation::HANDLING_AI,
            'last_message_at' => now(),
        ], $attributes));
    }

    private function message(
        Conversation $conversation,
        string $body,
        string $sender = Message::SENDER_CUSTOMER
    ): Message {
        return $conversation->messages()->create([
            'direction' => $sender === Message::SENDER_CUSTOMER
                ? Message::DIRECTION_INCOMING
                : Message::DIRECTION_OUTGOING,
            'sender_type' => $sender,
            'message_type' => 'text',
            'message_body' => $body,
            'status' => $sender === Message::SENDER_CUSTOMER
                ? Message::STATUS_RECEIVED
                : Message::STATUS_DELIVERED,
        ]);
    }
}
