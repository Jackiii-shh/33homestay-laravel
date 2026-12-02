<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\AiLog;
use App\Models\Reservation;
use Illuminate\View\View;

/**
 * Menu Analitik pada Dashboard Owner:
 * - Menyematkan (embed) Dasbor Interaktif Streamlit Tim Data Science melalui back-end.
 * - Menyediakan ekspor CSV reservasi anonim (tanpa PII) untuk pembaruan data Streamlit.
 * - Menampilkan ringkasan riwayat panggilan layanan AI (ai_logs).
 */
class AnalyticsController extends Controller
{
    public function index(): View
    {
        $streamlitUrl = (string) config('services.streamlit.url', '');
        $aiLogs = AiLog::query()->latest()->limit(15)->get();
        $aiStats = [
            'total' => AiLog::count(),
            'success' => AiLog::where('status', 'success')->count(),
            'fallback' => AiLog::where('status', 'fallback')->count(),
            'avg_ms' => (int) round((float) AiLog::avg('response_time_ms')),
        ];

        $totalAnonReservations = Reservation::count();

        return view('owner.analytics', compact('streamlitUrl', 'aiLogs', 'aiStats', 'totalAnonReservations'));
    }
}
