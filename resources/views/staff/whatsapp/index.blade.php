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
    $historySyncWindowOpen = $whatsappIntegration?->coexistence_connected_at?->gt(now()->subHours(24)) ?? false;
    $maskWaId = static function (string $waId): string {
        $length = strlen($waId);
        if ($length <= 4) {
            return str_repeat('•', $length);
        }

        $masked = substr($waId, 0, 2).str_repeat('•', max(3, $length - 4)).substr($waId, -2);

        return ctype_digit($waId) ? '+'.$masked : $masked;
    };
@endphp

<section
    class="mb-5 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200/80 sm:p-5"
    data-whatsapp-integration
    data-app-id="{{ $whatsappEmbeddedSignupAppId }}"
    data-config-id="{{ $whatsappEmbeddedSignupConfigId }}"
    data-api-version="{{ $whatsappGraphApiVersion }}"
    data-app-url="{{ config('app.url') }}"
    data-onboarding-url="{{ route('staff.whatsapp.integration.embedded-signup', [], false) }}"
    data-check-url="{{ route('staff.whatsapp.integration.check', [], false) }}"
    data-sync-url="{{ route('staff.whatsapp.integration.sync', [], false) }}"
    data-state="{{ $whatsappIntegrationState }}"
>
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0">
            <h2 class="text-sm font-extrabold text-slate-900">Integrasi WhatsApp Business</h2>
            <p class="mt-1 text-xs leading-relaxed text-slate-500">
                Hubungkan nomor WhatsApp Business App yang sama melalui Embedded Signup Coexistence.
            </p>
        </div>
        <span data-integration-status class="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold text-slate-700">
            {{ $whatsappIntegration?->status ?? 'Belum diperiksa' }}
        </span>
    </div>

    <dl class="mt-4 grid gap-3 text-xs sm:grid-cols-2 lg:grid-cols-4">
        <div>
            <dt class="text-slate-500">Nama bisnis</dt>
            <dd data-integration-business class="mt-1 font-semibold text-slate-800">{{ $whatsappIntegration?->business_name ?? 'Belum diverifikasi' }}</dd>
        </div>
        <div>
            <dt class="text-slate-500">Nomor WhatsApp</dt>
            <dd data-integration-phone class="mt-1 font-semibold text-slate-800">{{ $whatsappIntegration?->display_phone_number ?? 'Belum diverifikasi' }}</dd>
        </div>
        <div>
            <dt class="text-slate-500">WABA ID</dt>
            <dd data-integration-waba class="mt-1 break-all font-semibold text-slate-800">{{ $whatsappIntegration?->waba_id ?? config('services.whatsapp.waba_id') }}</dd>
        </div>
        <div>
            <dt class="text-slate-500">Phone Number ID</dt>
            <dd data-integration-phone-id class="mt-1 break-all font-semibold text-slate-800">{{ $whatsappIntegration?->phone_number_id ?? config('services.whatsapp.phone_number_id', 'Belum dikonfigurasi') }}</dd>
        </div>
    </dl>

    <p class="mt-3 text-[11px] text-slate-500">
        Terakhir diperiksa: <time data-integration-checked>{{ $whatsappIntegration?->last_checked_at?->translatedFormat('d M Y, H:i') ?? 'Belum pernah' }}</time>
        <span class="mx-1">·</span>
        Webhook terakhir: <time data-integration-webhook>{{ $whatsappIntegration?->last_webhook_received_at?->translatedFormat('d M Y, H:i') ?? 'Belum ada' }}</time>
    </p>
    <p data-integration-message role="status" aria-live="polite" class="mt-3 hidden rounded-xl bg-slate-50 px-3 py-2 text-xs text-slate-700"></p>

    <dl class="mt-3 grid gap-2 rounded-xl bg-slate-50 p-3 text-[11px] sm:grid-cols-2" aria-label="Diagnostik Embedded Signup">
        <div><dt class="text-slate-500">Origin halaman</dt><dd data-whatsapp-origin class="break-all font-mono text-slate-700">Memeriksa…</dd></div>
        <div><dt class="text-slate-500">APP_URL</dt><dd data-whatsapp-app-url class="break-all font-mono text-slate-700">{{ config('app.url') }}</dd></div>
        <div><dt class="text-slate-500">Facebook App ID</dt><dd class="font-mono text-slate-700">{{ $whatsappEmbeddedSignupAppId ?: 'Belum dikonfigurasi' }}</dd></div>
        <div><dt class="text-slate-500">Configuration ID</dt><dd class="font-mono text-slate-700">{{ $whatsappEmbeddedSignupConfigId ?: 'Belum dikonfigurasi' }}</dd></div>
        <div><dt class="text-slate-500">Facebook SDK</dt><dd data-whatsapp-sdk-status class="text-slate-700">Memuat</dd></div>
        <div><dt class="text-slate-500">Pemanggilan FB.login()</dt><dd data-whatsapp-login-status class="text-slate-700">Belum dipanggil</dd></div>
    </dl>
    <div class="mt-2 rounded-xl bg-slate-950 p-3 text-[10px] text-emerald-200">
        <p class="font-bold">Urutan diagnostik sementara (tanpa code, token, atau cookie)</p>
        <ol data-whatsapp-diagnostic-log aria-live="polite" class="mt-1 space-y-0.5 font-mono">
            <li>Menunggu aksi</li>
        </ol>
    </div>

    <div class="mt-4 flex flex-wrap gap-2">
        <button
            type="button"
            data-connect-whatsapp
            @disabled(!$whatsappEmbeddedSignupAppId || !$whatsappEmbeddedSignupConfigId)
            class="rounded-xl bg-[#1877f2] px-4 py-2.5 text-xs font-bold text-white transition hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-50"
        >Hubungkan WhatsApp Business</button>
        <button
            type="button"
            data-check-whatsapp
            class="rounded-xl border border-slate-300 px-4 py-2.5 text-xs font-bold text-slate-700 transition hover:bg-slate-50"
        >Periksa Koneksi</button>
    </div>

    <div class="mt-4 rounded-xl border border-slate-200 bg-slate-50 p-3">
        <p class="text-xs font-bold text-slate-800">Sinkronisasi WhatsApp Business App</p>
        <p class="mt-1 text-[11px] leading-relaxed text-slate-600">
            Setiap permintaan hanya dapat dimulai sekali. Riwayat chat dapat berisi data pribadi; pemilik bisnis mungkin perlu menyetujui pembagian di aplikasi WhatsApp Business.
        </p>
        <p class="mt-2 text-[11px] text-slate-600">
            Kontak: <span data-sync-status="contacts" class="font-semibold">{{ $whatsappIntegration?->contacts_sync_status ?? 'not_requested' }}</span>
            <span class="mx-1">·</span>
            Riwayat: <span data-sync-status="history" class="font-semibold">{{ $whatsappIntegration?->history_sync_status ?? 'not_requested' }}</span>
            <span data-history-sync-progress>{{ $whatsappIntegration?->history_sync_progress !== null ? '('.$whatsappIntegration->history_sync_progress.'%)' : '' }}</span>
        </p>
        <div class="mt-3 flex flex-wrap gap-2">
            <button type="button" data-sync-whatsapp="contacts"
                @disabled(!$whatsappIntegration || $whatsappIntegration->status !== 'CONNECTED' || !$whatsappIntegration->is_on_biz_app || $whatsappIntegration->platform_type !== 'CLOUD_API' || $whatsappIntegration->contacts_sync_status !== 'not_requested')
                class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-[11px] font-bold text-slate-700 transition hover:bg-slate-100 disabled:cursor-not-allowed disabled:opacity-50">
                Sinkronkan kontak
            </button>
            <button type="button" data-sync-whatsapp="history"
                @disabled(!$whatsappIntegration || $whatsappIntegration->status !== 'CONNECTED' || !$whatsappIntegration->is_on_biz_app || $whatsappIntegration->platform_type !== 'CLOUD_API' || !$historySyncWindowOpen || $whatsappIntegration->history_sync_status !== 'not_requested')
                class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-[11px] font-bold text-slate-700 transition hover:bg-slate-100 disabled:cursor-not-allowed disabled:opacity-50">
                Minta sinkronisasi riwayat
            </button>
        </div>
        @if ($whatsappIntegration && !$historySyncWindowOpen && $whatsappIntegration->history_sync_status === 'not_requested')
            <p class="mt-2 text-[11px] text-amber-800">Jendela 24 jam untuk meminta riwayat setelah onboarding sudah lewat atau waktunya tidak tercatat.</p>
        @endif
    </div>

    <p class="mt-3 text-[11px] leading-relaxed text-slate-500">
        Untuk Coexistence, selesaikan flow WhatsApp Business App pada Meta. Laravel tidak meminta OTP/PIN dan tidak mendaftarkan ulang nomor.
        Pastikan webhook Meta berlangganan ke <code>messages</code>, <code>account_update</code>, <code>history</code>,
        <code>smb_app_state_sync</code>, dan <code>smb_message_echoes</code>.
    </p>
</section>

<div class="mb-4 flex flex-wrap items-end justify-between gap-3">
    <div>
        <p class="text-sm text-slate-500">Percakapan pelanggan WhatsApp tersimpan</p>
        <p class="mt-1 text-xs text-slate-400">
            {{ $conversations->total() }} percakapan
            <span class="mx-1">·</span>
            <span data-whatsapp-total-unread>{{ $unreadTotal }} pesan belum dibaca</span>
        </p>
        <p data-whatsapp-poll-error role="status" aria-live="polite" class="mt-1 hidden text-xs text-rose-700">
            Jumlah pesan belum dibaca gagal diperbarui. Coba muat ulang halaman.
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
                        {{ $selectedConversation->handling_mode === 'human' ? 'Admin sedang menangani percakapan.' : 'AI sedang menangani percakapan.' }}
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

            <div class="flex-1 space-y-3 overflow-y-auto px-3 py-4 sm:px-6 sm:py-6">
                @forelse ($selectedConversation->messages as $message)
                    @php
                        $outgoing = $message->direction === \App\Models\Message::DIRECTION_OUTGOING;
                        $failed = $outgoing && $message->status === 'failed';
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
                    <form method="POST" action="{{ route('staff.whatsapp.reply', $selectedConversation) }}" class="space-y-2">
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
                            <p class="text-[11px] text-slate-400">Balasan bebas tersedia sampai {{ $customerWindowExpiresAt?->translatedFormat('d M Y, H:i') }}.</p>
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
(() => {
    const panel = document.querySelector('[data-whatsapp-integration]');
    if (!panel) return;

    const status = panel.querySelector('[data-integration-status]');
    const message = panel.querySelector('[data-integration-message]');
    const connectButton = panel.querySelector('[data-connect-whatsapp]');
    const checkButton = panel.querySelector('[data-check-whatsapp]');
    const syncButtons = panel.querySelectorAll('[data-sync-whatsapp]');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
    const originDiagnostic = panel.querySelector('[data-whatsapp-origin]');
    const sdkDiagnostic = panel.querySelector('[data-whatsapp-sdk-status]');
    const loginDiagnostic = panel.querySelector('[data-whatsapp-login-status]');
    const diagnosticLog = panel.querySelector('[data-whatsapp-diagnostic-log]');
    let sessionResult = null;
    let authorizationCode = null;
    let submitted = false;
    let facebookSdkReady = false;
    let configuredOrigin = null;

    try {
        configuredOrigin = new URL(panel.dataset.appUrl).origin;
    } catch {
        configuredOrigin = null;
    }

    const signupOriginIsValid = window.location.protocol === 'https:'
        && configuredOrigin === window.location.origin;
    const canStartSignup = signupOriginIsValid
        && Boolean(panel.dataset.appId && panel.dataset.configId);
    const setConnectButtonDisabled = (disabled) => {
        if (connectButton) connectButton.disabled = disabled || !canStartSignup;
    };

    const logSignupDiagnostic = (event, details = {}) => {
        console.info('[WhatsApp Embedded Signup]', event, details);
        const detailText = Object.entries(details)
            .map(([key, value]) => `${key}=${String(value)}`)
            .join(' ');
        const item = document.createElement('li');
        item.textContent = `${new Date().toLocaleTimeString()} ${event}${detailText ? ` ${detailText}` : ''}`;
        diagnosticLog.prepend(item);
        while (diagnosticLog.childElementCount > 20) {
            diagnosticLog.lastElementChild.remove();
        }
    };

    const showMessage = (text, isError = false) => {
        message.textContent = text;
        message.classList.remove('hidden', 'bg-rose-50', 'text-rose-800', 'bg-slate-50', 'text-slate-700');
        message.classList.add(isError ? 'bg-rose-50' : 'bg-slate-50', isError ? 'text-rose-800' : 'text-slate-700');
    };

    logSignupDiagnostic('page initialized', {
        origin: window.location.origin,
        configuredOrigin,
        secureOrigin: window.location.protocol === 'https:',
        appIdConfigured: Boolean(panel.dataset.appId),
        configurationIdConfigured: Boolean(panel.dataset.configId),
    });

    window.addEventListener('error', (event) => {
        let sourceHost = 'unknown';
        try {
            if (event.filename) sourceHost = new URL(event.filename).hostname;
        } catch {
            sourceHost = 'unknown';
        }
        console.error('[WhatsApp Embedded Signup] browser JavaScript error', {
            sourceHost,
            line: event.lineno || null,
            column: event.colno || null,
        });
    });

    window.addEventListener('unhandledrejection', (event) => {
        console.error('[WhatsApp Embedded Signup] unhandled promise rejection', {
            reasonType: event.reason instanceof Error ? event.reason.name : typeof event.reason,
        });
    });

    originDiagnostic.textContent = window.location.origin;
    if (!signupOriginIsValid) {
        showMessage('Buka halaman WhatsApp melalui URL APP_URL publik ber-HTTPS sebelum menghubungkan akun Meta.', true);
    }
    setConnectButtonDisabled(false);

    const setStatus = (value) => {
        status.textContent = value || 'Belum diperiksa';
        status.className = 'rounded-full px-3 py-1 text-xs font-bold ' +
            (value === 'CONNECTED'
                ? 'bg-emerald-50 text-emerald-800'
                : value === 'DISCONNECTED' || value === 'ERROR'
                    ? 'bg-rose-50 text-rose-800'
                    : 'bg-slate-100 text-slate-700');
    };

    const updateDetails = (data) => {
        if (data.business_name) panel.querySelector('[data-integration-business]').textContent = data.business_name;
        if (data.display_phone_number) panel.querySelector('[data-integration-phone]').textContent = data.display_phone_number;
        if (data.waba_id) panel.querySelector('[data-integration-waba]').textContent = data.waba_id;
        if (data.phone_number_id) panel.querySelector('[data-integration-phone-id]').textContent = data.phone_number_id;
        if (data.last_checked_at) panel.querySelector('[data-integration-checked]').textContent = new Date(data.last_checked_at).toLocaleString();
        if (data.last_webhook_received_at) panel.querySelector('[data-integration-webhook]').textContent = new Date(data.last_webhook_received_at).toLocaleString();
        if (data.contacts_sync_status) {
            panel.querySelector('[data-sync-status="contacts"]').textContent = data.contacts_sync_status;
        }
        if (data.history_sync_status) {
            panel.querySelector('[data-sync-status="history"]').textContent = data.history_sync_status;
        }
        if (data.history_sync_progress !== undefined) {
            panel.querySelector('[data-history-sync-progress]').textContent = data.history_sync_progress === null
                ? ''
                : `(${data.history_sync_progress}%)`;
        }
        setStatus(data.status);
        syncButtons.forEach((button) => {
            const syncType = button.dataset.syncWhatsapp;
            const syncStatus = panel.querySelector(`[data-sync-status="${syncType}"]`).textContent;
            const coexistenceConnected = data.status === 'CONNECTED'
                && data.is_on_biz_app === true
                && data.platform_type === 'CLOUD_API';
            const historyWindowOpen = syncType !== 'history'
                || (data.coexistence_connected_at
                    && Date.now() - new Date(data.coexistence_connected_at).getTime() < 24 * 60 * 60 * 1000);
            button.disabled = !coexistenceConnected || !historyWindowOpen || syncStatus !== 'not_requested';
        });
    };

    const submitOnboarding = async () => {
        if (submitted) return;
        const hasAuthorizationCode = typeof authorizationCode === 'string' && authorizationCode.length > 0;
        const hasSessionResult = Boolean(sessionResult);
        if (!hasAuthorizationCode || !hasSessionResult) {
            logSignupDiagnostic('waiting for Embedded Signup result', {
                hasAuthorizationCode,
                hasSessionResult,
            });
            if (hasAuthorizationCode && !hasSessionResult) {
                showMessage('Facebook Login mengembalikan authorization code. Menunggu hasil Coexistence dari Meta; backend belum dipanggil.');
            }
            return;
        }

        submitted = true;
        connectButton.disabled = true;
        showMessage('Memvalidasi hasil onboarding dengan Meta. Jangan tutup halaman.');

        // v5: waba_id diganti dengan messaging_account_ids[0]; waba_id tetap didukung sebagai fallback.
        const resolvedWabaId = sessionResult.data?.waba_id
            ?? sessionResult.data?.messaging_account_ids?.[0]
            ?? null;
        const resolvedPhoneNumberId = sessionResult.data?.phone_number_id ?? null;

        let failureMessage = 'Tidak dapat mengirim hasil onboarding ke Laravel. Periksa Console untuk status aman.';
        try {
            logSignupDiagnostic('backend request sent', {
                method: 'POST',
                url: panel.dataset.onboardingUrl,
                hasCsrfToken: Boolean(csrf),
                hasWabaId: Boolean(resolvedWabaId),
                hasPhoneNumberId: Boolean(resolvedPhoneNumberId),
                event: sessionResult.event,
            });
            const response = await fetch(panel.dataset.onboardingUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                },
                body: JSON.stringify({
                    code: authorizationCode,
                    waba_id: resolvedWabaId,
                    phone_number_id: resolvedPhoneNumberId,
                    event: sessionResult.event,
                    state: panel.dataset.state,
                }),
            });
            const isJson = (response.headers.get('content-type') || '').includes('application/json');
            if (!isJson) {
                logSignupDiagnostic('backend response received', {
                    httpStatus: response.status,
                    ok: response.ok,
                    redirected: response.redirected,
                    isJson: false,
                });
                failureMessage = `Laravel mengembalikan respons non-JSON (HTTP ${response.status}). Periksa sesi dan CSRF.`;
                throw new Error('backend_invalid_response');
            }

            let data;
            try {
                data = await response.json();
            } catch {
                logSignupDiagnostic('backend response received', {
                    httpStatus: response.status,
                    ok: response.ok,
                    redirected: response.redirected,
                    isJson: true,
                    validJson: false,
                });
                failureMessage = `Laravel mengembalikan JSON tidak valid (HTTP ${response.status}).`;
                throw new Error('backend_invalid_json');
            }

            logSignupDiagnostic('backend response received', {
                httpStatus: response.status,
                ok: response.ok,
                redirected: response.redirected,
                isJson: true,
                validJson: true,
                integrationStatus: typeof data?.status === 'string' ? data.status : null,
            });
            if (response.redirected) {
                failureMessage = 'Sesi login Laravel berakhir. Login kembali melalui URL HTTPS publik lalu mulai ulang flow.';
                throw new Error('backend_redirected');
            }
            if (!isJson || !data) {
                failureMessage = `Laravel mengembalikan respons non-JSON (HTTP ${response.status}). Periksa sesi dan CSRF.`;
                throw new Error('backend_invalid_response');
            }
            if (!response.ok) {
                failureMessage = data.message || `Laravel menolak hasil onboarding (HTTP ${response.status}).`;
                throw new Error('backend_rejected_request');
            }
            updateDetails(data);
            showMessage(data.message);
        } catch (error) {
            console.error('[WhatsApp Embedded Signup] backend request failed', {
                errorType: error instanceof Error ? error.name : typeof error,
            });
            showMessage(failureMessage, true);
        } finally {
            setConnectButtonDisabled(false);
        }
    };

    window.addEventListener('message', (event) => {
        let host;
        try {
            host = new URL(event.origin).hostname;
        } catch {
            host = 'unknown';
        }

        let data;
        const rawDataType = typeof event.data;
        try {
            data = rawDataType === 'string' ? JSON.parse(event.data) : event.data;
        } catch {
            // Parse JSON gagal. Coba deteksi apakah ini query string internal Facebook SDK.
            // Tidak mencatat nilai sensitif — hanya key-key yang ada.
            let qsKeys = '(unparseable)';
            let isInternalSdkMessage = false;
            if (rawDataType === 'string') {
                try {
                    const qs = new URLSearchParams(event.data);
                    const keys = Array.from(qs.keys());
                    qsKeys = keys.join(',');
                    // Message internal SDK Facebook mengandung key 'cb' atau 'domain' — bukan WA_EMBEDDED_SIGNUP.
                    isInternalSdkMessage = keys.includes('cb') || keys.includes('domain');
                } catch {
                    qsKeys = '(qs-parse-failed)';
                }
            }
            logSignupDiagnostic('message event data could not be parsed as JSON', {
                originHost: host,
                dataType: rawDataType,
                queryStringKeys: qsKeys,
                isInternalSdkMessage,
            });
            // data tetap undefined — filter type/origin di bawah akan menolaknya.
        }

        // --- Diagnostik payload aman (tidak mencatat nilai sensitif) ---
        const topLevelKeys = data !== null && typeof data === 'object'
            ? Object.keys(data).join(',')
            : '(none)';
        const innerDataKeys = data?.data !== null && typeof data?.data === 'object'
            ? Object.keys(data.data).join(',')
            : '(none)';
        logSignupDiagnostic('message event payload inspection', {
            originHost: host,
            rawDataType,
            parsedDataType: typeof data,
            topLevelKeys,
            typeValue: typeof data?.type === 'string' ? data.type.slice(0, 60) : '(absent)',
            eventValue: typeof data?.event === 'string' ? data.event.slice(0, 60) : '(absent)',
            innerDataKeys,
            hasPhoneNumberId: Boolean(data?.data?.phone_number_id),
            hasWabaId: Boolean(data?.data?.waba_id),
            hasMessagingAccountIds: Boolean(data?.data?.messaging_account_ids?.length),
            isOnBizApp: data?.data?.is_on_biz_app ?? '(absent)',
        });
        // --- Akhir diagnostik payload ---

        const messageType = typeof data?.type === 'string' && data.type.length <= 60
            ? data.type
            : 'other';
        const knownFlowEvent = [
            'FINISH_WHATSAPP_BUSINESS_APP_ONBOARDING',
            'CANCEL',
            'ERROR',
        ].includes(data?.event);
        const sourceWindow = event.source === window
            ? 'same-window'
            : event.source === window.parent
                ? 'parent-window'
                : event.source
                    ? 'other-window'
                    : 'none';
        const trustedMetaOrigin = host === 'facebook.com' || host.endsWith('.facebook.com');
        logSignupDiagnostic('message event received', {
            originHost: host,
            messageType,
            flowEvent: knownFlowEvent ? data?.event : 'other',
            sourceWindow,
        });
        if (!trustedMetaOrigin) {
            logSignupDiagnostic('message event rejected', {
                reason: 'untrusted_origin',
                originHost: host,
            });
            return;
        }
        if (data?.type !== 'WA_EMBEDDED_SIGNUP') {
            logSignupDiagnostic('message event ignored', {
                reason: 'unexpected_message_type',
                messageType,
            });
            return;
        }
        logSignupDiagnostic('WA_EMBEDDED_SIGNUP message accepted', {
            flowEvent: knownFlowEvent ? data.event : 'other',
            sourceWindow,
        });

        if (data.event === 'CANCEL') {
            loginDiagnostic.textContent = 'Flow dibatalkan';
            sessionResult = null;
            authorizationCode = null;
            submitted = false;
            showMessage('Flow dibatalkan. Tidak ada perubahan pada koneksi WhatsApp.');
            return;
        }
        if (data.event === 'ERROR') {
            loginDiagnostic.textContent = 'Meta melaporkan kegagalan';
            sessionResult = null;
            authorizationCode = null;
            submitted = false;
            showMessage('Meta melaporkan kegagalan onboarding. Periksa konfigurasi dan izin di Meta.', true);
            return;
        }
        if (data.event !== 'FINISH_WHATSAPP_BUSINESS_APP_ONBOARDING') {
            loginDiagnostic.textContent = 'Flow bukan Coexistence';
            showMessage('Flow yang selesai bukan Coexistence WhatsApp Business App. Nomor tidak diaktifkan.', true);
            return;
        }

        loginDiagnostic.textContent = 'Session Coexistence diterima';
        sessionResult = data;
        void submitOnboarding();
    });
    logSignupDiagnostic('message listener registered');

    window.fbAsyncInit = () => {
        FB.init({
            appId: panel.dataset.appId,
            autoLogAppEvents: true,
            xfbml: false,
            version: panel.dataset.apiVersion,
        });
        facebookSdkReady = true;
        sdkDiagnostic.textContent = 'Siap';
        logSignupDiagnostic('Facebook SDK initialized', {
            apiVersion: panel.dataset.apiVersion,
            appIdConfigured: Boolean(panel.dataset.appId),
        });
    };

    const sdk = document.createElement('script');
    sdk.src = 'https://connect.facebook.net/en_US/sdk.js';
    sdk.async = true;
    sdk.defer = true;
    sdk.crossOrigin = 'anonymous';
    sdk.addEventListener('load', () => {
        logSignupDiagnostic('Facebook SDK script loaded');
    });
    sdk.addEventListener('error', () => {
        sdkDiagnostic.textContent = 'Gagal dimuat';
        logSignupDiagnostic('Facebook SDK script failed to load');
        showMessage('Facebook SDK gagal dimuat. Periksa koneksi jaringan atau pemblokir konten, lalu muat ulang halaman.', true);
    });
    document.head.appendChild(sdk);

    connectButton?.addEventListener('click', () => {
        if (!canStartSignup) {
            showMessage('Embedded Signup hanya dapat dimulai dari origin HTTPS yang sama dengan APP_URL.', true);
            return;
        }
        if (!window.FB || !facebookSdkReady) {
            showMessage('Facebook SDK sedang dimuat. Tunggu sebentar lalu coba lagi.', true);
            return;
        }
        sessionResult = null;
        authorizationCode = null;
        submitted = false;
        showMessage('Membuka Embedded Signup Meta. Selesaikan flow Coexistence dan pilih Finish.');
        loginDiagnostic.textContent = 'FB.login() dipanggil';
        logSignupDiagnostic('FB.login called', {
            configurationIdConfigured: Boolean(panel.dataset.configId),
            responseType: 'code',
            embeddedSignupVersion: 'v5',
        });
        try {
            FB.login((response) => {
                const hasAuthorizationResponse = Boolean(response?.authResponse);
                const hasAuthorizationCode = typeof response?.authResponse?.code === 'string'
                    && response.authResponse.code.length > 0;
                logSignupDiagnostic('FB.login callback received', {
                    status: typeof response?.status === 'string' ? response.status : 'unknown',
                    hasAuthorizationResponse,
                    hasAuthorizationCode,
                    hasTopLevelCode: typeof response?.code === 'string',
                    hasError: Boolean(response?.error),
                });
                if (!hasAuthorizationCode) {
                    loginDiagnostic.textContent = 'Dibatalkan atau code tidak diterima';
                    showMessage('Login dibatalkan atau Meta tidak mengembalikan authorization code. Belum ada koneksi yang diubah.', true);
                    return;
                }
                loginDiagnostic.textContent = 'Authorization code diterima';
                authorizationCode = response.authResponse.code;
                // Jadwalkan cek diagnostik: kalau 3 detik setelah authorization code diterima
                // sessionResult masih belum ada, berarti WA_EMBEDDED_SIGNUP tidak dikirim Meta.
                // Ini menandakan Configuration ID tidak memiliki produk WhatsApp Coexistence.
                setTimeout(() => {
                    if (!sessionResult) {
                        logSignupDiagnostic('DIAGNOSIS: WA_EMBEDDED_SIGNUP not received after 3s', {
                            hasAuthorizationCode: true,
                            hasSessionResult: false,
                            likelyCause: 'configuration_id_missing_coexistence_product',
                        });
                    }
                }, 3000);
                void submitOnboarding();
            }, {
                config_id: panel.dataset.configId,
                response_type: 'code',
                override_default_response_type: true,
                extras: {
                    setup: {},
                    version: 'v5',
                    // featureType tidak diperlukan di v5 — WhatsApp Business App onboarding aktif secara default.
                    // sessionInfoVersion diabaikan sejak v4 (deprecated 15 Okt 2026).
                },
            });
        } catch (error) {
            loginDiagnostic.textContent = 'FB.login gagal';
            console.error('[WhatsApp Embedded Signup] FB.login threw an exception', {
                errorType: error instanceof Error ? error.name : typeof error,
            });
            showMessage('Facebook SDK gagal memulai Embedded Signup. Periksa Console browser.', true);
        }
    });

    checkButton?.addEventListener('click', async () => {
        checkButton.disabled = true;
        showMessage('Memeriksa status nomor langsung melalui Graph API Meta.');
        try {
            const response = await fetch(panel.dataset.checkUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            });
            const data = await response.json();
            if (!response.ok) throw new Error(data.message || 'Pemeriksaan koneksi gagal.');
            updateDetails(data);
            showMessage(data.is_on_biz_app && data.platform_type === 'CLOUD_API'
                ? 'Meta mengonfirmasi WhatsApp Business App dan Cloud API aktif pada nomor yang sama.'
                : 'Nomor merespons Graph API, tetapi belum terkonfirmasi memakai Coexistence.');
        } catch (error) {
            setStatus('ERROR');
            showMessage(error.message || 'Pemeriksaan koneksi gagal.', true);
        } finally {
            checkButton.disabled = false;
        }
    });

    syncButtons.forEach((button) => {
        button.addEventListener('click', async () => {
            const syncType = button.dataset.syncWhatsapp;
            const historySync = syncType === 'history';
            const confirmation = historySync
                ? 'Permintaan ini akan meminta Meta menyinkronkan riwayat chat dan dapat membawa data pribadi. Permintaan hanya dapat dimulai sekali. Pemilik mungkin perlu menyetujuinya di WhatsApp Business App. Lanjutkan?'
                : 'Permintaan ini akan menyinkronkan kontak dari WhatsApp Business App. Data kontak akan disimpan di server dan permintaan hanya dapat dimulai sekali. Lanjutkan?';
            if (!window.confirm(confirmation)) return;

            button.disabled = true;
            showMessage('Mengirim permintaan sinkronisasi ke Meta.');
            try {
                const response = await fetch(panel.dataset.syncUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                    },
                    body: JSON.stringify({ sync_type: syncType, consent: true }),
                });
                const data = await response.json();
                if (data.sync_status) {
                    panel.querySelector(`[data-sync-status="${syncType}"]`).textContent = data.sync_status;
                }
                if (!response.ok) throw new Error(data.message || 'Permintaan sinkronisasi gagal.');
                panel.querySelector(`[data-sync-status="${syncType}"]`).textContent = data.status;
                showMessage(data.message);
            } catch (error) {
                showMessage(error.message || 'Permintaan sinkronisasi gagal.', true);
                button.disabled = true;
            }
        });
    });
})();
</script>
@endpush
