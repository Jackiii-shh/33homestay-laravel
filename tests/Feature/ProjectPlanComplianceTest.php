<?php

namespace Tests\Feature;

use App\Models\AiLog;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\User;
use App\Services\PaymentService;
use App\Services\ReservationService;
use Database\Seeders\RoomSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Pengujian otomatis kepatuhan terhadap [Asah 2026] Project Plan - A26-CS026.pdf
 * (Tanggung jawab Lead Auto-Test: Yuslani - FS288B6Y1802).
 */
class ProjectPlanComplianceTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        return User::create([
            'name' => ucfirst($role),
            'email' => $role.'@33homestay.test',
            'role' => $role,
            'is_active' => true,
            'password' => 'password',
        ]);
    }

    public function test_owner_operational_rules_match_project_plan(): void
    {
        $this->assertSame(50, config('homestay.dp_percentage'));
        $this->assertSame(24, config('homestay.dp_deadline_hours'));
        $this->assertSame('18:00', config('homestay.checkin_cutoff'));
        $this->assertTrue(config('homestay.dp_forfeit_on_no_show'));
    }

    public function test_chatbot_availability_only_counts_dp_confirmed_reservations_and_logs_without_phone(): void
    {
        $this->seed(RoomSeeder::class);
        $service = app(ReservationService::class);
        $payments = app(PaymentService::class);

        $mezaninRoom = Room::where('code', 'K3')->firstOrFail(); // satu-satunya unit Mezanin
        $in = today()->addDays(10)->toDateString();
        $out = today()->addDays(12)->toDateString();

        // 1. Buat reservasi Menunggu DP (belum bayar DP)
        $r = $service->create([
            'room_id' => $mezaninRoom->id,
            'guest_name' => 'Tamu Belum DP',
            'guest_phone' => '081234567890',
            'guest_count' => 2,
            'check_in' => $in,
            'check_out' => $out,
            'channel' => 'whatsapp',
        ]);
        $this->assertSame(Reservation::STATUS_PENDING, $r->status);

        // Sesuai Project Plan Hal. 10 & 34: di Chatbot, reservasi yang belum ber-DP TIDAK mengurangi ketersediaan
        $resBeforeDp = $this->postJson('/chatbot', [
            'message' => "Cek ketersediaan {$in} sampai {$out}, no saya 081299887766",
        ])->assertOk();

        $this->assertStringContainsString('Mezanin: tersedia', $resBeforeDp->json('reply'));

        // Pastikan riwayat ai_logs tercatat dan nomor telepon disensor
        $log = AiLog::latest('id')->first();
        $this->assertNotNull($log);
        $this->assertStringNotContainsString('081299887766', $log->input_text);
        $this->assertStringContainsString('[NO_HP_DISENSOR]', $log->input_text);

        // 2. Catat pembayaran DP -> status menjadi Terkonfirmasi
        $payments->record($r, ['amount' => $r->minimumDp(), 'method' => 'transfer']);

        // Sekarang di Chatbot unit Mezanin harus tampil tidak tersedia
        $resAfterDp = $this->postJson('/chatbot', [
            'message' => "Cek ketersediaan {$in} sampai {$out}",
        ])->assertOk();

        $this->assertStringContainsString('Mezanin: tidak tersedia', $resAfterDp->json('reply'));
    }

    public function test_smart_whatsapp_extractor_extracts_fields_marks_missing_and_rejects_empty(): void
    {
        $this->seed(RoomSeeder::class);
        $pengelola = $this->user('pengelola');

        // Teks kosong harus ditolak (422)
        $this->actingAs($pengelola)
            ->postJson('/pengelola/api/ekstrak-wa', ['message' => ''])
            ->assertStatus(422);

        // Pesan WA tanpa menyebutkan kendaraan & asal kota -> kolom tersebut harus null & masuk missing_fields (tidak ditebak)
        $res = $this->actingAs($pengelola)
            ->postJson('/pengelola/api/ekstrak-wa', [
                'message' => 'Halo kak, saya Budi mau pesan kamar Mezanin check-in 2026-12-20 sampai 2026-12-22 untuk 4 orang. HP 081234567899',
            ])->assertOk();

        $this->assertSame('Budi', $res->json('extracted.guest_name'));
        $this->assertNull($res->json('extracted.guest_city'));
        $this->assertSame('2026-12-20', $res->json('extracted.check_in'));
        $this->assertSame('2026-12-22', $res->json('extracted.check_out'));
        $this->assertSame(2, $res->json('extracted.nights'));
        $this->assertSame('mezanin', $res->json('extracted.room_type'));
        $this->assertSame(4, $res->json('extracted.guest_count'));
        $this->assertNull($res->json('extracted.vehicle'));
        $this->assertContains('guest_city', $res->json('missing_fields'));
        $this->assertContains('vehicle', $res->json('missing_fields'));
    }

    public function test_csv_exports_are_anonymous_without_pii(): void
    {
        $this->seed(RoomSeeder::class);
        $owner = $this->user('owner');
        $room = Room::where('code', 'K1')->firstOrFail();

        app(ReservationService::class)->create([
            'room_id' => $room->id,
            'guest_name' => 'Rahasia Pribadi Tamu',
            'guest_city' => 'Serang',
            'guest_phone' => '081377778888',
            'guest_count' => 2,
            'check_in' => today()->addDays(3)->toDateString(),
            'check_out' => today()->addDays(5)->toDateString(),
            'channel' => 'agoda',
        ]);

        $resCsv = $this->actingAs($owner)->get('/reservasi/ekspor-csv')->assertOk()->streamedContent();
        $this->assertStringNotContainsString('Rahasia Pribadi Tamu', $resCsv);
        $this->assertStringNotContainsString('081377778888', $resCsv);
        $this->assertStringNotContainsString('6281377778888', $resCsv);
        $this->assertStringContainsString('TAMU-', $resCsv);

        $payCsv = $this->actingAs($owner)->get('/owner/pembayaran?export=csv')->assertOk()->streamedContent();
        $this->assertStringNotContainsString('Rahasia Pribadi Tamu', $payCsv);
        $this->assertStringContainsString('TAMU-', $payCsv);
    }

    public function test_auto_expire_after_24_hours_and_no_show_after_18_00(): void
    {
        $this->seed(RoomSeeder::class);
        $service = app(ReservationService::class);
        $payments = app(PaymentService::class);
        $room = Room::where('code', 'K1')->firstOrFail();

        // 1. Reservasi Menunggu DP lewat 24 jam -> batal otomatis oleh command scheduler
        $pending = $service->create([
            'room_id' => $room->id,
            'guest_name' => 'Tamu Telat DP',
            'guest_count' => 2,
            'check_in' => today()->addDays(4)->toDateString(),
            'check_out' => today()->addDays(5)->toDateString(),
            'channel' => 'whatsapp',
        ]);
        $pending->update(['dp_deadline' => now()->subMinute()]);

        $this->artisan('reservations:expire-pending')->assertSuccessful();
        $this->assertSame(Reservation::STATUS_CANCELLED, $pending->fresh()->status);

        // 2. Reservasi Terkonfirmasi hari ini lewat pukul 18:00 -> dapat ditandai No-Show & DP hangus
        Carbon::setTestNow(today()->setTime(18, 30));
        try {
            $confirmed = $service->create([
                'room_id' => $room->id,
                'guest_name' => 'Tamu No Show',
                'guest_count' => 2,
                'check_in' => today()->toDateString(),
                'check_out' => today()->addDay()->toDateString(),
                'channel' => 'whatsapp',
            ]);
            $payments->record($confirmed, ['amount' => $confirmed->minimumDp(), 'method' => 'transfer']);

            $noShow = $service->markNoShow($confirmed->fresh());
            $this->assertSame(Reservation::STATUS_NO_SHOW, $noShow->status);
            $this->assertTrue($noShow->dp_forfeited);
            $this->assertSame(0, $noShow->refund_amount);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_owner_analytics_page_renders(): void
    {
        $this->seed(RoomSeeder::class);
        $owner = $this->user('owner');

        $this->actingAs($owner)
            ->get('/owner/analitik')
            ->assertOk()
            ->assertSee('Dasbor Interaktif Pemantauan Bisnis')
            ->assertSee('Riwayat Panggilan Layanan AI');
    }

    public function test_owner_rules_checkout_11_extra_guests_and_fastapi_threshold(): void
    {
        $this->seed(RoomSeeder::class);

        $this->assertSame('11:00', config('homestay.checkout_time'));
        $this->assertSame(0.50, config('services.fastapi.confidence_threshold'));

        // Melebihi kapasitas standar (Standard AC kap. 2 org -> 4 tamu + 1 extra bed) tidak diblokir
        $room = Room::where('code', 'K1')->firstOrFail();
        $in = now()->addDays(10)->toDateString();
        $out = now()->addDays(12)->toDateString(); // 2 malam

        // Landing page tetap menampilkan tombol WA dan info tamu tambahan
        $this->get('/?check_in='.$in.'&check_out='.$out.'&guests=4')
            ->assertOk()
            ->assertSee('2 tamu tambahan')
            ->assertSee('Pesan via WhatsApp');

        // Form / API pengelola tetap menampilkan kamar K1 (kap. 2) untuk 4 tamu
        $staff = $this->user('pengelola');
        $this->actingAs($staff)
            ->getJson('/pengelola/api/kamar-tersedia?check_in='.$in.'&check_out='.$out.'&guests=4&extra_beds=1')
            ->assertOk()
            ->assertJsonFragment(['code' => 'K1', 'extra_guests' => 2]);

        // ReservationService menghitung biaya dasar + 2 tamu tambahan (2*25rb*2) + 1 extra bed (50rb*2)
        $base = $room->type->calculateStayPricing($in, $out)['total_price'];
        $expectedTotal = $base + (2 * 25000 * 2) + (1 * 50000 * 2);

        $res = app(ReservationService::class)->create([
            'room_id' => $room->id,
            'guest_name' => 'Tamu Ekstra',
            'guest_count' => 4,
            'extra_beds' => 1,
            'check_in' => $in,
            'check_out' => $out,
            'check_in_time' => '14:00',
            'channel' => 'whatsapp',
        ], $staff);

        $this->assertSame($expectedTotal, $res->total_price);
        $this->assertStringContainsString('Extra bed: 1 unit', (string) $res->notes);
    }
}
