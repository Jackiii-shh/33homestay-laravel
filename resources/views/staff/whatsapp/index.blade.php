@extends('layouts.app')
@section('title', 'WhatsApp Inbox')
@section('heading', 'WhatsApp Inbox')

@section('content')
@php
    $card = 'rounded-2xl bg-white shadow-sm ring-1 ring-slate-200/80';
    $input = 'w-full rounded-xl border-slate-300 text-sm focus:border-brand-500 focus:ring-brand-500';
    $statusClasses = [
        'open' => 'bg-sky-50 text-sky-700 ring-sky-200',
        'pending' => 'bg-amber-50 text-amber-800 ring-amber-200',
        'closed' => 'bg-slate-100 text-slate-600 ring-slate-200',
    ];
    $statusLabels = [
        'open' => 'Terbuka',
        'pending' => 'Menunggu admin',
        'closed' => 'Ditutup',
    ];
    $maskWaId = static function (string $waId): string {
        $length = strlen($waId);
        if ($length <= 4) {
            return str_repeat('•', $length);
        }

        $masked = substr($waId, 0, 2).str_repeat('•', max(3, $length - 4)).substr($waId, -2);

        return ctype_digit($waId) ? '+'.$masked : $masked;
    };
@endphp

{{-- ============================================================ --}}
{{-- Panel WAHA — Koneksi WhatsApp via QR Code (self-hosted)      --}}
{{-- ============================================================ --}}
<section
    id="waha-panel"
    class="mb-5 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200/80 sm:p-5"
    data-waha-status-url="{{ route('staff.waha.status') }}"
    data-waha-connect-url="{{ route('staff.waha.connect') }}"
    data-waha-qr-url="{{ route('staff.waha.qr') }}"
    data-waha-disconnect-url="{{ route('staff.waha.disconnect') }}"
>
    {{-- Header --}}
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <h2 class="text-sm font-extrabold text-slate-900">Koneksi WhatsApp via QR Code</h2>
            <p class="mt-1 text-xs leading-relaxed text-slate-500">
                Hubungkan WhatsApp pribadi atau Business menggunakan WAHA (self-hosted) — seperti WhatsApp Web.
            </p>
        </div>
        <span
            id="waha-status-badge"
            class="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold text-slate-700"
        >Memeriksa…</span>
    </div>

    {{-- Info akun (tampil saat Connected) --}}
    <div id="waha-account-info" class="mt-3 hidden rounded-xl bg-emerald-50 px-4 py-3 text-xs text-emerald-800">
        <p class="font-bold">Terhubung</p>
        <p id="waha-account-name" class="mt-0.5"></p>
        <p id="waha-account-id" class="font-mono text-[11px] text-emerald-600"></p>
    </div>

    {{-- Area QR Code --}}
    <div id="waha-qr-area" class="mt-4 hidden">
        <div id="waha-qr-loading" class="flex items-center gap-2 text-xs text-slate-500">
            <svg class="h-4 w-4 animate-spin text-forest-700" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"></path>
            </svg>
            Mengambil QR Code…
        </div>
        <div id="waha-qr-container" class="hidden">
            <p class="mb-2 text-xs text-slate-600">
                Pindai QR Code ini menggunakan <strong>WhatsApp</strong> di HP →
                <strong>Perangkat Tertaut</strong> → <strong>Tautkan Perangkat</strong>.
            </p>
            <img
                id="waha-qr-image"
                src=""
                alt="QR Code WhatsApp"
                class="h-56 w-56 rounded-xl border border-slate-200 object-contain p-1 shadow-sm"
            >
            <p class="mt-2 text-[11px] text-slate-400">
                QR tetap ditampilkan sampai WAHA menerbitkan QR baru. Masa berlaku tidak disediakan oleh WAHA.
            </p>
        </div>
        <p id="waha-qr-error" class="hidden text-xs text-rose-700"></p>
    </div>

    {{-- Pesan status/error --}}
    <p
        id="waha-message"
        role="status"
        aria-live="polite"
        class="mt-3 hidden rounded-xl px-3 py-2 text-xs"
    ></p>
    <p
        id="waha-webhook-warning"
        role="status"
        aria-live="polite"
        class="mt-3 hidden rounded-xl bg-amber-50 px-3 py-2 text-xs text-amber-800"
    >QR dapat dipindai, tetapi pesan belum akan tersinkron ke Inbox sampai URL webhook HTTPS dan secret HMAC WAHA dikonfigurasi.</p>

    {{-- Tombol aksi --}}
    <div class="mt-4 flex flex-wrap gap-2">
        <button
            id="waha-connect-btn"
            type="button"
            class="rounded-xl bg-forest-800 px-4 py-2.5 text-xs font-bold text-white transition hover:bg-forest-900 disabled:cursor-not-allowed disabled:opacity-50"
        >Hubungkan WhatsApp</button>
        <button
            id="waha-disconnect-btn"
            type="button"
            class="hidden rounded-xl border border-rose-300 px-4 py-2.5 text-xs font-bold text-rose-700 transition hover:bg-rose-50"
        >Putuskan Koneksi</button>
        <button
            id="waha-refresh-btn"
            type="button"
            class="rounded-xl border border-slate-300 px-4 py-2.5 text-xs font-bold text-slate-700 transition hover:bg-slate-50"
        >Periksa Status</button>
    </div>
</section>
{{-- ============================================================ --}}
{{-- Akhir panel WAHA                                             --}}
{{-- ============================================================ --}}

<section
    id="whatsapp-ai-controls"
    class="mb-4 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200/80 sm:p-5"
    data-status-url="{{ route('staff.whatsapp.ai-status') }}"
>
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <h2 class="text-sm font-extrabold text-slate-900">AI WhatsApp Assistant</h2>
            <p class="mt-1 text-xs leading-relaxed text-slate-500">
                Status memakai FastAPI health check. Saat global ON, percakapan mode Admin tetap manual dan tidak dibalas AI.
            </p>
        </div>
        <span
            id="whatsapp-ai-service-status"
            class="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold text-slate-700"
            aria-live="polite"
        >Memeriksa AI Service…</span>
    </div>
    <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
        <p class="text-xs text-slate-600">
            AI Mode global:
            <strong>{{ $whatsappAiModeEnabled ? 'ON' : 'OFF' }}</strong>
            @if ($whatsappAiModeEnabled)
                · AI hanya membalas percakapan yang sedang berada di Mode AI.
            @else
                · Pesan tetap masuk ke Inbox tanpa balasan otomatis.
            @endif
        </p>
        <form id="whatsapp-ai-mode-form" method="POST" action="{{ $whatsappAiModeEnabled ? route('staff.whatsapp.ai-mode.disable') : route('staff.whatsapp.ai-mode') }}">
            @csrf
            <input type="hidden" name="enabled" value="{{ $whatsappAiModeEnabled ? '0' : '1' }}">
            <button
                type="submit"
                class="rounded-xl px-4 py-2.5 text-xs font-bold transition disabled:cursor-not-allowed disabled:opacity-50 {{ $whatsappAiModeEnabled ? 'border border-rose-300 text-rose-700 hover:bg-rose-50' : 'bg-forest-800 text-white hover:bg-forest-900' }}"
            >{{ $whatsappAiModeEnabled ? 'Matikan AI Mode' : 'Aktifkan AI Mode' }}</button>
        </form>
    </div>
    <p id="whatsapp-ai-mode-feedback" class="mt-2 hidden text-xs text-amber-800" role="status" aria-live="polite"></p>
</section>

<script>
(() => {
    const panel = document.getElementById('whatsapp-ai-controls');
    const badge = document.getElementById('whatsapp-ai-service-status');
    if (!panel || !badge) return;

    const pollIntervalMs = 60_000;
    const maxPollBackoffMs = 5 * 60_000;
    const maxSubmitBackoffMs = 60_000;
    let statusFailureCount = 0;
    let statusRequestInFlight = false;
    let statusTimer = null;

    const backoffDelay = (response, attempt, baseDelay, maxDelay) => {
        const retryAfter = response?.headers?.get('Retry-After');
        if (retryAfter) {
            const seconds = Number(retryAfter);
            const retryAt = Date.parse(retryAfter);
            const requestedDelay = Number.isFinite(seconds) ? seconds * 1000 : retryAt - Date.now();
            if (requestedDelay > 0) return Math.min(maxDelay, requestedDelay);
        }

        return Math.min(maxDelay, baseDelay * (2 ** Math.min(attempt - 1, 8)));
    };

    const setBadge = (text, tone) => {
        const colors = {
            green: 'bg-emerald-50 text-emerald-800',
            amber: 'bg-amber-50 text-amber-800',
            red: 'bg-rose-50 text-rose-800',
        };
        badge.textContent = text;
        badge.className = `rounded-full px-3 py-1 text-xs font-bold ${colors[tone] || colors.red}`;
    };

    const scheduleStatusCheck = (delay) => {
        if (statusTimer) window.clearTimeout(statusTimer);
        statusTimer = window.setTimeout(checkStatus, delay);
    };

    const checkStatus = async () => {
        if (statusRequestInFlight) return;
        statusRequestInFlight = true;
        let response = null;

        try {
            response = await fetch(panel.dataset.statusUrl, {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' },
            });

            if (response.status === 429) {
                statusFailureCount += 1;
                setBadge('AI Service dibatasi sementara', 'amber');
                scheduleStatusCheck(backoffDelay(response, statusFailureCount, pollIntervalMs, maxPollBackoffMs));
                return;
            }
            if (!response.ok) throw new Error('Status tidak tersedia.');

            const data = await response.json();
            statusFailureCount = 0;
            setBadge(
                data.connected ? 'AI Service Connected' : 'AI Service Disconnected',
                data.connected ? 'green' : 'red'
            );
            scheduleStatusCheck(pollIntervalMs);
        } catch {
            statusFailureCount += 1;
            setBadge('Status AI tidak tersedia', 'red');
            scheduleStatusCheck(backoffDelay(response, statusFailureCount, pollIntervalMs, maxPollBackoffMs));
        } finally {
            statusRequestInFlight = false;
        }
    };

    const modeForm = document.getElementById('whatsapp-ai-mode-form');
    const modeButton = modeForm?.querySelector('button[type="submit"]');
    const modeFeedback = document.getElementById('whatsapp-ai-mode-feedback');

    if (modeForm && modeButton && modeFeedback) {
        const buttonLabel = modeButton.textContent.trim();
        let modeSubmitInFlight = false;
        let modeRateLimitCount = 0;
        let modeRetryTimer = null;

        modeForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (modeSubmitInFlight || modeButton.disabled) return;

            modeSubmitInFlight = true;
            modeButton.disabled = true;
            modeButton.textContent = 'Memproses…';
            modeFeedback.classList.add('hidden');

            try {
                const response = await fetch(modeForm.action, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json' },
                    body: new FormData(modeForm),
                });

                if (response.status === 429) {
                    modeSubmitInFlight = false;
                    modeRateLimitCount += 1;
                    const delay = backoffDelay(response, modeRateLimitCount, 1_000, maxSubmitBackoffMs);
                    const seconds = Math.ceil(delay / 1000);
                    modeButton.textContent = 'Menunggu batas permintaan';
                    modeFeedback.textContent = `Terlalu banyak permintaan. Coba lagi dalam ${seconds} detik.`;
                    modeFeedback.classList.remove('hidden');
                    modeRetryTimer = window.setTimeout(() => {
                        modeButton.disabled = false;
                        modeButton.textContent = buttonLabel;
                        modeFeedback.classList.add('hidden');
                    }, delay);
                    return;
                }

                const data = await response.json().catch(() => ({}));
                if (!response.ok) {
                    modeSubmitInFlight = false;
                    modeButton.disabled = false;
                    modeButton.textContent = buttonLabel;
                    modeFeedback.textContent = data.message || 'AI Mode gagal diperbarui.';
                    modeFeedback.classList.remove('hidden');
                    return;
                }

                window.location.reload();
            } catch {
                modeSubmitInFlight = false;
                if (modeRetryTimer) window.clearTimeout(modeRetryTimer);
                modeButton.disabled = false;
                modeButton.textContent = buttonLabel;
                modeFeedback.textContent = 'Permintaan gagal. Periksa koneksi lalu coba lagi.';
                modeFeedback.classList.remove('hidden');
            }
        });
    }

    void checkStatus();
})();
</script>

<div
    class="mb-4 flex flex-wrap items-end justify-between gap-3"
    data-whatsapp-inbox-poll
    data-whatsapp-unread-url="{{ route('staff.whatsapp.unread') }}"
    data-whatsapp-latest-message-id="{{ $latestMessageId }}"
>
    <div>
        <p class="text-sm text-slate-500">Percakapan pelanggan WhatsApp tersimpan</p>
        <p class="mt-1 text-xs text-slate-400">
            {{ $conversations->total() }} percakapan
            <span class="mx-1">·</span>
            <span data-whatsapp-total-unread>{{ $unreadTotal }} pesan belum dibaca</span>
        </p>
        <p data-whatsapp-poll-error role="status" aria-live="polite" class="mt-1 hidden text-xs text-rose-700">
            Pembaruan Inbox gagal. Periksa koneksi lalu coba lagi.
        </p>
        <p data-whatsapp-new-message role="status" aria-live="polite" class="mt-1 hidden text-xs text-amber-800">
            Pesan baru tersedia. Inbox akan diperbarui setelah draf yang sedang ditulis dikosongkan.
        </p>
    </div>
    <div class="flex flex-wrap gap-2 text-xs">
        <span class="inline-flex items-center gap-1.5 rounded-full bg-forest-50 px-3 py-1.5 font-semibold text-forest-800 ring-1 ring-forest-100">
            <x-icon name="bot" class="h-3.5 w-3.5" /> Mode AI
        </span>
        <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-50 px-3 py-1.5 font-semibold text-amber-800 ring-1 ring-amber-100">
            <x-icon name="user" class="h-3.5 w-3.5" /> Mode Admin
        </span>
    </div>
</div>

<div class="{{ $card }} grid min-h-[68vh] overflow-hidden lg:grid-cols-[minmax(300px,370px)_minmax(0,1fr)]">
    <aside class="{{ $selectedConversation ? 'hidden lg:flex' : 'flex' }} min-h-0 flex-col border-b border-slate-200 lg:border-b-0 lg:border-r">
        <form method="GET" action="{{ route('staff.whatsapp.index') }}" class="space-y-2.5 border-b border-slate-100 p-3 sm:p-4">
            <label class="sr-only" for="whatsapp-search">Cari pelanggan atau nomor WhatsApp</label>
            <div class="relative">
                <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <input id="whatsapp-search" type="search" name="q" value="{{ $filters['q'] ?? '' }}"
                    placeholder="Cari nama atau nomor" class="{{ $input }} pl-9">
            </div>
            <div class="grid grid-cols-2 gap-2">
                <label>
                    <span class="sr-only">Filter status</span>
                    <select name="status" class="{{ $input }}">
                        <option value="">Semua status</option>
                        @foreach ($statusLabels as $key => $label)
                            <option value="{{ $key }}" @selected(($filters['status'] ?? '') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label>
                    <span class="sr-only">Filter mode</span>
                    <select name="mode" class="{{ $input }}">
                        <option value="">Semua mode</option>
                        <option value="ai" @selected(($filters['mode'] ?? '') === 'ai')>AI</option>
                        <option value="human" @selected(($filters['mode'] ?? '') === 'human')>Admin</option>
                    </select>
                </label>
            </div>
            <div class="flex gap-2">
                <button class="flex-1 rounded-xl bg-forest-800 px-3 py-2 text-xs font-bold text-white transition hover:bg-forest-900">Terapkan filter</button>
                <a href="{{ route('staff.whatsapp.index') }}" class="rounded-xl bg-slate-100 px-3 py-2 text-xs font-semibold text-slate-600 transition hover:bg-slate-200">Reset</a>
            </div>
        </form>

        <div class="min-h-0 flex-1 divide-y divide-slate-100 overflow-y-auto">
            @forelse ($conversations as $conversation)
                @php
                    $active = $selectedConversation?->id === $conversation->id;
                    $lastMessage = $conversation->latestMessage;
                    $preview = $lastMessage?->message_body
                        ?: ($lastMessage ? 'Pesan '.($lastMessage->message_type === 'other' ? 'lainnya' : $lastMessage->message_type) : 'Belum ada pesan');
                @endphp
                <a href="{{ route('staff.whatsapp.show', ['conversation' => $conversation->id] + request()->query()) }}"
                    class="block border-l-4 px-3 py-3.5 transition hover:bg-forest-50/60 sm:px-4 {{ $active ? 'border-forest-700 bg-forest-50' : 'border-transparent' }}">
                    <div class="flex items-start gap-3">
                        <div class="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-forest-100 text-sm font-extrabold text-forest-800">
                            {{ mb_substr($conversation->customer_name ?: 'P', 0, 1) }}
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-start justify-between gap-2">
                                <p class="truncate text-sm font-bold text-slate-900">{{ $conversation->customer_name ?: 'Pelanggan WhatsApp' }}</p>
                                <span class="shrink-0 text-[10px] text-slate-400">
                                    {{ $conversation->last_message_at?->diffForHumans() ?? '—' }}
                                </span>
                            </div>
                            <p class="mt-0.5 text-[11px] text-slate-500">{{ $maskWaId($conversation->wa_id ?? $conversation->user_id ?? '') }}</p>
                            <p class="mt-1 truncate text-xs text-slate-600">{{ $preview }}</p>
                            <div class="mt-2 flex flex-wrap items-center gap-1.5">
                                <span
                                    data-whatsapp-conversation-unread="{{ $conversation->id }}"
                                    class="rounded-full bg-rose-600 px-2 py-0.5 text-[10px] font-extrabold text-white {{ $conversation->unread_count > 0 ? '' : 'hidden' }}"
                                >{{ $conversation->unread_count }} belum dibaca</span>
                                <span class="rounded-full px-2 py-0.5 text-[10px] font-bold ring-1 {{ $statusClasses[$conversation->status] ?? 'bg-slate-100 text-slate-600 ring-slate-200' }}">
                                    {{ $statusLabels[$conversation->status] ?? $conversation->status }}
                                </span>
                                <span class="rounded-full px-2 py-0.5 text-[10px] font-bold {{ $conversation->handling_mode === 'human' ? 'bg-amber-50 text-amber-800' : 'bg-forest-50 text-forest-800' }}">
                                    {{ $conversation->handling_mode === 'human' ? 'Admin' : 'AI' }}
                                </span>
                                @if ($conversation->assignedUser)
                                    <span class="max-w-[120px] truncate text-[10px] text-slate-400">{{ $conversation->assignedUser->name }}</span>
                                @endif
                            </div>
                        </div>
                    </div>
                </a>
            @empty
                <div class="px-5 py-12 text-center">
                    <x-icon name="message-circle" class="mx-auto h-8 w-8 text-slate-300" />
                    <p class="mt-3 text-sm font-semibold text-slate-600">Belum ada percakapan</p>
                    <p class="mt-1 text-xs text-slate-400">Coba ubah pencarian atau filter Anda.</p>
                </div>
            @endforelse
        </div>

        @if ($conversations->hasPages())
            <div class="border-t border-slate-100 px-3 py-2">
                {{ $conversations->onEachSide(0)->links() }}
            </div>
        @endif
    </aside>

    <section class="{{ $selectedConversation ? 'flex' : 'hidden lg:flex' }} min-h-[68vh] min-w-0 flex-col bg-warm-50/60">
        @if ($selectedConversation)
            <header class="flex items-center gap-3 border-b border-slate-200 bg-white px-3 py-3 sm:px-5">
                <a href="{{ route('staff.whatsapp.index', request()->query()) }}"
                    class="grid h-9 w-9 shrink-0 place-items-center rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50 lg:hidden"
                    aria-label="Kembali ke daftar percakapan">
                    <x-icon name="arrow-left" class="h-4 w-4" />
                </a>
                <div class="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-forest-100 font-extrabold text-forest-800">
                    {{ mb_substr($selectedConversation->customer_name ?: 'P', 0, 1) }}
                </div>
                <div class="min-w-0 flex-1">
                    <h2 class="truncate text-sm font-extrabold text-slate-900">{{ $selectedConversation->customer_name ?: 'Pelanggan WhatsApp' }}</h2>
                    <p class="text-xs text-slate-500">{{ $maskWaId($selectedConversation->wa_id ?? $selectedConversation->user_id ?? '') }}</p>
                </div>
                <div class="hidden text-right sm:block">
                    <span class="inline-flex rounded-full px-2.5 py-1 text-[11px] font-bold ring-1 {{ $statusClasses[$selectedConversation->status] ?? 'bg-slate-100 text-slate-600 ring-slate-200' }}">
                        {{ $statusLabels[$selectedConversation->status] ?? $selectedConversation->status }}
                    </span>
                    <p class="mt-1 text-[11px] text-slate-500">
                        {{ $selectedConversation->handling_mode === 'human' ? 'Mode Admin' : 'Mode AI' }}
                        · {{ $selectedConversation->assignedUser?->name ?? 'Belum ditugaskan' }}
                    </p>
                </div>
            </header>

            @if ($selectedConversation->status !== \App\Models\Conversation::STATUS_CLOSED)
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 bg-white px-3 py-2.5 sm:px-5">
                    <p class="text-xs text-slate-500">
                        @if (!$whatsappAiModeEnabled)
                            AI Mode global OFF. Pesan tetap tersimpan; balasan otomatis tidak dikirim.
                        @else
                            {{ $selectedConversation->handling_mode === 'human' ? 'Admin sedang menangani percakapan.' : 'AI sedang menangani percakapan.' }}
                        @endif
                    </p>
                    @if ($selectedConversation->handling_mode === 'human')
                        <form method="POST" action="{{ route('staff.whatsapp.return-to-ai', $selectedConversation) }}"
                            onsubmit="return confirm('Kembalikan percakapan ini ke mode AI?')">
                            @csrf
                            <button class="rounded-lg border border-forest-200 px-3 py-2 text-xs font-bold text-forest-800 transition hover:bg-forest-50">
                                Kembalikan ke AI
                            </button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('staff.whatsapp.takeover', $selectedConversation) }}"
                            onsubmit="return confirm('Ambil alih percakapan ini? AI otomatis akan berhenti merespons.')">
                            @csrf
                            <button class="rounded-lg bg-forest-800 px-3 py-2 text-xs font-bold text-white transition hover:bg-forest-900">
                                Ambil alih percakapan
                            </button>
                        </form>
                    @endif
                </div>
            @endif

            <div class="border-b border-slate-200 bg-white px-4 py-2 text-[11px] text-slate-500 sm:hidden">
                {{ $selectedConversation->handling_mode === 'human' ? 'Mode Admin' : 'Mode AI' }}
                · {{ $selectedConversation->assignedUser?->name ?? 'Belum ditugaskan' }}
                · {{ $statusLabels[$selectedConversation->status] ?? $selectedConversation->status }}
            </div>

            @if ($lastModeActivity)
                <div class="border-b border-slate-200 bg-forest-50/60 px-3 py-2 text-[11px] text-slate-600 sm:px-5">
                    <p>
                        Perubahan mode terakhir oleh
                        <span class="font-semibold">
                            {{ $lastModeActivity->action === 'whatsapp_auto_handover' ? 'AI (otomatis)' : ($lastModeActivity->user?->name ?? 'Pengelola') }}
                        </span>
                        · {{ $lastModeActivity->created_at?->translatedFormat('d M Y, H:i') }}
                    </p>
                    @if ($selectedConversation->handling_mode === 'ai' && $lastHumanAssignee)
                        <p class="mt-0.5">Pengelola terakhir: {{ $lastHumanAssignee->name }}</p>
                    @endif
                </div>
            @endif

            <div data-whatsapp-message-list class="flex-1 space-y-3 overflow-y-auto px-3 py-4 sm:px-6 sm:py-6">
                @forelse ($selectedConversation->messages as $message)
                    @php
                        $outgoing = $message->direction === \App\Models\Message::DIRECTION_OUTGOING;
                        $failed = $outgoing && $message->status === 'failed';
                        $deliveryError = $message->metadata['delivery_error'] ?? null;
                        $canRetryWahaMessage = $outgoing
                            && $message->sender_type === \App\Models\Message::SENDER_ADMIN
                            && ($message->metadata['provider'] ?? null) === 'waha'
                            && $message->status === \App\Models\Message::STATUS_FAILED
                            && $message->whatsapp_message_id === null
                            && ($deliveryError['safe_to_retry'] ?? false) === true
                            && (int) ($message->metadata['retry_count'] ?? 0) < 3
                            && $selectedConversation->status !== \App\Models\Conversation::STATUS_CLOSED
                            && $selectedConversation->handling_mode === \App\Models\Conversation::HANDLING_HUMAN;
                        $bubble = $failed
                            ? 'bg-rose-50 text-rose-950 rounded-br-md ring-1 ring-rose-200'
                            : match ($message->sender_type) {
                                \App\Models\Message::SENDER_AI => 'bg-forest-800 text-white rounded-br-md',
                                \App\Models\Message::SENDER_ADMIN => 'bg-sky-700 text-white rounded-br-md',
                                default => 'bg-white text-slate-800 rounded-bl-md ring-1 ring-slate-200',
                            };
                        $senderTone = $failed ? 'text-rose-700' : ($outgoing ? 'text-white/70' : 'text-slate-400');
                        $senderLabel = match ($message->sender_type) {
                            \App\Models\Message::SENDER_AI => 'AI',
                            \App\Models\Message::SENDER_ADMIN => 'Admin',
                            default => 'Pelanggan',
                        };
                        $messageTypeLabels = [
                            'image' => 'Gambar',
                            'document' => 'Dokumen',
                            'audio' => 'Audio',
                            'video' => 'Video',
                            'other' => 'Media lainnya',
                        ];
                        $deliveryLabels = [
                            'received' => 'Diterima',
                            'queued' => 'Dalam antrean',
                            'sending' => 'Mengirim',
                            'sent' => 'Terkirim ke WhatsApp',
                            'delivered' => 'Diterima perangkat',
                            'read' => 'Dibaca',
                            'failed' => 'Gagal',
                        ];
                        $messageTime = $message->sent_at ?? $message->created_at;
                    @endphp
                    <div class="flex {{ $outgoing ? 'justify-end' : 'justify-start' }}">
                        <article class="max-w-[88%] rounded-2xl px-3.5 py-2.5 shadow-sm sm:max-w-[75%] {{ $bubble }}">
                            <p class="mb-1 text-[10px] font-bold {{ $senderTone }}">{{ $senderLabel }}</p>
                            @if ($message->message_type !== 'text')
                                <div class="mb-1.5 flex items-center gap-1.5 text-xs font-bold {{ $outgoing ? 'text-white' : 'text-slate-700' }}">
                                    <x-icon name="file-check" class="h-3.5 w-3.5" />
                                    <span>{{ $messageTypeLabels[$message->message_type] ?? 'Media' }}</span>
                                </div>
                                <p class="text-xs italic {{ $failed ? 'text-rose-700' : ($outgoing ? 'text-white/70' : 'text-slate-400') }}">Isi media tidak ditampilkan dan belum dianalisis.</p>
                                @if ($message->message_body)
                                    <p class="mt-1 whitespace-pre-wrap break-words text-sm leading-relaxed">{{ $message->message_body }}</p>
                                @endif
                            @elseif ($message->message_body)
                                <p class="whitespace-pre-wrap break-words text-sm leading-relaxed">{{ $message->message_body }}</p>
                            @else
                                <p class="text-sm italic {{ $outgoing ? 'text-white/80' : 'text-slate-500' }}">
                                    Pesan teks kosong.
                                </p>
                            @endif
                            <div class="mt-1.5 flex flex-wrap items-center justify-end gap-x-2 text-[10px] {{ $failed ? 'text-rose-700' : ($outgoing ? 'text-white/60' : 'text-slate-400') }}">
                                <time>{{ $messageTime?->translatedFormat('d M Y, H:i') }}</time>
                                @if ($outgoing)
                                    <span class="{{ $message->status === 'failed' ? 'font-extrabold' : '' }}">
                                        {{ $message->status === 'failed' ? 'Pengiriman gagal' : ($deliveryLabels[$message->status] ?? $message->status) }}
                                    </span>
                                @endif
                            </div>
                            @if ($outgoing && ($message->metadata['provider'] ?? null) === 'waha' && is_array($deliveryError))
                                <div class="mt-2 border-t border-current/15 pt-2 text-xs {{ $failed ? 'text-rose-800' : ($outgoing ? 'text-white/80' : 'text-slate-600') }}">
                                    <p>{{ $deliveryError['title'] ?? 'Status pengiriman WAHA belum dapat dipastikan.' }}</p>
                                    @if (!empty($deliveryError['response_reason']))
                                        <p class="mt-1 break-words">{{ $deliveryError['response_reason'] }}</p>
                                    @endif
                                    @if (($deliveryError['delivery_unknown'] ?? false) === true)
                                        <p class="mt-1 font-semibold">Jangan kirim ulang sebelum memeriksa WhatsApp; status penerimaan belum pasti.</p>
                                    @endif
                                    @if ($canRetryWahaMessage)
                                        <form method="POST" action="{{ route('staff.whatsapp.reply.retry', [$selectedConversation, $message]) }}" class="mt-2">
                                            @csrf
                                            <button type="submit" class="rounded-lg border border-rose-300 bg-white px-3 py-1.5 font-bold text-rose-700 transition hover:bg-rose-100">
                                                Kirim ulang pesan
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            @endif
                        </article>
                    </div>
                @empty
                    <div class="grid h-full min-h-48 place-items-center text-center">
                        <div>
                            <x-icon name="message-circle" class="mx-auto h-9 w-9 text-slate-300" />
                            <p class="mt-3 text-sm font-semibold text-slate-500">Belum ada pesan di percakapan ini.</p>
                        </div>
                    </div>
                @endforelse
            </div>

            <div class="border-t border-slate-200 bg-white px-3 py-3 sm:px-5">
                @if ($selectedConversation->status === \App\Models\Conversation::STATUS_CLOSED)
                    <p class="text-center text-xs text-slate-500">Percakapan ini sudah ditutup.</p>
                @elseif ($selectedConversation->handling_mode !== 'human')
                    <p class="text-center text-xs text-slate-500">Ambil alih percakapan untuk mengirim balasan manual.</p>
                @elseif (!$canSendManualReply)
                    <p class="text-center text-xs leading-relaxed text-amber-800">
                        Jendela balasan bebas 24 jam telah berakhir{{ $customerWindowExpiresAt ? ' pada '.$customerWindowExpiresAt->translatedFormat('d M Y, H:i') : '' }}.
                        Template WhatsApp resmi belum dikonfigurasi, jadi pesan tidak dapat dikirim.
                    </p>
                @else
                    <form method="POST" action="{{ route('staff.whatsapp.reply', $selectedConversation) }}" class="space-y-2"
                        onsubmit="const button = this.querySelector('button[type=submit]'); if (button.disabled) return false; button.disabled = true;">
                        @csrf
                        <input type="hidden" name="client_request_id" value="{{ $replyRequestId }}">
                        <label class="sr-only" for="whatsapp-manual-reply">Tulis balasan WhatsApp</label>
                        <textarea
                            id="whatsapp-manual-reply"
                            name="message"
                            rows="3"
                            maxlength="4096"
                            required
                            placeholder="Tulis balasan..."
                            class="{{ $input }} resize-y"
                        >{{ old('message') }}</textarea>
                        @error('message')
                            <p class="text-xs text-rose-700">{{ $message }}</p>
                        @enderror
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p class="text-[11px] text-slate-400">
                                @if ($replyProvider === 'waha')
                                    Pesan akan dikirim melalui WAHA.
                                @else
                                    Balasan bebas tersedia sampai {{ $customerWindowExpiresAt?->translatedFormat('d M Y, H:i') }}.
                                @endif
                            </p>
                            <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-forest-800 px-4 py-2.5 text-xs font-bold text-white transition hover:bg-forest-900">
                                <x-icon name="send" class="h-4 w-4" />
                                Kirim balasan
                            </button>
                        </div>
                    </form>
                @endif
            </div>
        @else
            <div class="grid flex-1 place-items-center px-6 py-12 text-center">
                <div class="max-w-sm">
                    <div class="mx-auto grid h-16 w-16 place-items-center rounded-2xl bg-forest-50 text-forest-700 ring-1 ring-forest-100">
                        <x-icon name="whatsapp" class="h-8 w-8" />
                    </div>
                    <h2 class="mt-4 text-base font-extrabold text-slate-800">Pilih percakapan</h2>
                    <p class="mt-1 text-sm leading-relaxed text-slate-500">Pilih pelanggan dari daftar untuk melihat riwayat percakapan WhatsApp.</p>
                </div>
            </div>
        @endif
    </section>
</div>
@endsection

@push('scripts')
<script>
// ============================================================
// WAHA QR Code — session management (self-hosted)
// API key tidak pernah dikirim ke browser.
// ============================================================
(() => {
    const panel       = document.getElementById('waha-panel');
    if (!panel) return;

    const csrf        = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
    const statusUrl   = panel.dataset.wahaStatusUrl;
    const connectUrl  = panel.dataset.wahaConnectUrl;
    const qrUrl       = panel.dataset.wahaQrUrl;
    const disconnectUrl = panel.dataset.wahaDisconnectUrl;

    const badge       = document.getElementById('waha-status-badge');
    const accountInfo = document.getElementById('waha-account-info');
    const accountName = document.getElementById('waha-account-name');
    const accountId   = document.getElementById('waha-account-id');
    const qrArea      = document.getElementById('waha-qr-area');
    const qrLoading   = document.getElementById('waha-qr-loading');
    const qrContainer = document.getElementById('waha-qr-container');
    const qrImage     = document.getElementById('waha-qr-image');
    const qrError     = document.getElementById('waha-qr-error');
    const msgEl       = document.getElementById('waha-message');
    const webhookWarning = document.getElementById('waha-webhook-warning');
    const connectBtn  = document.getElementById('waha-connect-btn');
    const disconnectBtn = document.getElementById('waha-disconnect-btn');
    const refreshBtn  = document.getElementById('waha-refresh-btn');

    let statusPollInterval = null;
    let startingSince = null;
    let lastSessionStatus = null;
    let lastQrRevision = null;
    let lastQrRequestKey = null;
    let currentQrContent = null;
    let qrFetchInFlight = false;
    let queuedQrRevision = null;

    // ----------------------------------------------------------------
    // UI helpers
    // ----------------------------------------------------------------
    const setBadge = (text, color) => {
        const cls = {
            green  : 'bg-emerald-50 text-emerald-800',
            red    : 'bg-rose-50 text-rose-800',
            amber  : 'bg-amber-50 text-amber-800',
            slate  : 'bg-slate-100 text-slate-700',
        };
        badge.textContent = text;
        badge.className = `rounded-full px-3 py-1 text-xs font-bold ${cls[color] ?? cls.slate}`;
    };

    const showMsg = (text, isError = false) => {
        msgEl.textContent = text;
        msgEl.className = `mt-3 rounded-xl px-3 py-2 text-xs ${isError ? 'bg-rose-50 text-rose-800' : 'bg-slate-50 text-slate-700'}`;
        msgEl.classList.remove('hidden');
    };
    const hideMsg = () => msgEl.classList.add('hidden');

    const clearQr = () => {
        currentQrContent = null;
        lastQrRevision = null;
        lastQrRequestKey = null;
        queuedQrRevision = null;
        qrImage.removeAttribute('src');
        qrContainer.classList.add('hidden');
        qrLoading.classList.remove('hidden');
        qrError.classList.add('hidden');
    };

    const setConnected = (me) => {
        setBadge('Terhubung', 'green');
        accountInfo.classList.remove('hidden');
        const name = me?.pushName ?? '';
        const id   = me?.id ?? '';
        accountName.textContent = name ? `Nama: ${name}` : '';
        accountId.textContent   = id   ? `ID: ${id}`   : '';
        qrArea.classList.add('hidden');
        clearQr();
        connectBtn.classList.add('hidden');
        disconnectBtn.classList.remove('hidden');
        disconnectBtn.textContent = 'Putuskan Koneksi';
        disconnectBtn.disabled = false;
        startingSince = null;
        hideMsg();
    };

    const setDisconnected = (statusText = 'Tidak Terhubung', isError = false) => {
        setBadge(statusText, isError ? 'red' : 'slate');
        accountInfo.classList.add('hidden');
        qrArea.classList.add('hidden');
        clearQr();
        connectBtn.classList.remove('hidden');
        connectBtn.disabled = false;
        disconnectBtn.classList.add('hidden');
        disconnectBtn.textContent = 'Putuskan Koneksi';
        startingSince = null;
    };

    const setScanning = () => {
        setBadge('Menunggu Scan QR', 'amber');
        accountInfo.classList.add('hidden');
        qrArea.classList.remove('hidden');
        const hasQr = currentQrContent !== null;
        qrLoading.classList.toggle('hidden', hasQr);
        qrContainer.classList.toggle('hidden', !hasQr);
        if (hasQr) qrError.classList.add('hidden');
        connectBtn.classList.add('hidden');
        disconnectBtn.classList.remove('hidden');
        disconnectBtn.textContent = 'Batalkan';
        startingSince = null;
    };

    const setStarting = () => {
        setBadge('Memulai…', 'amber');
        accountInfo.classList.add('hidden');
        qrArea.classList.remove('hidden');
        clearQr();
        qrLoading.classList.remove('hidden');
        qrContainer.classList.add('hidden');
        connectBtn.disabled = true;
        connectBtn.classList.remove('hidden');
        disconnectBtn.classList.remove('hidden');
        disconnectBtn.textContent = 'Batalkan';
    };

    // ----------------------------------------------------------------
    // Fetch helpers (semua request ke Laravel backend)
    // ----------------------------------------------------------------
    const apiFetch = async (url, method = 'GET') => {
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 20_000);
        const opts = {
            method,
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            signal: controller.signal,
        };
        try {
            const res = await fetch(url, opts);
            const data = await res.json().catch(() => ({}));
            if (!res.ok) {
                throw new Error(data.message || `HTTP ${res.status}`);
            }
            return data;
        } catch (e) {
            if (e.name === 'AbortError') {
                throw new Error('Permintaan ke WAHA timeout. Periksa koneksi lalu coba lagi.');
            }
            throw e;
        } finally {
            clearTimeout(timeout);
        }
    };

    const fetchQr = async (revisionKey) => {
        if (qrFetchInFlight) {
            queuedQrRevision = revisionKey;
            return;
        }

        qrFetchInFlight = true;
        try {
            const data = await apiFetch(qrUrl);

            if (data.connected) {
                setConnected(data.me);
                return;
            }

            if (typeof data.qr_revision === 'string' && data.qr_revision !== '') {
                lastQrRevision = data.qr_revision;
            }

            if (data.qr) {
                if (currentQrContent !== data.qr) {
                    currentQrContent = data.qr;
                    qrImage.src = data.qr;
                }
                qrLoading.classList.add('hidden');
                qrContainer.classList.remove('hidden');
                qrError.classList.add('hidden');
                hideMsg();
            } else {
                if (currentQrContent === null) {
                    qrLoading.classList.add('hidden');
                    qrContainer.classList.add('hidden');
                }
                if (data.message) {
                    qrError.textContent = data.message;
                    qrError.classList.remove('hidden');
                } else {
                    qrError.classList.add('hidden');
                }
            }
        } catch (e) {
            qrLoading.classList.add('hidden');
            qrError.textContent = e.message || 'Gagal mengambil QR Code.';
            qrError.classList.remove('hidden');
            showMsg(qrError.textContent, true);
        } finally {
            qrFetchInFlight = false;
            if (queuedQrRevision !== null) {
                const nextRevision = queuedQrRevision;
                queuedQrRevision = null;
                void fetchQr(nextRevision);
            }
        }
    };

    const requestQrForRevision = (revision) => {
        const requestKey = typeof revision === 'string' && revision !== '' ? revision : 'initial';
        if (requestKey === lastQrRequestKey) return;

        lastQrRequestKey = requestKey;
        void fetchQr(requestKey);
    };

    // ----------------------------------------------------------------
    // Status tetap dipantau saat terhubung agar koneksi terputus terdeteksi.
    // ----------------------------------------------------------------
    const checkStatus = async () => {
        try {
            const data = await apiFetch(statusUrl);
            applyStatus(data);
        } catch (e) {
            setBadge('Error', 'red');
            showMsg('Gagal memperbarui status WAHA: ' + (e.message || 'Koneksi gagal.'), true);
        }
    };

    const startStatusPolling = () => {
        if (statusPollInterval) return;
        statusPollInterval = setInterval(checkStatus, 5_000);
    };

    const stopStatusPolling = () => {
        if (statusPollInterval) { clearInterval(statusPollInterval); statusPollInterval = null; }
    };

    // ----------------------------------------------------------------
    // Terapkan respons status ke UI
    // ----------------------------------------------------------------
    const applyStatus = (data) => {
        const st = data.status ?? 'UNKNOWN';
        webhookWarning.classList.toggle('hidden', data.webhook_configured !== false);

        if (data.connected || st === 'WORKING') {
            lastSessionStatus = st;
            setConnected(data.me);
            return;
        }

        if (st === 'SCAN_QR_CODE') {
            setScanning();
            const qrRevision = typeof data.qr_revision === 'string' && data.qr_revision !== ''
                ? data.qr_revision
                : null;
            const revisionChanged = qrRevision !== null && qrRevision !== lastQrRevision;

            if (lastSessionStatus !== st || revisionChanged) {
                requestQrForRevision(qrRevision);
            }

            if (qrRevision !== null) lastQrRevision = qrRevision;
            lastSessionStatus = st;
            return;
        }

        if (st === 'STARTING') {
            if (startingSince === null) startingSince = Date.now();
            if (Date.now() - startingSince >= 60_000) {
                lastSessionStatus = st;
                setDisconnected('Timeout', true);
                showMsg('Session terlalu lama memulai. Periksa WAHA lalu coba hubungkan kembali.', true);
                stopStatusPolling();
                return;
            }
            setStarting();
            lastSessionStatus = st;
            return;
        }

        const labels = {
            NOT_FOUND : 'Belum Dibuat',
            STOPPED   : 'Berhenti',
            FAILED    : 'Terputus',
            PASSKEY_REQUIRED : 'Perlu Passkey',
            PASSKEY_CONFIRMATION_REQUIRED : 'Konfirmasi Passkey',
        };
        const isError = st === 'FAILED' || st === 'UNKNOWN';
        setDisconnected(labels[st] ?? 'Tidak Terhubung', isError);
        lastSessionStatus = st;
        if (st === 'FAILED') {
            showMsg('Session WAHA gagal atau terputus. Klik Hubungkan untuk mencoba kembali.', true);
        } else if (st === 'PASSKEY_REQUIRED' || st === 'PASSKEY_CONFIRMATION_REQUIRED') {
            showMsg('WhatsApp meminta konfirmasi passkey yang belum didukung pada halaman ini.', true);
        } else if (st === 'UNKNOWN') {
            showMsg('WAHA mengembalikan status yang tidak dikenali. Periksa layanan WAHA.', true);
        }
    };

    // ----------------------------------------------------------------
    // Periksa status saat halaman dimuat
    // ----------------------------------------------------------------
    const initStatus = async () => {
        setBadge('Memeriksa…', 'slate');
        try {
            const data = await apiFetch(statusUrl);
            applyStatus(data);
            startStatusPolling();
        } catch (e) {
            setBadge('Error', 'red');
            showMsg('Tidak dapat memeriksa status WAHA: ' + (e.message || 'Koneksi gagal.'), true);
        } finally {
            startStatusPolling();
        }
    };

    // ----------------------------------------------------------------
    // Tombol Hubungkan
    // ----------------------------------------------------------------
    connectBtn.addEventListener('click', async () => {
        connectBtn.disabled = true;
        hideMsg();
        setBadge('Menghubungkan…', 'amber');

        try {
            const data = await apiFetch(connectUrl, 'POST');

            applyStatus(data);
            startStatusPolling();
        } catch (e) {
            showMsg('Gagal menghubungkan ke WAHA: ' + (e.message || 'Periksa apakah Docker WAHA aktif.'), true);
            setDisconnected('Error', true);
        }
    });

    // ----------------------------------------------------------------
    // Tombol Putuskan Koneksi
    // ----------------------------------------------------------------
    disconnectBtn.addEventListener('click', async () => {
        if (!confirm('Putuskan koneksi WhatsApp? Kamu harus scan ulang QR untuk terhubung kembali.')) return;

        disconnectBtn.disabled = true;
        stopStatusPolling();

        try {
            const data = await apiFetch(disconnectUrl, 'POST');
            showMsg(data.message || 'Koneksi diputus.', !data.ok);
            setDisconnected('Tidak Terhubung');
        } catch (e) {
            showMsg('Gagal memutus koneksi: ' + (e.message || ''), true);
            setBadge('Error', 'red');
        } finally {
            disconnectBtn.disabled = false;
            disconnectBtn.textContent = 'Putuskan Koneksi';
        }
    });

    // ----------------------------------------------------------------
    // Tombol Periksa Status
    // ----------------------------------------------------------------
    refreshBtn.addEventListener('click', async () => {
        refreshBtn.disabled = true;
        hideMsg();
        await initStatus();
        refreshBtn.disabled = false;
    });

    // Jalankan saat halaman load
    initStatus();
})();
</script>
<script>
(() => {
    const panel = document.querySelector('[data-whatsapp-inbox-poll]');
    if (!panel) return;

    const unreadUrl = panel.dataset.whatsappUnreadUrl;
    const error = document.querySelector('[data-whatsapp-poll-error]');
    const newMessage = document.querySelector('[data-whatsapp-new-message]');
    const totalUnread = document.querySelector('[data-whatsapp-total-unread]');
    const replyDraft = document.getElementById('whatsapp-manual-reply');
    let latestMessageId = Number(panel.dataset.whatsappLatestMessageId || 0);
    let polling = false;

    const refreshInbox = async () => {
        if (document.visibilityState === 'hidden' || polling) return;
        polling = true;

        try {
            const response = await fetch(unreadUrl, {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
                cache: 'no-store',
            });
            const data = await response.json();

            if (!response.ok) {
                throw new Error(data.message || `HTTP ${response.status}`);
            }

            if (totalUnread) {
                totalUnread.textContent = `${Number(data.total_unread || 0)} pesan belum dibaca`;
            }

            document.querySelectorAll('[data-whatsapp-conversation-unread]').forEach((badge) => {
                const count = Number(data.conversations?.[badge.dataset.whatsappConversationUnread] || 0);
                badge.textContent = `${count} belum dibaca`;
                badge.classList.toggle('hidden', count === 0);
            });

            const currentLatestId = Number(data.latest_message_id || 0);
            if (currentLatestId > latestMessageId) {
                if (replyDraft?.value.trim()) {
                    newMessage?.classList.remove('hidden');
                    return;
                }

                const url = new URL(window.location.href);
                url.searchParams.delete('page');
                window.location.assign(url.toString());
                return;
            }

            latestMessageId = Math.max(latestMessageId, currentLatestId);
            error?.classList.add('hidden');
            newMessage?.classList.add('hidden');
        } catch {
            error?.classList.remove('hidden');
        } finally {
            polling = false;
        }
    };

    refreshInbox();
    setInterval(refreshInbox, 5_000);
})();
</script>
@endpush