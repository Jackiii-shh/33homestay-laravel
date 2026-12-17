"""Pemahaman pesan lanjutan untuk ketersediaan kamar.

Urutan: (1) aturan deterministik, (2) Gemini hanya bila aturan tidak cukup dan bot memang sedang menunggu tanggal.
Tidak menebak bulan atau tanggal. Keluaran dipakai Laravel; ketersediaan dan harga tetap dihitung dari database oleh Laravel.
"""
import re
from datetime import date, timedelta

from service import generasi
from service.ekstrak import BULAN, POLA_BULAN, ekstrak, _tanggal
from service.generasi import angka_dalam_teks

PENANDA_MENUNGGU = ('tanggal check-in dan check-out', 'bulannya bulan apa', 'check-out-nya tanggal berapa')
NAMA_BULAN = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember']
KATA_TANGGAL = re.compile(r'\b(tanggal|tgl|check[\s-]?in|check[\s-]?out|cek[\s-]?in|cek[\s-]?out|checkin|checkout|malam)\b')
UMUM = re.compile(r'\b(ada\s+kamar|kamar\s+(kosong|tersedia|ready)|yang\s+kosong|masih\s+ada\s+kamar)\b')
RELATIF = {'hari ini': 0, 'besok': 1, 'lusa': 2}
TAK_PASTI = re.compile(r'\b(weekend|akhir pekan|minggu depan|bulan depan|tahun baru|libur|lebaran|natal)\b')


def _bersih_riwayat(riwayat):
    hasil = []
    if isinstance(riwayat, list):
        for x in riwayat[-8:]:
            if isinstance(x, dict) and x.get('role') in ('user', 'assistant') and isinstance(x.get('content'), str) and x['content'].strip():
                hasil.append({'role': x['role'], 'content': x['content'].strip()[:800]})
    return hasil


def menunggu_tanggal(riwayat):
    r = _bersih_riwayat(riwayat)
    return bool(r and r[-1]['role'] == 'assistant' and any(p in r[-1]['content'].lower() for p in PENANDA_MENUNGGU))


def _angka_tanggal(low):
    """Angka 1-31 yang tampak sebagai tanggal (bukan jumlah orang, malam, jam, harga, atau tahun)."""
    sisa = re.sub(r'\b\d{1,2}\s*(?:orang|org|tamu|pax|malam|jam|ribu|rb|k)\b', ' ', low)
    sisa = re.sub(r'\b\d{1,2}[.:]\d{2}\b', ' ', sisa)
    sisa = re.sub(r'\b\d{3,}\b', ' ', sisa)
    return [int(a) for a in re.findall(r'\b(\d{1,2})\b', sisa) if 1 <= int(a) <= 31]


def _tipe(teks, pelanggan_sebelumnya):
    t = ekstrak(teks)['extracted']['room_type']
    if t:
        return t
    for x in reversed(pelanggan_sebelumnya[-6:]):
        t = ekstrak(x)['extracted']['room_type']
        if t:
            return t
        if UMUM.search(x.lower()):   # pertanyaan umum tanpa tipe ("ada kamar kosong?") membatalkan tipe dari pesan yang lebih lama
            return None
    return None


def _jadi_tanggal(h, hari):
    """Bangun check_in/check_out dari angka terstruktur (hasil Gemini yang sudah divalidasi). Bulan wajib ada."""
    if not h.get('bulan') or not h.get('tgl_masuk'):
        return None, None
    tahun = h.get('tahun') or hari.year
    masuk = _tanggal(h['tgl_masuk'], h['bulan'], None, tahun)
    if not masuk:
        return None, None
    if not h.get('tahun') and masuk < hari:
        masuk = _tanggal(h['tgl_masuk'], h['bulan'], None, tahun + 1)
        if not masuk:
            return None, None
    keluar = None
    if h.get('tgl_keluar'):
        keluar = _tanggal(h['tgl_keluar'], masuk.month, None, masuk.year)
        if keluar is None or keluar <= masuk:
            bln = masuk.month % 12 + 1
            keluar = _tanggal(h['tgl_keluar'], bln, None, masuk.year + (1 if masuk.month == 12 else 0))
    elif h.get('malam'):
        keluar = masuk + timedelta(days=h['malam'])
    return masuk, keluar


def pahami(teks, riwayat=None, hari_ini=None):
    hari = hari_ini or date.today()
    r = _bersih_riwayat(riwayat)
    pelanggan = [x['content'] for x in r if x['role'] == 'user']
    low = ' '.join(str(teks).lower().split())
    out = dict(sumber='aturan', menunggu_tanggal=menunggu_tanggal(r), room_type=_tipe(teks, pelanggan),
               check_in=None, check_out=None, guests=None, kurang=[], pertanyaan_balik=None)
    e = ekstrak(teks, hari)['extracted']
    out['guests'] = e['guest_count']

    # 1. tanggal eksplisit lengkap dengan bulan
    if e['check_in']:
        out['check_in'], out['check_out'] = e['check_in'], e['check_out']
        if not e['check_out']:
            out['kurang'] = ['check_out']
            out['pertanyaan_balik'] = 'Check-out-nya tanggal berapa, Kak? Atau berapa malam menginap?'
        return out

    # 2. hari ini / besok / lusa
    hit = [(m.start(), RELATIF[m.group(1)]) for m in re.finditer(r'\b(hari ini|besok|lusa)\b', low)]
    if hit:
        hit.sort()
        masuk = hari + timedelta(days=hit[0][1])
        out['check_in'] = masuk.isoformat()
        if len(hit) > 1:
            out['check_out'] = (hari + timedelta(days=hit[1][1])).isoformat()
        elif e['nights']:
            out['check_out'] = (masuk + timedelta(days=e['nights'])).isoformat()
        else:
            out['kurang'] = ['check_out']
            out['pertanyaan_balik'] = 'Check-out-nya tanggal berapa, Kak? Atau berapa malam menginap?'
        return out

    ada_bulan = bool(re.search(rf'\b({POLA_BULAN})\b', low))
    angka = _angka_tanggal(low)
    kontekstual = out['menunggu_tanggal'] or bool(KATA_TANGGAL.search(low)) or bool(TAK_PASTI.search(low))

    # 3. kata yang tidak menunjuk tanggal pasti (weekend, libur): jangan menebak
    if kontekstual and TAK_PASTI.search(low) and not angka:
        out['kurang'] = ['tanggal']
        out['pertanyaan_balik'] = 'Boleh, Kak 😊 Tanggal check-in dan check-out-nya kapan, dan bulan berapa? Contoh: 24 sampai 26 Desember.'
        return out

    # 4. ada angka tanggal tetapi bulan tidak disebut
    if angka and not ada_bulan and kontekstual:
        contoh = f'{angka[0]} sampai {angka[1]}' if len(angka) > 1 else f'{angka[0]} sampai {min(angka[0] + 2, 28)}'
        out['kurang'] = ['bulan']
        out['pertanyaan_balik'] = f'Bulannya bulan apa, Kak? Contoh: {contoh} {NAMA_BULAN[hari.month]}.'
        return out

    # 4b. bulan saja, sedangkan pesan pelanggan sebelumnya berisi tanggal tanpa bulan ("12-13" lalu "desember")
    if ada_bulan and not angka and out['menunggu_tanggal'] and pelanggan:
        sblm = pelanggan[-1].lower()
        if _angka_tanggal(sblm) and not re.search(rf'\b({POLA_BULAN})\b', sblm):
            e2 = ekstrak(f'{pelanggan[-1]} {teks}', hari)['extracted']
            if e2['check_in']:
                out['check_in'], out['check_out'] = e2['check_in'], e2['check_out']
                if not e2['check_out']:
                    out['kurang'] = ['check_out']
                    out['pertanyaan_balik'] = 'Check-out-nya tanggal berapa, Kak? Atau berapa malam menginap?'
                return out

    # 4c. bot menunggu tanggal tetapi pesan ini tidak menyebut tanggal sama sekali: bukan jawaban tanggal, biarkan alur biasa
    if out['menunggu_tanggal'] and not (ada_bulan or angka or TAK_PASTI.search(low) or KATA_TANGGAL.search(low) or angka_dalam_teks(re.sub(r'\d+', ' ', teks))):
        return out

    # 5. hanya bulan, tanpa tanggal, dan bot sedang menunggu tanggal
    if ada_bulan and not angka and out['menunggu_tanggal'] and len(low.split()) <= 4:
        bln = NAMA_BULAN[BULAN[re.search(rf'\b({POLA_BULAN})\b', low).group(1)]]
        out['kurang'] = ['tanggal']
        out['pertanyaan_balik'] = f'Boleh, Kak 😊 Tanggal check-in dan check-out-nya kapan di bulan {bln}? Contoh: 24 sampai 26 {bln}.'
        return out

    # 6. Gemini hanya saat bot menunggu tanggal dan aturan di atas tidak cukup
    if out['menunggu_tanggal']:
        g = generasi.pahami(teks, pelanggan)
        if g:
            h, sumber, _ = g
            out['sumber'] = sumber
            out['guests'] = out['guests'] or h.get('tamu')
            out['room_type'] = out['room_type'] or h.get('tipe_kamar')
            masuk, keluar = _jadi_tanggal(h, hari)
            if masuk:
                out['check_in'] = masuk.isoformat()
                out['check_out'] = keluar.isoformat() if keluar else None
                if not keluar:
                    out['kurang'] = ['check_out']
                    out['pertanyaan_balik'] = 'Check-out-nya tanggal berapa, Kak? Atau berapa malam menginap?'
                return out
        out['kurang'] = ['tanggal']
        out['pertanyaan_balik'] = 'Boleh, Kak 😊 Tanggal check-in dan check-out-nya kapan, dan bulan berapa? Contoh: 24 sampai 26 Desember.'
    return out