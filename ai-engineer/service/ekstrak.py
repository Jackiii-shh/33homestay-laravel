"""Ekstraktor pesan reservasi WhatsApp berbasis aturan. Tidak menebak: kolom yang tidak disebut eksplisit bernilai null."""
import re
from datetime import date, timedelta

BULAN = {'januari': 1, 'jan': 1, 'februari': 2, 'feb': 2, 'maret': 3, 'mar': 3, 'april': 4, 'apr': 4, 'mei': 5, 'juni': 6, 'jun': 6, 'juli': 7, 'jul': 7,
         'agustus': 8, 'agu': 8, 'agt': 8, 'september': 9, 'sep': 9, 'oktober': 10, 'okt': 10, 'november': 11, 'nov': 11, 'desember': 12, 'des': 12}
POLA_BULAN = '|'.join(sorted(BULAN, key=len, reverse=True))
ANGKA = {'satu': 1, 'dua': 2, 'tiga': 3, 'empat': 4, 'lima': 5, 'enam': 6, 'tujuh': 7}
POLA_ANGKA = r'\d{1,2}|' + '|'.join(ANGKA)


def _angka(v):
    return int(v) if v.isdigit() else ANGKA[v]


def _tanggal(d, b, th, tahun):
    try:
        return date(int(th) if th else tahun, b, d)
    except ValueError:
        return None


def _jam(low, kata):
    m = re.search(rf'(?:{kata})[^0-9]{{0,15}}(?:jam|pukul)?\s*(\d{{1,2}})[.:](\d{{2}})', low) or re.search(rf'(?:{kata})[^0-9]{{0,15}}(?:jam|pukul)\s*(\d{{1,2}})\b', low)
    if not m:
        return None
    h, mnt = int(m.group(1)), (m.group(2) if m.lastindex > 1 else '00')
    return f'{h:02d}:{mnt}' if h < 24 and int(mnt) < 60 else None


def ekstrak(teks, hari_ini=None):
    hari_ini = hari_ini or date.today()
    t = ' '.join(str(teks).split())
    low = t.lower()
    out = dict(guest_name=None, guest_city=None, guest_phone=None, check_in=None, check_in_time=None, check_out=None, check_out_time=None,
               nights=None, room_type=None, guest_count=None, vehicle=None)
    ada_tahun = bool(re.search(r'\b20\d{2}\b', low))
    rentang = re.search(rf'\b(\d{{1,2}})\s*(?:-|s/d|sd|sampai|hingga)\s*(\d{{1,2}})\s+({POLA_BULAN})\b(?:\s+(\d{{4}}))?', low)
    if rentang:
        d1, d2, bln, th = rentang.groups()
        tgl = [(int(d1), BULAN[bln], th), (int(d2), BULAN[bln], th)]
    else:
        tgl = [(int(d), BULAN[b], th) for d, b, th in re.findall(rf'\b(\d{{1,2}})\s+({POLA_BULAN})\b(?:\s+(\d{{4}}))?', low)][:2]
    objek = [o for o in (_tanggal(d, b, th, hari_ini.year) for d, b, th in tgl) if o]
    if objek and not ada_tahun and objek[0] < hari_ini:   # tanpa tahun dan sudah lewat -> tahun depan
        objek = [_tanggal(o.day, o.month, None, o.year + 1) for o in objek]
        objek = [o for o in objek if o]
    if len(objek) > 1 and objek[1] < objek[0]:            # mis. 31 desember sampai 2 januari
        objek[1] = _tanggal(objek[1].day, objek[1].month, None, objek[1].year + 1) or objek[1]
    if objek:
        out['check_in'] = objek[0].isoformat()
    if len(objek) > 1:
        out['check_out'] = objek[1].isoformat()
    m = re.search(rf'\b({POLA_ANGKA})\s*malam\b', low)
    if m:
        out['nights'] = _angka(m.group(1))
        if out['check_in'] and not out['check_out']:
            out['check_out'] = (date.fromisoformat(out['check_in']) + timedelta(days=out['nights'])).isoformat()
    elif out['check_in'] and out['check_out']:
        out['nights'] = (date.fromisoformat(out['check_out']) - date.fromisoformat(out['check_in'])).days
    out['check_in_time'] = _jam(low, r'check[\s-]?in|cek[\s-]?in|masuk|datang')
    out['check_out_time'] = _jam(low, r'check[\s-]?out|cek[\s-]?out|keluar|pulang')
    if re.search(r'tera[sh]?\s*house|\bteras\b|villa', low):
        out['room_type'] = 'tera-house'
    elif re.search(r'mez+anin|mezzanine', low):
        out['room_type'] = 'mezanin'
    elif 'kipas' in low:
        out['room_type'] = 'standard-room-kipas'
    elif re.search(r'\bac\b', low):
        out['room_type'] = 'standard-room-ac'
    g = re.search(rf'\b({POLA_ANGKA})\s*(?:orang|org|tamu|pax)\b', low)
    if g:
        out['guest_count'] = _angka(g.group(1))
    if re.search(r'\bmobil\b', low):
        out['vehicle'] = 'mobil'
    elif re.search(r'\bmotor\b', low):
        out['vehicle'] = 'motor'
    ujung = r'(?=\s*(?:,|\.|;|\n|\basal\b|\bnama\b|\btanggal\b|\bcheck\b|\bcek\b|\bkamar\b|\buntuk\b|\bmez\w*|\bstandard\b|\bteras?\b|\bkipas\b|\bac\b|\bbooking\b|\bmau\b|\d|$))'
    n = re.search(r'\bnama\s*[:=-]?\s*([A-Za-z][A-Za-z\']*(?: [A-Za-z\']+){0,3}?)' + ujung, t, flags=re.I)
    if n:
        out['guest_name'] = n.group(1).strip().title()
    a = re.search(r'\basal(?:\s+kota)?\s*[:=-]?\s*([A-Za-z]+(?: [A-Za-z]+){0,2}?)' + ujung, t, flags=re.I)
    if a:
        out['guest_city'] = a.group(1).strip().title()
    p = re.search(r'(?:\+62|62|0)8\d[\d\s-]{7,12}\d', t)
    if p:
        out['guest_phone'] = re.sub(r'[\s-]', '', p.group(0))
    lengkap = ['guest_name', 'guest_city', 'check_in', 'check_in_time', 'check_out', 'room_type', 'guest_count', 'vehicle']
    return dict(extracted=out, missing_fields=[k for k in lengkap if out.get(k) is None])
