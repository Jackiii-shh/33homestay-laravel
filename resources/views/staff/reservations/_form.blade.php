@php
    $editing = isset($reservation);
    $locked = $editing && $reservation->status === \App\Models\Reservation::STATUS_CHECKED_IN;
    $inp = 'mt-1 w-full rounded-xl border-slate-300 text-sm focus:border-brand-500 focus:ring-brand-500 disabled:bg-slate-100 disabled:text-slate-500';
    $ci = old('check_in', $editing ? $reservation->check_in->toDateString() : ($prefill['check_in'] ?? today()->toDateString()));
    $ciTime = old('check_in_time', $editing ? ($reservation->checkInTimeInput() ?: config('homestay.checkin_time', '14:00')) : ($prefill['check_in_time'] ?? config('homestay.checkin_time', '14:00')));
    $co = old('check_out', $editing ? $reservation->check_out->toDateString() : ($prefill['check_out'] ?? today()->addDay()->toDateString()));
    $guests = old('guest_count', $editing ? $reservation->guest_count : ($prefill['guest_count'] ?? 2));
    $roomId = old('room_id', $editing ? $reservation->room_id : ($prefill['room_id'] ?? ''));
@endphp

<form method="POST" action="{{ $editing ? route('reservations.update', $reservation) : route('reservations.store') }}"
      x-data="roomPicker({
          ci: @js($ci), checkInTime: @js($ciTime), co: @js($co), guests: @js((int) $guests), extraBeds: @js((int) old('extra_beds', 0)), room: @js((string) $roomId),
          guestName: @js(old('guest_name', $reservation->guest_name ?? '')),
          guestCity: @js(old('guest_city', $reservation->guest_city ?? '')),
          guestPhone: @js(old('guest_phone', $reservation->guest_phone ?? '')),
          notes: @js(old('notes', $reservation->notes ?? '')),
          rentalType: @js(old('rental_type', $reservation->rental_type ?? 'harian')),
          ignore: @js($editing ? $reservation->id : null), locked: @js($locked), url: @js(route('staff.api.rooms')),
          extractUrl: @js(route('staff.api.extract-wa')),
          fallback: @js($rooms->map(fn ($r) => ['id' => $r->id, 'label' => $r->code.' - '.$r->type->name, 'type_slug' => $r->type->slug, 'total' => null])->values())
      })"
      class="grid gap-6 lg:grid-cols-3">
    @csrf
    @if ($editing) @method('PUT') @endif

    <div class="space-y-5 rounded-2xl bg-white p-4 sm:p-6 shadow-sm ring-1 ring-slate-200 lg:col-span-2">
        @unless ($editing)
            {{-- Smart WhatsApp Extractor (Project Plan Hal. 14, 20, & 25) --}}
            <div class="rounded-2xl border border-emerald-200 bg-emerald-50/60 p-4">
                <div class="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
                    <div class="flex items-center gap-2 text-sm font-bold text-emerald-950">
                        <x-icon name="bot" class="h-4 w-4 text-emerald-700" />
                        <span>Smart WhatsApp Extractor (Isi Form Otomatis)</span>
                    </div>
                    <span class="text-[11px] font-medium text-emerald-700">Bagian yang tidak disebut akan dikosongkan & ditandai</span>
                </div>
                <textarea x-model="waRaw" rows="3" maxlength="2000"
                          placeholder="Tempel pesan WhatsApp pelanggan di sini (contoh: Halo kak, saya Budi dari Bekasi mau pesan kamar Mezanin check-in 2026-12-24 sampai 2026-12-26 untuk 4 orang, bawa Mobil)..."
                          class="mt-2.5 w-full rounded-xl border-emerald-300 bg-white text-xs sm:text-sm focus:border-emerald-600 focus:ring-emerald-600"></textarea>
                <div class="mt-2.5 flex flex-wrap items-center justify-between gap-2">
                    <button type="button" @click="extractWa()" :disabled="extracting"
                            class="inline-flex items-center gap-2 rounded-xl bg-emerald-700 px-4 py-2 text-xs font-bold text-white shadow-sm hover:bg-emerald-800 disabled:opacity-50 transition">
                        <x-icon name="file-check" class="h-3.5 w-3.5" />
                        <span x-text="extracting ? 'Mengekstrak pesan…' : 'Isi Otomatis dari Pesan WA'"></span>
                    </button>
                    <template x-if="extractError">
                        <span class="text-xs font-semibold text-rose-700" x-text="extractError"></span>
                    </template>
                </div>
                <template x-if="extractNotice">
                    <div class="mt-3 rounded-xl bg-white p-3 text-xs ring-1 ring-emerald-200">
                        <p class="font-semibold text-emerald-900" x-text="extractNotice"></p>
                        <template x-if="missingLabels.length > 0">
                            <p class="mt-1 text-amber-800">
                                <strong>Belum disebut di pesan (mohon lengkapi manual):</strong>
                                <span x-text="missingLabels.join(', ')"></span>
                            </p>
                        </template>
                    </div>
                </template>
            </div>
        @endunless

        <h2 class="font-bold text-slate-900">Data tamu</h2>
        <div class="grid gap-4 sm:grid-cols-2">
            <label class="block text-sm font-semibold text-slate-700 sm:col-span-2">
                <div class="flex items-center justify-between">
                    <span>Nama tamu *</span>
                    <span x-show="isMissing('guest_name')" x-cloak class="rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-bold text-amber-800">Belum disebut di chat</span>
                </div>
                <input type="text" name="guest_name" x-model="guestName" required maxlength="100"
                       :class="isMissing('guest_name') ? 'ring-2 ring-amber-400 bg-amber-50/40' : ''"
                       class="{{ $inp }}">
            </label>
            <label class="block text-sm font-semibold text-slate-700">
                <div class="flex items-center justify-between">
                    <span>Asal kota</span>
                    <span x-show="isMissing('guest_city')" x-cloak class="rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-bold text-amber-800">Belum disebut</span>
                </div>
                <input type="text" name="guest_city" x-model="guestCity" maxlength="80"
                       :class="isMissing('guest_city') ? 'ring-2 ring-amber-400 bg-amber-50/40' : ''"
                       class="{{ $inp }}">
            </label>
            <label class="block text-sm font-semibold text-slate-700">No. HP / WhatsApp
                <input type="tel" name="guest_phone" x-model="guestPhone"
                       @input="guestPhone = guestPhone.replace(/[^0-9]/g, '')"
                       inputmode="numeric" pattern="[0-9]{8,15}" maxlength="15"
                       title="Masukkan hanya angka (8–15 digit, contoh: 081234567890)"
                       placeholder="08xxxxxxxxxx" class="{{ $inp }}">
                <span class="mt-1 block text-xs font-normal text-slate-400">Hanya angka (8–15 digit), untuk mengirim invoice via WhatsApp. Jangan isi data identitas sensitif (KTP, dll).</span>
            </label>
        </div>

        <div class="flex flex-col gap-2 pt-2 sm:flex-row sm:items-center sm:justify-between">
            <h2 class="font-bold text-slate-900">Jadwal & kamar</h2>
            <div class="flex flex-wrap items-center gap-x-4 gap-y-2 text-xs">
                <label class="flex items-center gap-1.5 cursor-pointer font-medium text-slate-700">
                    <input type="radio" name="rental_type" value="harian" x-model="rentalType" @change="onRentalTypeChange()" class="text-primary-600">
                    <span>Sewa Harian (Menginap)</span>
                </label>
                <label class="flex items-center gap-1.5 cursor-pointer font-medium text-emerald-700">
                    <input type="radio" name="rental_type" value="transit" x-model="rentalType" @change="onRentalTypeChange()" class="text-emerald-600">
                    <span class="inline-flex items-center gap-1"><span class="h-2 w-2 rounded-full bg-emerald-500"></span>Transit (Day-Use)</span>
                </label>
            </div>
        </div>
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <label class="block text-sm font-semibold text-slate-700">
                <div class="flex items-center justify-between">
                    <span>Check-in *</span>
                    <span x-show="isMissing('check_in')" x-cloak class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-800">Belum disebut</span>
                </div>
                <input type="date" name="check_in" x-model="ci" @change="syncOut()" required {{ $editing ? '' : 'min='.today()->toDateString() }} @if ($locked) readonly @endif
                       :class="isMissing('check_in') ? 'ring-2 ring-amber-400 bg-amber-50/40' : ''"
                       class="{{ $inp }}">
            </label>
            <label class="block text-sm font-semibold text-slate-700">
                <div class="flex items-center justify-between">
                    <span>Jam Check-in *</span>
                    <span x-show="isMissing('check_in_time')" x-cloak class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-800">Belum disebut</span>
                </div>
                <input type="time" name="check_in_time" x-model="checkInTime" required @if ($locked) readonly @endif
                       :class="isMissing('check_in_time') ? 'ring-2 ring-amber-400 bg-amber-50/40' : ''"
                       class="{{ $inp }}">
                <span class="mt-1 block text-xs font-normal text-slate-400">Perkiraan jam tiba tamu (WIB).</span>
            </label>
            <label class="block text-sm font-semibold text-slate-700">
                <div class="flex items-center justify-between">
                    <span x-text="rentalType === 'transit' ? 'Check-out (Hari Sama) *' : 'Check-out *'">Check-out *</span>
                    <span x-show="isMissing('check_out')" x-cloak class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-800">Belum disebut</span>
                </div>
                <input type="date" name="check_out" x-model="co" @change="load()" :min="ci" :readonly="rentalType === 'transit'" required
                       :class="isMissing('check_out') ? 'ring-2 ring-amber-400 bg-amber-50/40' : ''"
                       class="{{ $inp }}">
                @if ($locked)<span class="mt-1 block text-xs font-normal text-slate-400">Tamu sudah check-in: hanya check-out yang dapat diubah (perpanjang/persingkat).</span>@endif
            </label>
            <label class="block text-sm font-semibold text-slate-700">
                <div class="flex items-center justify-between">
                    <span>Jumlah tamu *</span>
                    <span x-show="isMissing('guest_count')" x-cloak class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-800">Belum disebut</span>
                </div>
                <input type="number" name="guest_count" x-model="guests" @change="load()" min="1" max="10" required
                       :class="isMissing('guest_count') ? 'ring-2 ring-amber-400 bg-amber-50/40' : ''"
                       class="{{ $inp }}">
                <span x-show="extraGuestsInfo" x-text="extraGuestsInfo" x-cloak class="mt-1 block text-xs font-normal text-amber-700"></span>
            </label>
            <label class="block text-sm font-semibold text-slate-700">
                <span>Extra bed (opsional · {{ rupiah(config('homestay.extra_bed_fee')) }}/malam)</span>
                <input type="number" name="extra_beds" x-model="extraBeds" @change="load()" min="0" max="5" class="{{ $inp }}">
            </label>
        </div>

        @if ($locked)
            <p class="rounded-xl bg-slate-50 p-3 text-sm">Kamar: <strong>{{ $reservation->room->code }}</strong> ({{ $reservation->room->type->name }})</p>
        @else
            <label class="block text-sm font-semibold text-slate-700">
                <div class="flex items-center justify-between">
                    <span>Kamar tersedia *</span>
                    <span x-show="isMissing('room_type')" x-cloak class="rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-bold text-amber-800">Tipe kamar belum disebut di chat</span>
                </div>
                <select name="room_id" x-model="room" required class="{{ $inp }}">
                    <option value="">— pilih kamar yang tersedia —</option>
                    <template x-for="o in options" :key="o.id">
                        <option :value="o.id" x-text="o.label" :selected="String(o.id) === String(room)"></option>
                    </template>
                </select>
                <span class="mt-1 block text-xs font-normal" :class="info ? 'text-amber-700' : 'text-slate-400'"
                      x-text="loading ? 'Memeriksa ketersediaan…' : (info || (options.length ? options.length + ' unit tersedia untuk tanggal ini.' : 'Tidak ada unit tersedia pada tanggal ini.'))"></span>
            </label>
        @endif

        @unless ($editing)
            <label class="block text-sm font-semibold text-slate-700">Kanal pemesanan *
                <select name="channel" required class="{{ $inp }}">
                    @foreach (\App\Models\Reservation::CHANNELS as $key => $label)
                        <option value="{{ $key }}" @selected(old('channel', 'whatsapp') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
                <span class="mt-1 block text-xs font-normal text-slate-400">Pesanan dari OTA langsung berstatus Terkonfirmasi (dibayar via OTA). Pesanan WhatsApp/walk-in menunggu DP.</span>
            </label>
        @endunless

        <label class="block text-sm font-semibold text-slate-700">Catatan
            <textarea name="notes" x-model="notes" rows="2" maxlength="500" class="{{ $inp }}"></textarea>
        </label>
    </div>

    <aside class="space-y-4">
        <div class="rounded-2xl bg-brand-900 p-4 sm:p-6 text-white shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wider text-brand-200">Ringkasan</p>
            <p class="mt-3 text-sm text-brand-100">
                <span x-text="rentalType === 'transit' ? 'Transit (Day-Use)' : ((nights || '-') + ' malam')"></span>
                <span x-show="checkInTime" x-cloak> · Tiba <strong x-text="checkInTime + ' WIB'"></strong></span>
            </p>
            <p class="mt-1 text-3xl font-extrabold" x-text="total !== null ? rp(total) : (room ? 'Dihitung saat disimpan' : '—')"></p>
            <p class="mt-1.5 text-xs text-brand-200" x-show="breakdown" x-text="breakdown" x-cloak></p>
            @unless ($editing)
                <p class="mt-3 text-xs text-brand-200">Setelah disimpan, tanggal kamar langsung <strong>terblokir</strong> di kalender. DP minimal {{ config('homestay.dp_percentage') }}% dalam {{ config('homestay.dp_deadline_hours') }} jam, bila terlambat reservasi batal otomatis.</p>
            @endunless
        </div>
        <button type="submit" class="w-full rounded-xl bg-brand-600 py-3 font-bold text-white hover:bg-brand-700">{{ $editing ? 'Simpan perubahan' : 'Simpan reservasi' }}</button>
        <a href="{{ $editing ? route('reservations.show', $reservation) : route('staff.dashboard') }}" class="block text-center text-sm text-slate-500 hover:text-slate-700">Batal</a>
        <p class="rounded-xl bg-amber-50 p-3 text-xs text-amber-800 flex items-start gap-2"><x-icon name="shield-check" class="h-4 w-4 text-amber-700 flex-shrink-0 mt-0.5" /> <span>Sistem memeriksa bentrok tanggal sekali lagi saat disimpan. Bila kamar sudah dipesan, penyimpanan ditolak dan alternatif ditampilkan.</span></p>
    </aside>
</form>

@push('scripts')
<script>
function roomPicker(cfg) {
    return {
        ci: cfg.ci, checkInTime: cfg.checkInTime || '', co: cfg.co, guests: cfg.guests, extraBeds: cfg.extraBeds || 0, room: cfg.room, locked: cfg.locked,
        guestName: cfg.guestName || '', guestCity: cfg.guestCity || '', guestPhone: cfg.guestPhone || '', notes: cfg.notes || '',
        options: cfg.fallback, nights: 0, loading: false, info: '', rentalType: cfg.rentalType || 'harian',
        waRaw: '', extracting: false, extractError: '', extractNotice: '', missingFields: [], missingLabels: [], preferredTypeSlug: null,
        get total() {
            const o = this.options.find(x => String(x.id) === String(this.room));
            return o && o.total !== null && o.total !== undefined ? o.total : null;
        },
        get breakdown() {
            const o = this.options.find(x => String(x.id) === String(this.room));
            return o && o.breakdown ? o.breakdown : '';
        },
        get extraGuestsInfo() {
            const o = this.options.find(x => String(x.id) === String(this.room));
            if (o && o.extra_guests > 0) {
                return '+' + o.extra_guests + ' tamu tambahan di atas kapasitas standar (' + this.rp(o.extra_guest_fee) + ').';
            }
            return '';
        },
        isMissing(field) {
            return this.missingFields.includes(field);
        },
        rp(n) { return 'Rp ' + new Intl.NumberFormat('id-ID').format(n); },
        init() { if (!this.locked && this.ci && this.co) this.load(); else if (this.ci && this.co) this.calcNights(); },
        onRentalTypeChange() {
            if (this.rentalType === 'transit') {
                this.co = this.ci;
            } else {
                if (this.co <= this.ci) {
                    const d = new Date(this.ci + 'T00:00:00'); d.setDate(d.getDate() + 1);
                    const p = n => String(n).padStart(2, '0');
                    this.co = d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate());
                }
            }
            this.load();
        },
        calcNights() {
            if (this.rentalType === 'transit' || this.ci === this.co) {
                this.nights = 0;
            } else {
                const a = new Date(this.ci + 'T00:00:00'), b = new Date(this.co + 'T00:00:00');
                this.nights = Math.max(0, Math.round((b - a) / 86400000));
            }
        },
        syncOut() {
            if (this.rentalType === 'transit') {
                this.co = this.ci;
            } else if (this.ci && (!this.co || this.co <= this.ci)) {
                const d = new Date(this.ci + 'T00:00:00'); d.setDate(d.getDate() + 1);
                const p = n => String(n).padStart(2, '0');
                this.co = d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate());
            }
            this.load();
        },
        async load() {
            this.calcNights();
            if (this.locked || !this.ci || !this.co) return;
            if (this.rentalType === 'harian' && this.co <= this.ci) return;
            this.loading = true;
            try {
                const q = new URLSearchParams({ check_in: this.ci, check_out: this.co, guests: this.guests || '', extra_beds: this.extraBeds || 0 });
                if (cfg.ignore) q.set('ignore', cfg.ignore);
                const res = await fetch(cfg.url + '?' + q.toString(), { headers: { 'Accept': 'application/json' } });
                if (!res.ok) throw new Error('HTTP ' + res.status);
                const data = await res.json();
                this.nights = data.nights; this.options = data.rooms;
                if (this.preferredTypeSlug) {
                    const matched = this.options.find(o => o.type_slug === this.preferredTypeSlug);
                    if (matched) this.room = String(matched.id);
                    this.preferredTypeSlug = null;
                }
                if (this.room && !this.options.find(o => String(o.id) === String(this.room))) {
                    this.info = 'Kamar yang dipilih sebelumnya tidak tersedia pada tanggal/jumlah tamu ini.'; this.room = '';
                } else { this.info = ''; }
            } catch (e) { this.info = 'Gagal memeriksa ketersediaan. Muat ulang halaman.'; }
            this.loading = false;
        },
        async extractWa() {
            this.extractError = '';
            this.extractNotice = '';
            if (!this.waRaw || !this.waRaw.trim()) {
                this.extractError = 'Silakan tempel pesan WhatsApp pelanggan terlebih dahulu.';
                return;
            }
            this.extracting = true;
            try {
                const res = await fetch(cfg.extractUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content
                    },
                    body: JSON.stringify({ message: this.waRaw })
                });
                const data = await res.json();
                if (!res.ok) {
                    this.extractError = (data.errors && data.errors.message && data.errors.message[0]) || data.message || 'Gagal mengekstrak pesan WhatsApp.';
                    this.extracting = false;
                    return;
                }
                const ex = data.extracted || {};
                this.missingFields = data.missing_fields || [];
                this.missingLabels = data.missing_labels || [];
                this.extractNotice = data.notice || 'Pesan berhasil diekstrak.';

                // Isi hanya yang ditemukan; yang tidak disebut dikosongkan (tidak ditebak)
                this.guestName = ex.guest_name || '';
                this.guestCity = ex.guest_city || '';
                if (ex.guest_phone) this.guestPhone = String(ex.guest_phone).replace(/[^0-9]/g, '').slice(0, 15);
                if (ex.guest_count) this.guests = ex.guest_count;
                if (ex.rental_type) this.rentalType = ex.rental_type;
                if (ex.check_in) this.ci = ex.check_in;
                this.checkInTime = ex.check_in_time || '';
                if (ex.check_out) this.co = ex.check_out;
                this.preferredTypeSlug = ex.room_type || null;

                const noteParts = [];
                if (ex.check_out_time) noteParts.push('Jam Check-out: ' + ex.check_out_time);
                if (ex.vehicle) noteParts.push('Kendaraan: ' + ex.vehicle);
                if (noteParts.length) {
                    this.notes = (this.notes ? this.notes + ' | ' : '') + noteParts.join(', ');
                }

                if (this.ci && this.co) {
                    await this.load();
                }
            } catch (e) {
                this.extractError = 'Layanan ekstraksi sedang tidak tersedia. Silakan isi form secara manual.';
            }
            this.extracting = false;
        }
    };
}
</script>
@endpush
