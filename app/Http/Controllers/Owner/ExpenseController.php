<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\Reservation;
use App\Support\TabularExport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExpenseController extends Controller
{
    public function index(Request $request): View|BinaryFileResponse|StreamedResponse
    {
        $month = $request->query('month', now()->format('Y-m'));
        $start = Carbon::parse($month.'-01')->startOfMonth();
        $end = $start->copy()->endOfMonth();

        // Query pengeluaran bulan ini
        $expenses = Expense::query()
            ->whereBetween('expense_date', [$start->toDateString(), $end->toDateString()])
            ->orderByDesc('expense_date')
            ->orderByDesc('id')
            ->get();

        $totalTetap = (int) $expenses->where('type', Expense::TYPE_TETAP)->sum('amount');
        $totalVariabel = (int) $expenses->where('type', Expense::TYPE_VARIABEL)->sum('amount');
        $totalPengeluaran = $totalTetap + $totalVariabel;

        if (in_array($request->query('export'), ['csv', 'xlsx'], true)) {
            $columns = [
                ['label' => 'No', 'type' => 'int'],
                ['label' => 'Tanggal', 'type' => 'center'],
                ['label' => 'Jenis Biaya', 'type' => 'center'],
                ['label' => 'Kategori', 'type' => 'text'],
                ['label' => 'Rincian Pengeluaran', 'type' => 'text'],
                ['label' => 'Unit Kamar', 'type' => 'center'],
                ['label' => 'Catatan', 'type' => 'text'],
                ['label' => 'Nominal (Rp)', 'type' => 'currency'],
            ];

            $rows = [];
            foreach ($expenses->values() as $idx => $e) {
                $rows[] = [
                    $idx + 1,
                    Carbon::parse($e->expense_date)->format('d/m/Y'),
                    strtoupper((string) $e->type),
                    ucfirst(str_replace('_', ' ', (string) $e->category)),
                    $e->name,
                    $e->room_code ?: 'Umum',
                    $e->notes ?: '-',
                    (int) $e->amount,
                ];
            }

            return TabularExport::download(
                format: (string) $request->query('export'),
                filenameBase: 'laporan-pengeluaran-33homestay-'.$month,
                sheetName: 'Pengeluaran '.$month,
                title: 'LAPORAN BIAYA OPERASIONAL 33HOMESTAY — '.mb_strtoupper($start->translatedFormat('F Y')),
                subtitle: 'Biaya Tetap: '.rupiah($totalTetap).' · Biaya Variabel: '.rupiah($totalVariabel).' · Total Pengeluaran: '.rupiah($totalPengeluaran),
                columns: $columns,
                rows: $rows,
                totals: [7 => $totalPengeluaran],
            );
        }

        // Omzet uang masuk dari pembayaran yang dibayar pada bulan ini
        $omzetBulan = (int) Payment::query()
            ->whereBetween('paid_at', [$start, $end])
            ->sum('amount');

        // Net Profit (Omzet - Pengeluaran)
        $netProfit = $omzetBulan - $totalPengeluaran;

        // Breakdown biaya listrik per kamar (K1..K5)
        $listrikPerKamar = Expense::query()
            ->whereBetween('expense_date', [$start->toDateString(), $end->toDateString()])
            ->where('category', 'listrik')
            ->whereNotNull('room_code')
            ->groupBy('room_code')
            ->selectRaw('room_code, sum(amount) as total')
            ->pluck('total', 'room_code')
            ->all();

        return view('owner.expenses.index', compact(
            'expenses', 'month', 'start', 'end',
            'totalTetap', 'totalVariabel', 'totalPengeluaran',
            'omzetBulan', 'netProfit', 'listrikPerKamar'
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', 'in:tetap,variabel'],
            'category' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:150'],
            'amount' => ['required', 'integer', 'min:1000'],
            'expense_date' => ['required', 'date_format:Y-m-d'],
            'room_code' => ['nullable', 'string', 'max:20'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $data['created_by'] = $request->user()?->id;
        Expense::create($data);

        return back()->with('success', 'Catatan pengeluaran operasional berhasil disimpan.');
    }

    public function destroy(Expense $expense): RedirectResponse
    {
        $expense->delete();

        return back()->with('success', 'Catatan pengeluaran berhasil dihapus.');
    }
}
