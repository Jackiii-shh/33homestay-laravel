import sys, os, json
RAIZ = os.path.dirname(os.path.dirname(os.path.abspath(__file__))); sys.path.insert(0, RAIZ)
from datetime import date
from service.ekstrak import ekstrak
H = date(2026, 12, 7)
KASUS = [
 ('Halo kak, saya Rina mau booking kamar AC tanggal 20 Desember 2 malam untuk 2 orang, bawa motor', dict(check_in='2026-12-20', nights=2, check_out='2026-12-22', room_type='standard-room-ac', guest_count=2, vehicle='motor')),
 ('nama: Dedi asal: Jakarta mezanin 3 januari 2027 sampai 5 januari 2027 4 orang mobil', dict(guest_name='Dedi', guest_city='Jakarta', check_in='2027-01-03', check_out='2027-01-05', room_type='mezanin', guest_count=4, vehicle='mobil')),
 ('mau kamar kipas tgl 15 desember 1 malam', dict(room_type='standard-room-kipas', nights=1)),
 ('booking teras house 24-25 desember check in jam 14.00 check out jam 11.00', dict(room_type='tera-house', check_in='2026-12-24', check_out='2026-12-25', check_in_time='14:00', check_out_time='11:00')),
 ('halo kak, kamar masih ready?', dict()),
 ('apakah ada promo untuk langganan', dict()),
 ('Standard AC 5 januari sampai 7 januari tiga orang', dict(room_type='standard-room-ac', check_in='2027-01-05', check_out='2027-01-07', guest_count=3)),
 ('mau nginap 28 desember dua malam, dua orang naik mobil', dict(check_in='2026-12-28', nights=2, check_out='2026-12-30', guest_count=2, vehicle='mobil')),
]
bn = sal = 0; rinci = []
for t, gold in KASUS:
    e = ekstrak(t, H)['extracted']
    cocok = {k: e[k] == v for k, v in gold.items()}
    ekstra = {k: v for k, v in e.items() if v is not None and k not in gold}   # nilai yang tidak ada di gold = potensi tebakan
    bn += sum(cocok.values()); sal += len(gold) - sum(cocok.values())
    rinci.append(dict(teks=t, benar=sum(cocok.values()), total=len(gold), salah=[k for k, v in cocok.items() if not v], tambahan=ekstra))
print('kolom benar', bn, '/', bn + sal)
for r in rinci:
    if r['salah'] or r['tambahan']: print(r)
json.dump(rinci, open(os.path.join(sys.argv[1], 'ekstrak_uji_hasil.json'), 'w'), ensure_ascii=False, indent=1)
