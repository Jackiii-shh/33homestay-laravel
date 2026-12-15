# Data Science Deliverables - 33HomeStay Centralized Reservation System

* **Program:** Capstone Project Asah 2026 (Dicoding & GoTo)
* **Kode Tim:** A26-CS026
* **Tim Data Science:**
  1. **Dewa Bagus Pradnyana Cahyadi Putra (Data Science - DS014B6Y0434)** — *Lead Data Pipeline & Validation Engineer*
  2. **Dzakwan Muzakki (Data Science - DS014B6Y0494)** — *Data Science Collaborator*
* **Mitra UMKM:** 33HomeStay (Bandulu, Anyer, Kabupaten Serang, Banten)
* **Basis Dataset:** Dataset Sintetis Terkalibrasi Pola Buku Kas Aktual 11 Bulan (`Data_tamu.pdf`, Januari – November 2026)

---

## 📂 Struktur Direktori & Artefak

```text
data-science/
├── 0_analisis_peran_data/                    # [WAJIB] Landasan Teoretis & Analisis Peran Data
│   └── readme.md                             # Laporan analisis peran data & perumusan pertanyaan bisnis
│
├── 1_data_cleaning/                          # [WAJIB] Data Raw Sintetis & Data Wrangling (Main Quest)
│   ├── generate_raw_synthetic.py             # Tahap 1: Generator data mentah kotor (1.225 baris, duplikat, format campur)
│   ├── synthetic_reservations_raw.csv        # Dataset mentah kotor sebelum wrangling (1.225 baris)
│   ├── wrangle_synthetic_data.py             # Tahap 2: Pipeline Data Wrangling (deduplikasi, 0 bentrok, kolom jam & weekend)
│   ├── wrangling_report.csv                  # Laporan audit proses wrangling (sebelum vs sesudah)
│   ├── synthetic_reservations.csv            # Output bersih siap EDA & seeder Laravel (1.214 baris, 0 bentrok)
│   ├── owner_monthly_pnl_clean.csv           # Rekap laba rugi bulanan bersih (Jan–Nov 2026)
│   ├── extract_actual_all_months.py          # Pipeline historis ekstraksi PDF 11 bulan (referensi pola)
│   └── data_dictionary.md                    # Kamus data skema reservasi, batasan, & tipe sewa
│
├── 2_business_insights/                      # [WAJIB] Temuan Analisis & Rekomendasi Bisnis
│   ├── eda_analysis.py                       # Skrip Exploratory Data Analysis & visualisasi 6 unit aktif
│   ├── plot_actual_pnl.py                    # Visualisasi tren omzet, biaya, dan profit bersih 11 bulan
│   ├── charts/                               # Visualisasi grafik resolusi tinggi:
│   │   ├── 01_occupancy_weekend_vs_weekday.png   # Pola pemesanan Hari Kerja (Senin–Jumat) vs Akhir Pekan (Sabtu–Minggu)
│   │   ├── 02_revenue_by_room_type.png           # Kontribusi omzet per unit kamar (K1–K5 + TH1)
│   │   ├── 03_booking_channel_distribution.png   # Pangsa saluran masuk (WhatsApp, Walk-In, OTA) & rincian OTA
│   │   ├── 04_origin_city_demographics.png       # Top 8 demografi kota asal tamu
│   │   └── 05_actual_monthly_pnl_trend.png       # Tren P&L bulanan (omzet, biaya, laba bersih)
│   └── LAPORAN_TEMUAN_DAN_REKOMENDASI_BISNIS.md  # Laporan eksekutif rekomendasi untuk Owner
│
├── 3_data_quality_check/                     # [WAJIB] Audit Ketepatan Data (Data Quality Check)
│   ├── data_quality_check.py                 # Skrip pengujian 8 parameter integritas & rekonsiliasi
│   └── LAPORAN_DATA_QUALITY_ASSURANCE.md     # Berita acara audit kualitas data (100% Lolos Audit)
│
├── 4_ai_dataset_intent/                      # [TAMBAHAN/OPSIONAL] Dataset Intent AI Chatbot
│   ├── intent_dataset_full.csv               # Dataset pesan sintetis 5 kelas (225 baris, metadata source_group/split)
│   ├── train.csv                             # Split latih (sekitar 70%, berbasis grup template)
│   ├── val.csv                               # Split validasi (sekitar 15%, berbasis grup template)
│   ├── test.csv                              # Split uji (sekitar 15%, berbasis grup template)
│   ├── generate_intent_dataset.py            # Generator data & split per source_group untuk cegah leakage
│   ├── annotation_guidelines.md              # Pedoman tertulis aturan pelabelan intent
│   ├── calculate_cohens_kappa.py             # Skrip evaluasi kesepakatan antar-anotator
│   └── cohens_kappa_report.md                # Laporan Cohen's Kappa (Skor: 0.9245 - Almost Perfect)
│
├── 5_streamlit_dashboard/                    # [TAMBAHAN] Dasbor Interaktif Streamlit (PIC: Dewa)
│   ├── app.py                                # Aplikasi Streamlit (5 grafik EDA, KPI, filter, upload CSV)
│   ├── requirements.txt                      # Dependensi Python untuk Streamlit Community Cloud
│   └── README.md                             # Panduan menjalankan lokal & deploy ke Streamlit Cloud
│
└── database_architecture/                    # [WAJIB] Arsitektur Skema Database & ERD (PIC: Dewa)
    └── README.md                             # Diagram ERD Mermaid, kamus 8 tabel, dan strategi indexing
```

---

## 🗄️ Arsitektur Skema Database & ERD (PIC: Dewa Bagus Pradnyana Cahyadi Putra)

Sebagai pemenuhan deliverable wajib **Perancangan Arsitektur & Skema Database**, struktur basis data relasional sistem reservasi 33HomeStay dirancang secara komprehensif mencakup 8 tabel inti yang terhubung secara relasional:

* **Detail Lengkap & Kamus 8 Tabel:** Silakan buka dokumen [`database_architecture/README.md`](file:///c:/Users/Lenovo/Documents/KULIAH/Asah/33homestay/33homestay-laravel/data-science/database_architecture/README.md).
* **Ringkasan Relasi Entitas (ERD):**
  * `room_types` (1) &rarr; (N) `rooms`: Master tipe kamar memayungi 6 unit kamar aktif (`K1`–`K5` & `TH1`).
  * `rooms` (1) &rarr; (N) `reservations`: Menampung pemesanan unit, diindeks dengan *compound index* `['room_id', 'check_in', 'check_out']`.
  * `reservations` (1) &rarr; (N) `payments`: Riwayat setoran DP, pelunasan, atau pembayaran lunas.
  * `payments` (1) &rarr; (1) `invoices`: Setiap transaksi pembayaran menerbitkan faktur PDF dengan token verifikasi keaslian unik.
  * `users` (1) &rarr; (N) `activity_logs` & `expenses`: Jejak audit staf dan pencatatan beban operasional bulanan (tetap/variabel).
* **Logika Pencegahan Bentrok Kamar (Conflict Prevention):**
  $$\text{check\_in}_A < \text{check\_out}_B \quad \land \quad \text{check\_out}_A > \text{check\_in}_B$$
  Dijalankan di dalam transaksi database Laravel dengan *pessimistic row-locking* (`lockForUpdate`) untuk menjamin zero double-booking saat multi-admin bekerja bersamaan.

---

## ⚡ Cara Menjalankan Seluruh Pipeline (Quick Start)

Gunakan lingkungan Python 3.10+ dengan pustaka `pandas`, `numpy`, `matplotlib`:

```bash
# 1. Membangkitkan Data Mentah (Raw) Sintetis (1.225 baris kotor)
python data-science/1_data_cleaning/generate_raw_synthetic.py

# 2. Menjalankan Proses Data Wrangling (Deduplikasi, Standardisasi, 0 Bentrok, Kolom Jam & Weekend)
python data-science/1_data_cleaning/wrangle_synthetic_data.py

# 3. Menjalankan Analisis EDA dan Regenerasi Grafik Bisnis
python data-science/2_business_insights/eda_analysis.py

# 4. Menjalankan Audit Kualitas Data (DQA Suite 10/10 Uji)
python data-science/3_data_quality_check/data_quality_check.py
```

---

## 🏆 Ringkasan Hasil Capaian & Kalibrasi Dataset

| Dimensi Metrik | Hasil Terkalibrasi | Keterangan & Catatan Validasi |
|:---|:---:|:---|
| **Total Baris Dataset** | **1.214 baris** | Dataset sintetis lengkap berbasis distribusi 11 bulan buku kas (`Jan–Nov 2026`). |
| **Cakupan Unit Kamar (6 Unit)** | **K1, K2, K3, K4, K5, TH1** | `K1` (301), `K2` (281), `K5` (258), `TH1` (218), `K3` (137), `K4` (19). **0 `Unassigned`**. |
| **Total Omzet Terkalibrasi** | **Rp 317.164.000** | Selisih **Rp 0** di setiap bulan terhadap rekap PnL owner (`owner_monthly_pnl_clean.csv`). |
| **Total Beban Operasional** | **Rp 57.631.450** | Biaya Tetap + Biaya Variabel selama 11 bulan. Operating Expense Ratio: **18,17%**. |
| **Total Laba Bersih** | **Rp 259.532.550** | Margin laba bersih operasional sebesar **81,83%**. |
| **Komposisi Sewa** | **56,6% Daily / 43,4% Transit** | 687 sewa harian ($\ge 1$ malam) dan 527 sewa transit (*day-use* 0 malam). |
| **Pola Mingguan** | **69,4% Sen–Jum / 30,6% Sab–Min** | Hari kerja 842 trx (168,4/hari); akhir pekan 372 trx (186,0/hari — lebih padat per hari, bebas bentrok). |
| **Kelengkapan Kolom** | **100% Terisi** | `0` nilai `NaN`, `0` `"-"`, `0` `Unassigned`, `0` `"Tidak tercatat"`, lengkap dengan kolom jam & weekday/weekend. |
| **Kepatuhan Privasi Data (PII)** | **100% Sintetis** | Nama dan nomor telepon tamu (`0812XXXXXXXX`) sepenuhnya sintetis. |
| **Skor Audit DQA** | **100% Lolos (10 dari 10)** | Lolos uji kelengkapan, keunikan, validitas, konsistensi, integritas, **0 tumpang tindih**, kolom jam, & rekonsiliasi omzet. |
