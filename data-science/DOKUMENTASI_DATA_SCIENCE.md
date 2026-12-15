# Dokumentasi Lengkap Data Science — 33HomeStay Centralized Reservation System

* **Program:** Capstone Project Asah 2026 (Dicoding & GoTo)
* **Kode Tim:** A26-CS026
* **Tim Data Science:**
  1. **Dewa Bagus Pradnyana Cahyadi Putra (DS014B6Y0434)**
  2. **Dzakwan Muzakki (DS014B6Y0494)**
* **Mitra UMKM:** 33HomeStay (Bandulu, Anyer, Kabupaten Serang, Banten)
* **Periode Data:** Januari – November 2026 (11 Bulan Operasional)

---

## 1. Gambaran Umum & Alur Kerja End-to-End

Pipeline Data Science pada proyek **33HomeStay** dirancang untuk menjawab dua kebutuhan utama:
1. **Main Quest (Wajib):** Menyediakan dataset operasional yang bersih, bebas bentrok jadwal, selaras dengan pembukuan keuangan mitra, tervalidasi kualitasnya (DQA), serta menghasilkan *insight* bisnis (EDA) yang terintegrasi langsung dengan sistem reservasi web Laravel.
2. **Side Quest (Pendukung AI):** Menyediakan dataset klasifikasi *intent* pesan WhatsApp pelanggan beserta evaluasi kesepakatan antar-anotator (*Cohen's Kappa*) untuk mendukung fitur chatbot AI.

```mermaid
flowchart TD
    A["1. Data Aktual Owner\n(Data_tamu.pdf -> owner_monthly_pnl_clean.csv)"] --> B["2. Generator Data Raw Sintetis\n(generate_raw_synthetic.py -> synthetic_reservations_raw.csv, 1.225 baris)"]
    B --> C["3. Proses Data Wrangling\n(wrangle_synthetic_data.py -> synthetic_reservations.csv, 1.214 baris)"]
    C --> D["4. Laporan Wrangling\n(wrangling_report.csv)"]
    C --> E["5. Data Quality Assurance\n(data_quality_check.py -> 10/10 Uji Lolos 100%)"]
    C --> F["6. EDA & Visualisasi Bisnis\n(eda_analysis.py -> 5 Grafik PNG)"]
    C --> G["7. Seeder Database Laravel\n(ActualReservationsSeeder.php -> MySQL)"]
    H["Side Quest AI Chatbot\n(generate_intent_dataset.py -> train/val/test.csv)"] --> I["Evaluasi Anotator\n(calculate_cohens_kappa.py -> κ = 0.9245)"]
```

---

## 2. Main Quest: Peran Data, Data Wrangling, EDA, & DQA

### 2.1. Analisis Peran Data & Arsitektur Database
* **Dokumen Acuan:** [0_analisis_peran_data/readme.md](0_analisis_peran_data/readme.md) & [database_architecture/README.md](database_architecture/README.md)
* Validasi bentrok kamar pada sistem web Laravel menggunakan logika deterministik berbasis aturan (`AvailabilityService.php` + transaksi database `lockForUpdate`), bukan model *machine learning*.
* Data berperan sebagai dasar bukti empiris pola bisnis, spesifikasi aturan sewa harian vs transit (*day-use*), bahan pengujian sistem tanpa konflik, serta pemantauan kinerja keuangan (*Omzet*, *Beban*, *Laba Bersih*).

### 2.2. Pembangkitan Data Raw Sintetis & Data Wrangling
Untuk melindungi privasi tamu asli (*PII*) sekaligus mendokumentasikan proses *data wrangling* secara nyata dan dapat direproduksi:

1. **Tahap 1 — Pembangkitan Data Mentah (`generate_raw_synthetic.py` → `synthetic_reservations_raw.csv`):**
   * Menghasilkan **1.225 baris data mentah kotor** (17 kolom) berbasis pola aktual buku kas owner Januari–November 2026.
   * Sengaja memuat anomali pencatatan manual: **11 baris duplikat persis**, format tanggal campur (`DD/MM/YYYY`, `DD-MM-YYYY`, `YYYY-MM-DD`), penulisan kamar tidak baku (`kamar 1`, `K-3`, `tera house`, `TH-1`), singkatan/kekosongan kota (`jkt`, `clg`, `tgr`, `-`), format nominal teks (`"Rp.300.000"`), serta tumpang tindih jadwal.

2. **Tahap 2 — Data Wrangling (`wrangle_synthetic_data.py` → `synthetic_reservations.csv`):**
   * **Deduplikasi:** Membuang **11 baris duplikat persis** hingga tersisa **1.214 transaksi**.
   * **Standardisasi Atribut:** Menormalkan penulisan kamar menjadi **6 unit resmi (`K1`, `K2`, `K3`, `K4`, `K5`, `TH1`)**, menormalisasi **312 entri kota** kosong/singkatan, membersihkan format nomor HP sintetis (`0812XXXXXXXX`), dan mengonversi nominal teks menjadi integer.
   * **Resolusi Bentrok Jadwal (*Collision-Free Scheduling*):** Menjadwalkan ulang **599 transaksi** yang bertabrakan di kamar/tanggal yang sama sesuai aturan `AvailabilityService.php` sehingga menghasilkan **0 tumpang tindih** (`daily-daily: 0`, `daily-transit: 0`, `transit-transit: 0`).
   * **Penambahan Kolom Jam & Weekday/Weekend:** Menambahkan `check_in_time` (`14:00` daily, `13:00` transit), `check_out_time` (`12:00` daily, `17:00` transit), `weekday_nights`, dan `weekend_nights` (Sabtu–Minggu, selaras dengan `RoomType::calculateStayPricing()` di Laravel).
   * **Kalibrasi Finansial:** Total omzet per bulan selaras **100% (selisih Rp 0)** terhadap [1_data_cleaning/owner_monthly_pnl_clean.csv](1_data_cleaning/owner_monthly_pnl_clean.csv).
   * **Ringkasan Audit Wrangling:** Tersimpan di [1_data_cleaning/wrangling_report.csv](1_data_cleaning/wrangling_report.csv) dan spesifikasi 35 kolomnya di [1_data_cleaning/data_dictionary.md](1_data_cleaning/data_dictionary.md).

### 2.3. Exploratory Data Analysis (EDA) & Temuan Bisnis
> **Pembingkaian Jujur:** Hanya angka total omzet, beban operasional, dan laba bersih bulanan (`owner_monthly_pnl_clean.csv`) yang merupakan data nyata owner. Rincian per kanal, kota asal, dan sebaran kamar pada grafik 01–04 merupakan **ilustrasi terkalibrasi / demonstrasi prototipe**, bukan temuan tentang tamu asli. Pertanyaan bisnis diturunkan dari wawancara dan *use case* owner, lalu dipertajam setelah EDA awal agar selaras dengan visualisasi yang dipilih.

* **Skrip & Laporan:** [2_business_insights/eda_analysis.py](2_business_insights/eda_analysis.py) & [2_business_insights/LAPORAN_TEMUAN_DAN_REKOMENDASI_BISNIS.md](2_business_insights/LAPORAN_TEMUAN_DAN_REKOMENDASI_BISNIS.md)
* **Ringkasan Metrik Utama (1.214 Transaksi, 6 Unit Kamar Aktif):**
  * **Keuangan (11 Bulan):** Omzet Bruto **Rp 317.164.000**, Beban Operasional **Rp 57.631.450** (*OER 18,17%*), Laba Bersih **Rp 259.532.550** (*Margin 81,83%*).
  * **Kontribusi Kamar:** `K1` (301 trx, Rp 81,69 Jt), `K2` (281 trx, Rp 77,24 Jt), `K5` (258 trx, Rp 66,96 Jt), `TH1` (218 trx, Rp 50,15 Jt), `K3` (137 trx, Rp 37,36 Jt), `K4` (19 trx, Rp 3,76 Jt).
  * **Tipe Sewa:** **56,6% Sewa Harian** (687 trx) vs **43,4% Sewa Transit / Day-Use** (527 trx).
  * **Pola Mingguan:** Hari Kerja Senin–Jumat **69,4%** (842 trx, 168,4 trx/hari) vs Akhir Pekan Sabtu–Minggu **30,6%** (372 trx, 186,0 trx/hari).
  * **Saluran Masuk:** `WhatsApp` **56,4%** (685 trx), `Walk-In` **41,3%** (501 trx), dan `OTA` **2,3%** (28 trx: Agoda 13, Traveloka 8, Tiket.com 7).
* **Visualisasi Grafik (`2_business_insights/charts/`):**
  1. `01_occupancy_weekend_vs_weekday.png`
  2. `02_revenue_by_room_type.png`
  3. `03_booking_channel_distribution.png`
  4. `04_origin_city_demographics.png`
  5. `05_actual_monthly_pnl_trend.png`

### 2.4. Data Quality Assurance (DQA)
* **Skrip & Laporan:** [3_data_quality_check/data_quality_check.py](3_data_quality_check/data_quality_check.py) & [3_data_quality_check/LAPORAN_DATA_QUALITY_ASSURANCE.md](3_data_quality_check/LAPORAN_DATA_QUALITY_ASSURANCE.md)
* **Hasil Audit:** **100.0% LOLOS (10/10 Uji Lolos)**, mencakup:
  1. *Completeness* (`0` NaN, `0` `"-"`)
  2. *Uniqueness* (`0` duplikat kode reservasi)
  3. *Validity* tanggal ISO-8601 (`YYYY-MM-DD`)
  4. *Validity* jumlah tamu (`1 <= guest_count <= room_capacity`)
  5. *Consistency* kronologi tanggal, `nights`, `rental_type`, & nominal positif
  6. *Integrity* 6 unit kamar aktif (`K1`–`K5` & `TH1`, `0` `Unassigned`)
  7. *Completeness* saluran masuk (`0` `"Tidak tercatat"`)
  8. *Reconciliation* omzet bulanan (`max diff = Rp 0` terhadap PnL owner)
  9. *Zero-Conflict* (`daily-daily = 0`, `daily-transit = 0`, `transit-transit = 0`)
  10. *Schema Completeness* (`check_in_time`, `check_out_time`, `weekday_nights + weekend_nights == nights`)

---

## 3. Side Quest: Dataset Intent AI Chatbot
* **Lokasi:** [4_ai_dataset_intent/](4_ai_dataset_intent/)
* **Cakupan Dataset:** [intent_dataset_full.csv](4_ai_dataset_intent/intent_dataset_full.csv) berisi **225 pesan sintetis** dalam 5 kelas *intent*. Dataset dibagi sekitar 70/15/15 berdasarkan grup template (`source_group`), sehingga template dan variasinya tidak tersebar lintas `train.csv`, `val.csv`, dan `test.csv`. Skema kolom, aturan penggunaan fitur, dan keterbatasan sumber dijelaskan di [annotation_guidelines.md](4_ai_dataset_intent/annotation_guidelines.md).
* **Evaluasi Kesepakatan Anotator:** [calculate_cohens_kappa.py](4_ai_dataset_intent/calculate_cohens_kappa.py) menguji 50 sampel anotasi ganda dengan hasil **47/50 sepakat**, *Observed Agreement* **94,00%**, dan skor **Cohen's Kappa ($\kappa$) = 0.9245** (*Almost Perfect Agreement*), terdokumentasi di [cohens_kappa_report.md](4_ai_dataset_intent/cohens_kappa_report.md).

---

## 4. Integrasi ke Sistem Web Laravel & Cara Menjalankan

### 4.1. Integrasi Database & Fitur Web
* [ActualReservationsSeeder.php](../database/seeders/ActualReservationsSeeder.php) mengimpor seluruh **1.214 reservasi** dari `synthetic_reservations.csv` beserta data pembayaran, `check_in_time`, `check_out_time`, `weekday_nights`, dan `weekend_nights` ke database MySQL.
* [RoomSeeder.php](../database/seeders/RoomSeeder.php) mengaktifkan seluruh **6 unit fisik (`K1`–`K5` dan `TH1`)**.

### 4.2. Perintah Eksekusi Lengkap
```bash
# 1. Jalankan Pipeline Data Science (Raw -> Wrangling -> EDA -> DQA)
python data-science/1_data_cleaning/generate_raw_synthetic.py
python data-science/1_data_cleaning/wrangle_synthetic_data.py
python data-science/2_business_insights/eda_analysis.py
python data-science/3_data_quality_check/data_quality_check.py

# 2. Jalankan Evaluasi Side Quest AI Intent
python data-science/4_ai_dataset_intent/calculate_cohens_kappa.py

# 3. Sinkronkan ke Database MySQL Laravel
php artisan migrate:fresh --seed --force
```
