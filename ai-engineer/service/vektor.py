"""Pencarian vektor 33HomeStay: model embedding (Gemini) + vector database (FAISS).

Alur:
  1) bangun_indeks (dijalankan sekali oleh developer, memakai kunci milik developer): setiap frasa pemicu ("tanya") dan
     isi tiap entri dokumen di-embed (RETRIEVAL_DOCUMENT), lalu disimpan sebagai indeks FAISS di rag/ (tanpa kunci).
  2) Saat layanan berjalan: indeks dimuat dari disk (tanpa jaringan). Hanya pertanyaan pelanggan yang di-embed
     (RETRIEVAL_QUERY), lalu dicari tetangga terdekatnya di FAISS.
Ketahanan: tanpa kunci, tanpa indeks, indeks usang (dokumen berubah), atau API gagal/lambat -> cari_vektor mengembalikan
None dan pemanggil memakai pencarian TF-IDF yang sudah ada. Model klasifikasi intent tidak terlibat.
"""
import hashlib
import json
import os
import threading
import time
from pathlib import Path

import httpx
import numpy as np

RAIZ = Path(__file__).resolve().parent.parent
BERKAS_KB = RAIZ / 'rag' / 'pengetahuan_rag.json'
BERKAS_INDEKS = RAIZ / 'rag' / 'indeks_vektor.faiss'
BERKAS_META = RAIZ / 'rag' / 'indeks_vektor.json'
MODEL_DEFAULT = 'gemini-embedding-001'
DIM_DEFAULT = 768
URL = 'https://generativelanguage.googleapis.com/v1beta/models/{model}:{aksi}'


class GalatEmbed(Exception):
    def __init__(self, jenis, pesan=''):
        super().__init__(f'{jenis}: {pesan}')
        self.jenis = jenis     # timeout | jaringan | server | kuota | klien | format


def konfigurasi():
    def angka(nama, awal, tipe=float):
        try:
            return tipe(os.getenv(nama, '').strip() or awal)
        except ValueError:
            return tipe(awal)
    return {
        'kunci': os.getenv('GEMINI_API_KEY', '').strip(),
        'model': os.getenv('GEMINI_EMBED_MODEL', '').strip() or MODEL_DEFAULT,
        'dim': angka('GEMINI_EMBED_DIM', str(DIM_DEFAULT), int),
        'timeout': angka('EMBED_TIMEOUT', '2.5'),
        'coba_ulang': angka('EMBED_COBA_ULANG', '0', int),   # jalur pertanyaan: tanpa coba ulang agar total waktu tetap di bawah batas Laravel
        'gagal_maks': angka('EMBED_GAGAL_MAKS', '4', int),
        'jeda': angka('EMBED_JEDA_DETIK', '60'),
    }


# ----------------------------------------------------------------------------- jaringan (satu-satunya titik; diganti saat uji)
def _kirim(model, aksi, payload, kunci, timeout):
    url = URL.format(model=model, aksi=aksi)
    try:
        r = httpx.post(url, json=payload, headers={'x-goog-api-key': kunci, 'Content-Type': 'application/json'}, timeout=timeout)
    except httpx.TimeoutException as e:
        raise GalatEmbed('timeout', str(e))
    except httpx.HTTPError as e:
        raise GalatEmbed('jaringan', e.__class__.__name__)
    if r.status_code == 429:
        raise GalatEmbed('kuota', 'HTTP 429 ' + r.text[:300].replace('\n', ' '))
    if r.status_code >= 500:
        raise GalatEmbed('server', f'HTTP {r.status_code}')
    if r.status_code >= 400:
        raise GalatEmbed('klien', f'HTTP {r.status_code} {r.text[:160]}')
    try:
        return r.json()
    except ValueError:
        raise GalatEmbed('format', 'bukan JSON')


def _normal(v):
    a = np.asarray(v, dtype='float32')
    n = float(np.linalg.norm(a))
    return a / n if n > 0 else a


def _tugas(model, tugas):
    """gemini-embedding-001 memakai taskType; gemini-embedding-2 tidak (tugas ditulis di dalam teks)."""
    return tugas if '-001' in model else None


def _isi_teks(model, teks, tugas):
    if '-001' in model:
        return teks
    return f'task: search result | query: {teks}' if tugas == 'RETRIEVAL_QUERY' else f'title: none | text: {teks}'


def _satu(model, dim, teks, tugas, kunci, timeout):
    p = {'content': {'parts': [{'text': _isi_teks(model, teks, tugas)}]}, 'outputDimensionality': dim}
    if _tugas(model, tugas):
        p['taskType'] = tugas
    d = _kirim(model, 'embedContent', p, kunci, timeout)
    v = (d.get('embedding') or {}).get('values')
    if not v:
        raise GalatEmbed('format', 'embedding kosong')
    return _normal(v)


def _banyak(model, dim, daftar, tugas, kunci, timeout):
    reqs = []
    for t in daftar:
        r = {'model': f'models/{model}', 'content': {'parts': [{'text': _isi_teks(model, t, tugas)}]}, 'outputDimensionality': dim}
        if _tugas(model, tugas):
            r['taskType'] = tugas
        reqs.append(r)
    d = _kirim(model, 'batchEmbedContents', {'requests': reqs}, kunci, timeout)
    es = d.get('embeddings') or []
    if len(es) != len(daftar) or any(not e.get('values') for e in es):
        raise GalatEmbed('format', 'jumlah embedding tidak sesuai')
    return [_normal(e['values']) for e in es]


def embed_dokumen_satu_satu(daftar, c, jeda=0.8, tidur=time.sleep, tampil=print, percobaan=5):
    """Embed dokumen satu per satu (jalur batch ditolak paket gratis). Jeda antarpermintaan menjaga batas 100 per menit;
    galat sementara dan 429 diulang dengan jeda bertambah."""
    hasil = []
    for n, t in enumerate(daftar, 1):
        for coba in range(percobaan):
            try:
                hasil.append(_satu(c['model'], c['dim'], t, 'RETRIEVAL_DOCUMENT', c['kunci'], 20))
                break
            except GalatEmbed as e:
                if e.jenis == 'klien':
                    raise
                tampil(f'  teks {n}/{len(daftar)}: {e.jenis}; coba lagi {coba + 1}/{percobaan}')
                tidur(5 * (coba + 1))
        else:
            raise GalatEmbed('kuota', f'gagal pada teks {n}/{len(daftar)} setelah {percobaan} percobaan')
        if n % 25 == 0:
            tampil(f'  {n}/{len(daftar)} teks selesai')
        tidur(jeda)
    return hasil


# ----------------------------------------------------------------------------- pemutus untuk jalur pertanyaan
_kunci_state = threading.Lock()
_pemutus = {'gagal': 0, 'buka_hingga': 0.0}
_sekarang = time.monotonic


def atur_ulang():
    with _kunci_state:
        _pemutus.update(gagal=0, buka_hingga=0.0)


def embed_pertanyaan(teks):
    """Vektor ternormalisasi untuk satu pertanyaan, atau None (tanpa kunci, pemutus terbuka, atau gagal)."""
    c = konfigurasi()
    if not c['kunci'] or not str(teks).strip():
        return None, 'nonaktif'
    with _kunci_state:
        if _pemutus['buka_hingga'] > _sekarang():
            return None, 'pemutus terbuka'
    jejak = 'ok'
    for percobaan in range(1 + max(0, c['coba_ulang'])):
        try:
            v = _satu(c['model'], c['dim'], str(teks)[:600], 'RETRIEVAL_QUERY', c['kunci'], c['timeout'])
            with _kunci_state:
                _pemutus['gagal'] = 0
            return v, 'ok'
        except GalatEmbed as e:
            jejak = e.jenis
            if e.jenis not in ('timeout', 'server', 'jaringan', 'format'):
                break
    with _kunci_state:
        _pemutus['gagal'] += 1
        if _pemutus['gagal'] >= c['gagal_maks']:
            _pemutus['buka_hingga'] = _sekarang() + c['jeda']
            _pemutus['gagal'] = 0
    return None, jejak


# ----------------------------------------------------------------------------- indeks
def sidik_kb(kb):
    h = hashlib.sha256()
    for k in kb:
        h.update(json.dumps([k['id'], k['tanya'], k['isi']], ensure_ascii=False, sort_keys=True).encode('utf-8'))
    return h.hexdigest()[:16]


def dokumen_untuk_indeks(kb):
    """(id_entri, jenis, teks) untuk setiap vektor: frasa pemicu dan isi entri. Entri tersembunyi (nego) ikut agar bisa dikenali."""
    hasil = []
    for k in kb:
        for q in k['tanya']:
            hasil.append((k['id'], 'tanya', q))
        hasil.append((k['id'], 'isi', f"{k.get('kategori', '')}: {k['isi']}"[:1500]))
    return hasil


def bangun_indeks(kb, embed_banyak, model, dim, berkas_indeks=BERKAS_INDEKS, berkas_meta=BERKAS_META, ukuran_batch=40):
    """embed_banyak(list[str]) -> list[np.ndarray]. Menulis indeks FAISS (inner product pada vektor ternormalisasi = cosine)."""
    import faiss
    dok = dokumen_untuk_indeks(kb)
    vek = []
    for i in range(0, len(dok), ukuran_batch):
        vek.extend(embed_banyak([t for _, _, t in dok[i:i + ukuran_batch]]))
    m = np.vstack(vek).astype('float32')
    idx = faiss.IndexFlatIP(m.shape[1])
    idx.add(m)
    faiss.write_index(idx, str(berkas_indeks))
    meta = {'model': model, 'dim': int(m.shape[1]), 'sidik_kb': sidik_kb(kb), 'jumlah': len(dok),
            'entri': [{'id': i, 'jenis': j, 'teks': t} for i, j, t in dok]}
    Path(berkas_meta).write_text(json.dumps(meta, ensure_ascii=False, indent=1), encoding='utf-8')
    return meta


def bangun_indeks_inkremental(kb, embed_banyak, model, dim, berkas_indeks=BERKAS_INDEKS, berkas_meta=BERKAS_META, ukuran_batch=40):
    """Seperti bangun_indeks, tetapi vektor lama yang teksnya tidak berubah dipakai ulang; hanya teks baru atau berubah yang di-embed.
    Bila indeks lama tidak ada atau modelnya berbeda, semuanya dihitung."""
    import faiss
    dok = dokumen_untuk_indeks(kb)
    lama = {}
    try:
        meta0 = json.loads(Path(berkas_meta).read_text(encoding='utf-8'))
        if meta0.get('model') == model and meta0.get('dim') == dim:
            idx0 = faiss.read_index(str(berkas_indeks))
            if idx0.ntotal == len(meta0['entri']):
                vek0 = idx0.reconstruct_n(0, idx0.ntotal)
                lama = {(e['id'], e['jenis'], e['teks']): vek0[i] for i, e in enumerate(meta0['entri'])}
    except (OSError, ValueError, RuntimeError, KeyError):
        lama = {}
    baru = [d for d in dok if d not in lama]
    hitung = {}
    for i in range(0, len(baru), ukuran_batch):
        potong = baru[i:i + ukuran_batch]
        for d, v in zip(potong, embed_banyak([t for _, _, t in potong])):
            hitung[d] = v
    m = np.vstack([hitung[d] if d in hitung else lama[d] for d in dok]).astype('float32')
    idx = faiss.IndexFlatIP(m.shape[1])
    idx.add(m)
    faiss.write_index(idx, str(berkas_indeks))
    meta = {'model': model, 'dim': int(m.shape[1]), 'sidik_kb': sidik_kb(kb), 'jumlah': len(dok),
            'entri': [{'id': i, 'jenis': j, 'teks': t} for i, j, t in dok]}
    Path(berkas_meta).write_text(json.dumps(meta, ensure_ascii=False, indent=1), encoding='utf-8')
    return {**meta, 'dipakai_ulang': len(dok) - len(baru), 'dihitung_baru': len(baru)}


class IndeksVektor:
    def __init__(self, berkas_indeks=BERKAS_INDEKS, berkas_meta=BERKAS_META, kb=None):
        self.siap, self.alasan = False, ''
        try:
            import faiss
        except ImportError:
            self.alasan = 'faiss-cpu tidak terpasang'
            return
        try:
            self.meta = json.loads(Path(berkas_meta).read_text(encoding='utf-8'))
            self.idx = faiss.read_index(str(berkas_indeks))
        except (OSError, ValueError, RuntimeError) as e:
            self.alasan = f'indeks tidak ada atau rusak ({e.__class__.__name__})'
            return
        if kb is not None and self.meta.get('sidik_kb') != sidik_kb(kb):
            self.alasan = 'indeks usang: dokumen berubah sejak indeks dibangun (jalankan bangun_indeks lagi)'
            return
        if self.idx.ntotal != len(self.meta.get('entri', [])):
            self.alasan = 'indeks tidak konsisten dengan metadata'
            return
        self.siap = True

    def cari(self, vektor, k=5):
        """Daftar [(id_entri, skor)] per entri (skor tertinggi dari semua vektornya), terurut menurun, maksimal k entri."""
        if not self.siap:
            return []
        q = np.asarray(vektor, dtype='float32').reshape(1, -1)
        jumlah = min(self.idx.ntotal, 60)
        skor, pos = self.idx.search(q, jumlah)
        terbaik = {}
        for s, p in zip(skor[0], pos[0]):
            if p < 0:
                continue
            i = self.meta['entri'][int(p)]['id']
            if i not in terbaik or s > terbaik[i]:
                terbaik[i] = float(s)
        return sorted(terbaik.items(), key=lambda x: -x[1])[:k]


_cache = {'indeks': None}


def muat(kb=None, ulang=False):
    if ulang or _cache['indeks'] is None:
        _cache['indeks'] = IndeksVektor(kb=kb)
    return _cache['indeks']


def cari_vektor(pertanyaan, k=5, kb=None):
    """Hasil: (daftar [(id, skor)], keterangan). Daftar kosong berarti pemanggil harus memakai TF-IDF."""
    ind = muat(kb)
    if not ind.siap:
        return [], ind.alasan
    v, ket = embed_pertanyaan(pertanyaan)
    if v is None:
        return [], ket
    return ind.cari(v, k), 'ok'
