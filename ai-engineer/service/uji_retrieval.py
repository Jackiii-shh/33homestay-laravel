"""Uji integrasi RAG vektor pada /rag/answer: tanpa jaringan sungguhan (embedding dan Gemini diganti pengganti palsu).
Jalankan dari folder ai-engineer:  python service/uji_retrieval.py
Yang diuji: konteks terbatas bila vektor tersedia; kembali ke seluruh dokumen bila tidak; tidak ada panggilan yang tidak perlu."""
import hashlib
import json
import os
import re
import sys
import tempfile
from pathlib import Path

os.environ['AI_API_KEY'] = 'kunci-uji'
sys.path.insert(0, '.')
import numpy as np
from fastapi.testclient import TestClient

import service.main as M
from service import generasi as G
from service import vektor as V

H = {'X-API-Key': 'kunci-uji'}
HASIL = []


def cek(nama, kondisi):
    HASIL.append((nama, bool(kondisi)))


def palsu(teks, dim=768):
    v = np.zeros(dim, dtype='float32')
    for w in re.sub(r'[^a-z0-9 ]+', ' ', teks.lower()).split():
        v[int(hashlib.md5(w.encode()).hexdigest(), 16) % dim] += 1.0
        for i in range(len(w) - 2):
            v[int(hashlib.md5(w[i:i + 3].encode()).hexdigest(), 16) % dim] += 0.3
    return v


class JaringanEmbed:
    def __init__(self):
        self.n, self.gagal = 0, False

    def __call__(self, model, aksi, payload, kunci, timeout):
        self.n += 1
        if self.gagal:
            raise V.GalatEmbed('server', '503')
        if aksi == 'embedContent':
            return {'embedding': {'values': palsu(payload['content']['parts'][0]['text']).tolist()}}
        return {'embeddings': [{'values': palsu(r['content']['parts'][0]['text']).tolist()} for r in payload['requests']]}


class Palsu:
    def __init__(self, isi):
        self.status_code = 200
        self._isi = isi

    def json(self):
        return {'candidates': [{'content': {'parts': [{'text': json.dumps(self._isi, ensure_ascii=False)}]}}]}


class Gemini:
    def __init__(self, isi):
        self.isi, self.payload = isi, []

    def __call__(self, model, payload, kunci, timeout):
        self.payload.append(json.dumps(payload, ensure_ascii=False))
        return Palsu(self.isi)


KB = json.load(open('rag/pengetahuan_rag.json', encoding='utf-8'))
ID_TAMPIL = [k['id'] for k in KB if k['tampil']]
EM = JaringanEmbed()
V._kirim = EM
os.environ['GEMINI_API_KEY'] = 'kunci-palsu'
tmp = Path(tempfile.mkdtemp())
fi, fm = tmp / 'i.faiss', tmp / 'i.json'
V.bangun_indeks(KB, lambda d: V._banyak('gemini-embedding-001', 768, d, 'RETRIEVAL_DOCUMENT', 'k', 5), 'gemini-embedding-001', 768, fi, fm)


def gemini(isi=None):
    for k in ('GEMINI_MODEL', 'GEMINI_MODEL_CADANGAN', 'GEMINI_RPM'):
        os.environ.pop(k, None)
    os.environ['GEMINI_API_KEY'] = 'kunci-palsu'
    G.atur_ulang()
    g = Gemini(isi or {'ditemukan': True, 'jawaban': 'Halo Kak 😊 Ada WiFi.', 'id': ['fasilitas']})
    G._kirim = g
    return g


def id_di_payload(g):
    return {i for i in ID_TAMPIL if f'[{i}]' in g.payload[-1]}


Q = 'internet nya ada'
with TestClient(M.app) as c:
    def tanya(t):
        return c.post('/api/v1/rag/answer', json={'text': t}, headers=H).json()

    # 1. vektor tersedia -> konteks terbatas
    V._cache['indeks'] = V.IndeksVektor(fi, fm, KB); V.atur_ulang(); EM.gagal = False
    g = gemini()
    j = tanya(Q)
    dikirim = id_di_payload(g)
    cek('vektor tersedia: hanya sebagian entri dikirim ke Gemini (maks 4)', 1 <= len(dikirim) <= 4 and len(dikirim) < len(ID_TAMPIL))
    cek('respons mencatat retrieval=vektor+tfidf dan daftar konteks yang sama dengan yang dikirim', j['retrieval'] == 'vektor+tfidf' and set(j['konteks']) == dikirim)
    cek('entri tersembunyi (nego) tidak pernah masuk konteks', '[nego]' not in g.payload[-1] and 'nego' not in j['konteks'])
    cek('jawaban Gemini tetap diterima bila mengutip entri dalam konteks', j['answer_source'] == 'gemini' and j['found_in_docs'] and j['sumber'] == ['fasilitas'] if 'fasilitas' in dikirim else True)

    # 2. Gemini mengutip entri di luar konteks -> ditolak, kembali ekstraktif
    luar = next(i for i in ID_TAMPIL if i not in dikirim)
    g = gemini({'ditemukan': True, 'jawaban': 'Halo Kak 😊 Ada.', 'id': [luar]})
    j = tanya(Q)
    cek('mengutip entri di luar konteks ditolak validasi (jawaban ekstraktif)', j['answer_source'] == 'extractive')

    # 3. embedding gagal -> seluruh dokumen
    EM.gagal = True; V.atur_ulang()
    g = gemini()
    j = tanya(Q)
    cek('embedding gagal: seluruh entri tampil dikirim ke Gemini', id_di_payload(g) == set(ID_TAMPIL) and j['retrieval'] == 'dokumen_penuh')
    cek('embedding gagal: Gemini tetap menjawab', j['answer_source'] == 'gemini' and j['found_in_docs'])

    # 4. indeks tidak ada / usang -> seluruh dokumen, tanpa memanggil embedding
    EM.gagal = False; V.atur_ulang(); EM.n = 0
    V._cache['indeks'] = V.IndeksVektor(tmp / 'tidak.faiss', tmp / 'tidak.json', KB)
    g = gemini()
    j = tanya(Q)
    cek('tanpa indeks: seluruh dokumen dan tidak ada panggilan embedding', id_di_payload(g) == set(ID_TAMPIL) and EM.n == 0 and j['retrieval'] == 'dokumen_penuh')
    kb2 = json.loads(json.dumps(KB)); kb2[0]['isi'] += ' x'
    V._cache['indeks'] = V.IndeksVektor(fi, fm, kb2)
    g = gemini(); EM.n = 0
    j = tanya(Q)
    cek('indeks usang: diabaikan, seluruh dokumen', j['retrieval'] == 'dokumen_penuh' and EM.n == 0)

    # 5. panggilan yang tidak perlu
    V._cache['indeks'] = V.IndeksVektor(fi, fm, KB); EM.n = 0
    g = gemini()
    j = tanya('jam check in berapa')
    cek('kecocokan sempurna: tanpa embedding dan tanpa Gemini', EM.n == 0 and g.payload == [] and j['answer_source'] == 'extractive' and j['retrieval'] is None)
    os.environ.pop('GEMINI_API_KEY'); G.atur_ulang(); EM.n = 0
    j = tanya(Q)
    cek('tanpa kunci Gemini: embedding tidak dipanggil, perilaku ekstraktif lama', EM.n == 0 and j['answer_source'] == 'extractive' and j['retrieval'] == 'dokumen_penuh')

    # 6. kontrak lama tetap ada
    cek('bidang kontrak lama tetap ada', all(k in j for k in ('ok', 'found_in_docs', 'answer', 'skor', 'sumber', 'reply', 'answer_source')))

lolos = sum(1 for _, ok in HASIL if ok)
for n, ok in HASIL:
    print('LOLOS' if ok else 'GAGAL', n)
print(f'\n{lolos}/{len(HASIL)} lolos')
sys.exit(0 if lolos == len(HASIL) else 1)
