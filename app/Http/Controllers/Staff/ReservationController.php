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
use App\Support\TabularExport;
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

        if (in_array($request->query('export'), ['csv', 'xlsx'], true)) {
            return $this->streamAnonymousExport($query, (string) $request->query('export'), (string) $request->query('delimiter', ';'));
        }

        $reservations = $query->orderByDesc('check_in')->orderByDesc('id')->paginate(15)->withQueryString();

        return view('staff.reservations.index', compact('reservations'));
    }

    /**
     * Ekspor Excel (.xlsx) / CSV reservasi secara anonim (tanpa nama tamu dan tanpa nomor telepon)
     * dengan header tabel rapi & baris ringkasan total (Project Plan Hal. 19, 25, & 28).
     */
    public function exportCsv(Request $request)
    {
        $query = Reservation::with('room.type')->withSum('payments', 'amount');

        if ($q = trim((string) $request->query('q'))) {
            $query->where('code', 'like', "%{$q}%");
        }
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

        $format = in_array($request->query('format'), ['xlsx', 'csv'], true)
            ? (string) $request->query('format')
            : 'csv';

        return $this->streamAnonymousExport($query, $format, (string) $request->query('delimiter', ';'));
    }

    private function streamAnonymousExport($query, string $format = 'csv', string $delimiter = ';')
    {
        $items = (clone $query)->orderBy('check_in')->orderBy('id')->get();

        $columns = [
            ['label' => 'No', 'type' => 'int'],
            ['label' => 'Kode Reservasi', 'type' => 'center'],
            ['label' => 'ID Tamu (Anonim)', 'type' => 'center'],
            ['label' => 'Asal Kota', 'type' => 'text'],
            ['label' => 'Jml Tamu', 'type' => 'int'],
            ['label' => 'Unit Kamar', 'type' => 'center'],
            ['label' => 'Tipe Kamar', 'type' => 'text'],
            ['label' => 'Tgl Check-in', 'type' => 'center'],
            ['label' => 'Jam Check-in', 'type' => 'center'],
            ['label' => 'Tgl Check-out', 'type' => 'center'],
            ['label' => 'Durasi (Malam)', 'type' => 'int'],
            ['label' => 'Tipe Sewa', 'type' => 'center'],
            ['label' => 'Status Reservasi', 'type' => 'center'],
            ['label' => 'Kanal Pemesanan', 'type' => 'text'],
            ['label' => 'Status Pembayaran', 'type' => 'center'],
            ['label' => 'Tarif Dasar (Rp)', 'type' => 'currency'],
            ['label' => 'Total Tagihan (Rp)', 'type' => 'currency'],
            ['label' => 'Sudah Dibayar (Rp)', 'type' => 'currency'],
            ['label' => 'Sisa Tagihan (Rp)', 'type' => 'currency'],
        ];

        $rows = [];
        $sumTotal = 0;
        $sumPaid = 0;
        $sumBalance = 0;

        foreach ($items as $idx => $r) {
            $isTransit = $r->rental_type === 'transit' || $r->check_in->isSameDay($r->check_out);
            $paid = $r->paid_amount;
            $balance = $r->balance;
            $sumTotal += (int) $r->total_price;
            $sumPaid += $paid;
            $sumBalance += $balance;

            $rows[] = [
                $idx + 1,
                $r->code,
                'TAMU-'.str_pad((string) $r->id, 4, '0', STR_PAD_LEFT),
                $r->guest_city ?: 'Tidak tercatat',
                (int) $r->guest_count,
                $r->room?->code ?? '-',
                $r->room?->type?->name ?? '-',
                $r->check_in->format('d/m/Y'),
                $r->formattedCheckInTime() ?: '-',
                $r->check_out->format('d/m/Y'),
                (int) $r->nights,
                $isTransit ? 'Transit (Day-Use)' : 'Harian',
                $r->statusLabel(),
                $r->channelLabel(),
                $r->paymentStatusLabel(),
                (int) $r->price_per_night,
                (int) $r->total_price,
                $paid,
                $balance,
            ];
        }

        return TabularExport::download(
            format: $format,
            filenameBase: 'laporan-reservasi-anonim-'.now()->format('Y-m-d'),
            sheetName: 'Daftar Reservasi',
            title: 'LAPORAN DAFTAR RESERVASI 33HOMESTAY (ANONIM - BEBAS PII)',
            subtitle: 'Dicetak pada '.now()->translatedFormat('d F Y H:i').' WIB · Total '.number_format(count($rows), 0, ',', '.').' reservasi',
            columns: $columns,
            rows: $rows,
            totals: [16 => $sumTotal, 17 => $sumPaid, 18 => $sumBalance],
            csvDelimiter: $delimiter,
        );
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
            'guest_phone' => ['nullable', 'string', 'regex:/^[0-9]{8,15}$/'],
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
            'guest_phone.regex' => 'Nomor HP / WhatsApp hanya boleh berisi angka (8–15 digit).',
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
            'guest_phone' => ['nullable', 'string', 'regex:/^[0-9]{8,15}$/'],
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
