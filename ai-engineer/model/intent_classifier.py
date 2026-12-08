"""Classifier intent 33HomeStay (percobaan 5): satu jalur keputusan untuk evaluasi dan produksi."""
import re
import joblib
import numpy as np
from scipy.sparse import hstack
try:
    from .normalisasi import normalisasi
except ImportError:
    from normalisasi import normalisasi

INTENTS = ['reservasi', 'cek_ketersediaan', 'tanya_info', 'hubungi_admin', 'lainnya']
ADM, MAKS_KARAKTER, AMBANG_LARAVEL = 3, 600, 0.60
KATA = re.compile(r'[^\W_]+')

def muat(path):
    return joblib.load(path)

def validasi(teks):
    if not isinstance(teks, str):
        return 'masukan harus berupa teks'
    if not teks.strip():
        return 'teks kosong'
    return f'teks lebih dari {MAKS_KARAKTER} karakter' if len(teks) > MAKS_KARAKTER else None

def skor_skala(art, teks_norm):
    x = hstack([art['vkata'].transform(teks_norm), art['vkar'].transform(teks_norm)]).tocsr()
    return art['model'].decision_function(x) / art['konfigurasi']['skala']

def margin(s):
    u = np.sort(s, axis=1)
    return u[:, -1] - u[:, -2]

def kebijakan(s, beta, tau):
    """Dialihkan bila admin menang setelah bias beta atau margin (setelah bias) < tau. Kembali: dialihkan, admin menang."""
    sb = s.copy()
    sb[:, ADM] += beta
    admin_menang = sb.argmax(1) == ADM
    return admin_menang | (margin(sb) < tau), admin_menang

def classify_banyak(daftar, art):
    """Satu jalur untuk satu atau banyak pesan; masukan tidak valid menghasilkan ok False dan kode_galat 422, tanpa pengecualian."""
    kfg, hasil = art['konfigurasi'], [None] * len(daftar)
    sah = [i for i, t in enumerate(daftar) if validasi(t) is None]
    for i in set(range(len(daftar))) - set(sah):
        hasil[i] = {'ok': False, 'kode_galat': 422, 'pesan': validasi(daftar[i])}
    if sah:
        norm = [normalisasi(daftar[i]) for i in sah]
        s = skor_skala(art, norm)
        dialih, admin_menang = kebijakan(s, kfg['beta'], kfg['tau'])
        m = margin(s)
        conf = 1 / (1 + np.exp(-(kfg['sigmoid']['a'] * m + kfg['sigmoid']['b'])))
        kosa = art['vkata'].vocabulary_
        for j, i in enumerate(sah):
            yh, kata = int(s[j].argmax()), KATA.findall(norm[j])
            asing = float(np.mean([w not in kosa for w in kata])) if kata else 0.0
            alasan = None if not dialih[j] else ('diprediksi hubungi_admin' if yh == ADM else 'bias admin kebijakan' if admin_menang[j] else 'margin rendah')
            peringatan = (['banyak_kata_asing'] if asing >= 0.5 else []) + (['keyakinan_di_bawah_ambang_laravel'] if conf[j] < AMBANG_LARAVEL else [])
            hasil[i] = {'ok': True, 'intent': INTENTS[yh], 'confidence': round(float(conf[j]), 4), 'escalate': bool(dialih[j]), 'alasan_dialih': alasan,
                        'margin': round(float(m[j]), 4), 'skor': {k: round(float(v), 4) for k, v in zip(INTENTS, s[j])}, 'peringatan': peringatan,
                        'extracted_entities': None, 'versi_model': kfg['versi_model']}
    return hasil

def classify(teks, art):
    return classify_banyak([teks], art)[0]
