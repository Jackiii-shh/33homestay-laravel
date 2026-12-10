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
- **Kandidat Bentrok pada Pencatatan Manual:** Karena buku kas manual tidak mencatat jam *check-in/check-out*, catatan tanggal yang tumpang tindih pada unit yang sama hanya dapat diidentifikasi sebagai **kandidat bentrok jadwal** (*potential overlap*)—bukan bukti pasti *double booking*—dan mengonfirmasi perlunya validasi otomatis di sistem baru. (Catatan: berkas asli `Data_tamu.pdf` bersifat privat dan tidak diikutsertakan di repositori publik).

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
| **Audit Kualitas Data (DQA)** | Belum diaudit | **100% Lolos Audit (10 dari 10 parameter uji PASS)** |
| **Penanganan Kandidat Bentrok**| Hanya asumsi wawancara | **0 bentrok pada `synthetic_reservations.csv`** (`599` tabrakan pada data mentah sintetis diresolusi via `wrangle_synthetic_data.py`) |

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

> **Catatan Proses & Pembingkaian Data:**
> 1. *Asal Pertanyaan:* Pertanyaan bisnis di bawah diturunkan dari wawancara dan *use case* owner, lalu dipertajam setelah EDA awal agar selaras dengan visualisasi yang dipilih.
> 2. *Batasan Data Sintetis:* Hanya total omzet, beban operasional, dan laba bersih bulanan (`owner_monthly_pnl_clean.csv`) yang berasal langsung dari rekap kas asli owner. Seluruh atribut transaksi pada `synthetic_reservations.csv` (`channel`, `guest_city`, `guest_count`, `status = PAID_OFF`, `check_in_time`) merupakan **parameter simulasi terkalibrasi** untuk bahan prototipe dashboard—**bukan fakta empiris mengenai tamu asli**.

| ID | Pertanyaan Bisnis | Sumber / Grafik EDA | Keputusan Owner yang Didukung | Status Data | Hasil Analisis / Ilustrasi Terkalibrasi |
|:---:|:---|:---:|:---|:---:|:---|
| **Q1** | Bagaimana tren omzet bruto, beban operasional, dan laba bersih bulanan (Jan–Nov 2026)? | **Grafik 05** (`05_actual_monthly_pnl_trend.png`) | Perencanaan anggaran, jadwal promosi, & efisiensi biaya rutin | **Bisa (Data Nyata Owner)** | Total omzet **Rp 317,16 Jt** (rata-rata Rp 28,83 Jt/bln), total beban **Rp 57,63 Jt**, laba bersih **Rp 259,53 Jt** (OER **18,17%**; margin **81,83%**). Puncak tertinggi di **Oktober** (omzet Rp 39,60 Jt; profit Rp 32,65 Jt). |
| **Q2** | Unit dan tipe kamar mana yang paling diminati serta memberi kontribusi pendapatan terbesar? | **Grafik 02** (`02_revenue_by_room_type.png`) | Prioritas perawatan kamar, strategi harga, & pengelolaan 6 unit | **Ilustrasi Terkalibrasi** | Trio Standard AC menyumbang **71,3%** omzet simulasi: **K1** (Rp 81,69 Jt / 301 trx), **K2** (Rp 77,24 Jt / 281 trx), **K5** (Rp 66,96 Jt / 258 trx). Diikuti **TH1** (Rp 50,15 Jt / 218 trx / 15,8%), **K3** (Rp 37,36 Jt / 137 trx / 11,8%), dan **K4** (Rp 3,76 Jt / 19 trx / 1,2%). |
| **Q3** | Bagaimana disparitas volume pemesanan antara hari kerja (Senin–Jumat) dan akhir pekan (Sabtu–Minggu)? | **Grafik 01** (`01_occupancy_weekend_vs_weekday.png`) | Penetapan tarif akhir pekan (*dynamic pricing*) & shift staf | **Ilustrasi Terkalibrasi** | Hari kerja mencatat **842 reservasi (69,4%)** atau **168,4 trx/hari**, sedangkan akhir pekan mencatat **372 reservasi (30,6%)** dengan kepadatan harian lebih tinggi (**186,0 trx/hari** pada 6 kamar bebas bentrok). |
| **Q4** | Bagaimana pangsa saluran masuk pemesanan (WhatsApp, Walk-In, dan OTA) beserta rincian platform OTA? | **Grafik 03** (`03_booking_channel_distribution.png`) | Demonstrasi alokasi admin sosmed, *Smart WA Extractor*, & OTA | **Ilustrasi Demonstrasi** | Pada data simulasi terkalibrasi: **WhatsApp** (**685 trx / 56,4%**), **Walk-In** (**501 trx / 41,3%**), dan **OTA** (**28 trx / 2,3%**: Agoda 13, Traveloka 8, Tiket.com 7). *(Bukan temuan tentang tamu asli).* |
| **Q5** | Dari mana saja demografi kota asal tamu terbanyak yang berkunjung ke 33HomeStay? | **Grafik 04** (`04_origin_city_demographics.png`) | Demonstrasi segmentasi pasar & penargetan promosi wilayah | **Ilustrasi Demonstrasi** | Top 8 kota pada data simulasi: **Serang (466)**, **Cilegon (241)**, **Tangerang (210)**, **Jakarta (63)**, **Anyer (57)**, **Bekasi (39)**, **Cikande (39)**, dan **Bogor (36)**. *(Bukan temuan tentang tamu asli).* |
| **Q6** | Berapa proporsi sewa harian (*daily*) dibanding sewa singgah (*transit*) serta sebaran durasi menginap? | Dataset `synthetic_reservations.csv` | Aturan *check-in* di hari yang sama (*day-use*) & kesiapan *housekeeping* | **Ilustrasi Terkalibrasi** | Sewa harian **56,6% (687 trx)** dan sewa transit **43,4% (527 trx)**. Sebaran durasi: **0 malam** (527 trx / 43,4%), **1 malam** (630 trx / 51,9%), dan **2 malam** (57 trx / 4,7%). |
| **Q7** | Bagaimana penanganan kandidat bentrok jadwal agar data transaksi siap digunakan dan sistem bebas *double booking*? | `wrangling_report.csv` & `data_quality_check.py` | Evaluasi urgensi & keandalan validasi bentrok otomatis pada sistem | **Bisa (Terverifikasi)** | Pada pencatatan manual tanpa jam *check-in/out*, tumpang tindih tanggal hanya berupa **kandidat bentrok**. Pada pipeline *wrangling* (`wrangle_synthetic_data.py`), **599 kandidat bentrok** di data mentah sintetis dijadwalkan ulang sesuai aturan `AvailabilityService.php` hingga **0 bentrok** (`daily-daily: 0`, `daily-transit: 0`, `transit-transit: 0`). |
| **Q8** | Berapa frekuensi pembatalan (*cancellation*) dan tamu tidak hadir (*no-show*) setiap bulan? | Belum tersedia di data historis | Penerapan batas bayar DP & aturan DP hangus | **Belum Bisa (Menunggu Sistem Web)** | Buku kas kertas hanya mencatat transaksi yang terlaksana/lunas; pembatalan lisan & *no-show* tidak dibukukan. Metrik ini direkam otomatis oleh sistem web Laravel. |

---

## 6. Integrasi Hasil Analisis ke Fitur Sistem Web (Laravel)

Hasil analisis data historis 11 bulan ini telah diimplementasikan langsung ke arsitektur modul sistem:

1. **Modul Validasi Bentrok Tanggal & Kamar (`ReservationService.php`):**
   * Menerapkan validasi transaksi database dan `lockForUpdate` pada kamar untuk mengeliminasi kandidat bentrok jadwal yang sebelumnya berisiko terjadi pada pencatatan manual.
2. **Fleksibilitas Sewa Menginap vs Transit (`RoomType` & Pemilih Kamar):**
   * Mengakomodasi paket sewa transit (Day-Use) dan menginap tanpa menyebabkan tabrakan jadwal antar-tamu di hari yang sama.
3. **Pencatatan Keuangan & Beban Operasional Terintegrasi:**
   * Modul pencatatan pengeluaran (token listrik, gaji staf, pemeliharaan) dibuat sesuai dengan struktur riil P&L buku kas owner agar owner dapat memantau laba bersih secara *real-time*.
4. **Verifikasi Invoice Digital & Penagihan DP Otomatis:**
   * Mencegah pembatalan sepihak dan ketidakjelasan pembayaran melalui penerbitan invoice PDF bertanda tangan digital dengan batas waktu DP.

---

## 7. Rangkuman Artefak Terkait

Dokumen analisis ini didukung oleh artefak teknis lengkap pada direktori `data-science/`:
* 📁 `1_data_cleaning/`: Data mentah `synthetic_reservations_raw.csv` (1.225 baris), skrip wrangling `wrangle_synthetic_data.py`, dataset bersih `synthetic_reservations.csv` (1.214 baris, 0 bentrok), `wrangling_report.csv`, & rekap kas `owner_monthly_pnl_clean.csv`.
* 📁 `2_business_insights/`: Script visualisasi `eda_analysis.py`, 5 bagan visualisasi grafik PNG resolusi tinggi, dan `LAPORAN_TEMUAN_DAN_REKOMENDASI_BISNIS.md`.
* 📁 `3_data_quality_check/`: Script audit `data_quality_check.py` & `LAPORAN_DATA_QUALITY_ASSURANCE.md` (100% Lolos Uji).
* 📁 `4_ai_dataset_intent/`: Dataset 225 pesan intent AI chatbot dengan evaluasi inter-annotator Cohen's Kappa ($\kappa = 0.9245$).