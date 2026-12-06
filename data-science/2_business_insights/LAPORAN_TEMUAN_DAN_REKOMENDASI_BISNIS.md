# Dokumen Temuan Analisis Data & Rekomendasi Bisnis 33HomeStay
## Berdasarkan Dataset Sintetis Terkalibrasi Pola Buku Kas Aktual (Januari – November 2026)

* **Nama Proyek:** Centralized Reservation System 33HomeStay Anyer
* **Kode Tim:** A26-CS026
* **Penulis:**
  1. **Dewa Bagus Pradnyana Cahyadi Putra (DS014B6Y0434)** — *Lead Business & Data Analyst*
  2. **Dzakwan Muzakki (DS014B6Y0494)** — *Data Science Collaborator*
* **Kategori Deliverable:** Wajib (Penyajian Temuan, Insight, & Rekomendasi Bisnis)
* **Mitra Sasaran:** Kak Taufiq (Owner 33HomeStay, Anyer, Banten)
* **Periode & Sumber Data:** 1.214 Transaksi Bersih Hasil *Data Wrangling* (`synthetic_reservations.csv`, Januari – November 2026, 6 Unit Aktif termasuk `TH1`, 0 Bentrok)

---

## 1. Ringkasan Eksekutif Finansial (Executive Summary)
> **Catatan Metodologi & Pembingkaian Data:** Hanya total omzet, beban operasional, dan laba bersih bulanan (`owner_monthly_pnl_clean.csv`) yang berasal langsung dari rekap kas asli owner. Seluruh rincian transaksi pada `synthetic_reservations.csv` (`channel`, `guest_city`, `guest_count`, `status = PAID_OFF`, jam check-in/out) merupakan **ilustrasi terkalibrasi untuk bahan prototipe dashboard**, bukan fakta empiris tamu asli.

Dataset ini dihasilkan melalui dua tahap (*Main Quest*): pembangkitan data mentah sintetis ([generate_raw_synthetic.py](file:///c:/Users/Pongo/33homestay-laravel/data-science/1_data_cleaning/generate_raw_synthetic.py)) diikuti oleh *data wrangling* ([wrangle_synthetic_data.py](file:///c:/Users/Pongo/33homestay-laravel/data-science/1_data_cleaning/wrangle_synthetic_data.py)) untuk deduplikasi, standardisasi format, resolusi bentrok (0 tumpang tindih), penambahan kolom jam (`check_in_time`, `check_out_time`) dan `weekday_nights`/`weekend_nights`, serta kalibrasi finansial:
* **Total Omzet Terkalibrasi (11 Bulan):** **Rp 317.164.000** (Selisih **Rp 0** di seluruh 11 bulan terhadap rekap `owner_monthly_pnl_clean.csv`).
* **Total Beban Operasional (11 Bulan):** **Rp 57.631.450** (Rata-rata Rp 5,24 Juta / bulan).
* **Total Laba Bersih (Net Profit):** **Rp 259.532.550** (Margin laba bersih: **81,83%**).
* **Cakupan Unit Lengkap (6 Unit Aktif, 0 `Unassigned`):** Seluruh **1.214 transaksi** terpetakan lengkap ke `K1`, `K2`, `K3`, `K4`, `K5`, dan `TH1` (Tera House) dengan **0 tumpang tindih jadwal**.

---

## 2. Struktur & Kontribusi Pendapatan per Unit Kamar
Seluruh 6 unit kamar aktif tercatat rapi tanpa kategori `Unassigned`:
1. **K1 (Standard Room AC):** Tarif Rp 300.000/malam | **301 reservasi (Rp 81,69 Juta / 25,8%)**.
2. **K2 (Standard Room AC):** Tarif Rp 300.000/malam | **281 reservasi (Rp 77,24 Juta / 24,4%)**.
3. **K5 (Standard Room AC):** Tarif Rp 300.000/malam | **258 reservasi (Rp 66,96 Juta / 21,1%)**.
4. **TH1 (Tera House):** Unit villa keluarga (kapasitas 6 orang) | **218 reservasi (Rp 50,15 Juta / 15,8%)**.
5. **K3 (Mezanin Bertingkat):** Tarif Rp 350.000/malam (kapasitas 4 orang) | **137 reservasi (Rp 37,36 Juta / 11,8%)**.
6. **K4 (Standard Room Kipas):** Kamar mitra bagi hasil | **19 reservasi (Rp 3,76 Juta / 1,2%)**.

---

## 3. Temuan Utama Analisis Data (Key Findings)

### 3.1. Pola Sewa Harian (Daily) vs Sewa Singgah (Transit / Day-Use)
* **Sewa Harian (Daily Stay):** **687 transaksi (56,6%)** dengan durasi minimal 1 malam (`check_in_time` `14:00`, `check_out_time` `12:00`).
* **Sewa Transit (Day-Use):** **527 transaksi (43,4%)** dengan check-in dan check-out di hari yang sama (`nights = 0`, `13:00`–`17:00`).
* *Implikasi Sistem Web:* Fitur check-in dan validasi ketersediaan sistem mendukung transaksi *day-use* pada hari yang sama (`check_in == check_out == today`) tanpa ditolak sebagai masa inap lewat.

### 3.2. Pola Pemesanan Hari Kerja vs Akhir Pekan
* **Hari Kerja (Senin–Jumat, 5 hari):** Menyumbang **69,4% (842 transaksi)** dengan rata-rata **168,4 transaksi/hari**.
* **Akhir Pekan (Sabtu–Minggu, 2 hari):** Menyumbang **30,6% (372 transaksi)** dengan kepadatan per hari lebih tinggi (**186,0 transaksi/hari** pada kapasitas 6 kamar bebas bentrok).

### 3.3. Saluran Masuk Reservasi (Channels)
Seluruh saluran masuk terisi lengkap (0 `"Tidak tercatat"`):
* **WhatsApp:** **685 transaksi (56,4%)**
* **Walk-In:** **501 transaksi (41,3%)**
* **OTA (Online Travel Agent):** **28 transaksi (2,3%)** — terdiri dari Agoda (13), Traveloka (8), dan Tiket.com (7).

### 3.4. Demografi Kota Asal Tamu
Berdasarkan distribusi seluruh **1.214 transaksi** (0 nilai kosong):
* Wilayah dominan berasal dari **Serang, Cilegon, dan Tangerang**, diikuti oleh **Anyer, Jakarta, Cikande, Pandeglang, Bekasi, Bogor, Rangkasbitung, dan Merak**.

### 3.5. Tren Bulanan & Musiman (PnL)
* Puncak omzet terjadi pada bulan **Oktober (Rp 39,60 Juta)**, **Maret (Rp 33,70 Juta)**, dan **Agustus (Rp 33,61 Juta)**.
* Rasio biaya operasional terhadap omzet adalah **18,17%**, menghasilkan margin laba bersih **81,83%**.

---

## 4. Evaluasi Pertanyaan Bisnis

| Pertanyaan Bisnis | Status | Ringkasan Temuan |
|:---|:---:|:---|
| **1. Berapa kontribusi pendapatan per unit kamar?** | **Terjawab** | Trio Standard AC (`K1`, `K2`, `K5`) menyumbang **71,3%** omzet, diikuti `TH1` (**15,8%**), `K3` (**11,8%**), dan `K4` (**1,2%**). |
| **2. Bagaimana proporsi sewa harian vs sewa transit?** | **Terjawab** | **56,6%** sewa harian (687 trx) vs **43,4%** sewa transit (527 trx). |
| **3. Bagaimana pola okupansi hari kerja vs akhir pekan?** | **Terjawab** | Hari kerja (Senin–Jumat) **69,4%** volume (168,4 trx/hari), sedangkan akhir pekan (Sabtu–Minggu) padat **186,0 trx/hari**. |
| **4. Bagaimana kesiapan data operasional di website?** | **Siap Pakai** | Seluruh 1.214 baris terimpor ke MySQL dengan **0 bentrok**, lengkap kolom jam & weekday/weekend, dan mendukung `TH1` serta transit. |

---

## 5. Rekomendasi Strategis
1. **Dukungan Penuh Check-In Transit & Validasi Bentrok Real-Time:** Sistem mengizinkan check-in untuk reservasi *day-use* (`check_out == today`) serta mengunci jadwal kamar via transaksi DB (`lockForUpdate`).
2. **Optimasi Harga Akhir Pekan (*Dynamic Pricing*):** Terapkan penyesuaian tarif akhir pekan pada Sabtu–Minggu sesuai kolom `weekday_nights` dan `weekend_nights` yang kini aktif di sistem.
3. **Pemantauan Kinerja 6 Unit Terpusat (termasuk Tera House `TH1`):** Laporan pembayaran, okupansi, dan pengeluaran memantau seluruh 6 unit secara utuh.
