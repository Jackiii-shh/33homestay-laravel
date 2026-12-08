"""Uji otomatis layanan: python service/uji_layanan.py normal | batas | tanpa_model (kunci uji dibaca dari AI_API_KEY)."""
import json, os, sys
from fastapi.testclient import TestClient

sys.path.insert(0, os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
from service.main import app

MODE, KUNCI, HASIL = sys.argv[1], os.environ['AI_API_KEY'], []
H, URL = {'X-API-Key': KUNCI}, '/api/v1/intent/classify'


def cek(nama, resp, status, syarat=None):
    HASIL.append({'uji': nama, 'status': resp.status_code, 'diharapkan': status, 'lulus': bool(resp.status_code == status and (syarat is None or syarat(resp.json())))})


with TestClient(app) as c:
    if MODE == 'normal':
        cek('pesan valid', c.post(URL, json={'text': 'Mau booking kamar AC tanggal 12-14 Januari'}, headers=H), 200, lambda j: j['ok'] and isinstance(j['escalate'], bool) and 'entities' in j)
        cek('tanpa kunci', c.post(URL, json={'text': 'halo'}), 401)
        cek('kunci salah', c.post(URL, json={'text': 'halo'}, headers={'X-API-Key': 'salah'}), 401)
        cek('teks kosong', c.post(URL, json={'text': '   '}, headers=H), 422, lambda j: j['kode_galat'] == 422)
        cek('lebih dari 600 karakter', c.post(URL, json={'text': 'a' * 601}, headers=H), 422)
        cek('bukan teks', c.post(URL, json={'text': 123}, headers=H), 422)
        cek('kolom text hilang', c.post(URL, json={}, headers=H), 422)
        cek('health', c.get('/api/v1/health'), 200, lambda j: j['status'] == 'ok')
        cek('dokumentasi Swagger', c.get('/docs'), 200)
    elif MODE == 'batas':
        for i in range(3):
            cek(f'permintaan {i + 1} dalam batas', c.post(URL, json={'text': 'halo'}, headers=H), 200)
        cek('permintaan melewati batas', c.post(URL, json={'text': 'halo'}, headers=H), 429)
    elif MODE == 'tanpa_model':
        cek('classify tanpa model', c.post(URL, json={'text': 'halo'}, headers=H), 503)
        cek('health tanpa model', c.get('/api/v1/health'), 503)
print(json.dumps(HASIL))
sys.exit(0 if HASIL and all(h['lulus'] for h in HASIL) else 1)
