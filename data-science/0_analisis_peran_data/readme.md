# Analisis Peran Data dan Perumusan Pertanyaan Bisnis

**Proyek:** Sistem Reservasi Terpusat dengan Validasi Bentrok Kamar untuk Mencegah Double Booking pada 33HomeStay  
**Tim:** ASAH ASIH ASUH (A26-CS026) | **Bagian:** Data Science  
**Penyusun:** Dewa Bagus Pradnyana Cahyadi Putra (DS014B6Y0434) & Dzakwan Muzakki (DS014B6Y0494)  
**Status:** **Versi 2.1 (Final - Diselaraskan dengan EDA `01`–`05` & Dataset Sintetis Terkalibrasi Jan–Nov 2026)**  

---

## 1. Ringkasan

Sebelum sistem baru dikembangkan, 33HomeStay mencatat seluruh reservasi di buku fisik/kertas, lalu merekapnya berkala ke Google Spreadsheet. Pencatatan manual tersebut tidak terhubung secara *real-time* dengan WhatsApp maupun saluran OTA (Agoda, Tiket.com, Traveloka), sehingga *double booking* rentan terjadi, terutama saat akhir pekan dan musim liburan. Owner memprioritaskan sebuah sistem reservasi terpusat dengan validasi bentrok kamar otomatis dan invoice digital.

Dokumen ini mendefinisikan:
1. **Peran data** dalam arsitektur solusi sistem, batasan analisis data historis, serta peran dataset sintetis terkalibrasi (`synthetic_reservations.csv`).
2. **Pertanyaan bisnis** yang dirumuskan sesuai cakupan EDA (`eda_analysis.py` & Grafik `01`–`05`), status ketersediaan datanya, dan keputusan strategis owner berdasarkan dataset sintetis terkalibrasi **1.214 transaksi** (Januari–November 2026) serta rekap keuangan aktual **`owner_monthly_pnl_clean.csv`**.

---

## 2. Peran Data dalam Solusi

Validasi bentrok kamar pada sistem web Laravel adalah **logika deterministik berbasis aturan** (*business logic validation* dengan transaksi database dan penguncian baris kamar), bukan model *machine learning*. Oleh karena itu, data berperan sebagai fondasi pembuktian empiris, spesifikasi aturan bisnis, bahan pengujian sistem, dan pemantau kinerja finansial.

| # | Peran Data | Aktivitas yang Dikerjakan | Hasil / Artefak | Pemangku Kepentingan |
|---|---|---|---|---|
| 1 | **Dasar Bukti Empiris** | Menganalisis pola riil operasional: hari puncak, durasi inap, kontribusi tipe kamar, serta demografi tamu | EDA (*Exploratory Data Analysis*), grafik visualisasi, laporan rekomendasi bisnis | Owner (Kak Taufiq), Tim Proyek |
| 2 | **Spesifikasi Aturan Bisnis** | Menurunkan aturan sistem dari kebiasaan riil (paket sewa transit Day-Use 0 malam, jeda waktu bersih 1 jam, tarif dinamis weekend, dan kamar mitra K4) | Matriks aturan bentrok dan perancangan skema database (`rooms`, `room_types`, `reservations`) | Tim Full-Stack Web |
| 3 | **Bahan Uji Presisi (QA)** | Menyiapkan dataset sintetis terkalibrasi dan skenario uji untuk memverifikasi keandalan validasi bentrok sistem | Dataset `synthetic_reservations.csv`, Laporan Data Quality Assurance (DQA 100% Lolos) | Tim QA, Tim Full-Stack |
| 4 | **Alat Pantau Finansial** | Mengubah rekap buku kas manual menjadi indikator kinerja otomatis (*occupancy rate*, estimasi omzet, tren laba bersih) | Laporan P&L Bulanan, Dasbor Pantau Owner | Owner |
| 5 | **Pendukung Kecerdasan Buatan (AI)** | Menyediakan dataset intent pesan pelanggan untuk melatih chatbot WhatsApp | Dataset 5 kelas intent (`intent_dataset_full.csv`) dengan evaluasi Cohen's Kappa | Tim AI Engineer |

### Batasan Peran Data Historis
- **Ketiadaan Jam Check-in/Check-out pada Buku Kertas:** Buku manual hanya mencatat tanggal. Durasi sewa transit (Day-Use) diidentifikasi dari tanggal `check_in == check_out` (0 malam). Uji bentrok berbasis jam detail disimulasikan melalui dataset sintetis.
- **Catatan Hanya Memuat Transaksi Berhasil:** Buku manual hanya merekam tamu yang telah membayar dan menginap. Tamu yang batal sebelum tiba atau ditolak karena kamar penuh tidak terekam dalam data historis.
- **Deteksi Bentrok Manual:** Audit data historis berhasil mengidentifikasi **28 kasus anomali tumpang tindih (*manual double booking*) pada unit tercatat fisik** (dan 60 kasus bila mencakup unit terimputasi), yang menjadi bukti nyata perlunya validasi otomatis di sistem baru.

---

## 3. Kondisi Data Aktual (Pembaruan Januari–November 2026)

Dataset historis diekstraksi dari buku tamu operasional dan buku kas bulanan owner periode **Januari hingga November 2026** (11 bulan penuh):

| Aspek | Kondisi Awal (Draf Dummy v1) | Kondisi Terkini (Data Aktual v2 Terekonsiliasi) |
|---|---|---|
| **Jumlah Catatan** | 176 baris (sampel dummy) | **1.214 baris sintetis terkalibrasi pola buku kas owner (Jan–Nov 2026)** |
| **Rentang Waktu** | Estimasi terbatas | **1 Januari 2026 s.d. 15 November 2026** (11 bulan) |
| **Cakupan Unit Kamar** | 5 kamar (K1–K5) | **6 unit aktif lengkap (`K1`–`K5` + `TH1` Tera House), 0 `Unassigned`** |
| **Komposisi Sewa** | Belum terklasifikasi presisi | **527 Transaksi Transit (43,4%)** dan **687 Transaksi Menginap/Daily (56,6%)** |
| **Total Omzet Terkalibrasi** | Estimasi kasar | **Rp 317.164.000** (Selisih Rp 0 terhadap rekap PnL owner) |
| **Total Beban Operasional** | Belum terekonsiliasi penuh | **Rp 57.631.450** (Rata-rata Rp 5,24 Jt / bulan) |
| **Total Laba Bersih** | Belum terekonsiliasi penuh | **Rp 259.532.550** (Margin Laba Bersih: **81,83%**) |
| **Operating Expense Ratio** | Belum dihitung | **18,17%** *(Sangat efisien dan sehat secara finansial)* |
| **Audit Kualitas Data (DQA)** | Belum diaudit | **100% Lolos Audit (8 dari 8 parameter uji PASS)** |
| **Kasus Double Booking Manual**| Hanya asumsi wawancara | **28 anomali jadwal bertabrakan terdeteksi pada unit fisik tercatat** (60 total) |

---

## 4. Definisi Metrik

| Metrik | Definisi Operasional |
|---|---|
| **Kamar-Hari Terisi** | Jumlah unit kamar yang digunakan pada tanggal $t$. Dihitung bila terdapat reservasi menginap (`check_in <= t < check_out`) atau sewa transit (`check_in == check_out`). |
| **Tingkat Okupansi Harian** | $\frac{\text{Kamar-Hari Terisi pada tanggal } t}{\text{Total Kamar Tersedia (5 atau 6)}} \times 100\%$ |
| **Tingkat Okupansi Bulanan** | $\frac{\text{Total Kamar-Hari Terisi dalam Sebulan}}{\text{Total Kamar} \times \text{Jumlah Hari dalam Sebulan}} \times 100\%$ |
| **Sewa Transit (Day-Use)** | Pemesanan kamar untuk durasi beberapa jam di siang hari tanpa menginap malam (`check_in == check_out`, durasi 0 malam). |
| **Sewa Menginap (Daily)** | Pemesanan kamar standar dengan menginap minimal 1 malam (`check_out > check_in`). |
| **Operating Expense Ratio (OER)** | $\frac{\text{Total Beban Operasional}}{\text{Total Omzet Bruto}} \times 100\%$ (Indikator efisiensi operasional homestay). |
| **Tingkat Bentrok Tercegah** | Jumlah percobaan reservasi tumpang tindih yang berhasil ditolak oleh *ReservationService* pada aplikasi web. |

---

## 5. Matriks Pertanyaan Bisnis & Status Ketercapaian (Selaras EDA & Grafik 01–05)

| ID | Pertanyaan Bisnis | Sumber / Grafik EDA | Keputusan Owner yang Didukung | Status Data | Hasil Analisis / Temuan Terkalibrasi |
|:---:|:---|:---:|:---|:---:|:---|
| **Q1** | Bagaimana tren omzet bruto, beban operasional, dan laba bersih bulanan (Jan–Nov 2026)? | **Grafik 05** (`05_actual_monthly_pnl_trend.png`) | Perencanaan anggaran, jadwal promosi, & efisiensi biaya rutin | **Bisa (Terjawab)** | Total omzet **Rp 317,16 Jt** (rata-rata Rp 28,83 Jt/bln), total beban **Rp 57,63 Jt** (tetap ~Rp 2,89 Jt/bln + variabel ~Rp 2,40 Jt/bln), laba bersih **Rp 259,53 Jt** (OER **18,17%**; margin **81,83%**). Puncak tertinggi di **Oktober** (omzet Rp 39,60 Jt; profit Rp 32,65 Jt). |
| **Q2** | Unit dan tipe kamar mana yang paling diminati serta memberi kontribusi pendapatan terbesar? | **Grafik 02** (`02_revenue_by_room_type.png`) | Prioritas perawatan kamar, strategi harga, & pengelolaan unit mitra | **Bisa (Terjawab)** | Trio Standard Room AC menyumbang **68,1%** omzet: **K2** (Rp 79,71 Jt / 306 trx), **K1** (Rp 71,23 Jt / 286 trx), **K5** (Rp 65,09 Jt / 239 trx). Diikuti **TH1** (Rp 51,23 Jt / 230 trx / 16,2%), **K3** Mezanin (Rp 49,56 Jt / 151 trx / 15,6%), dan unit mitra **K4** (Rp 0,35 Jt / 2 trx / 0,1%). |
| **Q3** | Bagaimana disparitas volume pemesanan antara hari kerja (Senin–Jumat) dan akhir pekan (Sabtu–Minggu)? | **Grafik 01** (`01_occupancy_weekend_vs_weekday.png`) | Penetapan tarif akhir pekan (*dynamic pricing*) & penjadwalan shift staf | **Bisa (Terjawab)** | Hari kerja mencatat **692 reservasi (57,0%)** atau rata-rata **138,4 trx/hari kerja**, sedangkan akhir pekan mencatat **522 reservasi (43,0%)** dengan kepadatan harian hampir dua kali lipat (**261,0 trx/hari akhir pekan**). |
| **Q4** | Bagaimana pangsa saluran masuk pemesanan (WhatsApp, Walk-In, dan OTA) beserta rincian platform OTA? | **Grafik 03** (`03_booking_channel_distribution.png`) | Alokasi fokus admin sosmed, alur *Smart WA Extractor*, & checklist OTA | **Bisa (Terjawab)** | Pemesanan didominasi **WhatsApp** (**670 trx / 55,2%**) dan **Walk-In** (**529 trx / 43,6%**), sementara **OTA** menyumbang **15 trx (1,2%)** yang terdiri atas Agoda (6), Traveloka (5), dan Tiket.com (4). |
| **Q5** | Dari mana saja demografi kota asal tamu terbanyak yang berkunjung ke 33HomeStay? | **Grafik 04** (`04_origin_city_demographics.png`) | Penargetan promosi digital (Instagram/TikTok Ads) per wilayah | **Bisa (Terjawab)** | Top 8 kota asal didominasi wilayah Banten dan Jabodetabek: **Serang (439)**, **Tangerang (235)**, **Cilegon (230)**, **Anyer (77)**, **Jakarta (55)**, **Cikande (45)**, **Bogor (37)**, dan **Bekasi (35)**. |
| **Q6** | Berapa proporsi sewa harian (*daily*) dibanding sewa singgah (*transit*) serta sebaran durasi menginap tamu? | Dataset `synthetic_reservations.csv` | Aturan *check-in* di hari yang sama (*day-use*) & kesiapan *housekeeping* | **Bisa (Terjawab)** | Sewa harian sebesar **56,6% (687 trx)** dan sewa transit 0 malam sebesar **43,4% (527 trx)**. Sebaran durasi: **0 malam** (527 trx / 43,4%), **1 malam** (569 trx / 46,9%), **2 malam** (92 trx / 7,6%), dan **3 malam** (26 trx / 2,1%). |
| **Q7** | Berapa potensi kasus *double booking* yang ditemukan pada audit pencatatan buku manual? | Audit DQA Historis (`Data_tamu.pdf`) | Evaluasi urgensi investasi sistem reservasi dengan validasi bentrok otomatis | **Bisa (Terjawab)** | Audit historis buku kas manual mengidentifikasi **28 kasus bentrok jadwal pada unit fisik tercatat** (hingga **60 kasus** bila mencakup unit terimputasi), membuktikan perlunya penguncian jadwal otomatis. |
| **Q8** | Berapa frekuensi pembatalan (*cancellation*) dan tamu tidak hadir (*no-show*) setiap bulan? | Belum tersedia di data historis | Penerapan batas bayar DP 1×24 jam & aturan DP hangus pukul 18.00 | **Belum Bisa (Menunggu Sistem Web)** | Buku kas kertas hanya mencatat transaksi yang terlaksana/lunas (`PAID_OFF`); pembatalan lisan & *no-show* tidak dibukukan. Metrik ini mulai direkam otomatis lewat status `cancelled` & `no_show` di web Laravel. |

---

## 6. Integrasi Hasil Analisis ke Fitur Sistem Web (Laravel)

Hasil analisis data historis 11 bulan ini telah diimplementasikan langsung ke arsitektur modul sistem:

1. **Modul Validasi Bentrok Tanggal & Kamar (`ReservationService.php`):**
   * Menerapkan validasi transaksi database dan `lockForUpdate` pada kamar untuk mengeliminasi potensi kasus bentrok (28–60 kasus tumpang tindih yang sebelumnya terjadi di buku manual).
2. **Fleksibilitas Sewa Menginap vs Transit (`RoomType` & Pemilih Kamar):**
   * Mengakomodasi paket sewa transit (Day-Use) dan menginap tanpa menyebabkan tabrakan jadwal antar-tamu di hari yang sama.
3. **Pencatatan Keuangan & Beban Operasional Terintegrasi:**
   * Modul pencatatan pengeluaran (token listrik, gaji staf, pemeliharaan) dibuat sesuai dengan struktur riil P&L buku kas owner agar owner dapat memantau laba bersih secara *real-time*.
4. **Verifikasi Invoice Digital & Penagihan DP Otomatis:**
   * Mencegah pembatalan sepihak dan ketidakjelasan pembayaran melalui penerbitan invoice PDF bertanda tangan digital dengan batas waktu DP.

---

## 7. Rangkuman Artefak Terkait

Dokumen analisis ini didukung oleh artefak teknis lengkap pada direktori `data-science/`:
* 📁 `1_data_cleaning/`: Dataset sintetis terkalibrasi `synthetic_reservations.csv` (1.214 baris), `generate_synthetic_dataset.py`, & rekap kas `owner_monthly_pnl_clean.csv`.
* 📁 `2_business_insights/`: Script visualisasi `eda_analysis.py`, 5 bagan visualisasi grafik PNG resolusi tinggi, dan `LAPORAN_TEMUAN_DAN_REKOMENDASI_BISNIS.md`.
* 📁 `3_data_quality_check/`: Script audit `data_quality_check.py` & `LAPORAN_DATA_QUALITY_ASSURANCE.md` (100% Lolos Uji).
* 📁 `4_ai_dataset_intent/`: Dataset 225 pesan intent AI chatbot dengan evaluasi inter-annotator Cohen's Kappa ($\kappa = 0.9245$).