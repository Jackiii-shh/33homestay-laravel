"""
generate_raw_synthetic.py
=========================
Tahap 1 Pipeline Data Science (Main Quest):
Membangkitkan dataset MENTAH (RAW) sintetis 33HomeStay (Januari - November 2026)
berdasarkan pola aktual buku kas owner, namun sengaja mengandung anomali kotor
yang lazim ditemukan pada pencatatan manual agar dapat diproses di tahap
Data Wrangling (wrangle_synthetic_data.py):
  - Baris duplikat persis (11 baris)
  - Format tanggal campur (DD/MM/YYYY, DD-MM-YYYY, YYYY-MM-DD)
  - Penulisan kode kamar tidak baku (kamar 1, K-3, tera house, TH-1, spasi)
  - Penulisan kota singkatan/typo/kosong (jkt, clg, tgr, '-')
  - Format harga teks ('Rp.300,000') & format nomor HP tidak seragam (+62, spasi, '-')
  - Belum memiliki kolom jam (check_in_time, check_out_time) & masih ada bentrok jadwal

Output: synthetic_reservations_raw.csv
"""

import os
import random
from datetime import date, timedelta
import pandas as pd

SEED = 202633
random.seed(SEED)

BASE_DIR = os.path.dirname(os.path.abspath(__file__))
RAW_OUT = os.path.join(BASE_DIR, "synthetic_reservations_raw.csv")

ROOMS = {
    "K1":  {"aliases": ["K1", "kamar 1", "K-1", " K1 "],      "rate": 300000, "cap": 2, "weight": 0.245},
    "K2":  {"aliases": ["K2", "kamar 2", "K-2", "k2"],        "rate": 300000, "cap": 2, "weight": 0.240},
    "K5":  {"aliases": ["K5", "kamar 5", "K-5"],              "rate": 300000, "cap": 2, "weight": 0.195},
    "K3":  {"aliases": ["K3", "K-3", "Mezanin K3", "mezanin"],"rate": 350000, "cap": 4, "weight": 0.125},
    "TH1": {"aliases": ["TH1", "TH-1", "Tera House", "tera house"], "rate": 800000, "cap": 6, "weight": 0.190},
    "K4":  {"aliases": ["K4", "K-4", "Kamar 4 Kipas"],        "rate": 200000, "cap": 2, "weight": 0.005},
}

MONTHLY_CONFIG = [
    {"month": 1,  "days": 31, "trx": 100, "omzet": 26392000, "daily_ratio": 0.53},
    {"month": 2,  "days": 28, "trx": 82,  "omzet": 19461000, "daily_ratio": 0.57},
    {"month": 3,  "days": 31, "trx": 112, "omzet": 33700000, "daily_ratio": 0.65},
    {"month": 4,  "days": 30, "trx": 115, "omzet": 30280000, "daily_ratio": 0.76},
    {"month": 5,  "days": 31, "trx": 118, "omzet": 32349000, "daily_ratio": 0.60},
    {"month": 6,  "days": 30, "trx": 101, "omzet": 27025000, "daily_ratio": 0.65},
    {"month": 7,  "days": 31, "trx": 109, "omzet": 27030000, "daily_ratio": 0.50},
    {"month": 8,  "days": 31, "trx": 130, "omzet": 33605000, "daily_ratio": 0.56},
    {"month": 9,  "days": 30, "trx": 132, "omzet": 32112000, "daily_ratio": 0.52},
    {"month": 10, "days": 31, "trx": 160, "omzet": 39600000, "daily_ratio": 0.46},
    {"month": 11, "days": 15, "trx": 55,  "omzet": 15610000, "daily_ratio": 0.36},
]

CITY_RAW_CHOICES = [
    ("Serang", 0.28), ("serang ", 0.06),
    ("Cilegon", 0.14), ("clg", 0.06),
    ("Tangerang", 0.13), ("tgr", 0.06),
    ("Anyer", 0.06),
    ("Jakarta", 0.03), ("jkt", 0.02),
    ("Cikande", 0.04),
    ("Pandeglang", 0.03),
    ("Bekasi", 0.02), ("bks", 0.01),
    ("Bogor", 0.03),
    ("Rangkasbitung", 0.02),
    ("Merak", 0.01),
    ("-", 0.04), ("", 0.02),
]

FIRST_NAMES = [
    "Andi", "Budi", "Citra", "Dewi", "Eko", "Fajar", "Gita", "Hendra",
    "Indra", "Joko", "Kartika", "Lestari", "Maulana", "Nadia", "Oki", "Putri",
    "Rama", "Sari", "Teguh", "Umar", "Vina", "Wahyu", "Yudi", "Zahra",
    "Agus", "Bayu", "Dian", "Fitri", "Gilang", "Hani", "Irfan", "Rizky",
]
LAST_NAMES = [
    "Pratama", "Santoso", "Wijaya", "Kusuma", "Hidayat", "Nugroho", "Saputra",
    "Lestari", "Rahmawati", "Permana", "Setiawan", "Utami", "Wibowo", "Siregar",
    "Hakim", "Fauzi", "Kurniawan", "Purnama", "Suryanto", "Ramadhan",
]


def pick_weighted(items_weights):
    items, weights = zip(*items_weights)
    return random.choices(items, weights=weights, k=1)[0]


def format_dirty_date(dt: date) -> str:
    fmt = random.choices(["%Y-%m-%d", "%d/%m/%Y", "%d-%m-%Y"], weights=[0.55, 0.30, 0.15], k=1)[0]
    return dt.strftime(fmt)


def format_dirty_phone(idx: int) -> str:
    base = f"812{idx:08d}"
    style = random.random()
    if style < 0.50:
        return "0" + base
    elif style < 0.75:
        return f"+62 {base[:3]}-{base[3:7]}-{base[7:]}"
    elif style < 0.90:
        return f"0{base[:3]}-{base[3:7]}-{base[7:]}"
    else:
        return "-"


def main():
    rows = []
    counter = 1
    room_codes = list(ROOMS.keys())
    room_weights = [ROOMS[c]["weight"] for c in room_codes]

    for cfg in MONTHLY_CONFIG:
        m = cfg["month"]
        max_day = cfg["days"]
        n_trx = cfg["trx"]
        target_omzet = cfg["omzet"]
        n_daily = round(n_trx * cfg["daily_ratio"])
        n_transit = n_trx - n_daily

        rental_types = ["daily"] * n_daily + ["transit"] * n_transit
        random.shuffle(rental_types)

        month_rows = []
        days = [date(2026, m, d) for d in range(1, max_day + 1)]
        day_weights = [1.85 if dt.weekday() in (5, 6) else 1.0 for dt in days]

        for r_type in rental_types:
            room_code = random.choices(room_codes, weights=room_weights, k=1)[0]
            info = ROOMS[room_code]
            dirty_room = random.choice(info["aliases"])
            check_in_dt = random.choices(days, weights=day_weights, k=1)[0]

            if r_type == "transit":
                nights = 0
                check_out_dt = check_in_dt
                base_price = random.choice([150000, 180000, 200000, 220000, 250000])
            else:
                # Batasi 1-2 malam di bulan padat agar tetap muat 0-bentrok saat wrangling
                nights = random.choices([1, 2], weights=[0.90, 0.10], k=1)[0]
                check_out_dt = check_in_dt + timedelta(days=nights)
                if room_code == "TH1":
                    base_price = random.choice([200000, 250000, 300000]) * nights
                else:
                    base_price = info["rate"] * nights

            ch_roll = random.random()
            if ch_roll < 0.54:
                ch_val, ota_raw = random.choice(["WhatsApp", "wa", "whatsapp "]), ""
            elif ch_roll < 0.98:
                ch_val, ota_raw = random.choice(["Walk-In", "walk in", "Walkin"]), ""
            else:
                ota_raw = random.choice(["Agoda", "agoda", "Traveloka", "Tiket.com"])
                ch_val = "OTA"

            if ota_raw:
                pay_method = random.choice(["OTA Payment", "ota"])
            else:
                pay_method = random.choice(["Tunai", "cash", "Transfer Bank", "transfer", "QRIS", "-"])

            guest_name = f"  {random.choice(FIRST_NAMES)} {random.choice(LAST_NAMES)}  "
            guest_city = pick_weighted(CITY_RAW_CHOICES)
            guest_count = random.randint(1, info["cap"])

            month_rows.append({
                "reservation_code": "",
                "source_month": m,
                "guest_name": guest_name,
                "guest_city": guest_city,
                "guest_phone": "",
                "room_raw": dirty_room,
                "check_in_raw": format_dirty_date(check_in_dt),
                "check_out_raw": format_dirty_date(check_out_dt),
                "nights": nights,
                "rental_type": r_type,
                "total_price_raw": base_price,
                "channel_raw": ch_val,
                "ota_raw": ota_raw,
                "payment_method_raw": pay_method,
                "guest_count": guest_count,
                "status": "PAID_OFF",
                "notes": random.choice(["Standar", "Transit istirahat", "Check-in malam", "Setoran ke pengelola", "-", ""]),
            })

        # Kalibrasi target omzet bulanan
        current_sum = sum(r["total_price_raw"] for r in month_rows)
        diff = target_omzet - current_sum
        daily_indices = [i for i, r in enumerate(month_rows) if r["rental_type"] == "daily"]
        step_unit = 1000 if diff >= 0 else -1000
        remaining_steps = abs(diff) // 1000
        idx_pos = 0
        while remaining_steps > 0:
            t_idx = daily_indices[idx_pos % len(daily_indices)]
            if month_rows[t_idx]["total_price_raw"] + step_unit >= 100000:
                month_rows[t_idx]["total_price_raw"] += step_unit
                remaining_steps -= 1
            idx_pos += 1

        for r in month_rows:
            r["reservation_code"] = f"33H-2026-{counter:04d}"
            r["guest_phone"] = format_dirty_phone(counter)
            # Sebagian ditulis dalam format teks Rp
            if random.random() < 0.15:
                r["total_price_raw"] = f"Rp.{r['total_price_raw']:,}".replace(",", ".")
            else:
                r["total_price_raw"] = str(r["total_price_raw"])
            counter += 1
            rows.append(r)

    # Tambahkan 11 baris duplikat persis (1 per bulan) untuk diuji pada tahap deduplikasi
    dups = [dict(rows[i * 100]) for i in range(11) if i * 100 < len(rows)]
    rows.extend(dups)

    df_raw = pd.DataFrame(rows)
    df_raw.to_csv(RAW_OUT, index=False, encoding="utf-8")

    print("=" * 68)
    print("DATASET MENTAH (RAW) SINTETIS BERHASIL DIBUAT")
    print("=" * 68)
    print(f"File output       : {RAW_OUT}")
    print(f"Total baris raw   : {len(df_raw)} (termasuk {len(dups)} duplikat persis)")
    print(f"Jumlah kolom      : {len(df_raw.columns)}")


if __name__ == "__main__":
    main()
