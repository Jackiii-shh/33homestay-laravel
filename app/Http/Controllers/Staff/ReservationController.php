<?php

namespace App\Http\Controllers\Staff;

use App\Exceptions\RoomConflictException;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Room;
use App\Services\AvailabilityService;
use App\Services\ReservationService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReservationController extends Controller
{
    public function __construct(
        private readonly ReservationService $reservations,
        private readonly AvailabilityService $availability,
    ) {}

    // ------------------------------------------------- daftar & detail (owner + pengelola)
    public function index(Request $request)
    {
        $query = Reservation::with('room.type')->withSum('payments', 'amount');

        if ($q = trim((string) $request->query('q'))) {
            $query->where(fn ($w) => $w
                ->where('code', 'like', "%{$q}%")
                ->orWhere('guest_name', 'like', "%{$q}%")
                ->orWhere('guest_phone', 'like', "%{$q}%"));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }
        if ($request->filled('channel')) {
            $query->where('channel', $request->query('channel'));
        }
        if ($request->filled('from')) {
            $from = (string) $request->query('from');
            if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $from, $m)) {
                $from = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
            }
            $query->where('check_out', '>=', $from);
        }
        if ($request->filled('to')) {
            $to = (string) $request->query('to');
            if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $to, $m)) {
                $to = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
            }
            $query->where('check_in', '<=', $to);
        }

        if ($request->query('export') === 'csv') {
            return $this->streamAnonymousCsv($query);
        }

        $reservations = $query->orderByDesc('check_in')->orderByDesc('id')->paginate(15)->withQueryString();

        return view('staff.reservations.index', compact('reservations'));
    }

    /**
     * Ekspor CSV reservasi secara anonim (tanpa nama tamu dan tanpa nomor telepon)
     * untuk kebutuhan analisis Data Science & pembaruan dasbor Streamlit (Project Plan Hal. 19, 25, & 28).
     */
    public function exportCsv(Request $request)
    {
        $query = Reservation::with('room.type')->withSum('payments', 'amount');

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }
        if ($request->filled('channel')) {
            $query->where('channel', $request->query('channel'));
        }
        if ($request->filled('from')) {
            $query->where('check_out', '>=', (string) $request->query('from'));
        }
        if ($request->filled('to')) {
            $query->where('check_in', '<=', (string) $request->query('to'));
        }

        return $this->streamAnonymousCsv($query);
    }

    private function streamAnonymousCsv($query)
    {
        $rows = (clone $query)->orderBy('check_in')->orderBy('id')->get();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, [
                'reservation_code',
                'guest_id_anon',
                'guest_city',
                'guest_count',
                'room_code',
                'room_type',
                'check_in',
                'check_in_time',
                'check_out',
                'nights',
                'rental_type',
                'price_per_night',
                'total_price',
                'paid_amount',
                'payment_status',
                'status',
                'channel',
            ]);

            foreach ($rows as $r) {
                fputcsv($out, [
                    $r->code,
                    'TAMU-'.str_pad((string) $r->id, 4, '0', STR_PAD_LEFT),
                    $r->guest_city ?: 'Tidak tercatat',
                    $r->guest_count,
                    $r->room?->code ?? '-',
                    $r->room?->type?->name ?? '-',
                    $r->check_in->toDateString(),
                    $r->checkInTimeInput() ?: '',
                    $r->check_out->toDateString(),
                    $r->nights,
                    $r->rental_type ?? 'harian',
                    $r->price_per_night,
                    $r->total_price,
                    $r->paid_amount,
                    $r->payment_status,
                    $r->status,
                    $r->channel,
                ]);
            }
            fclose($out);
        }, 'reservasi-anonim-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }

    public function show(Reservation $reservation)
    {
        $reservation->load(['room.type', 'creator', 'payments.receiver', 'payments.invoice']);

        $logs = ActivityLog::with('user')
            ->where('subject_type', Reservation::class)
            ->where('subject_id', $reservation->id)
            ->latest()->limit(30)->get();

        return view('staff.reservations.show', compact('reservation', 'logs'));
    }

    // ---------------------------------------------------------------- buat
    public function create(Request $request)
    {
        $rooms = Room::with('type')->bookable()->orderBy('code')->get();

        return view('staff.reservations.create', [
            'rooms' => $rooms,
            'prefill' => $request->only(['room_id', 'check_in', 'check_in_time', 'check_out', 'guest_count']),
        ]);
    }

    public function store(Request $request)
    {
        $isTransit = $request->input('rental_type') === 'transit';

        $data = $request->validate([
            'guest_name' => ['required', 'string', 'max:100'],
            'guest_city' => ['nullable', 'string', 'max:80'],
            'guest_phone' => ['nullable', 'string', 'max:25'],
            'guest_count' => ['required', 'integer', 'min:1', 'max:10'],
            'extra_beds' => ['nullable', 'integer', 'min:0', 'max:5'],
            'room_id' => ['required', 'integer', 'exists:rooms,id'],
            'check_in' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'check_in_time' => ['required', 'date_format:H:i'],
            'check_out' => ['required', 'date_format:Y-m-d', $isTransit ? 'same:check_in' : 'after:check_in'],
            'channel' => ['required', Rule::in(array_keys(Reservation::CHANNELS))],
            'rental_type' => ['nullable', 'in:harian,transit'],
            'total_price' => ['nullable', 'integer', 'min:50000'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'check_in_time.required' => 'Jam check-in wajib diisi agar pengelola mengetahui perkiraan waktu kedatangan tamu.',
            'check_in_time.date_format' => 'Format jam check-in harus HH:MM (contoh: 14:00).',
        ]);

        try {
            $reservation = $this->reservations->create($data, $request->user());
        } catch (RoomConflictException $e) {
            return back()->withInput()
                ->withErrors(['room_id' => $e->getMessage()])
                ->with('alternatives', $this->alternatives($e));
        }

        $msg = $reservation->status === Reservation::STATUS_PENDING
            ? 'Reservasi tersimpan, tanggal kamar sudah terblokir. Selanjutnya blokir tanggal di OTA, kirim rincian biaya, dan catat DP sebelum '.$reservation->dp_deadline->translatedFormat('d M H:i').'.'
            : 'Reservasi OTA tersimpan dan langsung terkonfirmasi.';

        return redirect()->route('reservations.show', $reservation)->with('success', $msg);
    }

    // ---------------------------------------------------------------- ubah
    public function edit(Reservation $reservation)
    {
        if (! $reservation->isActiveBooking()) {
            return redirect()->route('reservations.show', $reservation)
                ->with('error', 'Reservasi berstatus "'.$reservation->statusLabel().'" tidak dapat diubah.');
        }

        $reservation->load('room.type');
        $rooms = Room::with('type')->where('is_active', true)->orderBy('code')->get();

        return view('staff.reservations.edit', compact('reservation', 'rooms'));
    }

    public function update(Request $request, Reservation $reservation)
    {
        $locked = $reservation->status === Reservation::STATUS_CHECKED_IN;

        $rules = [
            'guest_name' => ['required', 'string', 'max:100'],
            'guest_city' => ['nullable', 'string', 'max:80'],
            'guest_phone' => ['nullable', 'string', 'max:25'],
            'guest_count' => ['required', 'integer', 'min:1', 'max:10'],
            'extra_beds' => ['nullable', 'integer', 'min:0', 'max:5'],
            'check_out' => ['required', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
        if (! $locked) {
            $rules += [
                'room_id' => ['required', 'integer', 'exists:rooms,id'],
                'check_in' => ['required', 'date_format:Y-m-d'],
                'check_in_time' => ['required', 'date_format:H:i'],
            ];
        }
        $data = $request->validate($rules, [
            'check_in_time.required' => 'Jam check-in wajib diisi agar pengelola mengetahui perkiraan waktu kedatangan tamu.',
            'check_in_time.date_format' => 'Format jam check-in harus HH:MM (contoh: 14:00).',
        ]);

        try {
            $oldOta = $reservation->ota_blocked_at;
            $updated = $this->reservations->update($reservation, $data, $request->user());
        } catch (RoomConflictException $e) {
            return back()->withInput()
                ->withErrors(['check_out' => $e->getMessage()])
                ->with('alternatives', $this->alternatives($e));
        }

        $msg = 'Reservasi diperbarui; validasi bentrok lolos dan kalender sudah diperbarui.';
        if ($oldOta && $updated->ota_blocked_at === null) {
            $msg .= ' PENTING: buka tanggal lama dan blokir tanggal baru di OTA.';
        }

        return redirect()->route('reservations.show', $updated)->with('success', $msg);
    }

    // ------------------------------------------------------------- aksi status
    public function checkIn(Request $request, Reservation $reservation)
    {
        $this->reservations->checkIn($reservation, $request->user());

        return back()->with('success', 'Check-in berhasil dicatat. Status kamar: Terisi.');
    }

    public function checkOut(Request $request, Reservation $reservation)
    {
        $this->reservations->checkOut($reservation, $request->user());

        return back()->with('success', 'Check-out berhasil. Kamar masuk status "Sedang dibersihkan" - tandai siap setelah selesai.');
    }

    public function noShow(Request $request, Reservation $reservation)
    {
        $this->reservations->markNoShow($reservation, $request->user());

        return back()->with('success', 'Reservasi ditandai no-show. Tanggal kamar kembali tersedia.');
    }

    public function cancel(Request $request, Reservation $reservation)
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:200'],
            'refund_amount' => ['nullable', 'integer', 'min:0'],
        ]);

        $this->reservations->cancel($reservation, $data['reason'], (int) ($data['refund_amount'] ?? 0), $request->user());

        return back()->with('success', 'Reservasi dibatalkan. Tanggal kamar kembali tersedia.');
    }

    public function otaBlock(Request $request, Reservation $reservation)
    {
        $this->reservations->markOtaBlocked($reservation, $request->user());

        return back()->with('success', 'Ditandai: tanggal sudah diblokir di OTA.');
    }

    public function otaUnblock(Request $request, Reservation $reservation)
    {
        $this->reservations->markOtaUnblocked($reservation, $request->user());

        return back()->with('success', 'Ditandai: tanggal sudah dibuka kembali di OTA.');
    }

    // ----------------------------------------------------- saran saat terjadi bentrok
    private function alternatives(RoomConflictException $e): array
    {
        $in = $e->checkIn;
        $out = $e->checkOut;
        $typeId = (int) $e->room->room_type_id;

        $free = $this->availability->availableRooms($in, $out);

        return [
            'conflict' => ['code' => $e->conflict->code, 'id' => $e->conflict->id],
            'same_type' => $free->where('room_type_id', $typeId)->map(fn (Room $r) => ['id' => $r->id, 'label' => $r->code.' ('.$r->type->name.')'])->values()->all(),
            'other_type' => $free->where('room_type_id', '!=', $typeId)->map(fn (Room $r) => ['id' => $r->id, 'label' => $r->code.' ('.$r->type->name.')'])->values()->all(),
            'windows' => $this->availability->nearbyWindows($typeId, $in, $out),
            'check_in' => $in,
            'check_out' => $out,
        ];
    }
}
