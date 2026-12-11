<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Room;
use App\Services\AvailabilityService;
use App\Services\ReservationService;
use App\Services\WhatsAppExtractorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ApiController extends Controller
{
    /** Daftar unit kosong untuk rentang tanggal (dipakai formulir reservasi). */
    public function availableRooms(Request $request, AvailabilityService $availability): JsonResponse
    {
        $data = $request->validate([
            'check_in' => ['required', 'date_format:Y-m-d'],
            'check_out' => ['required', 'date_format:Y-m-d', 'after_or_equal:check_in'],
            'guests' => ['nullable', 'integer', 'min:1', 'max:10'],
            'extra_beds' => ['nullable', 'integer', 'min:0', 'max:5'],
            'ignore' => ['nullable', 'integer'],
        ]);

        $isTransit = $data['check_in'] === $data['check_out'];
        $nights = $isTransit ? 0 : AvailabilityService::nights($data['check_in'], $data['check_out']);
        $guests = ! empty($data['guests']) ? (int) $data['guests'] : null;
        $extraBeds = max(0, (int) ($data['extra_beds'] ?? 0));
        $effectiveNights = $isTransit ? 1 : max(1, $nights);
        $extraGuestRate = (int) config('homestay.extra_guest_fee', 25000);
        $extraBedRate = (int) config('homestay.extra_bed_fee', 50000);

        $rooms = $availability
            ->availableRooms($data['check_in'], $data['check_out'], null, $data['ignore'] ?? null)
            ->map(function (Room $r) use ($isTransit, $data, $guests, $extraBeds, $effectiveNights, $extraGuestRate, $extraBedRate) {
                $extraGuests = $guests !== null ? max(0, $guests - $r->type->capacity) : 0;
                $extraGuestFee = $extraGuests * $extraGuestRate * $effectiveNights;
                $extraBedFee = $extraBeds * $extraBedRate * $effectiveNights;

                if ($isTransit) {
                    $baseRate = ReservationService::transitRate($r->type->slug ?? '');
                    $breakdown = 'Paket Transit (Day-Use)';
                    $label = $r->code.' - '.$r->type->name.' (TRANSIT Day-Use)';
                } else {
                    $pricing = $r->type->calculateStayPricing($data['check_in'], $data['check_out']);
                    $baseRate = $pricing['total_price'];
                    $breakdown = $pricing['breakdown_text'];
                    $label = $r->code.' - '.$r->type->name.' (kap. '.$r->type->capacity.' org)';
                }

                if ($extraGuests > 0) {
                    $breakdown .= ' + '.$extraGuests.' tamu tambahan ('.rupiah($extraGuestFee).')';
                    $label .= ' + '.$extraGuests.' tamu';
                }
                if ($extraBeds > 0) {
                    $breakdown .= ' + '.$extraBeds.' extra bed ('.rupiah($extraBedFee).')';
                }

                $total = $baseRate + $extraGuestFee + $extraBedFee;
                $label .= ' - '.rupiah($total);

                return [
                    'id' => $r->id,
                    'code' => $r->code,
                    'type' => $r->type->name,
                    'type_slug' => $r->type->slug,
                    'capacity' => $r->type->capacity,
                    'extra_guests' => $extraGuests,
                    'extra_guest_fee' => $extraGuestFee,
                    'extra_bed_fee' => $extraBedFee,
                    'price_per_night' => $r->type->price_per_night,
                    'weekend_price_per_night' => $r->type->effectiveWeekendPrice(),
                    'breakdown' => $breakdown,
                    'total' => $total,
                    'is_transit' => $isTransit,
                    'label' => $label,
                ];
            })->values();

        return response()->json(['nights' => $nights, 'is_transit' => $isTransit, 'rooms' => $rooms]);
    }

    /**
     * Smart WhatsApp Extractor: ekstrak pesan WhatsApp tamu menjadi kolom form reservasi.
     */
    public function extractWhatsApp(Request $request, WhatsAppExtractorService $extractor): JsonResponse
    {
        $data = $request->validate([
            'message' => ['required', 'string', 'min:3', 'max:2000'],
        ], [
            'message.required' => 'Silakan tempel pesan WhatsApp pelanggan terlebih dahulu.',
            'message.min' => 'Pesan WhatsApp terlalu pendek untuk diekstrak.',
        ]);

        return response()->json($extractor->extract($data['message']));
    }
}
