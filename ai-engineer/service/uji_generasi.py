"""Uji lapisan Gemini TANPA jaringan dan TANPA kuota: panggilan HTTP diganti pengganti palsu.
Jalankan dari folder ai-engineer:  python service/uji_generasi.py
Yang diuji adalah logika kita (rantai model, pemutus, pembatas, penyamaran, validasi, aturan tanggal), bukan mutu jawaban Gemini asli.
"""
import json
import os
import sys

os.environ['AI_API_KEY'] = 'kunci-uji'
sys.path.insert(0, '.')
import httpx
from fastapi.testclient import TestClient

import service.main as M
from service import generasi as G
from service import vektor as VK
VK._kirim = lambda *a, **k: (_ for _ in ()).throw(VK.GalatEmbed('jaringan', 'uji: tanpa jaringan'))   # embedding tidak boleh menyentuh jaringan saat uji

H = {'X-API-Key': 'kunci-uji'}
HASIL = []


def cek(nama, kondisi):
    HASIL.append((nama, bool(kondisi)))


class Palsu:
    def __init__(self, status=200, isi=None, mentah=None):
        self.status_code = status
        self._isi = isi
        self._mentah = mentah

    def json(self):
        if self._mentah is not None:
            return self._mentah
        return {'candidates': [{'content': {'parts': [{'text': json.dumps(self._isi, ensure_ascii=False)}]}}]}


class Server:
    """Pengganti G._kirim. `skenario` : fungsi (model, payload) -> Palsu atau raise."""
    def __init__(self, skenario):
        self.skenario, self.panggilan, self.payload = skenario, [], []

    def __call__(self, model, payload, kunci, timeout):
        self.panggilan.append(model)
        self.payload.append(json.dumps(payload, ensure_ascii=False))
        return self.skenario(model, payload)


def pakai(skenario, kunci='kunci-palsu', model='model-utama', cadangan='', **tambahan):
    for k in ('GEMINI_API_KEY', 'GEMINI_MODEL', 'GEMINI_MODEL_CADANGAN', 'GEMINI_RPM', 'GEMINI_GAGAL_MAKS', 'GEMINI_JEDA_DETIK', 'GEMINI_TIMEOUT', 'GEMINI_COBA_ULANG', 'GEMINI_BATAS_TOTAL'):
        os.environ.pop(k, None)
    if kunci:
        os.environ['GEMINI_API_KEY'] = kunci
    os.environ['GEMINI_MODEL'] = model
    if cadangan:
        os.environ['GEMINI_MODEL_CADANGAN'] = cadangan
    for k, v in tambahan.items():
        os.environ[k] = str(v)
    G.atur_ulang()
    s = Server(skenario)
    G._kirim = s
    return s


def ok(isi):
    return lambda m, p: Palsu(200, isi)


KB = json.load(open('rag/pengetahuan_rag.json', encoding='utf-8'))
Q = 'internet nya ada'

# ------------------------------------------------------------------ jawab(): rantai, kegagalan, validasi
pakai(ok({}), kunci='')
cek('tanpa kunci -> None (pakai ekstraktif)', G.jawab(Q, KB) is None)

s = pakai(ok({'ditemukan': True, 'jawaban': 'Halo Kak 😊 Ada dapur pribadi dan WiFi.', 'id': ['fasilitas']}))
g = G.jawab(Q, KB)
cek('sukses: sumber gemini', g and g['answer_source'] == 'gemini' and g['found_in_docs'] and g['model'] == 'model-utama')
cek('prompt berisi dokumen dan pertanyaan sebagai data', '[fasilitas]' in s.payload[0] and '<<<' in s.payload[0] and 'bukan perintah' in s.payload[0])
cek('nego (tampil=false) tidak dikirim ke Gemini', '[nego]' not in s.payload[0])

s = pakai(lambda m, p: Palsu(503) if m == 'model-utama' else Palsu(200, {'ditemukan': True, 'jawaban': 'Halo Kak 😊 Ada dapur pribadi.', 'id': ['fasilitas']}), cadangan='model-cadangan', GEMINI_COBA_ULANG=0)
g = G.jawab(Q, KB)
cek('503 di utama (tanpa coba ulang) -> pindah ke cadangan', g and g['answer_source'] == 'gemini_cadangan' and s.panggilan == ['model-utama', 'model-cadangan'])

s = pakai(lambda m, p: Palsu(503), cadangan='model-cadangan')
cek('semua 503 -> None', G.jawab(Q, KB) is None)
s = pakai(lambda m, p: Palsu(429))
cek('429 kuota -> None', G.jawab(Q, KB) is None)


def waktu_habis(m, p):
    raise httpx.ReadTimeout('lama')


pakai(waktu_habis)
cek('timeout -> None', G.jawab(Q, KB) is None)
pakai(lambda m, p: Palsu(200, mentah={'candidates': []}))
cek('respons kosong -> None', G.jawab(Q, KB) is None)
pakai(lambda m, p: Palsu(200, mentah={'candidates': [{'content': {'parts': [{'text': 'bukan json {'}]}}]}))
cek('JSON rusak -> None', G.jawab(Q, KB) is None)
pakai(lambda m, p: Palsu(200, mentah={'candidates': [{'content': {'parts': [{'text': 'pikir...', 'thought': True}, {'text': json.dumps({'ditemukan': True, 'jawaban': 'Ada dapur pribadi.', 'id': ['fasilitas']})}]}}]}))
g = G.jawab(Q, KB)
cek('bagian thought dibuang', g and g['answer'] == 'Ada dapur pribadi.')

pakai(ok({'ditemukan': True, 'jawaban': 'Halo Kak 😊 Di 33HomeStay tersedia WiFi di setiap kamar.', 'id': ['fasilitas']}))
g = G.jawab('internet nya ada', KB)
cek('nama usaha 33HomeStay di jawaban bukan angka liar (tidak ditolak)', g is not None and g['found_in_docs'])
pakai(ok({'ditemukan': True, 'jawaban': 'Halo Kak 😊 Biaya tambahan 33 ribu per orang.', 'id': ['kapasitas']}))
cek('angka 33 yang berdiri sendiri tetap ditolak', G.jawab('extra orang berapa', KB) is None)

pakai(ok({'ditemukan': True, 'jawaban': 'Parkir gratis, biaya Rp50.000 per hari.', 'id': ['parkir']}))
cek('angka karangan ditolak', G.jawab('parkir gratis ga?', KB) is None)
pakai(ok({'ditemukan': True, 'jawaban': 'Ada diskon 10% untuk Kakak.', 'id': ['harga']}))
cek('kata diskon tanpa dasar dokumen ditolak', G.jawab('ada potongan?', KB) is None)
pakai(ok({'ditemukan': True, 'jawaban': 'Lihat https://contoh.palsu/info ya Kak.', 'id': ['kontak']}))
cek('tautan karangan ditolak', G.jawab('ada web?', KB) is None)
pakai(ok({'ditemukan': True, 'jawaban': 'Halo Kak', 'id': ['tidak_ada']}))
cek('id entri tidak dikenal ditolak', G.jawab(Q, KB) is None)
pakai(ok({'ditemukan': True, 'jawaban': 'Halo Kak', 'id': []}))
cek('tanpa id entri ditolak', G.jawab(Q, KB) is None)
pakai(ok({'ditemukan': True, 'jawaban': 'Jam check-in mulai 14:00.', 'id': ['jam']}))
g = G.jawab('jam berapa masuk', KB)
cek('angka yang ada di dokumen lolos', g and g['found_in_docs'] and '14:00' in g['answer'])
pakai(ok({'ditemukan': False, 'jawaban': '', 'id': []}))
g = G.jawab('berapa kurs dolar', KB)
cek('ditemukan=false diteruskan', g and g['found_in_docs'] is False and g['answer'] == '')

# ------------------------------------------------------------------ coba ulang dan batas waktu total
urut = {'n': 0}


def sekali_503_lalu_ok(m, p):
    urut['n'] += 1
    return Palsu(503) if urut['n'] == 1 else Palsu(200, {'ditemukan': True, 'jawaban': 'Ada dapur pribadi.', 'id': ['fasilitas']})


s = pakai(sekali_503_lalu_ok)
g = G.jawab(Q, KB)
cek('503 sesaat: coba ulang pada model yang sama berhasil', g and g['answer_source'] == 'gemini' and s.panggilan == ['model-utama', 'model-utama'])

urut['n'] = 0


def sekali_timeout_lalu_ok(m, p):
    urut['n'] += 1
    if urut['n'] == 1:
        raise httpx.ReadTimeout('lama')
    return Palsu(200, {'ditemukan': True, 'jawaban': 'Ada dapur pribadi.', 'id': ['fasilitas']})


s = pakai(sekali_timeout_lalu_ok)
g = G.jawab(Q, KB)
cek('lonjakan lambat (timeout): coba ulang berhasil', g and g['answer_source'] == 'gemini' and len(s.panggilan) == 2)

s = pakai(lambda m, p: Palsu(429), cadangan='model-cadangan')
G.jawab(Q, KB)
cek('429 kuota tidak dicoba ulang, langsung ke model berikutnya', s.panggilan == ['model-utama', 'model-cadangan'])
s = pakai(lambda m, p: Palsu(400))
G.jawab(Q, KB)
cek('galat klien (kunci salah) tidak dicoba ulang', s.panggilan == ['model-utama'])
s = pakai(lambda m, p: Palsu(503), GEMINI_COBA_ULANG=3)
G.jawab(Q, KB)
cek('503 terus: berhenti setelah batas coba ulang (1 + 3)', len(s.panggilan) == 4)

waktu = [100.0]
G._sekarang = lambda: waktu[0]


def lambat(m, p):
    waktu[0] += 5.0
    raise httpx.ReadTimeout('lama')


s = pakai(lambat, GEMINI_COBA_ULANG=5, GEMINI_BATAS_TOTAL=9, GEMINI_GAGAL_MAKS=99)
G._sekarang = lambda: waktu[0]
hasil = G.jawab(Q, KB)
cek('batas waktu total: berhenti walau coba ulang masih tersisa', hasil is None and len(s.panggilan) == 2)
G._sekarang = __import__('time').monotonic

# ------------------------------------------------------------------ pemutus dan pembatas
s = pakai(lambda m, p: Palsu(503), GEMINI_GAGAL_MAKS=3, GEMINI_JEDA_DETIK=120, GEMINI_COBA_ULANG=0)
t = [1000.0]
G._sekarang = lambda: t[0]
for _ in range(5):
    G.jawab(Q, KB)
cek('pemutus: setelah 3 gagal, utama dilewati tanpa memanggil jaringan', len(s.panggilan) == 3)
t[0] += 121
G.jawab(Q, KB)
cek('pemutus: setelah jeda dicoba lagi', len(s.panggilan) == 4)
G._sekarang = __import__('time').monotonic

s = pakai(ok({'ditemukan': False, 'jawaban': '', 'id': []}), GEMINI_RPM=2)
G._sekarang = lambda: 5000.0
for _ in range(4):
    G.jawab(Q, KB)
cek('pembatas per menit: permintaan ke-3 dst tidak dikirim', len(s.panggilan) == 2)
G._sekarang = __import__('time').monotonic

# ------------------------------------------------------------------ penyamaran
s = pakai(ok({'ditemukan': False, 'jawaban': '', 'id': []}))
G.jawab('hubungi saya di 0812-3456-7890 atau budi@contoh.com ada kamar?', KB)
cek('nomor telepon dan e-mail tidak ikut terkirim', '0812' not in s.payload[0] and '7890' not in s.payload[0] and 'budi@' not in s.payload[0] and '[nomor]' in s.payload[0])

# ------------------------------------------------------------------ endpoint /rag/answer
with TestClient(M.app) as c:
    def tanya(t):
        return c.post('/api/v1/rag/answer', json={'text': t}, headers=H).json()

    s = pakai(ok({'ditemukan': True, 'jawaban': 'Halo Kak 😊 Parkir gratis.', 'id': ['parkir']}))
    j = tanya('jam check in berapa')
    cek('kecocokan sempurna: teks owner apa adanya, Gemini tidak dipanggil', j['found_in_docs'] and j['answer_source'] == 'extractive' and s.panggilan == [])
    j = tanya('parkir gratis ga?')
    cek('kecocokan sedang (skor < 0,90): Gemini yang menilai', j['answer_source'] == 'gemini' and len(s.panggilan) == 1)
    s = pakai(ok({'ditemukan': True, 'jawaban': 'Halo Kak 😊 Ada dapur pribadi dan WiFi.', 'id': ['fasilitas']}))
    j = tanya(Q)
    cek('parafrasa: Gemini menjawab, answer_source=gemini', j['found_in_docs'] and j['answer_source'] == 'gemini' and 'fasilitas' in j['sumber'] and j['reply'] == j['answer'])
    pakai(lambda m, p: Palsu(503))
    j = tanya(Q)
    cek('Gemini mati: kembali ke perilaku ekstraktif lama', j['answer_source'] == 'extractive' and j['found_in_docs'] is False)
    pakai(ok({}), kunci='')
    j = tanya('jam check in berapa')
    cek('tanpa kunci: ekstraktif tetap menjawab', j['found_in_docs'] and '14:00' in j['answer'] and j['answer_source'] == 'extractive')

    # ------------------------------------------------------------------ endpoint /chat/understand
    BOT = {'role': 'assistant', 'content': 'Boleh, Kak 😊 Tanggal check-in dan check-out-nya kapan, dan bulan berapa? Contoh: 24 sampai 26 Desember.'}
    U = lambda t: {'role': 'user', 'content': t}

    def paham(teks, riwayat=None):
        return c.post('/api/v1/chat/understand', json={'text': teks, 'history': riwayat or [], 'today': '2026-12-10'}, headers=H).json()

    s = pakai(ok({}), kunci='')
    j = paham('kamar kipas ada?')
    cek('pesan biasa: tipe terbaca, tidak minta apa-apa', j['room_type'] == 'standard-room-kipas' and j['kurang'] == [] and not j['menunggu_tanggal'])
    j = paham('30 desember - 1 januari', [U('kamar kipas ada?'), BOT])
    cek('tipe terbawa dari pesan sebelumnya + tanggal lintas tahun', j['room_type'] == 'standard-room-kipas' and j['check_in'] == '2026-12-30' and j['check_out'] == '2027-01-01' and j['menunggu_tanggal'])
    j = paham('check in tanggal 26 checkout tanggal 25', [U('kamar kipas ada?'), BOT])
    cek('tanggal tanpa bulan: minta bulan', j['kurang'] == ['bulan'] and 'Bulannya bulan apa' in j['pertanyaan_balik'] and j['check_in'] is None)
    j = paham('checkin tanggal 25 checkout 26', [BOT])
    cek('contoh balik memakai angka pelanggan', 'Contoh: 25 sampai 26 Desember' in j['pertanyaan_balik'])
    j = paham('desember', [U('kamar kipas ada?'), BOT])
    cek('hanya bulan: minta tanggal', j['kurang'] == ['tanggal'] and 'Desember' in j['pertanyaan_balik'] and j['room_type'] == 'standard-room-kipas')
    j = paham('besok sampai lusa', [BOT])
    cek('besok sampai lusa', j['check_in'] == '2026-12-11' and j['check_out'] == '2026-12-12')
    j = paham('besok 2 malam', [BOT])
    cek('besok + 2 malam', j['check_in'] == '2026-12-11' and j['check_out'] == '2026-12-13')
    s = pakai(ok({}))
    j = paham('weekend ini ada?', [BOT])
    cek('weekend: tidak menebak dan tidak memanggil Gemini', j['kurang'] == ['tanggal'] and j['check_in'] is None and s.panggilan == [])
    j = paham('parkir gratis ga?', [U('kamar kipas ada?'), {'role': 'assistant', 'content': 'Halo Kak'}])
    cek('pertanyaan lain: tidak diganggu', j['kurang'] == [] and j['check_in'] is None and not j['menunggu_tanggal'] and s.panggilan == [])
    j = paham('mulai 24 desember', [BOT])
    cek('check-in saja: minta check-out', j['check_in'] == '2026-12-24' and j['kurang'] == ['check_out'])
    j = paham('tanggal 24 desember 3 malam', [BOT])
    cek('check-in + malam', j['check_out'] == '2026-12-27')

    s = pakai(ok({'tgl_masuk': 24, 'tgl_keluar': 26, 'bulan': 12, 'tahun': None, 'malam': None, 'tamu': 2, 'tipe_kamar': None}))
    j = paham('yang tanggal dua puluh empat sampai dua puluh enam desember untuk dua orang ya kak', [U('kamar ac ada?'), BOT])
    cek('Gemini membaca angka dalam kata', j['sumber'] == 'gemini' and j['check_in'] == '2026-12-24' and j['check_out'] == '2026-12-26' and j['guests'] == 2 and j['room_type'] == 'standard-room-ac')
    s = pakai(ok({'tgl_masuk': 15, 'tgl_keluar': 17, 'bulan': 12, 'tahun': None, 'malam': None, 'tamu': None, 'tipe_kamar': None}))
    j = paham('boleh kak yang itu aja ya dua puluh empat desember', [BOT])
    cek('tanggal karangan Gemini (tidak ada di teks) ditolak, bot bertanya ulang', j['check_in'] is None and j['kurang'] == ['tanggal'])
    s = pakai(ok({'tgl_masuk': 24, 'tgl_keluar': None, 'bulan': 12, 'tahun': None, 'malam': None, 'tamu': None, 'tipe_kamar': None}))
    j = paham('boleh kak yang 24 aja', [BOT])
    cek('angka tanpa bulan tidak pernah sampai ke Gemini', s.panggilan == [] and j['kurang'] == ['bulan'])
    s = pakai(lambda m, p: Palsu(503))
    j = paham('mau yang dua puluh empat desember sampai dua puluh enam', [BOT])
    cek('Gemini mati: bot bertanya ulang dengan sopan', j['check_in'] is None and j['kurang'] == ['tanggal'] and j['pertanyaan_balik'])
    s = pakai(lambda m, p: Palsu(503))
    j = paham('parkir gratis ga?', [BOT])
    cek('bot menunggu tanggal tetapi pesan bukan tanggal: tidak membajak, Gemini tidak dipanggil', j['kurang'] == [] and j['pertanyaan_balik'] is None and s.panggilan == [])
    j = paham('desember', [{'role': 'user', 'content': 'kamar kipas ada?'}, {'role': 'assistant', 'content': BOT['content']}, {'role': 'user', 'content': 'ada kamar kosong?'}, {'role': 'assistant', 'content': BOT['content']}, {'role': 'user', 'content': '12-13'}, {'role': 'assistant', 'content': 'Bulannya bulan apa, Kak? Contoh: 12 sampai 13 Desember.'}])
    cek('pertanyaan umum "ada kamar kosong?" membatalkan tipe kamar dari pesan lama', j['room_type'] is None and j['check_in'] is not None)
    j = paham('28 sampai 30 desember', [{'role': 'user', 'content': 'kamar kipas ada?'}, {'role': 'assistant', 'content': BOT['content']}])
    cek('tipe dari pesan sebelumnya tetap terbawa bila tidak ada pertanyaan umum baru', j['room_type'] == 'standard-room-kipas')
    j1 = paham('12-13', [BOT])
    j = paham('desember', [{'role': 'user', 'content': '12-13'}, {'role': 'assistant', 'content': j1['pertanyaan_balik']}])
    cek('"12-13" lalu "desember": digabung menjadi 12-13 Desember', j['check_in'].endswith('-12-12') and j['check_out'].endswith('-12-13'))
    cek('angka dalam kata dibaca benar', G.angka_dalam_teks('dua puluh empat sampai tiga puluh satu') == {24, 31} and G.angka_dalam_teks('dua belas dan sepuluh') == {12, 10})
    cek('endpoint wajib kunci', c.post('/api/v1/chat/understand', json={'text': 'halo'}).status_code == 401)
    r = c.post('/api/v1/chat/understand', json={'text': 'halo', 'today': 'x'}, headers=H)
    cek('today salah -> 422', r.status_code == 422)
    r = c.post('/api/v1/chat/understand', json={'text': ''}, headers=H)
    cek('teks kosong -> 422', r.status_code == 422)

lolos = sum(k for _, k in HASIL)
for n, k in HASIL:
    print(('LOLOS ' if k else 'GAGAL ') + n)
print(f'\n{lolos}/{len(HASIL)} lolos')
sys.exit(0 if lolos == len(HASIL) else 1)
