
import re, unicodedata

POLA_HP_LARAVEL = re.compile(r'(?:\+62|62|0)8[\d\s\-]{7,15}\d')      # sama persis dengan ChatbotService Laravel
POLA_HP_LUAS = re.compile(r'(?<!\d)(?:\+62|62)\s*8[\d\s\-]{7,15}\d')       # tambahan: Laravel tidak menyensor "+62 812-..." (spasi setelah kode negara)
TOKEN_LARAVEL = '[NO_HP_DISENSOR]'
POLA_TAUTAN = re.compile(r'(?:https?://|www\.)\S+')
_BULAN = r'(?:januari|februari|maret|april|mei|juni|juli|agustus|september|oktober|november|desember|jan|feb|mar|apr|jun|jul|agu|agt|ags|sept|sep|okt|nov|des)'
_AWAL = r'(?:(?:tgl|tanggal)\.?\s*)?'
_RENTANG = r'(?:\s*(?:-|–|s/d|sd|sampai|hingga)\s*\d{1,2})?'
POLA_TANGGAL = [
    re.compile(r'\b' + _AWAL + r'\d{4}-\d{1,2}-\d{1,2}\b'),                                    # 2026-12-24
    re.compile(r'\b' + _AWAL + r'\d{1,2}\s*[/\-.]\s*\d{1,2}\s*[/\-.]\s*\d{2,4}\b'),            # 24/12/2026
    re.compile(r'\b' + _AWAL + r'\d{1,2}' + _RENTANG + r'\s*' + _BULAN + r'\b(?:\s+\d{4})?'),  # 24 desember, 24-26 des 2026
    re.compile(r'\b(?:tgl|tanggal)\.?\s*\d{1,2}' + _RENTANG + r'(?:\s*/\s*\d{1,2})?\b'),        # tgl 5-10
]
KAMUS = {
    'yg': 'yang', 'dg': 'dengan', 'dgn': 'dengan', 'utk': 'untuk', 'untk': 'untuk', 'tdk': 'tidak', 'gak': 'tidak', 'ga': 'tidak',
    'nggak': 'tidak', 'ngga': 'tidak', 'gk': 'tidak', 'bsa': 'bisa', 'bs': 'bisa', 'sy': 'saya', 'gw': 'saya', 'gue': 'saya',
    'kmr': 'kamar', 'kmar': 'kamar', 'tgl': 'tanggal', 'jd': 'jadi', 'jg': 'juga', 'udh': 'sudah', 'udah': 'sudah', 'sdh': 'sudah',
    'blm': 'belum', 'belom': 'belum', 'krn': 'karena', 'karna': 'karena', 'tlg': 'tolong', 'pls': 'tolong', 'plis': 'tolong',
    'mksh': 'terima kasih', 'makasih': 'terima kasih', 'thx': 'terima kasih', 'trims': 'terima kasih', 'bgt': 'banget',
    'dr': 'dari', 'sm': 'sama', 'lg': 'lagi', 'org': 'orang', 'brp': 'berapa', 'brapa': 'berapa', 'hrg': 'harga', 'byr': 'bayar',
    'trf': 'transfer', 'tf': 'transfer', 'wa': 'whatsapp', 'bkn': 'bukan', 'adm': 'admin', 'admn': 'admin', 'kk': 'kak', 'ka': 'kak',
    'kakak': 'kak', 'pesen': 'pesan', 'psn': 'pesan', 'tsb': 'tersebut', 'sblm': 'sebelum', 'stlh': 'setelah', 'dtg': 'datang',
}
_POLA_KATA = re.compile(r'[^\W_]+', re.U)

def _hp(t):
    t = POLA_HP_LARAVEL.sub(' ' + TOKEN_LARAVEL + ' ', t)
    t = POLA_HP_LUAS.sub(' ' + TOKEN_LARAVEL + ' ', t)
    return t.replace(TOKEN_LARAVEL, ' nomorhp ')
def _huruf_kecil(t):
    return unicodedata.normalize('NFKC', t).lower()
def _tautan(t):
    return POLA_TAUTAN.sub(' tautan ', t)
def _tanggal(t):
    for p in POLA_TANGGAL:
        t = p.sub(' tanggal ', t)
    return t
def _kamus(t):
    return _POLA_KATA.sub(lambda m: KAMUS.get(m.group(0), m.group(0)), t)
def _ulang(t):
    return re.sub(r'([^\W\d_])\1{2,}', r'\1\1', t)
def _spasi(t):
    t = re.sub(r'\s+', ' ', t).strip()
    t = re.sub(r'\s+([?!.,;:])', r'\1', t)
    return re.sub(r'\btanggal(?:\s+tanggal)+\b', 'tanggal', t)

LANGKAH = [('1 sensor nomor HP (regex Laravel)', _hp), ('2 NFKC dan huruf kecil', _huruf_kecil), ('3 tautan', _tautan),
           ('4 penyeragaman tanggal', _tanggal), ('5 kamus singkatan dan gaul', _kamus), ('6 huruf berulang maks 2', _ulang),
           ('7 rapikan spasi', _spasi)]

def normalisasi(teks):
    t = teks if isinstance(teks, str) else ''
    for _, f in LANGKAH:
        t = f(t)
    return t

def normalisasi_batch(daftar):
    return [normalisasi(t) for t in daftar]
