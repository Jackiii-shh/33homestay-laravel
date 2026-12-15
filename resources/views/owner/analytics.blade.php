@extends('layouts.app')
@section('title', 'Analitik Data Science & AI')
@section('heading', 'Analitik Data Science & Riwayat Layanan AI')

@section('content')
@php
    $card = 'rounded-2xl bg-white p-4 sm:p-6 shadow-sm ring-1 ring-slate-200/80 transition-all duration-200 hover:shadow-md hover:ring-slate-300/80';
@endphp

<div class="mb-6 space-y-3">
    <p class="text-sm text-slate-600">
        Integrasi Dasbor Pemantauan Bisnis Tim Data Science (Streamlit) serta audit panggilan layanan AI (tanpa data pribadi tamu).
    </p>
    <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2 xl:grid-cols-4">
        <a href="{{ route('reservations.export.csv', ['format' => 'xlsx']) }}"
           class="inline-flex items-center justify-center gap-2 rounded-xl bg-forest-800 px-4 py-2.5 text-xs sm:text-sm font-bold text-white shadow-sm transition-all duration-200 hover:-translate-y-0.5 hover:bg-forest-900 hover:shadow-md whitespace-nowrap">
            <x-icon name="file-check" class="h-4 w-4 flex-shrink-0" />
            <span>Excel Reservasi ({{ number_format($totalAnonReservations, 0, ',', '.') }})</span>
        </a>
        <a href="{{ route('reservations.export.csv') }}"
           class="inline-flex items-center justify-center gap-2 rounded-xl bg-white px-4 py-2.5 text-xs sm:text-sm font-bold text-slate-700 shadow-sm ring-1 ring-slate-200 transition-all duration-200 hover:-translate-y-0.5 hover:bg-slate-50 hover:ring-slate-300 hover:shadow whitespace-nowrap">
            <x-icon name="clipboard-list" class="h-4 w-4 flex-shrink-0 text-forest-700" />
            <span>CSV Reservasi</span>
        </a>
        <a href="{{ route('owner.payments', ['export' => 'xlsx']) }}"
           class="inline-flex items-center justify-center gap-2 rounded-xl bg-emerald-50 px-4 py-2.5 text-xs sm:text-sm font-bold text-emerald-800 ring-1 ring-inset ring-emerald-600/25 transition-all duration-200 hover:-translate-y-0.5 hover:bg-emerald-100 hover:shadow whitespace-nowrap">
            <x-icon name="receipt" class="h-4 w-4 flex-shrink-0 text-emerald-700" />
            <span>Excel Pembayaran</span>
        </a>
        <a href="{{ route('owner.payments', ['export' => 'csv']) }}"
           class="inline-flex items-center justify-center gap-2 rounded-xl bg-white px-4 py-2.5 text-xs sm:text-sm font-bold text-slate-700 shadow-sm ring-1 ring-slate-200 transition-all duration-200 hover:-translate-y-0.5 hover:bg-slate-50 hover:ring-slate-300 hover:shadow whitespace-nowrap">
            <x-icon name="clipboard-list" class="h-4 w-4 flex-shrink-0 text-slate-500" />
            <span>CSV Pembayaran</span>
        </a>
    </div>
</div>

{{-- Embed Dasbor Interaktif Streamlit --}}
<section class="{{ $card }}">
    <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between border-b border-slate-100 pb-4">
        <div>
            <h2 class="text-base font-bold text-slate-900 flex items-center gap-2">
                <x-icon name="bar-chart-3" class="h-5 w-5 text-forest-700" />
                <span>Dasbor Interaktif Pemantauan Bisnis (Streamlit Data Science)</span>
            </h2>
            <p class="mt-0.5 text-xs text-slate-500">
                Menampilkan tingkat okupansi, estimasi pendapatan harian/bulanan, pola weekend vs weekday, dan rasio DP/Lunas. Dapat diperbarui dengan mengunggah CSV anonim di atas.
            </p>
        </div>
        @if ($streamlitUrl !== '')
            <a href="{{ $streamlitUrl }}" target="_blank" rel="noopener"
               class="inline-flex shrink-0 items-center gap-1.5 rounded-xl bg-emerald-50 px-3.5 py-2 text-xs font-bold text-emerald-800 ring-1 ring-emerald-200 transition-all duration-200 hover:-translate-y-0.5 hover:bg-emerald-100 hover:shadow-sm">
                <x-icon name="globe" class="h-3.5 w-3.5" />
                <span>Buka Layar Penuh</span>
            </a>
        @endif
    </div>

    @if ($streamlitUrl !== '')
        <div class="mt-4 overflow-hidden rounded-xl border border-slate-200/90 bg-slate-50 shadow-inner transition-all duration-200 hover:border-forest-300 hover:shadow-md">
            <iframe src="{{ $streamlitUrl }}"
                    title="Dasbor Streamlit 33HomeStay"
                    class="block h-[65vh] min-h-[480px] max-h-[820px] w-full border-0 sm:h-[74vh]"
                    loading="lazy"
                    referrerpolicy="no-referrer"></iframe>
        </div>
    @else
        <div class="mt-4 rounded-xl border border-dashed border-slate-300 bg-warm-50 p-4 sm:p-6">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div class="min-w-0">
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-100 px-3 py-1 text-xs font-bold text-amber-800">
                        Mode Pratinjau Visualisasi EDA Lokal
                    </span>
                    <p class="mt-2 text-sm font-semibold text-slate-800">
                        URL Streamlit Cloud belum diisi pada variabel <code>STREAMLIT_URL</code> di file <code>.env</code>.
                    </p>
                    <p class="mt-1 text-xs text-slate-500">
                        Saat URL Streamlit diisi (contoh: <code class="break-all">STREAMLIT_URL=https://33homestay-ds.streamlit.app/?embed=true</code>), dasbor interaktif akan otomatis disematkan di panel ini.
                    </p>
                </div>
            </div>
        </div>
    @endif
</section>

{{-- Riwayat Hasil Layanan AI (ai_logs) --}}
<section class="{{ $card }} mt-6">
    <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h2 class="text-base font-bold text-slate-900 flex items-center gap-2">
                <x-icon name="bot" class="h-5 w-5 text-forest-700" />
                <span>Riwayat Panggilan Layanan AI (Tabel <code>ai_logs</code> — Bebas PII Nomor Telepon)</span>
            </h2>
            <p class="mt-0.5 text-xs text-slate-500">
                Seluruh panggilan Chatbot, Klasifikasi Intent, RAG, dan Smart WhatsApp Extractor melewati back-end dan disensor nomor teleponnya.
            </p>
        </div>
        <div class="flex flex-wrap gap-2 text-xs">
            <span class="rounded-lg bg-slate-100 px-3 py-1.5 font-semibold text-slate-700 transition duration-150 hover:scale-[1.03] hover:bg-slate-200/80">Total: <strong>{{ $aiStats['total'] }}</strong></span>
            <span class="rounded-lg bg-emerald-50 px-3 py-1.5 font-semibold text-emerald-800 transition duration-150 hover:scale-[1.03] hover:bg-emerald-100">Sukses AI: <strong>{{ $aiStats['success'] }}</strong></span>
            <span class="rounded-lg bg-amber-50 px-3 py-1.5 font-semibold text-amber-800 transition duration-150 hover:scale-[1.03] hover:bg-amber-100">Fallback Aturan: <strong>{{ $aiStats['fallback'] }}</strong></span>
            <span class="rounded-lg bg-sky-50 px-3 py-1.5 font-semibold text-sky-800 transition duration-150 hover:scale-[1.03] hover:bg-sky-100">Rata-rata: <strong>{{ $aiStats['avg_ms'] }} ms</strong></span>
        </div>
    </div>

    <div class="mt-4 overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200 text-xs sm:text-sm">
            <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                <tr>
                    <th class="px-3 py-2.5">Waktu</th>
                    <th class="px-3 py-2.5">Jenis Layanan</th>
                    <th class="px-3 py-2.5">Masukan (Nomor HP Disensor)</th>
                    <th class="px-3 py-2.5">Status</th>
                    <th class="px-3 py-2.5 text-right">Durasi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($aiLogs as $log)
                    <tr class="transition-colors duration-150 hover:bg-forest-50/40">
                        <td class="whitespace-nowrap px-3 py-2.5 text-xs text-slate-500">{{ $log->created_at->format('d M Y H:i:s') }}</td>
                        <td class="whitespace-nowrap px-3 py-2.5 font-mono text-xs font-semibold text-slate-800">{{ $log->service_type }}</td>
                        <td class="max-w-md truncate px-3 py-2.5 text-slate-700">{{ $log->input_text }}</td>
                        <td class="whitespace-nowrap px-3 py-2.5">
                            <span class="rounded-full px-2.5 py-0.5 text-xs font-bold {{ $log->status === 'success' ? 'bg-emerald-100 text-emerald-800' : ($log->status === 'fallback' ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-700') }}">
                                {{ $log->status }}
                            </span>
                        </td>
                        <td class="whitespace-nowrap px-3 py-2.5 text-right font-mono text-xs">{{ $log->response_time_ms }} ms</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-3 py-8 text-center text-slate-400">Belum ada riwayat panggilan layanan AI.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
@endsection
