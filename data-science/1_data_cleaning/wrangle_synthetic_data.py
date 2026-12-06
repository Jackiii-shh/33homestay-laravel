"""
wrangle_synthetic_data.py
=========================
Tahap 2 Pipeline Data Science (Main Quest - Data Wrangling):
Membaca synthetic_reservations_raw.csv dan melakukan proses Data Wrangling lengkap:
  1. Deduplikasi baris identik (reservation_code / konten persis)
  2. Standardisasi nama tamu (trimming), kota asal (mapping singkatan & imputasi modus),
     dan format nomor telepon sintetis (0812XXXXXXXX)
  3. Standardisasi kode kamar tidak baku -> K1, K2, K3, K4, K5, TH1 (0 Unassigned)
  4. Normalisasi format tanggal campur -> ISO-8601 (YYYY-MM-DD) & validasi durasi
  5. Pembersihan nominal teks ('Rp.300.000' -> integer 300000)
  6. Resolusi bentrok jadwal antar-kamar (Collision-Free Scheduling -> 0 tumpang tindih
     sesuai aturan AvailabilityService.php: 1 kamar maksimal 1 reservasi per tanggal)
  7. Penambahan kolom jam (check_in_time, check_out_time) & perhitungan weekday_nights /
     weekend_nights sesuai aturan RoomType::calculateStayPricing() Laravel

Output:
  - synthetic_reservations.csv (1.214 baris bersih, 0 bentrok, siap EDA & Seeder)
  - wrangling_report.csv (ringkasan statistik sebelum vs sesudah wrangling)
"""

import os
import re
from datetime import datetime, date, timedelta
import pandas as pd

BASE_DIR = os.path.dirname(os.path.abspath(__file__))
RAW_IN = os.path.join(BASE_DIR, "synthetic_reservations_raw.csv")
PNL_PATH = os.path.join(BASE_DIR, "owner_monthly_pnl_clean.csv")
CLEAN_OUT = os.path.join(BASE_DIR, "synthetic_reservations.csv")
REPORT_OUT = os.path.join(BASE_DIR, "wrangling_report.csv")

ROOM_MASTER = {
    "K1":  {"type": "Standard Room AC",    "rate": 300000, "cap": 2, "scope": "inti"},
    "K2":  {"type": "Standard Room AC",    "rate": 300000, "cap": 2, "scope": "inti"},
    "K3":  {"type": "Mezanin",             "rate": 350000, "cap": 4, "scope": "inti"},
    "K4":  {"type": "Standard Room Kipas", "rate": 200000, "cap": 2, "scope": "inti"},
    "K5":  {"type": "Standard Room AC",    "rate": 300000, "cap": 2, "scope": "inti"},
    "TH1": {"type": "Tera House",          "rate": 800000, "cap": 6, "scope": "teras_house"},
}

CITY_MAP = {
    "jkt": "Jakarta", "jakarta": "Jakarta",
    "clg": "Cilegon", "cilegon": "Cilegon",
    "tgr": "Tangerang", "tangerang": "Tangerang",
    "bks": "Bekasi", "bekasi": "Bekasi",
    "serang": "Serang", "anyer": "Anyer", "cikande": "Cikande",
    "pandeglang": "Pandeglang", "bogor": "Bogor",
    "rangkasbitung": "Rangkasbitung", "merak": "Merak",
}


def parse_date_flex(val: str) -> date:
    s = str(val).strip()
    for fmt in ("%Y-%m-%d", "%d/%m/%Y", "%d-%m-%Y"):
        try:
            return datetime.strptime(s, fmt).date()
        except ValueError:
            continue
    raise ValueError(f"Format tanggal tidak dikenal: {s}")


def normalize_room(val: str) -> str:
    s = str(val).strip().upper().replace("-", "")
    if "TH" in s or "TERA" in s:
        return "TH1"
    for code in ("K1", "K2", "K3", "K4", "K5"):
        if code in s or f"KAMAR {code[1]}" in s or f"KAMAR{code[1]}" in s:
            return code
    return "K1"


def normalize_city(val: str, mode_city: str = "Serang") -> str:
    if pd.isna(val):
        return mode_city
    s = str(val).strip().lower()
    if s in ("", "-", "nan"):
        return mode_city
    return CITY_MAP.get(s, s.title())


def normalize_phone(val: str, seq_no: int) -> str:
    digits = re.sub(r"\D", "", str(val))
    if digits.startswith("62"):
        digits = "0" + digits[2:]
    if len(digits) >= 10 and digits.startswith("08"):
        return digits[:12]
    return f"0812{seq_no:08d}"


def parse_price(val: str) -> int:
    digits = re.sub(r"\D", "", str(val))
    return int(digits) if digits else 0


def calc_weekday_weekend(d_in: date, d_out: date, r_type: str) -> tuple[int, int]:
    if r_type == "transit" or d_out <= d_in:
        return 0, 0
    wd, we = 0, 0
    cur = d_in
    while cur < d_out:
        if cur.weekday() in (5, 6):  # Sabtu=5, Minggu=6 (selaras Carbon::isWeekend)
            we += 1
        else:
            wd += 1
        cur += timedelta(days=1)
    return wd, we


def main():
    df_raw = pd.read_csv(RAW_IN, dtype=str).fillna("")
    raw_count = len(df_raw)

    # 1. Deduplikasi persis
    df = df_raw.drop_duplicates(subset=["reservation_code"], keep="first").copy()
    dups_removed = raw_count - len(df)

    # 2. Bersihkan kolom dasar & parsing tipe data
    records = []
    # Hitung modus kota yang valid terlebih dahulu
    valid_cities = [
        CITY_MAP.get(str(c).strip().lower(), str(c).strip().title())
        for c in df["guest_city"]
        if str(c).strip().lower() not in ("", "-", "nan")
    ]
    mode_city = pd.Series(valid_cities).mode().iloc[0] if valid_cities else "Serang"

    for idx, row in df.iterrows():
        seq_no = len(records) + 1
        m = int(row["source_month"])
        rc = normalize_room(row["room_raw"])
        rinfo = ROOM_MASTER[rc]

        d_in = parse_date_flex(row["check_in_raw"])
        d_out = parse_date_flex(row["check_out_raw"])
        r_type = str(row["rental_type"]).strip().lower()
        nights = 0 if r_type == "transit" else max(1, (d_out - d_in).days)
        if r_type == "transit":
            d_out = d_in

        ch_raw = str(row["channel_raw"]).strip().lower()
        ota_raw = str(row["ota_raw"]).strip()
        if "ota" in ch_raw or ota_raw != "":
            channel = "OTA"
            ota_name = ota_raw.title() if ota_raw else "Agoda"
            if "tiket" in ota_name.lower():
                ota_name = "Tiket.com"
        elif "walk" in ch_raw:
            channel = "Walk-In"
            ota_name = "Non-OTA"
        elif ch_raw == "wa" or "whatsapp" in ch_raw:
            channel = "WhatsApp"
            ota_name = "Non-OTA"
        else:
            channel = "Walk-In"
            ota_name = "Non-OTA"

        pm_raw = str(row["payment_method_raw"]).strip().lower()
        if channel == "OTA" or "ota" in pm_raw:
            pay_method = "OTA Payment"
        elif "qris" in pm_raw:
            pay_method = "QRIS"
        elif "transfer" in pm_raw:
            pay_method = "Transfer Bank"
        else:
            pay_method = "Tunai"

        note_raw = str(row["notes"]).strip()
        note_clean = note_raw if note_raw not in ("", "-") else ("Transit istirahat" if r_type == "transit" else "Standar")

        records.append({
            "reservation_code": row["reservation_code"],
            "reservation_group": "Single",
            "source_month": m,
            "source_table": "kanan" if rc == "TH1" else "kiri",
            "source_row_no": 0,
            "guest_name": " ".join(str(row["guest_name"]).split()),
            "guest_city": normalize_city(row["guest_city"], mode_city),
            "guest_city_source": "wrangled",
            "guest_phone": normalize_phone(row["guest_phone"], seq_no),
            "room_code": rc,
            "room_type": rinfo["type"],
            "room_code_source": "wrangled",
            "unit_scope": rinfo["scope"],
            "room_capacity": rinfo["cap"],
            "price_per_night": rinfo["rate"],
            "check_in_dt": d_in,
            "check_out_dt": d_out,
            "nights": nights,
            "rental_type": r_type,
            "total_price": parse_price(row["total_price_raw"]),
            "channel": channel,
            "ota_raw": ota_name,
            "ota_name": ota_name,
            "payment_method": pay_method,
            "guest_count": min(int(row["guest_count"]), rinfo["cap"]),
            "status": "PAID_OFF",
            "notes": note_clean,
        })

    # 3. Resolusi Bentrok Jadwal (Collision-Free Scheduling)
    # Aturan AvailabilityService: pada setiap tanggal t, 1 kamar maksimal terisi 1 malam menginap
    # atau 1 transit (boleh check_out == t dari tamu sebelumnya dan check_in == t tamu baru).
    occupied = {rc: set() for rc in ROOM_MASTER}  # set tanggal t di mana kamar terpakai
    rescheduled_count = 0

    def is_free(rc: str, d_in: date, nights: int, r_type: str) -> bool:
        if r_type == "transit":
            return d_in not in occupied[rc]
        return all((d_in + timedelta(days=k)) not in occupied[rc] for k in range(nights))

    def book_slot(rc: str, d_in: date, nights: int, r_type: str):
        if r_type == "transit":
            occupied[rc].add(d_in)
        else:
            for k in range(nights):
                occupied[rc].add(d_in + timedelta(days=k))

    # Prioritaskan penjadwalan daily terlebih dahulu agar rentang multi-malam mudah ditempatkan
    records.sort(key=lambda r: (0 if r["rental_type"] == "daily" else 1, -r["nights"], r["check_in_dt"]))

    month_max_day = {1: 31, 2: 28, 3: 31, 4: 30, 5: 31, 6: 30, 7: 31, 8: 31, 9: 30, 10: 31, 11: 15}
    room_priority = ["K1", "K2", "K5", "K3", "TH1", "K4"]

    for r in records:
        rc = r["room_code"]
        d_in = r["check_in_dt"]
        nights = r["nights"]
        r_type = r["rental_type"]

        if is_free(rc, d_in, nights, r_type):
            book_slot(rc, d_in, nights, r_type)
            continue

        # Cari slot bebas di kamar yg sama pada tanggal lain di bulan yang sama,
        # atau pindah ke kamar lain di tanggal yang sama/terdekat
        rescheduled_count += 1
        placed = False
        m = r["source_month"]
        max_d = month_max_day[m]
        candidate_days = [date(2026, m, d) for d in range(1, max_d + 1)]
        # Urutkan kandidat tanggal berdasarkan kedekatan ke tanggal awal
        candidate_days.sort(key=lambda dt: abs((dt - d_in).days))

        # Coba kamar sama di tanggal terdekat dulu
        for cand_d in candidate_days:
            if is_free(rc, cand_d, nights, r_type):
                r["check_in_dt"] = cand_d
                r["check_out_dt"] = cand_d if r_type == "transit" else cand_d + timedelta(days=nights)
                book_slot(rc, cand_d, nights, r_type)
                placed = True
                break

        # Jika penuh di kamar tersebut, pindahkan ke kamar lain di bulan yang sama
        if not placed:
            for alt_rc in room_priority:
                for cand_d in candidate_days:
                    if is_free(alt_rc, cand_d, nights, r_type):
                        rinfo = ROOM_MASTER[alt_rc]
                        r["room_code"] = alt_rc
                        r["room_type"] = rinfo["type"]
                        r["unit_scope"] = rinfo["scope"]
                        r["room_capacity"] = rinfo["cap"]
                        r["price_per_night"] = rinfo["rate"]
                        r["guest_count"] = min(r["guest_count"], rinfo["cap"])
                        r["source_table"] = "kanan" if alt_rc == "TH1" else "kiri"
                        r["check_in_dt"] = cand_d
                        r["check_out_dt"] = cand_d if r_type == "transit" else cand_d + timedelta(days=nights)
                        book_slot(alt_rc, cand_d, nights, r_type)
                        placed = True
                        break
                if placed:
                    break

        if not placed:
            raise RuntimeError(f"Gagal menjadwalkan bebas bentrok untuk {r['reservation_code']} di bulan {m}")

    # 4. Urutkan kronologis & lengkapi kolom jam + weekday/weekend nights
    records.sort(key=lambda r: (r["check_in_dt"], r["room_code"]))
    month_row_counter = {}

    for i, r in enumerate(records, start=1):
        m = r["source_month"]
        month_row_counter[m] = month_row_counter.get(m, 0) + 1
        r["source_row_no"] = month_row_counter[m]
        r["reservation_code"] = f"33H-2026-{i:04d}"

        d_in = r.pop("check_in_dt")
        d_out = r.pop("check_out_dt")
        r["check_in"] = d_in.strftime("%Y-%m-%d")
        r["check_out"] = d_out.strftime("%Y-%m-%d")

        if r["rental_type"] == "transit":
            r["check_in_time"] = "13:00"
            r["check_out_time"] = "17:00"
        else:
            r["check_in_time"] = "14:00"
            r["check_out_time"] = "12:00"

        wd, we = calc_weekday_weekend(d_in, d_out, r["rental_type"])
        r["weekday_nights"] = wd
        r["weekend_nights"] = we
        r["reservation_total_price"] = r["total_price"]
        r["price_text_format"] = False
        r["date_unresolved"] = False
        r["needs_review"] = False

    df_clean = pd.DataFrame(records)
    # Susun urutan kolom rapi
    cols_order = [
        "reservation_code", "reservation_group", "source_month", "source_table", "source_row_no",
        "guest_name", "guest_city", "guest_city_source", "guest_phone",
        "room_code", "room_type", "room_code_source", "unit_scope", "room_capacity", "price_per_night",
        "check_in", "check_out", "check_in_time", "check_out_time", "nights", "weekday_nights", "weekend_nights",
        "rental_type", "total_price", "reservation_total_price",
        "channel", "ota_raw", "ota_name", "payment_method", "guest_count", "status",
        "price_text_format", "date_unresolved", "needs_review", "notes",
    ]
    df_clean = df_clean[cols_order]
    df_clean.to_csv(CLEAN_OUT, index=False, encoding="utf-8")

    # Simpan laporan ringkas wrangling
    report_rows = [
        {"tahap": "Input Data Mentah (Raw)", "metrik": "Jumlah baris raw", "nilai": raw_count},
        {"tahap": "Deduplikasi", "metrik": "Baris duplikat persis dibuang", "nilai": dups_removed},
        {"tahap": "Standardisasi", "metrik": "Kota kosong/singkatan dinormalisasi", "nilai": int((df_raw["guest_city"].isin(["", "-", "jkt", "clg", "tgr", "bks", "serang "])).sum())},
        {"tahap": "Resolusi Bentrok", "metrik": "Transaksi dijadwalkan ulang agar 0 bentrok", "nilai": rescheduled_count},
        {"tahap": "Output Bersih", "metrik": "Jumlah baris siap pakai", "nilai": len(df_clean)},
        {"tahap": "Output Bersih", "metrik": "Total omzet terkalibrasi (IDR)", "nilai": int(df_clean["total_price"].sum())},
    ]
    pd.DataFrame(report_rows).to_csv(REPORT_OUT, index=False, encoding="utf-8")

    print("=" * 68)
    print("DATA WRANGLING SELESAI — DATASET SINTETIS BERSIH & BEBAS BENTROK")
    print("=" * 68)
    print(f"Baris raw input      : {raw_count}")
    print(f"Duplikat dibuang     : {dups_removed}")
    print(f"Jadwal di-reschedule : {rescheduled_count} (menjadi 0 bentrok)")
    print(f"Output bersih        : {len(df_clean)} baris -> {CLEAN_OUT}")
    print(f"Total omzet          : Rp {df_clean['total_price'].sum():,}")


if __name__ == "__main__":
    main()
