"""Pemilihan konteks untuk generasi (RAG): gabungan pencarian vektor (embedding + FAISS) dan TF-IDF dengan reciprocal rank fusion.

Hanya entri teratas yang dikirim ke Gemini sebagai dokumen. Bila vektor tidak tersedia (tanpa kunci, indeks tidak ada atau usang,
API gagal atau lambat), pemanggil memakai seluruh dokumen seperti sebelumnya, sehingga mutu tidak turun.
"""
from service import vektor as V
from service.rag import bersih

K_KONTEKS = 4   # Hit@3 pada set pengembangan 105/105; 4 memberi satu entri cadangan untuk pertanyaan yang menyentuh dua topik


def peringkat_tfidf(mesin, pertanyaan):
    """[(id_entri, skor)] terurut menurun, skor terbaik per entri dari seluruh frasa pemicunya."""
    s = (mesin._vec([bersih(pertanyaan)]) @ mesin.M.T).toarray()[0]
    terbaik = {}
    for i, v in enumerate(s):
        k = mesin.kb[mesin.pemilik[i]]['id']
        terbaik[k] = max(terbaik.get(k, 0.0), float(v))
    return sorted(terbaik.items(), key=lambda x: -x[1])


def rrf(*daftar, k=60):
    skor = {}
    for d in daftar:
        for r, (i, _) in enumerate(d):
            skor[i] = skor.get(i, 0.0) + 1.0 / (k + r + 1)
    return sorted(skor.items(), key=lambda x: -x[1])


def pilih_konteks(mesin, pertanyaan, k=K_KONTEKS):
    """Hasil: (daftar entri terpilih atau None, mode, keterangan). None berarti pakai seluruh dokumen."""
    pe, ket = V.cari_vektor(pertanyaan, k=len(mesin.kb), kb=mesin.kb)
    if not pe:
        return None, 'dokumen_penuh', ket
    gab = rrf(pe, peringkat_tfidf(mesin, pertanyaan))
    tampil = {e['id']: e for e in mesin.kb if e.get('tampil')}
    ids = [i for i, _ in gab if i in tampil][:k]
    if not ids:
        return None, 'dokumen_penuh', 'tidak ada entri tampil'
    return [tampil[i] for i in ids], 'vektor+tfidf', ids
