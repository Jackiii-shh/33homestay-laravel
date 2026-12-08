"""Pemantauan mingguan classifier intent: PSI margin, rentang dialihkan, proporsi intent, kata asing, panjang pesan."""
import numpy as np
from scipy.stats import beta

def psi(tepi, porsi_acuan, nilai):
    n = np.histogram(np.clip(nilai, tepi[0], tepi[-1]), bins=tepi)[0] / max(len(nilai), 1)
    a, b = np.clip(porsi_acuan, 1e-4, None), np.clip(n, 1e-4, None)
    return float(np.sum((b - a) * np.log(b / a)))

def batas_atas_cp(k, n, alfa=0.05):
    return 1.0 if k >= n else float(beta.ppf(1 - alfa / 2, k + 1, n - k))

def cek_minggu(teks, hasil, acuan):
    """teks dan hasil classify() satu minggu (hanya ok True). Kembali: nilai dan daftar peringatan."""
    m = np.array([r['margin'] for r in hasil]); a, amb = acuan, acuan['ambang']
    nilai = {'psi_margin': psi(a['margin_tepi'], a['margin_porsi'], m), 'dialihkan': float(np.mean([r['escalate'] for r in hasil])),
             'kata_asing': float(np.mean(['banyak_kata_asing' in r['peringatan'] for r in hasil])), 'panjang_median': float(np.median([len(t) for t in teks])),
             'porsi_intent': {k: float(np.mean([r['intent'] == k for r in hasil])) for k in a['porsi_intent']}}
    w = []
    if nilai['psi_margin'] >= amb['psi_bahaya']: w.append('PSI margin bahaya')
    elif nilai['psi_margin'] >= amb['psi_waspada']: w.append('PSI margin waspada')
    if abs(nilai['dialihkan'] - a['dialihkan']) > amb['dialihkan_selisih']: w.append('rentang dialihkan bergeser')
    if nilai['kata_asing'] > 2 * a['kata_asing'] + 0.02: w.append('kata asing naik')
    if abs(nilai['panjang_median'] / a['panjang_median'] - 1) > amb['panjang_selisih']: w.append('panjang pesan bergeser')
    if any(abs(nilai['porsi_intent'][k] - v) > amb['intent_selisih'] for k, v in a['porsi_intent'].items()): w.append('proporsi intent bergeser')
    return nilai, w
