import sys, os, json
RAIZ = os.path.dirname(os.path.dirname(os.path.abspath(__file__))); sys.path.insert(0, RAIZ)
from service.rag import MesinRAG
m = MesinRAG()
# Set UJI (ditulis setelah ambang dibekukan; tidak dipakai menyetel apa pun). Tulis ulang jika kebijakan berubah.
ADA = [('check out jam berapa kak','jam'),('dp nya 50 persen ya?','dp'),('wifi nya ada gak','fasilitas'),('kamar mandi dalam apa luar','fasilitas'),('tarif weekday berapa','harga'),
 ('bisa bayar tunai pas datang','bayar'),('ada kamar yang pake kipas?','kamar'),('maksimal tamu berapa','kapasitas'),('extra bed berapa','kapasitas'),('alamat lengkapnya mana','lokasi'),
 ('muat berapa mobil di parkiran','parkir'),('ada laundry gak','layanan'),('kalau gak jadi nginap dp hilang?','batal'),('bisa nambah 1 malam lagi','perpanjang'),('dikirim kemana bukti tf nya','bukti'),
 ('apa aja yang harus saya kirim buat booking','data_reservasi'),('pantai terdekat apa','sekitar'),('ada netflix?','fasilitas'),('boleh early check in','jam'),
 ('minta nomor rekening dong','rekening'),('lokasinya aman gak','aman'),('kamar mezanin pakai ac atau kipas','fasilitas'),('kapasitas teras house berapa orang','kapasitas'),('transit standard ac berapa','transit'),
 ('ada kolam renang atau gym','layanan'),('bisa pesan makanan ke kamar','layanan')]
TAHAN = [('boleh nego harga gak','nego'),('mau komplain wifi mati','nego'),('saya mau refund dp','nego'),('minta data tamu yang lain','nego')]
OOC = ['siapa pemenang piala dunia terakhir','cara membuat kopi susu','berapa kurs dolar hari ini','tolong buatkan puisi tentang hujan','bagaimana cara mengurus paspor','apa itu machine learning','rekomendasi laptop untuk kuliah','kapan gempa terakhir di jakarta',
 'berapa tiket pesawat ke bali','jelaskan teori relativitas','punya diskon buat langganan?']
hasil = {'ada': [], 'tahan': [], 'ooc': []}
for q,k in ADA:
    r = m.cari(q); hasil['ada'].append(dict(q=q, harap=k, dapat=r['sumber'], found=r['found_in_docs'], skor=r['skor'], ok=r['found_in_docs'] and r['sumber']==[k]))
for q,k in TAHAN:
    r = m.cari(q); hasil['tahan'].append(dict(q=q, harap=k, dapat=r['sumber'], found=r['found_in_docs'], skor=r['skor'], ok=(not r['found_in_docs'])))
for q in OOC:
    r = m.cari(q); hasil['ooc'].append(dict(q=q, found=r['found_in_docs'], dapat=r['sumber'], skor=r['skor'], ok=(not r['found_in_docs'])))
for k,v in hasil.items():
    print(k, sum(x['ok'] for x in v), '/', len(v))
    for x in v:
        if not x['ok']: print('  GAGAL', x)
json.dump(hasil, open(os.path.join(sys.argv[1], 'rag_uji_hasil.json'),'w'), ensure_ascii=False, indent=1)
