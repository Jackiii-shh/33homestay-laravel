import os, sys, json
os.environ['AI_API_KEY']='kunci-uji'
sys.path.insert(0, os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
import service.main as M
from fastapi.testclient import TestClient
H={'X-API-Key':'kunci-uji'}
with TestClient(M.app) as c:
    R=[]
    def cek(n,ok): R.append((n,bool(ok)))
    r=c.post('/api/v1/rag/answer',json={'question':'jam check in berapa','text':'jam check in berapa','history':[]},headers=H); j=r.json()
    cek('rag ditemukan', r.status_code==200 and j['found_in_docs'] and '14:00' in j['answer'] and j['reply']==j['answer'])
    j=c.post('/api/v1/rag/answer',json={'text':'cara membuat kopi susu'},headers=H).json(); cek('rag luar konteks', not j['found_in_docs'] and j['answer']=='')
    j=c.post('/api/v1/rag/answer',json={'text':'minta nomor rekening dong'},headers=H).json(); cek('rag rekening diarahkan ke admin tanpa nomor', j['found_in_docs'] and 'admin' in j['answer'] and not any(ch.isdigit() for ch in j['answer']) and j['entri']==['BYR-04'])
    j=c.post('/api/v1/rag/answer',json={'text':'boleh nego harga gak'},headers=H).json(); cek('rag nego ditahan', not j['found_in_docs'])
    cek('rag tanpa kunci', c.post('/api/v1/rag/answer',json={'text':'halo'}).status_code==401)
    r=c.post('/api/v1/rag/answer',json={'text':''},headers=H); cek('rag teks kosong 422', r.status_code==422 and r.json()['kode_galat']==422)
    r=c.post('/api/v1/booking/extract',json={'text':'nama: Budi, asal Bandung. Standard AC 24-26 Desember, 2 orang, mobil','today':'2026-12-07'},headers=H); j=r.json()
    cek('extract data', r.status_code==200 and j['data']['check_in']=='2026-12-24' and j['data']['guest_name']=='Budi' and j['data']['room_type']=='standard-room-ac' and 'check_in_time' in j['missing_fields'])
    j=c.post('/api/v1/booking/extract',json={'raw_message':'halo kak ada kamar?'},headers=H).json(); cek('extract tidak menebak', all(v is None for v in j['data'].values()))
    cek('extract today salah 422', c.post('/api/v1/booking/extract',json={'text':'a','today':'x'},headers=H).status_code==422)
    j=c.post('/api/v1/rag/answer',json={'text':'harga hari biasa dan akhir pekan'},headers=H).json(); cek('rag harga sesuai database', j['found_in_docs'] and 'Rp270.000' in j['answer'] and 'Rp350.000' in j['answer'] and 'HRG-01' in j['entri'])
    j=c.post('/api/v1/rag/answer',json={'text':'kapasitas teras house'},headers=H).json(); cek('rag kapasitas Teras House 2 orang', j['found_in_docs'] and 'Teras House 2 orang' in j['answer'])
    j=c.post('/api/v1/rag/answer',json={'text':'fasilitas kamar ada dapur'},headers=H).json(); cek('rag dapur: Mezanin tidak punya', j['found_in_docs'] and 'Mezanin tidak memiliki dapur pribadi' in j['answer'])
    j=c.post('/api/v1/rag/answer',json={'text':'paket transit 6 jam'},headers=H).json(); cek('rag transit memuat 4 tarif', j['found_in_docs'] and all(x in j['answer'] for x in ['Rp220.000','Rp170.000','Rp270.000']))
    cek('classify tetap jalan', c.post('/api/v1/intent/classify',json={'text':'halo'},headers=H).status_code==200)
for n,o in R: print('LULUS' if o else 'GAGAL', n)
sys.exit(0 if all(o for _,o in R) else 1)
