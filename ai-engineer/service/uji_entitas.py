"""Uji: entities classify memuat tanggal dan jumlah tamu bila jelas; tidak menebak."""
import os, sys
os.environ['AI_API_KEY'] = 'kunci-uji'
sys.path.insert(0, '.')
import service.main as M
from fastapi.testclient import TestClient
H = {'X-API-Key': 'kunci-uji'}
R = []
def cek(n, o): R.append((n, bool(o)))
def ent(c, t):
    j = c.post('/api/v1/intent/classify', json={'text': t}, headers=H).json()
    return j.get('entities') or {}
with TestClient(M.app) as c:
    e = ent(c, 'kamar mezanin ready ngga tanggal 13 desember 2026 sampai 14 desember 2026')
    cek('tanggal lengkap terbaca', e.get('check_in') == '2026-12-13' and e.get('check_out') == '2026-12-14')
    e = ent(c, 'kamar nomor 4 ready ngga untuk tanggal 13 sampai tanggal 14')
    cek('tanpa bulan tidak menebak', not e.get('check_in') and not e.get('check_out'))
    e = ent(c, 'halo kak')
    cek('tanpa tanggal tidak ada tanggal', not e.get('check_in') and not e.get('check_out'))
    cek('classify tetap 200', c.post('/api/v1/intent/classify', json={'text': 'halo'}, headers=H).status_code == 200)
    cek('classify tanpa kunci 401', c.post('/api/v1/intent/classify', json={'text': 'halo'}).status_code == 401)
cek('entitas non-dict dibiarkan', M._lengkapi_entitas('x', 'tanggal 13 desember 2026 sampai 14 desember 2026') == 'x')
cek('entitas bawaan model dipertahankan', M._lengkapi_entitas({'a': 1}, 'tanggal 13 desember 2026 sampai 14 desember 2026').get('a') == 1)
for n, o in R: print('LULUS' if o else 'GAGAL', n)
sys.exit(0 if all(o for _, o in R) else 1)
