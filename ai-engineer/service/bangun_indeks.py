"""Membangun indeks vektor FAISS dari rag/pengetahuan_rag.json.

Jalankan SEKALI dari folder ai-engineer, dengan kunci di lingkungan (tidak disimpan di berkas mana pun):
    python -m service.bangun_indeks
Hasil: rag/indeks_vektor.faiss dan rag/indeks_vektor.json (aman di-commit; berisi vektor dan teks dokumen, bukan kunci).
Jalankan ulang setiap kali pengetahuan_rag.json berubah (layanan menolak indeks usang dan memakai TF-IDF).
"""
import json
import sys

from service import vektor as V


def main():
    c = V.konfigurasi()
    if not c['kunci']:
        sys.exit('GEMINI_API_KEY belum diatur di lingkungan. Contoh PowerShell: $env:GEMINI_API_KEY = "<kunci>" (jangan ditempel ke chat/berkas).')
    kb = json.loads(V.BERKAS_KB.read_text(encoding='utf-8'))
    n = len(V.dokumen_untuk_indeks(kb))
    print(f'Membangun indeks: {len(kb)} entri, {n} vektor, model={c["model"]}, dim={c["dim"]} (vektor lama yang tidak berubah dipakai ulang)')

    def embed_banyak(daftar):
        try:
            return V.embed_dokumen_satu_satu(daftar, c)
        except V.GalatEmbed as e:
            sys.exit(f'Gagal: {e}')

    meta = V.bangun_indeks_inkremental(kb, embed_banyak, c['model'], c['dim'], ukuran_batch=1000)
    print(f'Selesai: {meta["jumlah"]} vektor ({meta["dipakai_ulang"]} dipakai ulang, {meta["dihitung_baru"]} dihitung baru), dim={meta["dim"]}, sidik_kb={meta["sidik_kb"]}')
    print(f'Berkas: {V.BERKAS_INDEKS}  dan  {V.BERKAS_META}')


if __name__ == '__main__':
    main()
