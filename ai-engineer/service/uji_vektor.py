"""Uji offline modul vektor: tanpa jaringan dan tanpa kunci asli. Jalankan dari folder ai-engineer: python -m service.uji_vektor"""
import hashlib
import json
import os
import re
import sys
import tempfile
from pathlib import Path

import numpy as np

from service import vektor as V

lolos = gagal = 0


def cek(nama, kondisi):
    global lolos, gagal
    if kondisi:
        lolos += 1
        print('LOLOS', nama)
    else:
        gagal += 1
        print('GAGAL', nama)


def palsu(teks, dim=768):
    """Embedding palsu deterministik: kantong kata + trigram karakter di-hash. Hanya untuk menguji alur, bukan kualitas."""
    v = np.zeros(dim, dtype='float32')
    t = re.sub(r'[^a-z0-9 ]+', ' ', teks.lower())
    for w in t.split():
        v[int(hashlib.md5(w.encode()).hexdigest(), 16) % dim] += 1.0
        for i in range(len(w) - 2):
            v[int(hashlib.md5(w[i:i + 3].encode()).hexdigest(), 16) % dim] += 0.3
    return v


class Jaringan:
    def __init__(self):
        self.panggilan = []
        self.perilaku = None   # fungsi (aksi) -> raise atau None

    def __call__(self, model, aksi, payload, kunci, timeout):
        self.panggilan.append((model, aksi, payload, kunci))
        if self.perilaku:
            self.perilaku(aksi)
        dim = payload.get('outputDimensionality') or payload['requests'][0]['outputDimensionality']
        if aksi == 'embedContent':
            return {'embedding': {'values': palsu(payload['content']['parts'][0]['text'], dim).tolist()}}
        return {'embeddings': [{'values': palsu(r['content']['parts'][0]['text'], dim).tolist()} for r in payload['requests']]}


KB = json.loads(V.BERKAS_KB.read_text(encoding='utf-8'))
J = Jaringan()
V._kirim = J
os.environ['GEMINI_API_KEY'] = 'kunci-palsu-uji'
os.environ['EMBED_COBA_ULANG'] = '1'   # uji coba-ulang; bawaan jalur pertanyaan adalah 0
V.atur_ulang()
tmp = Path(tempfile.mkdtemp())
fi, fm = tmp / 'i.faiss', tmp / 'i.json'

# ---- membangun indeks
meta = V.bangun_indeks(KB, lambda d: V._banyak('gemini-embedding-001', 768, d, 'RETRIEVAL_DOCUMENT', 'k', 5), 'gemini-embedding-001', 768, fi, fm, ukuran_batch=40)
cek('indeks memuat semua frasa dan isi entri', meta['jumlah'] == sum(len(k['tanya']) + 1 for k in KB) and fm.exists() and fi.exists())
cek('permintaan batch memakai taskType RETRIEVAL_DOCUMENT dan dimensi 768', all(p[2]['requests'][0].get('taskType') == 'RETRIEVAL_DOCUMENT' and p[2]['requests'][0]['outputDimensionality'] == 768 for p in J.panggilan))
cek('batch maksimal 40 teks per permintaan', all(len(p[2]['requests']) <= 40 for p in J.panggilan))
cek('berkas meta tidak memuat nilai kunci API', 'kunci-palsu-uji' not in fm.read_text(encoding='utf-8'))

# ---- jalur satu-satu (dipakai pembangun indeks)
J.panggilan.clear(); J.perilaku = None
c = V.konfigurasi(); c['kunci'] = 'k'
tidur = []
v = V.embed_dokumen_satu_satu(['a b', 'c d', 'e f'], c, jeda=0.0, tidur=tidur.append, tampil=lambda *_: None)
cek('jalur satu-satu: satu permintaan embedContent per teks dengan taskType dokumen', len(v) == 3 and all(p[1] == 'embedContent' and p[2]['taskType'] == 'RETRIEVAL_DOCUMENT' for p in J.panggilan))
kali = {'n': 0}
def kuota_dua_kali(a):
    kali['n'] += 1
    if kali['n'] <= 2:
        raise V.GalatEmbed('kuota', '429')
J.perilaku = kuota_dua_kali; tidur.clear()
v = V.embed_dokumen_satu_satu(['a b'], c, jeda=0.0, tidur=tidur.append, tampil=lambda *_: None)
cek('429 diulang dengan jeda bertambah lalu berhasil', len(v) == 1 and tidur[:2] == [5, 10])
J.perilaku = lambda a: (_ for _ in ()).throw(V.GalatEmbed('kuota', '429'))
try:
    V.embed_dokumen_satu_satu(['a b'], c, jeda=0.0, tidur=lambda s: None, tampil=lambda *_: None, percobaan=3); ok = False
except V.GalatEmbed:
    ok = True
cek('kuota terus-menerus: berhenti dengan galat jelas, tidak berputar selamanya', ok)
J.perilaku = None
J.perilaku = lambda a: (_ for _ in ()).throw(V.GalatEmbed('klien', 'HTTP 400'))
try:
    V.embed_dokumen_satu_satu(['a b'], c, jeda=0.0, tidur=lambda s: None, tampil=lambda *_: None); ok = False
except V.GalatEmbed as e:
    ok = e.jenis == 'klien'
cek('galat klien (400) tidak diulang', ok)
J.perilaku = None
V.atur_ulang()

# ---- pembaruan inkremental
fi2, fm2 = tmp / 'i2.faiss', tmp / 'i2.json'
V.bangun_indeks(KB, lambda d: V._banyak('gemini-embedding-001', 768, d, 'RETRIEVAL_DOCUMENT', 'k', 5), 'gemini-embedding-001', 768, fi2, fm2)
kb3 = json.loads(json.dumps(KB))
for e in kb3:
    if e['id'] == 'parkir':
        e['isi'] = e['isi'] + ' (uji perubahan)'
        e['tanya'] = [q for q in e['tanya'] if q != 'parkir bayar']
J.panggilan.clear()
dihitung = []
def _emb(d):
    dihitung.extend(d)
    return V._banyak('gemini-embedding-001', 768, d, 'RETRIEVAL_DOCUMENT', 'k', 5)
r = V.bangun_indeks_inkremental(kb3, _emb, 'gemini-embedding-001', 768, fi2, fm2)
cek('inkremental: hanya teks yang berubah di-embed (satu isi entri)', r['dihitung_baru'] == 1 and len(dihitung) == 1 and 'uji perubahan' in dihitung[0])
cek('inkremental: vektor lain dipakai ulang dan jumlah vektor benar (satu frasa dihapus)', r['dipakai_ulang'] == r['jumlah'] - 1 and r['jumlah'] == sum(len(k['tanya']) + 1 for k in kb3))
cek('inkremental: sidik dokumen diperbarui sehingga indeks tidak dianggap usang', V.IndeksVektor(fi2, fm2, kb3).siap and not V.IndeksVektor(fi2, fm2, KB).siap)
ind3 = V.IndeksVektor(fi2, fm2, kb3)
cek('inkremental: hasil pencarian tetap benar', ind3.cari(V.embed_pertanyaan('jam check in berapa')[0], 1)[0][0] == 'jam')
sama = V.bangun_indeks_inkremental(kb3, _emb, 'gemini-embedding-001', 768, fi2, fm2)
cek('inkremental: tanpa perubahan tidak ada embedding baru', sama['dihitung_baru'] == 0)
penuh = V.bangun_indeks_inkremental(kb3, _emb, 'gemini-embedding-001', 768, tmp / 'baru.faiss', tmp / 'baru.json')
cek('inkremental: tanpa indeks lama, semua dihitung', penuh['dihitung_baru'] == penuh['jumlah'])

# ---- memuat dan mencari
ind = V.IndeksVektor(fi, fm, KB)
cek('indeks dimuat dan siap', ind.siap)
q = V.embed_pertanyaan('jam check in berapa')[0]
hasil = ind.cari(q, 3)
cek('pencarian mengembalikan entri jam di peringkat pertama', hasil and hasil[0][0] == 'jam')
cek('hasil dikelompokkan per entri (tidak ada id ganda) dan terurut menurun', len({i for i, _ in hasil}) == len(hasil) and all(hasil[i][1] >= hasil[i + 1][1] for i in range(len(hasil) - 1)))
cek('vektor pertanyaan ternormalisasi', abs(float(np.linalg.norm(q)) - 1.0) < 1e-4)
cek('permintaan pertanyaan memakai RETRIEVAL_QUERY', J.panggilan[-1][2].get('taskType') == 'RETRIEVAL_QUERY')

# ---- indeks usang / rusak
kb2 = json.loads(json.dumps(KB)); kb2[0]['isi'] += ' ubah'
cek('indeks usang ditolak bila dokumen berubah', not V.IndeksVektor(fi, fm, kb2).siap and 'usang' in V.IndeksVektor(fi, fm, kb2).alasan)
cek('indeks tidak ada: tidak melempar galat, siap=False', not V.IndeksVektor(tmp / 'tidak.faiss', tmp / 'tidak.json', KB).siap)
(tmp / 'rusak.json').write_text('{bukan json', encoding='utf-8')
cek('metadata rusak ditangani', not V.IndeksVektor(fi, tmp / 'rusak.json', KB).siap)

# ---- ketahanan jalur pertanyaan
V._cache['indeks'] = ind
os.environ.pop('GEMINI_API_KEY')
cek('tanpa kunci: tidak memanggil jaringan, hasil kosong', (n := len(J.panggilan)) is not None and V.cari_vektor('jam check in berapa')[0] == [] and len(J.panggilan) == n)
os.environ['GEMINI_API_KEY'] = 'kunci-palsu-uji'
V.atur_ulang()
n = len(J.panggilan)
J.perilaku = lambda a: (_ for _ in ()).throw(V.GalatEmbed('server', '503'))
r, ket = V.cari_vektor('jam check in berapa')
cek('API 503: kembali kosong dan mencoba ulang sekali', r == [] and len(J.panggilan) - n == 2)
J.perilaku = None
V.atur_ulang()
estado = {'n': 0}
def gagal_sekali(a):
    estado['n'] += 1
    if estado['n'] == 1:
        raise V.GalatEmbed('timeout', 'lambat')
J.perilaku = gagal_sekali
r, ket = V.cari_vektor('jam check in berapa')
cek('timeout sekali lalu berhasil pada percobaan ulang', r and r[0][0] == 'jam')
V.atur_ulang()
n = len(J.panggilan)
J.perilaku = lambda a: (_ for _ in ()).throw(V.GalatEmbed('kuota', '429'))
V.cari_vektor('jam check in berapa')
cek('kuota 429 tidak dicoba ulang', len(J.panggilan) - n == 1)
V.atur_ulang()
J.perilaku = lambda a: (_ for _ in ()).throw(V.GalatEmbed('server', '503'))
for _ in range(4):
    V.cari_vektor('jam check in berapa')
n = len(J.panggilan)
r, ket = V.cari_vektor('jam check in berapa')
cek('pemutus terbuka setelah 4 pertanyaan gagal: jaringan dilewati', r == [] and ket == 'pemutus terbuka' and len(J.panggilan) == n)
V.atur_ulang(); J.perilaku = None

# ---- format respons rusak
class Rusak(Jaringan):
    def __call__(self, *a, **k):
        return {'embedding': {}}
V._kirim = Rusak()
cek('respons tanpa nilai embedding dianggap gagal, bukan galat tak tertangani', V.embed_pertanyaan('halo')[0] is None)
V._kirim = J

# ---- gemini-embedding-2 menulis tugas di teks, bukan taskType
os.environ['GEMINI_EMBED_MODEL'] = 'gemini-embedding-2'
V.atur_ulang(); n = len(J.panggilan)
V.embed_pertanyaan('halo')
p = J.panggilan[n][2]
cek('model embedding-2: tanpa taskType, awalan tugas di teks', 'taskType' not in p and p['content']['parts'][0]['text'].startswith('task: search result | query:'))
os.environ.pop('GEMINI_EMBED_MODEL')

print(f'\n{lolos}/{lolos + gagal} lolos')
sys.exit(1 if gagal else 0)
