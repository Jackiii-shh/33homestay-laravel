@extends('layouts.app')
@section('title', 'Status Kamar')
@section('heading', 'Status Kamar')

@section('content')
<p class="mb-4 max-w-3xl text-sm text-slate-500">Kondisi setiap unit hari ini. Setelah check-out kamar otomatis berstatus <strong>Sedang dibersihkan</strong>; tandai <strong>Siap</strong> bila sudah bersih. Kamar yang sedang <strong>Maintenance</strong> tidak dapat dipesan.</p>
<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
    @foreach ($rooms as $row)
        @php $room = $row['room']; @endphp
        <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <p class="text-lg font-extrabold text-slate-900">{{ $room->code }}</p>
                    <p class="text-xs text-slate-500">{{ $room->type->name }} · maks. {{ $room->type->capacity }} orang</p>
                </div>
                <span class="rounded-full px-3 py-1 text-xs font-bold {{ $row['color'] }}">{{ $row['label'] }}</span>
            </div>
            @if ($row['reservation'])
                <a href="{{ route('reservations.show', $row['reservation']) }}" class="mt-3 block rounded-xl bg-slate-50 p-3 text-xs hover:bg-slate-100">
                    <span class="font-semibold text-slate-800">{{ $row['reservation']->guest_name }}</span><br>
                    {{ $row['reservation']->code }} · {{ $row['reservation']->check_in->translatedFormat('d M') }} → {{ $row['reservation']->check_out->translatedFormat('d M') }}
                </a>
            @endif
            <form method="POST" action="{{ route('rooms.status', $room) }}" class="mt-4 flex gap-2">
                @csrf
                <select name="status" class="flex-1 rounded-xl border-slate-300 text-sm focus:border-brand-500 focus:ring-brand-500">
                    @foreach (\App\Models\Room::STATUSES as $key => $label)
                        <option value="{{ $key }}" @selected($room->status === $key)>{{ $label }}</option>
                    @endforeach
                </select>
                <button class="rounded-xl bg-brand-600 px-4 text-sm font-bold text-white hover:bg-brand-700">Simpan</button>
            </form>
        </div>
    @endforeach
</div>

<section id="foto-kamar" class="mt-10 border-t border-slate-200 pt-8">
    <div class="mb-4">
        <h2 class="text-lg font-extrabold text-slate-900">Foto Tipe Kamar (Halaman Publik)</h2>
        <p class="mt-1 max-w-3xl text-sm text-slate-500">Unggah atau ganti foto yang tampil pada bagian <strong>Pilihan Kamar</strong> di halaman utama. Format JPG, PNG, atau WebP (maks. 2 MB).</p>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ($roomTypes as $type)
            <div class="flex flex-col overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200">
                <div class="relative h-40 w-full overflow-hidden bg-slate-100">
                    <img src="{{ $type->photoUrl() }}" alt="{{ $type->name }}"
                         class="h-full w-full object-cover" loading="lazy">
                    <span class="absolute left-3 top-3 rounded-full px-2.5 py-0.5 text-[11px] font-bold shadow {{ $type->hasCustomPhoto() ? 'bg-emerald-600 text-white' : 'bg-white/95 text-slate-700' }}">
                        {{ $type->hasCustomPhoto() ? 'Foto Kustom' : 'Foto Bawaan' }}
                    </span>
                </div>

                <div class="flex flex-1 flex-col p-4">
                    <p class="text-base font-extrabold text-slate-900">{{ $type->name }}</p>
                    <p class="text-xs text-slate-500">Maks. {{ $type->capacity }} orang</p>

                    <form method="POST" action="{{ route('rooms.types.photo.update', $type) }}" enctype="multipart/form-data" class="mt-4 space-y-2.5">
                        @csrf
                        <input type="file"
                               name="photo"
                               accept="image/jpeg,image/png,image/webp"
                               required
                               class="block w-full text-xs text-slate-600 file:mr-2 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-slate-700 hover:file:bg-slate-200">
                        <button type="submit" class="w-full rounded-xl bg-brand-600 px-3 py-2 text-xs font-bold text-white hover:bg-brand-700">
                            Simpan Foto
                        </button>
                    </form>

                    @if ($type->hasCustomPhoto())
                        <form method="POST" action="{{ route('rooms.types.photo.delete', $type) }}" class="mt-2">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="w-full rounded-xl border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-600 hover:bg-slate-50">
                                Kembalikan ke Foto Bawaan
                            </button>
                        </form>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
</section>
@endsection
