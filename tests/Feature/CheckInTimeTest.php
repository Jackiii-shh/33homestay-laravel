<?php

namespace Tests\Feature;

use App\Models\Reservation;
use App\Models\Room;
use App\Models\User;
use App\Services\PaymentService;
use Database\Seeders\RoomSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CheckInTimeTest extends TestCase
{
    use RefreshDatabase;

    private function pengelola(): User
    {
        return User::create([
            'name' => 'Pengelola',
            'email' => 'pengelola@example.test',
            'role' => User::ROLE_PENGELOLA,
            'is_active' => true,
            'password' => 'password',
        ]);
    }

    public function test_public_availability_search_includes_check_in_time_in_results_and_whatsapp_link(): void
    {
        $this->seed(RoomSeeder::class);

        $in = today()->addDays(5)->toDateString();
        $out = today()->addDays(7)->toDateString();

        $response = $this->get("/?check_in={$in}&check_in_time=15:30&check_out={$out}&guests=2");

        $response->assertOk()
            ->assertSee('tiba 15:30 WIB')
            ->assertSee('15%3A30%20WIB', false);
    }

    public function test_staff_reservation_store_requires_check_in_time(): void
    {
        $this->seed(RoomSeeder::class);
        $room = Room::where('code', 'K1')->firstOrFail();

        $this->actingAs($this->pengelola())
            ->post(route('reservations.store'), [
                'guest_name' => 'Budi Santoso',
                'guest_count' => 2,
                'room_id' => $room->id,
                'check_in' => today()->addDays(2)->toDateString(),
                'check_out' => today()->addDays(4)->toDateString(),
                'channel' => 'whatsapp',
            ])
            ->assertSessionHasErrors('check_in_time');
    }

    public function test_staff_can_save_update_and_view_check_in_time_across_pages(): void
    {
        $this->seed(RoomSeeder::class);
        $pengelola = $this->pengelola();
        $room = Room::where('code', 'K1')->firstOrFail();

        $in = today()->toDateString();
        $out = today()->addDays(2)->toDateString();

        $this->actingAs($pengelola)
            ->post(route('reservations.store'), [
                'guest_name' => 'Siti Aminah',
                'guest_city' => 'Jakarta',
                'guest_count' => 2,
                'room_id' => $room->id,
                'check_in' => $in,
                'check_in_time' => '15:30',
                'check_out' => $out,
                'channel' => 'whatsapp',
            ])
            ->assertRedirect();

        $reservation = Reservation::where('guest_name', 'Siti Aminah')->firstOrFail();
        $this->assertSame('15:30', $reservation->checkInTimeInput());
        $this->assertSame('15:30 WIB', $reservation->formattedCheckInTime());

        // Konfirmasi DP agar tampil di bagian "Kedatangan hari ini" di dashboard
        app(PaymentService::class)->record($reservation, [
            'amount' => $reservation->minimumDp(),
            'method' => 'transfer',
        ], $pengelola);

        $this->actingAs($pengelola)
            ->get(route('reservations.show', $reservation))
            ->assertOk()
            ->assertSee('Perkiraan tiba 15:30 WIB');

        $this->actingAs($pengelola)
            ->get(route('reservations.index'))
            ->assertOk()
            ->assertSee('15:30 WIB');

        $this->actingAs($pengelola)
            ->get(route('staff.dashboard'))
            ->assertOk()
            ->assertSee('Tiba 15:30 WIB');

        // Ubah jam check-in
        $this->actingAs($pengelola)
            ->put(route('reservations.update', $reservation), [
                'guest_name' => 'Siti Aminah',
                'guest_count' => 2,
                'room_id' => $room->id,
                'check_in' => $in,
                'check_in_time' => '16:45',
                'check_out' => $out,
            ])
            ->assertRedirect(route('reservations.show', $reservation));

        $this->assertSame('16:45', $reservation->fresh()->checkInTimeInput());
    }
}
