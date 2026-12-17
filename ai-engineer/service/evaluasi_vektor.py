"""Membandingkan pencarian entri: TF-IDF (yang sudah ada) vs embedding+FAISS vs gabungan (RRF), pada set pertanyaan berlabel.

Pemakaian (dari folder ai-engineer; butuh GEMINI_API_KEY di lingkungan dan indeks hasil bangun_indeks):
    python -m service.evaluasi_vektor --set dev
    python -m service.evaluasi_vektor --set uji        # set uji terpisah: jalankan SEKALI di akhir, jangan dipakai menyetel apa pun
Embedding pertanyaan disimpan di berkas cache lokal agar pengulangan tidak memakai kuota harian.
Metrik: Hit@1 dan Hit@3 (entri yang benar ada di peringkat 1 / 3 teratas) hanya untuk pertanyaan yang jawabannya ada di dokumen;
untuk pertanyaan yang tidak ada di dokumen dihitung AUC pemisahan skor tertinggi (seberapa baik skor memisahkan "ada" vs "tidak ada").
"""
import argparse
import json
import sys
import time
from datetime import datetime
from pathlib import Path

import numpy as np

from service import vektor as V
from service.rag import MesinRAG
from service.retrieval import peringkat_tfidf, rrf

RAIZ = Path(__file__).resolve().parent.parent
SET = {'dev': RAIZ / 'laporan' / 'set_retrieval' / 'dev.json', 'uji': RAIZ / 'laporan' / 'set_retrieval' / 'uji.json'}
CACHE = RAIZ / 'laporan' / 'set_retrieval' / 'cache_embedding_pertanyaan.json'


def auc(pos, neg):
    if not pos or not neg:
        return float('nan')
    menang = sum((p > n) + 0.5 * (p == n) for p in pos for n in neg)
    return menang / (len(pos) * len(neg))


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--set', choices=['dev', 'uji'], required=True)
    a = ap.parse_args()
    c = V.konfigurasi()
    if not c['kunci']:
        sys.exit('GEMINI_API_KEY belum diatur di lingkungan.')
    kb = json.loads(V.BERKAS_KB.read_text(encoding='utf-8'))
    ind = V.IndeksVektor(kb=kb)
    if not ind.siap:
        sys.exit(f'Indeks belum siap: {ind.alasan}')
    m = MesinRAG()
    data = json.loads(SET[a.set].read_text(encoding='utf-8'))
    cache = json.loads(CACHE.read_text(encoding='utf-8')) if CACHE.exists() else {}
    cache_kunci = f'{c["model"]}|{c["dim"]}|'
    baru = 0
    for x in data:
        kk = cache_kunci + x['q']
        if kk not in cache:
            for coba in range(4):
                try:
                    cache[kk] = V._satu(c['model'], c['dim'], x['q'], 'RETRIEVAL_QUERY', c['kunci'], 20).tolist()
                    break
                except V.GalatEmbed as e:
                    if e.jenis == 'klien':
                        sys.exit(f'Ditolak: {e}')
                    time.sleep(4 * (coba + 1))
            else:
                sys.exit('Gagal mengambil embedding berulang kali; coba lagi nanti (hasil sementara sudah di-cache).')
            baru += 1
            time.sleep(0.7)
            if baru % 25 == 0:
                CACHE.parent.mkdir(parents=True, exist_ok=True)
                CACHE.write_text(json.dumps(cache), encoding='utf-8')
    CACHE.parent.mkdir(parents=True, exist_ok=True)
    CACHE.write_text(json.dumps(cache), encoding='utf-8')

    hit = {n: [0, 0, 0] for n in ('tfidf', 'embedding', 'gabungan')}
    skor_ada = {n: [] for n in hit}
    skor_tidak = {n: [] for n in hit}
    gagal = []
    for x in data:
        v = np.asarray(cache[cache_kunci + x['q']], dtype='float32')
        pe = ind.cari(v, 22)
        pt = peringkat_tfidf(m, x['q'])
        pg = rrf(pe, pt)
        ok = set(x['ok'])
        hasil = {'tfidf': pt, 'embedding': pe, 'gabungan': pg}
        # skor mentah untuk pemisahan: TF-IDF dan embedding memakai skor sendiri; gabungan memakai rata-rata skor terbaik
        mentah = {'tfidf': pt[0][1], 'embedding': pe[0][1], 'gabungan': (pt[0][1] + pe[0][1]) / 2}
        if 'NONE' in ok and len(ok) == 1:
            for n in hit:
                skor_tidak[n].append(mentah[n])
            continue
        for n, h in hasil.items():
            ids = [i for i, _ in h]
            hit[n][2] += 1
            hit[n][0] += ids[0] in ok
            hit[n][1] += bool(set(ids[:3]) & ok)
            skor_ada[n].append(mentah[n])
        if pe[0][0] not in ok and set(x['ok']) != {'NONE'}:
            gagal.append((x['q'], sorted(ok), [i for i, _ in pe[:3]], [i for i, _ in pt[:3]]))
    print(f'Set: {a.set} | pertanyaan berjawaban di dokumen: {hit["tfidf"][2]} | tidak ada di dokumen: {len(skor_tidak["tfidf"])} | model={c["model"]} dim={c["dim"]}')
    print(f'{"metode":10} {"Hit@1":>8} {"Hit@3":>8} {"AUC ada/tidak":>15}')
    for n in hit:
        h1, h3, tot = hit[n]
        print(f'{n:10} {h1:>4}/{tot:<3} {h3:>4}/{tot:<3} {auc(skor_ada[n], skor_tidak[n]):>15.3f}')
    hasil = {'set': a.set, 'tanggal': datetime.now().strftime('%Y-%m-%d %H:%M'), 'model_embedding': c['model'], 'dim': c['dim'],
             'jumlah_berjawaban': hit['tfidf'][2], 'jumlah_tidak_ada': len(skor_tidak['tfidf']),
             'metode': {n: {'hit_at_1': hit[n][0], 'hit_at_3': hit[n][1], 'auc_ada_vs_tidak': round(auc(skor_ada[n], skor_tidak[n]), 4)} for n in hit},
             'konteks_produksi': 'gabungan (RRF) 4 entri teratas; ditetapkan sebelum set uji dijalankan',
             'gagal_embedding_peringkat_1': [{'q': q, 'harap': ok, 'embedding_top3': e3, 'tfidf_top3': t3} for q, ok, e3, t3 in gagal]}
    (RAIZ / 'laporan' / 'set_retrieval' / f'hasil_{a.set}.json').write_text(json.dumps(hasil, ensure_ascii=False, indent=1), encoding='utf-8')
    print(f'\nHasil disimpan: laporan/set_retrieval/hasil_{a.set}.json')
    print('\nPertanyaan yang entri benarnya TIDAK di peringkat 1 pencarian embedding (harap | embedding top3 | tfidf top3):')
    for q, ok, e3, t3 in gagal:
        print(f'  {q:50} {ok} | {e3} | {t3}')


if __name__ == '__main__':
    main()
