<?php

namespace Tests\Feature;

use App\Models\RoomType;
use App\Models\User;
use Database\Seeders\RoomSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RoomPhotoUploadTest extends TestCase
{
    use RefreshDatabase;

    private function pengelola(): User
    {
        return User::create([
            'name' => 'Pengelola Test',
            'email' => 'pengelola-photo@example.test',
            'role' => User::ROLE_PENGELOLA,
            'is_active' => true,
            'password' => 'password',
        ]);
    }

    private function fakePng(string $name = 'kamar.png'): UploadedFile
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');

        return UploadedFile::fake()->createWithContent($name, $png);
    }

    public function test_pengelola_can_upload_replace_and_reset_room_type_photo(): void
    {
        Storage::fake('public');
        $this->seed(RoomSeeder::class);

        $pengelola = $this->pengelola();
        $type = RoomType::firstOrFail();

        $this->actingAs($pengelola)
            ->get(route('rooms.index'))
            ->assertOk()
            ->assertSee('Foto Tipe Kamar (Halaman Publik)')
            ->assertSee($type->name);

        // Upload foto pertama
        $this->actingAs($pengelola)
            ->post(route('rooms.types.photo.update', $type), [
                'photo' => $this->fakePng('foto1.png'),
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $type->refresh();
        $firstPath = $type->photo_path;
        $this->assertNotNull($firstPath);
        Storage::disk('public')->assertExists($firstPath);
        $this->assertTrue($type->hasCustomPhoto());

        // Endpoint foto publik dan halaman utama menyajikan foto kustom
        $this->get(route('room-types.photo', $type))->assertOk();
        $this->get('/')->assertOk()->assertSee(route('room-types.photo', $type), false);

        // Ganti dengan foto kedua -> foto lama ikut terhapus
        $this->actingAs($pengelola)
            ->post(route('rooms.types.photo.update', $type), [
                'photo' => $this->fakePng('foto2.png'),
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $type->refresh();
        $this->assertNotSame($firstPath, $type->photo_path);
        Storage::disk('public')->assertMissing($firstPath);
        Storage::disk('public')->assertExists($type->photo_path);

        // Reset ke foto bawaan
        $secondPath = $type->photo_path;
        $this->actingAs($pengelola)
            ->delete(route('rooms.types.photo.delete', $type))
            ->assertRedirect()
            ->assertSessionHas('success');

        $type->refresh();
        $this->assertNull($type->photo_path);
        $this->assertFalse($type->hasCustomPhoto());
        Storage::disk('public')->assertMissing($secondPath);
        $this->get(route('room-types.photo', $type))->assertNotFound();
    }

    public function test_invalid_file_is_rejected_when_uploading_room_photo(): void
    {
        Storage::fake('public');
        $this->seed(RoomSeeder::class);

        $pengelola = $this->pengelola();
        $type = RoomType::firstOrFail();

        $this->actingAs($pengelola)
            ->post(route('rooms.types.photo.update', $type), [
                'photo' => UploadedFile::fake()->create('dokumen.pdf', 100, 'application/pdf'),
            ])
            ->assertSessionHasErrors('photo');

        $type->refresh();
        $this->assertNull($type->photo_path);
    }

    public function test_guest_and_owner_cannot_upload_room_photo_via_staff_endpoint(): void
    {
        Storage::fake('public');
        $this->seed(RoomSeeder::class);

        $type = RoomType::firstOrFail();
        $owner = User::create([
            'name' => 'Owner Test',
            'email' => 'owner-photo@example.test',
            'role' => User::ROLE_OWNER,
            'is_active' => true,
            'password' => 'password',
        ]);

        $this->post(route('rooms.types.photo.update', $type), [
            'photo' => $this->fakePng(),
        ])->assertRedirect(route('login'));

        $this->actingAs($owner)
            ->post(route('rooms.types.photo.update', $type), [
                'photo' => $this->fakePng(),
            ])
            ->assertForbidden();
    }
}
