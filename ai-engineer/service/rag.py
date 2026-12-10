"""RAG ringan 33HomeStay: pencarian TF-IDF (kata + karakter) atas dokumen pengetahuan owner. Tanpa LLM, jadi jawaban hanya berasal dari dokumen."""
import json, re
from pathlib import Path
import numpy as np
from sklearn.feature_extraction.text import TfidfVectorizer
from scipy.sparse import hstack

BERKAS = Path(__file__).resolve().parent.parent / 'rag' / 'pengetahuan_rag.json'
AMBANG = 0.30        # skor kemiripan minimal agar dianggap ada di dokumen (dipilih di Sel 31 dari set pengembangan)
COVER = 0.66        # minimal bagian kata penting pertanyaan yang dikenal dokumen (mencegah kecocokan karena kata umum seperti 'harga')
SINGKATAN = {'tf': 'transfer', 'cekin': 'check in', 'cekout': 'check out', 'wd': 'weekday', 'we': 'weekend', 'gak': 'tidak', 'ga': 'tidak', 'nggak': 'tidak'}
STOP = set('apakah apa yang di ke dari dan atau untuk itu ini ya kak min admin dong deh sih nih mau tanya mohon bisa kah saja sajah nya'.split())


def bersih(t):
    t = re.sub(r'[^a-z0-9 ]+', ' ', str(t).lower())
    kata = [SINGKATAN.get(k, k) for k in t.split()]
    return ' '.join(k for k in kata if k not in STOP)


class MesinRAG:
    def __init__(self, berkas=BERKAS):
        self.kb = json.load(open(berkas, encoding='utf-8'))
        self.kunci = [bersih(q) for k in self.kb for q in k['tanya']]
        self.pemilik = [i for i, k in enumerate(self.kb) for _ in k['tanya']]
        self.v_kata = TfidfVectorizer(ngram_range=(1, 2), sublinear_tf=True)
        self.v_char = TfidfVectorizer(analyzer='char_wb', ngram_range=(3, 5), sublinear_tf=True)
        self.kosakata = {w for q in self.kunci for w in q.split()}
        self.M = self._vec(self.kunci, fit=True)

    def _vec(self, teks, fit=False):
        a = self.v_kata.fit_transform(teks) if fit else self.v_kata.transform(teks)
        b = self.v_char.fit_transform(teks) if fit else self.v_char.transform(teks)
        m = hstack([a, b]).tocsr()
        n = np.sqrt(m.multiply(m).sum(1)).A1
        n[n == 0] = 1
        return m.multiply(1 / n[:, None]).tocsr()

    def cari(self, pertanyaan, ambang=None, cover=None):
        ambang = AMBANG if ambang is None else ambang
        cover = COVER if cover is None else cover
        q = bersih(pertanyaan)
        if not q:
            return dict(found_in_docs=False, answer='', skor=0.0, sumber=[], alasan='pertanyaan kosong')
        s = (self._vec([q]) @ self.M.T).toarray()[0]
        i = int(s.argmax())
        k, skor = self.kb[self.pemilik[i]], float(s[i])
        kata = q.split()
        tutup = sum(w in self.kosakata for w in kata) / len(kata)
        if skor < ambang or tutup < cover:
            return dict(found_in_docs=False, answer='', skor=round(skor, 3), sumber=[], alasan='tidak ada di dokumen', cakupan=round(tutup, 2))
        if not k['tampil']:
            return dict(found_in_docs=False, answer='', skor=round(skor, 3), sumber=[k['id']], alasan='ditangani admin')
        return dict(found_in_docs=True, answer=k['isi'], skor=round(skor, 3), sumber=[k['id']], entri=k.get('entri', []), alasan=None)
