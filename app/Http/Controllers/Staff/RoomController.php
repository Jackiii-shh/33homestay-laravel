<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Services\AvailabilityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RoomController extends Controller
{
    public function index(AvailabilityService $availability)
    {
        return view('staff.rooms.index', [
            'rooms' => $availability->roomStatusOn(today()),
            'roomTypes' => RoomType::orderBy('sort_order')->get(),
        ]);
    }

    public function updateStatus(Request $request, Room $room)
    {
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(Room::STATUSES))]]);

        if ($data['status'] === Room::STATUS_MAINTENANCE) {
            $upcoming = Reservation::query()
                ->whereIn('status', Reservation::ACTIVE_STATUSES)
                ->where('room_id', $room->id)
                ->where('check_out', '>', today()->toDateString())
                ->pluck('code');

            if ($upcoming->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'status' => 'Kamar '.$room->code.' masih punya reservasi aktif ('.$upcoming->implode(', ').'). Pindahkan/batalkan dahulu sebelum maintenance.',
                ]);
            }
        }

        $old = $room->status;
        $room->update(['status' => $data['status']]);

        ActivityLog::record(
            'room_status_changed', $room,
            sprintf('Status kamar %s: %s -> %s.', $room->code, Room::STATUSES[$old] ?? $old, Room::STATUSES[$data['status']]),
        );

        return back()->with('success', 'Status kamar '.$room->code.' diperbarui.');
    }

    public function updatePhoto(Request $request, RoomType $roomType)
    {
        $request->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], [
            'photo.required' => 'Silakan pilih file foto terlebih dahulu.',
            'photo.image' => 'File yang diunggah harus berupa gambar.',
            'photo.mimes' => 'Format foto harus JPG, JPEG, PNG, atau WebP.',
            'photo.max' => 'Ukuran foto maksimal 2 MB.',
        ]);

        if (! empty($roomType->photo_path) && Storage::disk('public')->exists($roomType->photo_path)) {
            Storage::disk('public')->delete($roomType->photo_path);
        }

        $path = $request->file('photo')->store('room-types', 'public');
        $roomType->update(['photo_path' => $path]);

        ActivityLog::record(
            'room_photo_updated',
            $roomType,
            sprintf('Foto tipe kamar "%s" diperbarui.', $roomType->name),
        );

        return back()->with('success', 'Foto kamar '.$roomType->name.' berhasil diperbarui.');
    }

    public function deletePhoto(RoomType $roomType)
    {
        if (! empty($roomType->photo_path) && Storage::disk('public')->exists($roomType->photo_path)) {
            Storage::disk('public')->delete($roomType->photo_path);
        }

        $roomType->update(['photo_path' => null]);

        ActivityLog::record(
            'room_photo_reset',
            $roomType,
            sprintf('Foto tipe kamar "%s" dikembalikan ke foto bawaan.', $roomType->name),
        );

        return back()->with('success', 'Foto kamar '.$roomType->name.' dikembalikan ke foto bawaan.');
    }
}
