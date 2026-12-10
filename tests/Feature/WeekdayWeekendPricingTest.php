<?php

namespace Tests\Feature;

use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use App\Services\AvailabilityService;
use App\Services\ReservationService;
use Database\Seeders\RoomSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WeekdayWeekendPricingTest extends TestCase
{
    use RefreshDatabase;

    public function test_room_seeder_sets_expected_weekday_and_weekend_prices(): void
    {
        $this->seed(RoomSeeder::class);

        $expected = [
            'standard-room-ac' => [270000, 300000],
            'standard-room-kipas' => [200000, 200000],
            'mezanin' => [300000, 350000],
            'tera-house' => [300000, 350000],
        ];

        foreach ($expected as $slug => [$weekday, $weekend]) {
            $type = RoomType::where('slug', $slug)->firstOrFail();
            $this->assertSame($weekday, $type->price_per_night);
            $this->assertSame($weekend, $type->weekend_price_per_night);
        }
    }

    public function test_reservation_calculates_weekday_weekend_and_mixed_stays(): void
    {
        $this->seed(RoomSeeder::class);
        $service = app(ReservationService::class);

        $acRoom = Room::where('code', 'K1')->firstOrFail();
        $kipasRoom = Room::where('code', 'K4')->firstOrFail();
        $mezaninRoom = Room::where('code', 'K3')->firstOrFail();
        $teraRoom = Room::where('code', 'TH1')->firstOrFail();

        // 2026-12-09 (Rabu) s.d. 2026-12-11 (Jumat) = 2 malam weekday (Rabu, Kamis)
        $weekdayRes = $service->create([
            'room_id' => $acRoom->id,
            'guest_name' => 'Tamu Weekday',
            'guest_count' => 2,
            'check_in' => '2026-12-09',
            'check_out' => '2026-12-11',
            'channel' => 'whatsapp',
        ]);
        $this->assertSame(2, $weekdayRes->weekday_nights);
        $this->assertSame(0, $weekdayRes->weekend_nights);
        $this->assertSame(540000, $weekdayRes->total_price);

        // 2026-12-12 (Sabtu) s.d. 2026-12-14 (Senin) = 2 malam weekend (Sabtu, Minggu)
        $weekendRes = $service->create([
            'room_id' => $mezaninRoom->id,
            'guest_name' => 'Tamu Weekend',
            'guest_count' => 4,
            'check_in' => '2026-12-12',
            'check_out' => '2026-12-14',
            'channel' => 'whatsapp',
        ]);
        $this->assertSame(0, $weekendRes->weekday_nights);
        $this->assertSame(2, $weekendRes->weekend_nights);
        $this->assertSame(700000, $weekendRes->total_price);

        // 2026-12-11 (Jumat) s.d. 2026-12-14 (Senin) = 1 malam weekday (Jumat) + 2 malam weekend (Sabtu, Minggu)
        $mixedRes = $service->create([
            'room_id' => $acRoom->id,
            'guest_name' => 'Tamu Campuran',
            'guest_count' => 2,
            'check_in' => '2026-12-11',
            'check_out' => '2026-12-14',
            'channel' => 'whatsapp',
        ]);
        $this->assertSame(1, $mixedRes->weekday_nights);
        $this->assertSame(2, $mixedRes->weekend_nights);
        $this->assertSame(870000, $mixedRes->total_price);
        $this->assertTrue($mixedRes->hasMixedWeekdayWeekendRates());
        $this->assertStringContainsString('1 malam weekday', $mixedRes->priceBreakdownLabel());
        $this->assertStringContainsString('2 malam weekend', $mixedRes->priceBreakdownLabel());

        // Kipas: weekday & weekend sama (200.000) -> 3 malam = 600.000
        $kipasRes = $service->create([
            'room_id' => $kipasRoom->id,
            'guest_name' => 'Tamu Kipas',
            'guest_count' => 2,
            'check_in' => '2026-12-11',
            'check_out' => '2026-12-14',
            'channel' => 'whatsapp',
        ]);
        $this->assertSame(600000, $kipasRes->total_price);
        $this->assertFalse($kipasRes->hasMixedWeekdayWeekendRates());

        // Tera House: 2026-12-11 (Jumat) s.d. 2026-12-13 (Minggu) = 1 weekday (300rb) + 1 weekend (350rb) = 650rb
        $teraRes = $service->create([
            'room_id' => $teraRoom->id,
            'guest_name' => 'Tamu Tera',
            'guest_count' => 2,
            'check_in' => '2026-12-11',
            'check_out' => '2026-12-13',
            'channel' => 'whatsapp',
        ]);
        $this->assertSame(650000, $teraRes->total_price);
    }

    public function test_extending_weekday_stay_into_weekend_recalculates_total(): void
    {
        $this->seed(RoomSeeder::class);
        $service = app(ReservationService::class);
        $acRoom = Room::where('code', 'K2')->firstOrFail();

        // Jumat malam saja (1 weekday = 270.000)
        $res = $service->create([
            'room_id' => $acRoom->id,
            'guest_name' => 'Tamu Perpanjang',
            'guest_count' => 2,
            'check_in' => '2026-12-11',
            'check_out' => '2026-12-12',
            'channel' => 'whatsapp',
        ]);
        $this->assertSame(270000, $res->total_price);

        // Perpanjang sampai Minggu (Jumat weekday 270rb + Sabtu weekend 300rb = 570rb)
        $updated = $service->update($res, [
            'room_id' => $acRoom->id,
            'check_in' => '2026-12-11',
            'check_out' => '2026-12-13',
            'guest_count' => 2,
        ]);
        $this->assertSame(1, $updated->weekday_nights);
        $this->assertSame(1, $updated->weekend_nights);
        $this->assertSame(570000, $updated->total_price);
    }

    public function test_owner_can_update_weekday_and_weekend_prices(): void
    {
        $this->seed(RoomSeeder::class);
        $owner = User::create([
            'name' => 'Owner', 'email' => 'owner@example.test', 'role' => User::ROLE_OWNER,
            'is_active' => true, 'password' => 'password',
        ]);
        $ac = RoomType::where('slug', 'standard-room-ac')->firstOrFail();

        $this->actingAs($owner)
            ->put(route('owner.room-types.update', $ac), [
                'name' => 'Standard Room AC',
                'capacity' => 2,
                'price_per_night' => 280000,
                'weekend_price_per_night' => 320000,
                'description' => $ac->description,
                'facilities' => "AC\nWiFi",
                'is_active' => '1',
            ])
            ->assertRedirect(route('owner.room-types.index'));

        $ac->refresh();
        $this->assertSame(280000, $ac->price_per_night);
        $this->assertSame(320000, $ac->weekend_price_per_night);
    }

    public function test_staff_api_and_public_views_display_weekday_weekend_prices(): void
    {
        $this->seed(RoomSeeder::class);

        $pengelola = User::create([
            'name' => 'Pengelola', 'email' => 'pengelola@example.test', 'role' => User::ROLE_PENGELOLA,
            'is_active' => true, 'password' => 'password',
        ]);

        // Cek API staff untuk 1 weekday + 1 weekend (Jumat 2026-12-11 s.d. Minggu 2026-12-13)
        $apiRes = $this->actingAs($pengelola)
            ->getJson(route('staff.api.rooms', ['check_in' => '2026-12-11', 'check_out' => '2026-12-13', 'guests' => 2]))
            ->assertOk();

        $k1 = collect($apiRes->json('rooms'))->firstWhere('code', 'K1');
        $this->assertSame(570000, $k1['total']);
        $this->assertStringContainsString('1 malam weekday', $k1['breakdown']);
        $this->assertStringContainsString('1 malam weekend', $k1['breakdown']);

        // Cek halaman publik
        $this->get('/')
            ->assertOk()
            ->assertSee('Weekday')
            ->assertSee('Weekend')
            ->assertSee('270.000')
            ->assertSee('300.000')
            ->assertSee('350.000');

        // Cek chatbot mode dasar
        $chat = $this->postJson('/chatbot', ['message' => 'Berapa harga kamar?'])->assertOk();
        $this->assertStringContainsString('Weekday', $chat->json('reply'));
        $this->assertStringContainsString('Weekend', $chat->json('reply'));
        $this->assertStringContainsString('270.000', $chat->json('reply'));
    }
}
