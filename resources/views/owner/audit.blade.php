@extends('layouts.app')
@section('title', 'Log Aktivitas')
@section('heading', 'Log Aktivitas (Audit Trail)')

@section('content')
@php
    $inp = 'h-10 w-full rounded-xl border-slate-200 bg-slate-50/70 text-sm text-slate-800 placeholder:text-slate-400 transition focus:border-forest-600 focus:bg-white focus:ring-forest-600';

    $actionStyles = [
        'reservation_created' => ['plus-circle', 'bg-forest-50 text-forest-700 ring-forest-600/20', 'bg-forest-50 text-forest-800 ring-forest-600/20'],
        'reservation_updated' => ['calendar-clock', 'bg-sky-50 text-sky-700 ring-sky-600/20', 'bg-sky-50 text-sky-800 ring-sky-600/20'],
        'reservation_cancelled' => ['x-circle', 'bg-rose-50 text-rose-600 ring-rose-600/20', 'bg-rose-50 text-rose-800 ring-rose-600/20'],
        'reservation_auto_expired' => ['timer', 'bg-amber-50 text-amber-700 ring-amber-600/20', 'bg-amber-50 text-amber-800 ring-amber-600/20'],
        'reservation_checked_in' => ['plane-landing', 'bg-emerald-50 text-emerald-700 ring-emerald-600/20', 'bg-emerald-50 text-emerald-800 ring-emerald-600/20'],
        'reservation_checked_out' => ['plane-takeoff', 'bg-slate-100 text-slate-700 ring-slate-500/20', 'bg-slate-100 text-slate-700 ring-slate-500/20'],
        'reservation_no_show' => ['user-x', 'bg-orange-50 text-orange-700 ring-orange-600/20', 'bg-orange-50 text-orange-800 ring-orange-600/20'],
        'payment_recorded' => ['credit-card', 'bg-emerald-50 text-emerald-700 ring-emerald-600/20', 'bg-emerald-50 text-emerald-800 ring-emerald-600/20'],
        'booking_conflict_blocked' => ['shield-alert', 'bg-rose-100 text-rose-700 ring-rose-600/30', 'bg-rose-100 text-rose-800 ring-rose-600/30'],
        'ota_blocked' => ['calendar-check', 'bg-indigo-50 text-indigo-700 ring-indigo-600/20', 'bg-indigo-50 text-indigo-800 ring-indigo-600/20'],
        'ota_unblocked' => ['calendar-range', 'bg-cyan-50 text-cyan-700 ring-cyan-600/20', 'bg-cyan-50 text-cyan-800 ring-cyan-600/20'],
        'room_status_changed' => ['door-open', 'bg-brand-50 text-brand-700 ring-brand-600/20', 'bg-brand-50 text-brand-800 ring-brand-600/20'],
        'master_data_changed' => ['tag', 'bg-brand-50 text-brand-700 ring-brand-600/20', 'bg-brand-50 text-brand-800 ring-brand-600/20'],
        'user_changed' => ['users', 'bg-sky-50 text-sky-700 ring-sky-600/20', 'bg-sky-50 text-sky-800 ring-sky-600/20'],
    ];

    $groupedLogs = $logs->getCollection()->groupBy(fn ($item) => $item->created_at->toDateString());
@endphp

{{-- Ringkasan Audit --}}
<div class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
    <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200/80">
        <div class="flex items-center justify-between">
            <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Total Jejak Audit</span>
            <span class="grid h-8 w-8 place-items-center rounded-lg bg-slate-100 text-slate-600">
                <x-icon name="shield-check" class="h-4 w-4" />
            </span>
        </div>
        <p class="mt-2 text-2xl font-extrabold text-slate-900 tabular-nums">{{ number_format($summary['total'], 0, ',', '.') }}</p>
        <p class="mt-0.5 text-[11px] text-slate-400">Seluruh rekaman sistem</p>
    </div>

    <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200/80">
        <div class="flex items-center justify-between">
            <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Aktivitas Hari Ini</span>
            <span class="grid h-8 w-8 place-items-center rounded-lg bg-sky-50 text-sky-600">
                <x-icon name="clock" class="h-4 w-4" />
            </span>
        </div>
        <p class="mt-2 text-2xl font-extrabold text-sky-700 tabular-nums">{{ number_format($summary['today'], 0, ',', '.') }}</p>
        <p class="mt-0.5 text-[11px] text-slate-400">{{ now()->translatedFormat('d M Y') }}</p>
    </div>

    <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200/80">
        <div class="flex items-center justify-between">
            <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Log Pembayaran</span>
            <span class="grid h-8 w-8 place-items-center rounded-lg bg-emerald-50 text-emerald-600">
                <x-icon name="credit-card" class="h-4 w-4" />
            </span>
        </div>
        <p class="mt-2 text-2xl font-extrabold text-emerald-700 tabular-nums">{{ number_format($summary['payments'], 0, ',', '.') }}</p>
        <p class="mt-0.5 text-[11px] text-slate-400">Transaksi DP & pelunasan</p>
    </div>

    <div class="rounded-2xl bg-rose-50/40 p-4 shadow-sm ring-1 ring-rose-200/80">
        <div class="flex items-center justify-between">
            <span class="text-[11px] font-bold uppercase tracking-wider text-rose-600">Bentrok Dicegah</span>
            <span class="grid h-8 w-8 place-items-center rounded-lg bg-rose-100 text-rose-600">
                <x-icon name="shield-alert" class="h-4 w-4" />
            </span>
        </div>
        <p class="mt-2 text-2xl font-extrabold text-rose-600 tabular-nums">{{ number_format($summary['conflicts'], 0, ',', '.') }}</p>
        <p class="mt-0.5 text-[11px] text-rose-500/80">Percobaan double booking ditolak</p>
    </div>
</div>

{{-- Filter & Live Search --}}
<form id="audit-filter-form" method="GET" action="{{ route('owner.audit') }}" data-no-loading="true" class="mt-4 rounded-2xl bg-white p-4 sm:p-5 shadow-sm ring-1 ring-slate-200/80">
    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-12">
        <div class="relative sm:col-span-2 lg:col-span-4">
            <x-icon name="search" class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
            <input type="text" name="q" value="{{ request('q') }}" autocomplete="off" placeholder="Cari kode reservasi, nama, keterangan, IP…" class="{{ $inp }} pl-10 pr-9">
            <span id="audit-spinner" class="pointer-events-none absolute right-3 top-1/2 hidden -translate-y-1/2">
                <svg class="h-4 w-4 animate-spin text-forest-700" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v3a5 5 0 00-5 5H4z"></path>
                </svg>
            </span>
        </div>
        <div class="lg:col-span-3">
            <select name="action" class="{{ $inp }}">
                <option value="">Semua jenis aktivitas</option>
                @foreach ($actions as $k => $l)
                    <option value="{{ $k }}" @selected(request('action') === $k)>{{ $l }}</option>
                @endforeach
            </select>
        </div>
        <div class="lg:col-span-2">
            <select name="user" class="{{ $inp }}">
                <option value="">Semua pelaku</option>
                @foreach ($users as $u)
                    <option value="{{ $u->id }}" @selected((string) request('user') === (string) $u->id)>{{ $u->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="lg:col-span-3 grid grid-cols-2 gap-2">
            <input type="date" name="from" value="{{ request('from') }}" title="Dari tanggal" aria-label="Dari tanggal" class="{{ $inp }}">
            <input type="date" name="to" value="{{ request('to') }}" title="Sampai tanggal" aria-label="Sampai tanggal" class="{{ $inp }}">
        </div>
    </div>

    <div class="mt-3.5 flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-3.5">
        <div class="flex flex-wrap items-center gap-2">
            <button type="submit" class="inline-flex h-9 items-center gap-1.5 rounded-xl bg-brand-600 px-4 text-xs sm:text-sm font-bold text-white shadow-sm transition hover:bg-brand-700">
                <x-icon name="search" class="h-3.5 w-3.5" />
                <span>Filter</span>
            </button>
            <a id="audit-reset-btn" href="{{ route('owner.audit') }}" class="inline-flex h-9 items-center rounded-xl bg-slate-100 px-4 text-xs sm:text-sm font-semibold text-slate-600 transition hover:bg-slate-200">
                Reset
            </a>
        </div>
        <p class="text-xs text-slate-400">Rekaman jejak audit bersifat permanen (tidak dapat diubah/dihapus).</p>
    </div>
</form>

{{-- Timeline Audit --}}
<div id="audit-results" class="mt-5 transition-opacity duration-150">
    @if ($groupedLogs->isEmpty())
        <div class="rounded-2xl bg-white px-6 py-14 text-center shadow-sm ring-1 ring-slate-200/80">
            <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-slate-100 text-slate-400">
                <x-icon name="shield" class="h-6 w-6" />
            </div>
            <p class="mt-3 text-sm font-semibold text-slate-700">Belum ada aktivitas yang cocok</p>
            <p class="mt-1 text-xs text-slate-400">Aktivitas reservasi, pembayaran, perubahan kamar, dan penolakan double booking akan muncul secara kronologis di sini.</p>
        </div>
    @else
        <div class="space-y-5">
            @foreach ($groupedLogs as $dateKey => $dayLogs)
                @php
                    $dateObj = \Illuminate\Support\Carbon::parse($dateKey);
                    $dayLabel = $dateObj->isToday()
                        ? 'Hari Ini · '.$dateObj->translatedFormat('l, d F Y')
                        : ($dateObj->isYesterday()
                            ? 'Kemarin · '.$dateObj->translatedFormat('l, d F Y')
                            : $dateObj->translatedFormat('l, d F Y'));
                @endphp
                <section class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200/80">
                    <div class="flex items-center justify-between border-b border-slate-200/80 bg-slate-50/80 px-4 py-2.5 sm:px-5">
                        <div class="flex items-center gap-2">
                            <x-icon name="calendar-days" class="h-4 w-4 text-forest-700" />
                            <h2 class="text-xs font-bold uppercase tracking-wider text-slate-600">{{ $dayLabel }}</h2>
                        </div>
                        <span class="rounded-full bg-white px-2.5 py-0.5 text-[11px] font-semibold text-slate-500 ring-1 ring-inset ring-slate-200/80 tabular-nums">
                            {{ $dayLogs->count() }} aktivitas
                        </span>
                    </div>

                    <ul class="divide-y divide-slate-100">
                        @foreach ($dayLogs as $log)
                            @php
                                $isConflict = $log->action === 'booking_conflict_blocked';
                                [$iconName, $iconCls, $badgeCls] = $actionStyles[$log->action] ?? ['info', 'bg-slate-100 text-slate-600 ring-slate-500/20', 'bg-slate-100 text-slate-700 ring-slate-500/20'];
                                $actorName = $log->user?->name ?? 'Sistem Otomatis';
                                $actorRole = $log->user ? $log->user->roleLabel() : 'Scheduler / Sistem';
                            @endphp
                            <li class="group relative px-4 py-4 transition-colors sm:px-5 {{ $isConflict ? 'bg-rose-50/40 hover:bg-rose-50/70' : 'hover:bg-slate-50/70' }}">
                                @if ($isConflict)
                                    <span class="absolute inset-y-0 left-0 w-1 bg-rose-500"></span>
                                @endif

                                <div class="flex items-start gap-3.5">
                                    <div class="mt-0.5 grid h-9 w-9 shrink-0 place-items-center rounded-xl ring-1 ring-inset {{ $iconCls }}">
                                        <x-icon name="{{ $iconName }}" class="h-4 w-4" />
                                    </div>

                                    <div class="min-w-0 flex-1">
                                        <div class="flex flex-wrap items-center justify-between gap-2">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <span class="inline-flex items-center whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset {{ $badgeCls }}">
                                                    {{ $log->actionLabel() }}
                                                </span>
                                                @if ($isConflict)
                                                    <span class="inline-flex items-center gap-1 rounded-full bg-rose-600 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider text-white">
                                                        Proteksi Aktif
                                                    </span>
                                                @endif
                                            </div>

                                            <div class="flex items-center gap-2 text-xs text-slate-400 tabular-nums">
                                                <span class="font-semibold text-slate-600">{{ $log->created_at->format('H:i:s') }} WIB</span>
                                                <span>·</span>
                                                <span>{{ $log->created_at->diffForHumans() }}</span>
                                            </div>
                                        </div>

                                        <p class="mt-1.5 text-[13.5px] leading-relaxed {{ $isConflict ? 'font-medium text-rose-950' : 'text-slate-700' }}">
                                            {{ $log->description }}
                                        </p>

                                        <div class="mt-2.5 flex flex-wrap items-center justify-between gap-2">
                                            <div class="flex flex-wrap items-center gap-2 text-xs">
                                                <span class="inline-flex items-center gap-1.5 rounded-lg bg-slate-100/90 px-2.5 py-1 font-medium text-slate-700">
                                                    <x-icon name="user" class="h-3.5 w-3.5 text-slate-400" />
                                                    <span>{{ $actorName }}</span>
                                                    <span class="text-slate-400">({{ $actorRole }})</span>
                                                </span>

                                                @if ($log->ip_address)
                                                    <span class="inline-flex items-center gap-1 rounded-lg bg-slate-50 px-2 py-1 font-mono text-[11px] text-slate-500 ring-1 ring-inset ring-slate-200/80">
                                                        <x-icon name="globe" class="h-3 w-3 text-slate-400" />
                                                        <span>{{ $log->ip_address }}</span>
                                                    </span>
                                                @endif
                                            </div>

                                            @if ($log->subject_type === \App\Models\Reservation::class && $log->subject_id)
                                                <a href="{{ route('reservations.show', $log->subject_id) }}" class="inline-flex items-center gap-1 rounded-lg bg-white px-2.5 py-1 text-xs font-semibold text-slate-700 ring-1 ring-inset ring-slate-200 transition hover:bg-forest-50 hover:text-forest-800 hover:ring-forest-300">
                                                    <span>Buka Reservasi</span>
                                                    <x-icon name="arrow-right" class="h-3.5 w-3.5 text-slate-400 transition group-hover:translate-x-0.5 group-hover:text-forest-700" />
                                                </a>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
        </div>

        @if ($logs->hasPages())
            <div class="mt-4 rounded-2xl bg-white px-4 py-3 shadow-sm ring-1 ring-slate-200/80 sm:px-5">
                {{ $logs->links() }}
            </div>
        @endif
    @endif
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('audit-filter-form');
    const resultsBox = document.getElementById('audit-results');
    const spinner = document.getElementById('audit-spinner');
    const resetBtn = document.getElementById('audit-reset-btn');
    if (!form || !resultsBox) return;

    const qInput = form.querySelector('input[name="q"]');
    let timer = null;
    let controller = null;

    function buildUrl() {
        const params = new URLSearchParams();
        for (const [key, val] of new FormData(form).entries()) {
            const clean = String(val).trim();
            if (clean !== '') params.set(key, clean);
        }
        const qs = params.toString();
        return form.action + (qs ? '?' + qs : '');
    }

    async function loadResults(targetUrl) {
        if (controller) controller.abort();
        controller = new AbortController();
        const sig = controller.signal;

        if (spinner) spinner.classList.remove('hidden');
        resultsBox.classList.add('opacity-60');

        try {
            const res = await fetch(targetUrl, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                signal: sig,
            });
            if (!res.ok) return;
            const doc = new DOMParser().parseFromString(await res.text(), 'text/html');
            const next = doc.getElementById('audit-results');
            if (next) {
                resultsBox.innerHTML = next.innerHTML;
                window.history.replaceState(null, '', targetUrl);
            }
        } catch (err) {
            if (err.name !== 'AbortError') console.error(err);
        } finally {
            if (!sig.aborted) {
                if (spinner) spinner.classList.add('hidden');
                resultsBox.classList.remove('opacity-60');
            }
        }
    }

    if (qInput) {
        qInput.addEventListener('input', function () {
            clearTimeout(timer);
            timer = setTimeout(() => loadResults(buildUrl()), 250);
        });
    }

    form.querySelectorAll('select, input[type="date"]').forEach((el) => {
        el.addEventListener('change', function () {
            clearTimeout(timer);
            loadResults(buildUrl());
        });
    });

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        clearTimeout(timer);
        loadResults(buildUrl());
    });

    if (resetBtn) {
        resetBtn.addEventListener('click', function (e) {
            e.preventDefault();
            clearTimeout(timer);
            form.querySelectorAll('input, select').forEach((el) => { el.value = ''; });
            loadResults(form.action);
        });
    }

    resultsBox.addEventListener('click', function (e) {
        const pageLink = e.target.closest('nav[role="navigation"] a');
        if (pageLink && pageLink.href) {
            e.preventDefault();
            loadResults(pageLink.href);
        }
    });
});
</script>
@endpush
