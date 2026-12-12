@extends('layouts.app')
@section('title', 'Daftar Reservasi')
@section('heading', 'Daftar Reservasi')

@section('content')
@php
    $isStaff = auth()->user()->isPengelola();
    $inp = 'h-10 w-full rounded-xl border-slate-200 bg-slate-50/70 text-sm text-slate-800 placeholder:text-slate-400 transition focus:border-forest-600 focus:bg-white focus:ring-forest-600';
    $shortChannels = [
        'whatsapp' => ['WhatsApp', 'bg-emerald-50 text-emerald-800 ring-emerald-600/20'],
        'agoda' => ['Agoda', 'bg-indigo-50 text-indigo-800 ring-indigo-600/20'],
        'tiketcom' => ['Tiket.com', 'bg-sky-50 text-sky-800 ring-sky-600/20'],
        'traveloka' => ['Traveloka', 'bg-cyan-50 text-cyan-800 ring-cyan-600/20'],
        'walk_in' => ['Walk-in', 'bg-slate-100 text-slate-700 ring-slate-500/20'],
    ];
@endphp

<form id="reservation-filter-form" method="GET" action="{{ route('reservations.index') }}" data-no-loading="true" class="rounded-2xl bg-white p-4 sm:p-5 shadow-sm ring-1 ring-slate-200/80">
    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-12">
        <div class="relative sm:col-span-2 lg:col-span-4">
            <x-icon name="search" class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
            <input type="text" name="q" value="{{ request('q') }}" autocomplete="off" placeholder="Cari Kode / Nama / No. HP" class="{{ $inp }} pl-10 pr-9">
            <span id="search-spinner" class="pointer-events-none absolute right-3 top-1/2 hidden -translate-y-1/2">
                <svg class="h-4 w-4 animate-spin text-forest-700" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v3a5 5 0 00-5 5H4z"></path>
                </svg>
            </span>
        </div>
        <div class="lg:col-span-2">
            <select name="status" class="{{ $inp }}">
                <option value="">Semua status</option>
                @foreach (\App\Models\Reservation::STATUS_META as $key => [$label])
                    <option value="{{ $key }}" @selected(request('status') === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="lg:col-span-2">
            <select name="channel" class="{{ $inp }}">
                <option value="">Semua kanal</option>
                @foreach (\App\Models\Reservation::CHANNELS as $key => $label)
                    <option value="{{ $key }}" @selected(request('channel') === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="lg:col-span-2">
            <input type="date" name="from" value="{{ request('from') }}" title="Menginap setelah tanggal" aria-label="Dari tanggal" class="{{ $inp }}">
        </div>
        <div class="lg:col-span-2">
            <input type="date" name="to" value="{{ request('to') }}" title="Check-in sampai tanggal" aria-label="Sampai tanggal" class="{{ $inp }}">
        </div>
    </div>

    <div class="mt-3.5 flex flex-wrap items-center gap-2 border-t border-slate-100 pt-3.5">
        <button type="submit" class="inline-flex h-9 items-center gap-1.5 rounded-xl bg-brand-600 px-4 text-xs sm:text-sm font-bold text-white shadow-sm transition hover:bg-brand-700">
            <x-icon name="search" class="h-3.5 w-3.5" />
            <span>Filter</span>
        </button>
        <a id="reset-filter-btn" href="{{ route('reservations.index') }}" class="inline-flex h-9 items-center rounded-xl bg-slate-100 px-4 text-xs sm:text-sm font-semibold text-slate-600 transition hover:bg-slate-200">
            Reset
        </a>
        <a id="export-xlsx-link" data-base="{{ route('reservations.export.csv') }}" href="{{ route('reservations.export.csv', array_merge(request()->only(['q', 'status', 'channel', 'from', 'to']), ['format' => 'xlsx'])) }}" class="inline-flex h-9 items-center gap-1.5 rounded-xl bg-emerald-50 px-3.5 text-xs sm:text-sm font-semibold text-emerald-800 ring-1 ring-inset ring-emerald-600/25 transition hover:bg-emerald-100">
            <x-icon name="file-check" class="h-4 w-4 text-emerald-700" />
            <span>Ekspor Excel (.xlsx)</span>
        </a>
        <a id="export-csv-link" data-base="{{ route('reservations.export.csv') }}" href="{{ route('reservations.export.csv', request()->only(['q', 'status', 'channel', 'from', 'to'])) }}" class="inline-flex h-9 items-center gap-1.5 rounded-xl bg-white px-3.5 text-xs sm:text-sm font-semibold text-slate-700 ring-1 ring-inset ring-slate-200 transition hover:bg-slate-50">
            <x-icon name="clipboard-list" class="h-4 w-4 text-slate-500" />
            <span>CSV</span>
        </a>
        @if ($isStaff)
            <a href="{{ route('reservations.create') }}" class="ml-auto inline-flex h-9 items-center gap-1.5 rounded-xl bg-forest-800 px-4 text-xs sm:text-sm font-bold text-white shadow transition hover:bg-forest-900">
                <x-icon name="plus" class="h-4 w-4" />
                <span>Reservasi Baru</span>
            </a>
        @endif
    </div>
</form>

<div id="reservations-results" class="mt-5 w-full overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200/80 transition-opacity duration-150">
    <div class="w-full overflow-x-auto">
        <table class="min-w-full border-collapse text-left">
            <thead>
                <tr class="border-b border-slate-200/80 bg-slate-50/90 text-[11px] font-bold uppercase tracking-[0.06em] text-slate-500">
                    <th scope="col" class="py-3 pl-4 pr-3 sm:pl-5">Kode</th>
                    <th scope="col" class="px-3 py-3 min-w-[150px]">Tamu</th>
                    <th scope="col" class="px-3 py-3 min-w-[125px]">Kamar</th>
                    <th scope="col" class="px-3 py-3">Menginap</th>
                    <th scope="col" class="px-3 py-3">Status</th>
                    <th scope="col" class="px-3 py-3">Pembayaran</th>
                    <th scope="col" class="px-3 py-3">Kanal</th>
                    <th scope="col" class="py-3 pl-3 pr-4 text-right sm:pr-5"><span class="sr-only">Aksi</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 text-[13px] leading-5 text-slate-700">
                @forelse ($reservations as $r)
                    @php
                        $isTransit = $r->rental_type === 'transit' || $r->check_in->isSameDay($r->check_out);
                        [$chShort, $chClass] = $shortChannels[$r->channel] ?? [$r->channelLabel(), 'bg-slate-100 text-slate-700 ring-slate-500/20'];
                    @endphp
                    <tr class="group transition-colors hover:bg-slate-50/80">
                        <td class="whitespace-nowrap py-3.5 pl-4 pr-3 align-middle sm:pl-5">
                            <a href="{{ route('reservations.show', $r) }}" class="inline-block rounded-md bg-slate-100/90 px-2 py-1 font-mono text-xs font-semibold tracking-tight text-slate-800 ring-1 ring-inset ring-slate-200/80 transition group-hover:bg-white group-hover:text-forest-800 group-hover:ring-forest-300">
                                {{ $r->code }}
                            </a>
                        </td>

                        <td class="px-3 py-3.5 align-middle">
                            <a href="{{ route('reservations.show', $r) }}" class="block font-semibold text-slate-900 leading-snug transition hover:text-forest-800">
                                {{ $r->guest_name }}
                            </a>
                            @if ($r->guest_city)
                                <p class="mt-0.5 truncate text-xs text-slate-500">{{ $r->guest_city }}</p>
                            @endif
                        </td>

                        <td class="px-3 py-3.5 align-middle">
                            <div class="flex items-center gap-1.5">
                                <span class="inline-flex items-center rounded-md bg-brand-50 px-1.5 py-0.5 text-xs font-bold text-brand-800 ring-1 ring-inset ring-brand-600/20">
                                    {{ $r->room?->code ?? '—' }}
                                </span>
                            </div>
                            <p class="mt-1 text-xs font-medium text-slate-500 leading-snug">
                                {{ $r->room?->type?->name ?? 'Belum ditentukan' }}
                            </p>
                        </td>

                        <td class="whitespace-nowrap px-3 py-3.5 align-middle">
                            <div class="flex items-center gap-1.5">
                                <span class="font-semibold text-slate-900 tabular-nums">{{ $r->check_in->translatedFormat('d M Y') }}</span>
                                @if ($r->formattedCheckInTime())
                                    <span class="inline-flex items-center whitespace-nowrap rounded-md bg-sky-50 px-1.5 py-0.5 text-[11px] font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/20 tabular-nums">
                                        {{ $r->formattedCheckInTime() }}
                                    </span>
                                @endif
                            </div>
                            @if ($isTransit)
                                <p class="mt-0.5 text-xs font-semibold text-emerald-700">Transit (Day-Use)</p>
                            @else
                                <p class="mt-0.5 text-xs text-slate-500 tabular-nums">
                                    → {{ $r->check_out->translatedFormat('d M Y') }} <span class="text-slate-400">·</span> {{ $r->nights }} malam
                                </p>
                            @endif
                        </td>

                        <td class="whitespace-nowrap px-3 py-3.5 align-middle">
                            <span class="gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold ring-1 {{ $r->statusClasses() }}">
                                <span class="h-1.5 w-1.5 rounded-full bg-current opacity-75"></span>
                                {{ $r->statusLabel() }}
                            </span>
                        </td>

                        <td class="whitespace-nowrap px-3 py-3.5 align-middle">
                            <div class="flex items-center gap-1.5">
                                <span class="font-bold text-slate-900 tabular-nums">{{ rupiah($r->total_price) }}</span>
                                <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold ring-1 {{ $r->paymentStatusClasses() }}">
                                    {{ $r->paymentStatusLabel() }}
                                </span>
                            </div>
                            @if ($r->balance > 0)
                                <p class="mt-0.5 text-[11px] font-medium text-amber-700 tabular-nums">
                                    Sisa {{ rupiah($r->balance) }}
                                </p>
                            @else
                                <p class="mt-0.5 text-[11px] text-slate-400 tabular-nums">
                                    Terbayar {{ rupiah($r->paid_amount) }}
                                </p>
                            @endif
                        </td>

                        <td class="whitespace-nowrap px-3 py-3.5 align-middle">
                            <span title="{{ $r->channelLabel() }}" class="inline-flex items-center whitespace-nowrap rounded-md px-2 py-0.5 text-xs font-medium ring-1 ring-inset {{ $chClass }}">
                                {{ $chShort }}
                            </span>
                        </td>

                        <td class="whitespace-nowrap py-3.5 pl-3 pr-4 text-right align-middle sm:pr-5">
                            <a href="{{ route('reservations.show', $r) }}" class="inline-flex items-center gap-1 rounded-lg bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700 ring-1 ring-inset ring-slate-200 transition hover:bg-forest-50 hover:text-forest-800 hover:ring-forest-300">
                                <span>Detail</span>
                                <x-icon name="arrow-right" class="h-3.5 w-3.5 text-slate-400 transition group-hover:translate-x-0.5 group-hover:text-forest-700" />
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="px-6 py-14 text-center">
                            <div class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-400">
                                <x-icon name="clipboard-list" class="h-5 w-5" />
                            </div>
                            <p class="mt-3 text-sm font-semibold text-slate-700">Belum ada reservasi yang cocok</p>
                            <p class="mt-1 text-xs text-slate-400">Coba ubah kata kunci pencarian atau atur ulang filter tanggal & status.</p>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($reservations->hasPages())
        <div class="border-t border-slate-200/80 bg-slate-50/40 px-4 py-3 sm:px-5">
            {{ $reservations->links() }}
        </div>
    @endif
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('reservation-filter-form');
    const resultsBox = document.getElementById('reservations-results');
    const spinner = document.getElementById('search-spinner');
    const resetBtn = document.getElementById('reset-filter-btn');
    const csvLink = document.getElementById('export-csv-link');
    const xlsxLink = document.getElementById('export-xlsx-link');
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

    function syncCsvUrl(targetUrl) {
        const src = new URL(targetUrl, window.location.origin).searchParams;
        const baseParams = new URLSearchParams();
        ['q', 'status', 'channel', 'from', 'to'].forEach((k) => {
            if (src.get(k)) baseParams.set(k, src.get(k));
        });
        if (csvLink) {
            const qs = baseParams.toString();
            csvLink.href = csvLink.dataset.base + (qs ? '?' + qs : '');
        }
        if (xlsxLink) {
            const xlsxParams = new URLSearchParams(baseParams);
            xlsxParams.set('format', 'xlsx');
            xlsxLink.href = xlsxLink.dataset.base + '?' + xlsxParams.toString();
        }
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
            const next = doc.getElementById('reservations-results');
            if (next) {
                resultsBox.innerHTML = next.innerHTML;
                window.history.replaceState(null, '', targetUrl);
                syncCsvUrl(targetUrl);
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
