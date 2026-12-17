<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') · {{ config('homestay.name') }}</title>
    <link rel="icon" type="image/jpeg" href="{{ asset('images/logo.jpg') }}">
    <script src="https://cdn.tailwindcss.com/3.4.17?plugins=forms"></script>
    <script>
        tailwind.config = {
            theme: { extend: {
                colors: {
                    brand: { 50:'#f6f7f4',100:'#e8eae2',200:'#d2d6c6',300:'#b4baa2',400:'#95a07f',500:'#788663',600:'#5e6b4e',700:'#4a5540',800:'#3d4636',900:'#2f3529',950:'#1a1e17' },
                    forest: { 50:'#f2f7f2',100:'#e0ece0',200:'#c3d9c3',300:'#97bc97',400:'#6a9a6a',500:'#477e47',600:'#356535',700:'#2c512c',800:'#264126',900:'#1f3520',950:'#0e1d0f' },
                    warm: { 50:'#fdfcfa',100:'#f9f6f0',200:'#f2ecdf' },
                },
                fontFamily: { sans: ['"Plus Jakarta Sans"','ui-sans-serif','system-ui','sans-serif'] }
            } }
        }
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.8/dist/cdn.min.js"></script>
    <style>[x-cloak]{display:none!important}</style>
    @stack('head')
</head>
@php
    $user = auth()->user();
    $whatsappUnreadTotal = $user->isPengelola()
        ? \App\Models\Message::query()
            ->where('direction', \App\Models\Message::DIRECTION_INCOMING)
            ->where('sender_type', \App\Models\Message::SENDER_CUSTOMER)
            ->whereNull('read_at')
            ->count()
        : 0;
    $nav = $user->isOwner()
        ? [
            ['owner.dashboard', 'Dashboard Owner', 'layout-dashboard', 'owner.dashboard'],
            ['owner.analytics', 'Analitik & AI', 'bar-chart-3', 'owner.analytics'],
            ['calendar', 'Kalender Ketersediaan', 'calendar-days', 'calendar'],
            ['reservations.index', 'Daftar Reservasi', 'clipboard-list', 'reservations.index'],
            ['owner.payments', 'Laporan Pembayaran', 'credit-card', 'owner.payments'],
            ['owner.expenses.index', 'Pengeluaran & Laba Rugi', 'receipt', 'owner.expenses.*'],
            ['owner.audit', 'Log Aktivitas', 'shield', 'owner.audit'],
            ['owner.room-types.index', 'Tipe & Harga Kamar', 'tag', 'owner.room-types.*'],
            ['owner.rooms.index', 'Unit Kamar', 'door-open', 'owner.rooms.*'],
            ['owner.users.index', 'Pengguna', 'users', 'owner.users.*'],
        ]
        : [
            ['staff.dashboard', 'Dashboard', 'layout-dashboard', 'staff.dashboard'],
            ['staff.whatsapp.index', 'WhatsApp Inbox', 'whatsapp', 'staff.whatsapp.*'],
            ['reservations.create', 'Reservasi Baru', 'plus-circle', 'reservations.create'],
            ['reservations.index', 'Daftar Reservasi', 'clipboard-list', 'reservations.index'],
            ['calendar', 'Kalender Ketersediaan', 'calendar-days', 'calendar'],
            ['rooms.index', 'Status Kamar', 'door-open', 'rooms.*'],
        ];
@endphp
<body class="h-full overflow-x-clip font-sans text-slate-700 antialiased bg-warm-50" x-data="{ side: false }">
    <div class="flex min-h-full w-full">
        {{-- Sidebar overlay (mobile) --}}
        <div x-show="side" x-cloak @click="side = false"
             x-transition.opacity
             class="fixed inset-0 z-30 bg-slate-900/60 backdrop-blur-sm lg:hidden"></div>

        {{-- Sidebar --}}
        <aside :class="side ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'"
               class="fixed inset-y-0 left-0 z-40 flex w-64 flex-col overflow-y-auto bg-forest-950 text-white shadow-2xl transition-transform duration-200 ease-in-out lg:shadow-none">
            <div class="flex shrink-0 items-center justify-between border-b border-white/10 px-5 py-4">
                <a href="{{ route('dashboard') }}" class="flex items-center gap-3">
                    <img src="{{ asset('images/logo.jpg') }}" alt="{{ config('homestay.name') }}" class="h-10 w-10 rounded-full object-cover ring-2 ring-white/20">
                    <div>
                        <span class="block text-base font-extrabold leading-tight tracking-tight">{{ config('homestay.name') }}</span>
                        <span class="block text-[11px] font-medium text-emerald-400">{{ $user->roleLabel() }}</span>
                    </div>
                </a>
                <button @click="side = false" class="rounded-lg p-1.5 text-white/70 hover:bg-white/10 lg:hidden" aria-label="Tutup menu">
                    <x-icon name="x" class="h-5 w-5" />
                </button>
            </div>

            <nav class="flex-1 shrink-0 space-y-1 px-3 py-3 text-sm font-medium">
                @foreach ($nav as [$route, $label, $icon, $pattern])
                    @php $active = request()->routeIs($pattern); @endphp
                    <a href="{{ route($route) }}"
                       class="flex items-center gap-3 rounded-xl px-3 py-2.5 transition {{ $active ? 'bg-forest-800 text-white font-bold shadow-sm' : 'text-forest-200 hover:bg-white/10 hover:text-white' }}">
                        <x-icon name="{{ $icon }}" class="h-4 w-4 {{ $active ? 'text-sand-300' : 'text-forest-400' }}" />
                        <span>{{ $label }}</span>
                        @if ($route === 'staff.whatsapp.index')
                            <span
                                data-whatsapp-sidebar-unread
                                data-poll-url="{{ route('staff.whatsapp.unread') }}"
                                class="ml-auto rounded-full bg-rose-500 px-2 py-0.5 text-[10px] font-extrabold text-white {{ $whatsappUnreadTotal > 0 ? '' : 'hidden' }}"
                            >{{ $whatsappUnreadTotal }}</span>
                        @endif
                    </a>
                @endforeach
            </nav>

            <div class="shrink-0 space-y-1 border-t border-white/10 p-3 text-sm font-medium">
                <a href="{{ route('home') }}" target="_blank" class="flex items-center gap-3 rounded-xl px-3 py-2 text-forest-200 hover:bg-white/10 hover:text-white transition">
                    <x-icon name="globe" class="h-4 w-4 text-forest-400" />
                    <span>Lihat Website</span>
                </a>
                <a href="{{ route('profile.edit') }}" class="flex items-center gap-3 rounded-xl px-3 py-2 text-forest-200 hover:bg-white/10 hover:text-white transition">
                    <x-icon name="user" class="h-4 w-4 text-forest-400" />
                    <span>Profil & Sandi</span>
                </a>
                <form method="POST" action="{{ route('logout') }}">@csrf
                    <button class="flex w-full items-center gap-3 rounded-xl px-3 py-2 text-left text-rose-300 hover:bg-rose-500/20 hover:text-rose-200 transition">
                        <x-icon name="log-out" class="h-4 w-4 text-rose-400" />
                        <span>Keluar</span>
                    </button>
                </form>
            </div>
        </aside>

        {{-- Main Content --}}
        <div class="flex min-w-0 flex-1 flex-col lg:pl-64">
            <header class="sticky top-0 z-20 flex items-center justify-between gap-2 sm:gap-3 border-b border-slate-200/80 bg-white/95 px-3 py-3 backdrop-blur-md sm:px-6">
                <div class="flex min-w-0 items-center gap-2.5 sm:gap-3">
                    <button @click="side = true" class="grid h-10 w-10 shrink-0 place-items-center rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-100 lg:hidden" aria-label="Buka Menu">
                        <x-icon name="menu" class="h-5 w-5" />
                    </button>
                    <h1 class="truncate text-sm sm:text-lg font-bold text-slate-900">@yield('heading', 'Dashboard')</h1>
                </div>
                <div class="flex shrink-0 items-center gap-2 sm:gap-3 text-xs sm:text-sm">
                    <span class="hidden text-slate-500 md:inline">{{ now()->translatedFormat('l, d F Y') }}</span>
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-forest-50 border border-forest-100 px-2.5 sm:px-3 py-1 font-semibold text-forest-800">
                        <x-icon name="user" class="h-3.5 w-3.5 shrink-0" />
                        <span class="truncate max-w-[96px] sm:max-w-none">{{ $user->name }}</span>
                    </span>
                </div>
            </header>

            <main class="min-w-0 max-w-full flex-1 px-3 py-4 sm:px-6 sm:py-6">
                @include('partials.flash')
                @yield('content')
            </main>
        </div>
    </div>
    @include('partials.confirm-modal')
    @stack('scripts')
    <script>
        (function () {
            const modal = document.getElementById('appConfirmModal');
            const card = document.getElementById('appConfirmCard');
            const titleEl = document.getElementById('appConfirmTitle');
            const msgEl = document.getElementById('appConfirmMessage');
            const iconWrap = document.getElementById('appConfirmIconWrap');
            const iconDanger = document.getElementById('appConfirmIconDanger');
            const iconPrimary = document.getElementById('appConfirmIconPrimary');
            const submitBtn = document.getElementById('appConfirmSubmit');
            const cancelBtn = document.getElementById('appConfirmCancel');
            const closeBtn = document.getElementById('appConfirmClose');

            const toneStyles = {
                danger: {
                    iconWrap: 'grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-rose-100 text-rose-600',
                    submit: 'inline-flex items-center justify-center rounded-xl bg-rose-600 px-4 py-2.5 text-sm font-bold text-white shadow-sm hover:bg-rose-700 focus:outline-none focus:ring-2 focus:ring-rose-500 focus:ring-offset-1 transition',
                    primaryIcon: false,
                },
                warning: {
                    iconWrap: 'grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-amber-100 text-amber-600',
                    submit: 'inline-flex items-center justify-center rounded-xl bg-amber-600 px-4 py-2.5 text-sm font-bold text-white shadow-sm hover:bg-amber-700 focus:outline-none focus:ring-2 focus:ring-amber-500 focus:ring-offset-1 transition',
                    primaryIcon: false,
                },
                primary: {
                    iconWrap: 'grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-forest-100 text-forest-700',
                    submit: 'inline-flex items-center justify-center rounded-xl bg-forest-700 px-4 py-2.5 text-sm font-bold text-white shadow-sm hover:bg-forest-800 focus:outline-none focus:ring-2 focus:ring-forest-600 focus:ring-offset-1 transition',
                    primaryIcon: true,
                },
            };

            let pendingForm = null;
            let pendingSubmitter = null;

            function closeModal() {
                if (!modal) return;
                card.classList.add('scale-95', 'opacity-0');
                card.classList.remove('scale-100', 'opacity-100');
                setTimeout(() => {
                    modal.classList.add('hidden');
                    modal.classList.remove('flex');
                }, 150);
                pendingForm = null;
                pendingSubmitter = null;
            }

            window.__openConfirmModal = function (form, submitter) {
                if (!modal) return;
                pendingForm = form;
                pendingSubmitter = submitter;

                const tone = toneStyles[form.dataset.confirmTone] || toneStyles.danger;
                titleEl.textContent = form.dataset.confirmTitle || 'Konfirmasi Tindakan';
                msgEl.textContent = form.dataset.confirm || 'Apakah Anda yakin ingin melanjutkan?';
                submitBtn.textContent = form.dataset.confirmButton || 'Ya, Lanjutkan';
                iconWrap.className = tone.iconWrap;
                submitBtn.className = tone.submit;
                iconDanger.classList.toggle('hidden', tone.primaryIcon);
                iconDanger.classList.toggle('inline-flex', !tone.primaryIcon);
                iconPrimary.classList.toggle('hidden', !tone.primaryIcon);
                iconPrimary.classList.toggle('inline-flex', tone.primaryIcon);

                modal.classList.remove('hidden');
                modal.classList.add('flex');
                requestAnimationFrame(() => {
                    card.classList.remove('scale-95', 'opacity-0');
                    card.classList.add('scale-100', 'opacity-100');
                    cancelBtn.focus();
                });
            };

            submitBtn?.addEventListener('click', function () {
                const form = pendingForm;
                const submitter = pendingSubmitter;
                if (!form) return;
                form.dataset.confirmed = 'true';
                closeModal();
                if (typeof form.requestSubmit === 'function') {
                    form.requestSubmit(submitter && form.contains(submitter) ? submitter : undefined);
                } else {
                    form.submit();
                }
            });

            cancelBtn?.addEventListener('click', closeModal);
            closeBtn?.addEventListener('click', closeModal);
            modal?.addEventListener('click', function (e) {
                if (e.target === modal) closeModal();
            });
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape' && modal && !modal.classList.contains('hidden')) {
                    closeModal();
                }
            });
        })();

        // Status loading otomatis pada setiap tombol submit form (mencegah klik ganda & memberi umpan balik proses)
        document.addEventListener('submit', function (e) {
            const form = e.target;
            if (!form || form.tagName !== 'FORM') return;

            if (form.dataset.confirm && form.dataset.confirmed !== 'true') {
                e.preventDefault();
                if (window.__openConfirmModal) {
                    window.__openConfirmModal(form, e.submitter || null);
                }
                return;
            }

            if (form.dataset.noLoading) return;
            const btn = e.submitter || form.querySelector('button[type="submit"], button:not([type])');
            if (btn && !btn.disabled) {
                btn.disabled = true;
                btn.classList.add('opacity-75', 'cursor-wait');
                btn.dataset.originalText = btn.innerHTML;
                btn.innerHTML = '<span>Memproses…</span>';
            }
        });
    </script>
    <script>
        (() => {
            const badge = document.querySelector('[data-whatsapp-sidebar-unread]');
            if (!badge) return;

            const updateUnreadCounts = async () => {
                if (document.hidden) return;

                try {
                    const response = await fetch(badge.dataset.pollUrl, {
                        headers: { Accept: 'application/json' },
                        credentials: 'same-origin',
                    });
                    if (!response.ok) throw new Error(`Unread polling failed: ${response.status}`);

                    const data = await response.json();
                    document.querySelectorAll('[data-whatsapp-poll-error]').forEach((item) => {
                        item.classList.add('hidden');
                    });
                    const total = Number(data.total_unread) || 0;
                    badge.textContent = String(total);
                    badge.classList.toggle('hidden', total === 0);

                    document.querySelectorAll('[data-whatsapp-total-unread]').forEach((item) => {
                        item.textContent = `${total} pesan belum dibaca`;
                    });

                    document.querySelectorAll('[data-whatsapp-conversation-unread]').forEach((item) => {
                        const count = Number((data.conversations || {})[item.dataset.whatsappConversationUnread]) || 0;
                        item.textContent = `${count} belum dibaca`;
                        item.classList.toggle('hidden', count === 0);
                    });
                } catch (error) {
                    document.querySelectorAll('[data-whatsapp-poll-error]').forEach((item) => {
                        item.classList.remove('hidden');
                    });
                    console.error('WhatsApp Inbox unread count could not be refreshed.', error);
                }
            };

            updateUnreadCounts();
            window.setInterval(updateUnreadCounts, 30000);
            document.addEventListener('visibilitychange', updateUnreadCounts);
        })();
    </script>
</body>
</html>
