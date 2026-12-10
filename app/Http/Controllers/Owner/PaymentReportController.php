<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\User;
use App\Support\TabularExport;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class PaymentReportController extends Controller
{
    public function index(Request $request)
    {
        $from = $this->date($request->query('from'), now()->startOfMonth());
        $to = $this->date($request->query('to'), now());

        $base = Payment::query()
            ->whereBetween('paid_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->when($request->filled('method'), fn ($q) => $q->where('method', $request->query('method')))
            ->when($request->filled('user'), fn ($q) => $q->where('received_by', (int) $request->query('user')));

        if (in_array($request->query('export'), ['csv', 'xlsx'], true)) {
            $items = (clone $base)->with(['reservation.room', 'invoice', 'receiver'])->orderBy('paid_at')->get();
            $format = (string) $request->query('export');

            $columns = [
                ['label' => 'No', 'type' => 'int'],
                ['label' => 'Waktu Pembayaran', 'type' => 'center'],
                ['label' => 'Nomor Invoice', 'type' => 'center'],
                ['label' => 'Kode Reservasi', 'type' => 'center'],
                ['label' => 'ID Tamu (Anonim)', 'type' => 'center'],
                ['label' => 'Asal Kota', 'type' => 'text'],
                ['label' => 'Unit Kamar', 'type' => 'center'],
                ['label' => 'Jenis Pembayaran', 'type' => 'center'],
                ['label' => 'Metode Pembayaran', 'type' => 'center'],
                ['label' => 'Dicatat Oleh', 'type' => 'text'],
                ['label' => 'Nominal Diterima (Rp)', 'type' => 'currency'],
            ];

            $rows = [];
            $sumAmount = 0;
            foreach ($items as $idx => $p) {
                // Sesuai Project Plan Hal. 19, 25, & 28: ekspor wajib anonim tanpa nama & nomor telepon tamu.
                $anonGuest = $p->reservation_id
                    ? 'TAMU-'.str_pad((string) $p->reservation_id, 4, '0', STR_PAD_LEFT)
                    : '-';
                $sumAmount += (int) $p->amount;

                $rows[] = [
                    $idx + 1,
                    $p->paid_at->format('d/m/Y H:i'),
                    $p->invoice?->number ?? '-',
                    $p->reservation?->code ?? '-',
                    $anonGuest,
                    $p->reservation?->guest_city ?: '-',
                    $p->reservation?->room?->code ?? '-',
                    $p->typeLabel(),
                    $p->methodLabel(),
                    $p->receiver?->name ?? 'Sistem/OTA',
                    (int) $p->amount,
                ];
            }

            return TabularExport::download(
                format: $format,
                filenameBase: 'laporan-pembayaran-anonim-'.$from->toDateString().'_'.$to->toDateString(),
                sheetName: 'Laporan Pembayaran',
                title: 'LAPORAN PEMBAYARAN 33HOMESTAY (ANONIM - BEBAS PII)',
                subtitle: 'Periode '.$from->translatedFormat('d M Y').' s.d. '.$to->translatedFormat('d M Y').' · Total '.number_format(count($rows), 0, ',', '.').' transaksi',
                columns: $columns,
                rows: $rows,
                totals: [10 => $sumAmount],
                csvDelimiter: (string) $request->query('delimiter', ';'),
            );
        }

        $total = (int) (clone $base)->sum('amount');
        $byMethod = (clone $base)->selectRaw('method, COUNT(*) as n, SUM(amount) as total')->groupBy('method')->get();
        $byUser = (clone $base)->selectRaw('received_by, COUNT(*) as n, SUM(amount) as total')->groupBy('received_by')->get()
            ->map(function ($row) {
                $row->user_name = $row->received_by ? (User::find($row->received_by)?->name ?? '-') : 'Sistem/OTA';

                return $row;
            });

        $payments = $base->with(['reservation.room', 'invoice', 'receiver'])->orderByDesc('paid_at')->paginate(20)->withQueryString();

        return view('owner.payments', [
            'payments' => $payments,
            'total' => $total,
            'byMethod' => $byMethod,
            'byUser' => $byUser,
            'from' => $from,
            'to' => $to,
            'staff' => User::orderBy('name')->get(),
        ]);
    }

    private function date(?string $value, Carbon $default): Carbon
    {
        try {
            return $value ? Carbon::createFromFormat('Y-m-d', $value)->startOfDay() : $default->copy()->startOfDay();
        } catch (\Throwable) {
            return $default->copy()->startOfDay();
        }
    }
}
