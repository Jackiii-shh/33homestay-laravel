# Project Plan & Technical Roadmap — Track Full-Stack (FS)
## Capstone Project Asah 2026 · Tim A26-CS026 (33HomeStay)

Dokumen ini adalah rencana kerja teknis resmi (*Technical Project Plan*) untuk **Learning Path Full-Stack (FS)** pada Tim **A26-CS026 (ASAH ASIH ASUH)**, yang disusun selaras 100% dengan dokumen resmi **[Asah 2026] Project Plan - A26-CS026.pdf**.

---

## 1. Identitas Tim Full-Stack & Prinsip Arsitektur

| Peran & ID | Nama | Fokus Tanggung Jawab Utama (Sesuai PDF Project Plan) |
|---|---|---|
| **Full-Stack 1**<br>`FS288B6Y1802` | **Yuslani** | • **Lead PIC Mobile-First & Responsivitas Layar HP (375 px)** (Hal. 26)<br>• **Lead PIC Tes Otomatis Aplikasi (`php artisan test`)** (Hal. 35)<br>• **PIC Tunggal Uji**: *Validasi Pembayaran*, *Check-in & Pelunasan*, *Hak Akses Peran (RBAC)* (Hal. 30–32)<br>• **Co-Developer Core & Integrasi**: Validasi bentrok, kalender 6 unit, PDF invoice & verifikasi publik, tabel `ai_logs`, ekspor CSV anonim, UI Smart WA Extractor, status loading tombol, embed Streamlit Owner, & deployment online. |
| **Full-Stack 2**<br>`FS317B6X0913` | **Lia Kartika** | • **Lead PIC Kontrak & Integrasi REST API FastAPI** bersama Tim AI Engineer (Hal. 9, 27, 29, 33, 34)<br>• **PIC Tunggal Uji**: *Penyimpanan Reservasi Valid*, *Validasi Form Input Kosong*, *Cek Ketersediaan Publik* (Hal. 30–32)<br>• **Co-Developer Core & Integrasi**: Penyesuaian konfigurasi Owner (Minggu 1), pemanggilan classifier/RAG dari Chatbot, Smart WA Extractor, & deployment online. |

### Prinsip Arsitektur Wajib (Non-Negotiable Rules)
1. **Tanpa Pemesanan Mandiri (*No Self-Booking*)**: Website publik hanya menampilkan informasi kamar, harga, ketersediaan, dan Chatbot AI. Saat siap memesan, calon tamu diarahkan ke **WhatsApp Business Pengelola** dengan pesan terisi otomatis.
2. **Keamanan Panggilan Layanan AI & Data Science**: Browser **tidak pernah** memanggil FastAPI atau Streamlit secara langsung. Seluruh komunikasi melewati back-end Laravel menggunakan `X-API-Key` milik server.
3. **Anti Double Booking Transaksional**: Validasi bentrok rentang tanggal (`A.check_in < B.check_out` dan `A.check_out > B.check_in`) wajib dijalankan di dalam transaksi database (`DB::transaction` + `lockForUpdate`) saat simpan, ubah tanggal, pindah kamar, dan perpanjang inap.
4. **Aturan Operasional Sesuai Konfirmasi Owner (5 November — PDF Hal. 18)**:
   - **Unit Kamar**: 4 tipe kamar, total **6 unit aktif** (`K1`, `K2`, `K5` = Standard Room AC; `K4` = Standard Room Kipas; `K3` = Mezanin; `TH1` = Teras House).
   - **DP Minimum**: **50%** dari total tagihan (`HOMESTAY_DP_PERCENTAGE=50`).
   - **Batas Waktu Bayar DP**: **1×24 jam** (`HOMESTAY_DP_DEADLINE_HOURS=24`); lewat batas waktu tanpa pembayaran → batal otomatis via scheduler.
   - **Batas Waktu Check-in / No-Show Hari-H**: Pukul **18:00 WIB** (`HOMESTAY_CHECKIN_CUTOFF=18:00`) dengan aturan **DP hangus** (`HOMESTAY_DP_FORFEIT_ON_NO_SHOW=true`).
5. **Aturan Ketersediaan Kamar pada Chatbot (PDF Hal. 10 & 34)**:
   - Pada pengecekan ketersediaan lewat Chatbot, angka unit kosong dihitung dari database dengan aturan **hanya reservasi yang sudah ber-DP (`confirmed` dan `checked_in`) yang menahan kamar** (reservasi berstatus `pending_dp` belum mengurangi ketersediaan di jawaban Chatbot), disertai catatan bahwa kepastian akhir dikonfirmasi oleh admin/pengelola.
6. **Perlindungan Data Pribadi Tamu (PII — PDF Hal. 16, 19, 25, 28)**:
   - Pengiriman teks ke layanan AI dan penyimpanan ke tabel riwayat AI (`ai_logs`) wajib menyensor nomor telepon tamu.
   - Ekspor CSV reservasi dan pembayaran untuk analitik/Data Science wajib **anonim** (tanpa nama tamu dan tanpa nomor telepon).

---

## 2. Matriks Deliverable Full-Stack & Status Implementasi

### 2.1 Deliverable Wajib Full-Stack

| No | Fitur / Hasil Kerja (PDF Hal. 9–13) | Indikator Keberhasilan | PIC | Status di Repo |
|---|---|---|---|---|
| 1 | **Logika Validasi Bentrok Reservasi & API** | Deteksi tumpang tindih tanggal di unit sama dalam transaksi DB, tolak bentrok dengan saran alternatif (unit lain, tipe lain, tanggal terdekat). | Lia, **Yuslani**, Dewa (DS) | `[x]` Selesai (`AvailabilityService`, `ReservationService`) |
| 2 | **Tampilan Kalender Ketersediaan** | Kalender per unit (6 unit kamar) dari satu database terpusat untuk Pengelola & Owner secara real-time. | Lia & **Yuslani** | `[x]` Selesai (`CalendarController`, perlu fix tampilkan sewa Transit) |
| 3 | **Otomatisasi Generator Invoice Digital (PDF)** | PDF invoice terbit otomatis tiap pembayaran berhasil (rincian pesanan, DP/pelunasan, sisa tagihan, nomor unik, tautan verifikasi). | Lia & **Yuslani** | `[x]` Selesai (`PaymentService`, `InvoicePdf`) |
| 4 | **Website Informasi Publik & Cek Ketersediaan** | Landing page responsif (tipe kamar, harga, ketentuan, FAQ, form cek ketersediaan tanpa self-booking, tombol WA terisi otomatis). | Lia & **Yuslani** | `[x]` Selesai (`PublicController`, `landing.blade.php`) |
| 5 | **Antarmuka Web Responsive (Input & Dashboard)** | Form reservasi dan dashboard nyaman diakses di layar ponsel (~375 px). | Lia & **Yuslani** *(Lead Risiko)* | `[x]` Selesai (perlu audit akhir viewport 375 px) |
| 6 | **Formulir Reservasi Internal (Input Pengelola)** | Input data tamu, tanggal, unit kamar (hanya menampilkan unit kosong), kanal (WA/OTA/walk-in), validasi input kosong/salah. | Lia & **Yuslani** | `[x]` Selesai (`_form.blade.php`, `Staff\ApiController`) |
| 7 | **Halaman Detail Reservasi & Ringkasan Biaya** | Tampilkan detail, durasi, harga, total, DP minimum, sisa tagihan, dan riwayat aktivitas. | Lia & **Yuslani** | `[x]` Selesai (`staff/reservations/show.blade.php`) |
| 8 | **Antarmuka Pengelolaan Reservasi** | Daftar & detail, ubah tanggal/perpanjang, batal, check-in, check-out, no-show, checklist blokir/buka OTA. Owner *read-only*. | Lia & **Yuslani** | `[x]` Selesai (`Staff\ReservationController`) |
| 9 | **Pencatatan & Verifikasi Pembayaran (DP/Pelunasan)** | Validasi DP minimum (50%) & tidak melebihi sisa tagihan, terbitkan invoice, blokir check-in sebelum lunas. | Lia & **Yuslani** *(PIC Uji)* | `[x]` Selesai (`PaymentService`, `Staff\PaymentController`) |
| 10 | **Dashboard Owner (Pemantau) & Laporan Pembayaran** | Pendapatan, okupansi, piutang, jumlah double booking dicegah, grafik, kalender, laporan pembayaran + ekspor CSV, log aktivitas. | Lia & **Yuslani** | `[~]` 90% (perlu anonimisasi PII pada ekspor CSV) |
| 11 | **Back-end, Penyimpanan Data, Status Loading, & Deployment Online** | Hosting publik + DB online permanen, validasi back-end, **indikator berhasil/gagal/sedang diproses (loading tombol)**, dikelola di Git/GitHub. | Lia & **Yuslani** | `[ ]` Dalam Pengerjaan (tambah loading tombol & deploy online) |
| 12 | **Kolaborasi Layanan REST API FastAPI** | Menyepakati kontrak `/api/v1/intent/classify`, `/api/v1/rag/answer`, `/api/v1/booking/extract`, `/api/v1/health` (`X-API-Key`, kode `401/422/429/503`). | Kaisya (AE) & Lia | `[ ]` Dalam Pengerjaan (Minggu 2–3) |
| 13 | **Pengujian Fungsional & Modul QA** | Seluruh skenario uji lolos tanpa kendala fatal termasuk tes otomatis (`php artisan test`), tercatat di lembar rekap pengujian. | **Yuslani** *(Lead Auto-Test)*, Susan (AE) & Tim | `[~]` 3 test suite dasar siap, perlu perluasan skenario Minggu 2–4 |

### 2.2 Deliverable Tambahan Full-Stack

| No | Fitur / Hasil Kerja (PDF Hal. 14–16) | Indikator Keberhasilan | PIC | Status di Repo |
|---|---|---|---|---|
| 14 | **Integrasi WhatsApp untuk Konfirmasi Reservasi** | Tombol WA customer terisi otomatis & Pengelola kirim invoice PDF via WA dengan 1 klik. | Lia & **Yuslani** | `[x]` Selesai (`WhatsAppLink`, `InvoiceController::whatsapp`) |
| 15 | **Log Aktivitas & Kontrol Akses Peran (RBAC)** | Catat siapa/kapan/apa untuk reservasi, pembayaran, & konflik ditolak. Bedakan hak akses `owner` vs `pengelola`. | Lia & **Yuslani** *(PIC Uji)* | `[x]` Selesai (`ActivityLog`, `EnsureRole`) |
| 16 | **Halaman Verifikasi Invoice Publik** | Tautan `/verifikasi-invoice/{nomor}/{token}` bagi customer tanpa akun untuk cek keaslian dokumen & status bayar. | Lia & **Yuslani** | `[x]` Selesai (`PublicController::verifyInvoice`) |
| 17 | **Smart WhatsApp Extractor (Form Reservasi Terisi Otomatis)** | Kotak tempel pesan WA di *Reservasi Baru* → panggil back-end `/api/v1/booking/extract` → isi form otomatis (nama, asal, tgl & jam check-in, jam check-out, durasi, tipe kamar, jml tamu, kendaraan). Kolom kosong ditandai, bukan ditebak. Form manual tetap jalan bila AI gagal. | Susan (AE), Lia & **Yuslani** | `[ ]` Target Minggu 2–3 |
| 18 | **Widget Chatbot & Tombol WA Berformat Data Pelanggan** | Eskalasi ke WA admin untuk 3 pemicu (`reservasi`/`hubungi_admin`, confidence < ambang, tidak ada di RAG) dengan pesan berformat 7 atribut pelanggan. | Lia & **Yuslani** | `[~]` Widget sudah ada, perlu update format 7 atribut & koneksi FastAPI |
| 19 | **Akses Layanan AI Lewat Back-end, Riwayat Hasil AI (`ai_logs`), & Penanganan Kegagalan** | Simpan riwayat panggilan AI (`jenis`, `masukan tanpa no HP`, `keluaran`, `status`, `lama respons ms`) di database; fallback pesan jelas bila AI gagal. | Lia & **Yuslani** | `[ ]` Target Minggu 2 |
| 20 | **Integrasi Dasbor Data Science ke Aplikasi Web** | Menu **Analitik** pada Dashboard Owner menyematkan (*embed*) dasbor Streamlit melalui back-end. | Lia & **Yuslani** | `[ ]` Target Minggu 3 |

---

## 3. Spesifikasi Kontrak Teknis untuk Implementasi Minggu 2 & 3

### 3.1 Kontrak Endpoint Back-end Laravel ↔ FastAPI AI Service
Konfigurasi di `.env` dan `config/services.php`:
```env
FASTAPI_URL=http://127.0.0.1:8001
FASTAPI_API_KEY=rahasia-tim-a26-cs026
FASTAPI_TIMEOUT=15
STREAMLIT_DASHBOARD_URL=https://33homestay-analytics.streamlit.app/?embed=true
```
Seluruh request HTTP dari Laravel ke FastAPI wajib menyertakan header:
`X-API-Key: config('services.fastapi.key')`

1. **`POST /api/v1/intent/classify`**
   - **Request**: `{"text": "pesan pelanggan (maks 600 karakter, nomor HP telah disensor)"}`
   - **Response 200**: `{"intent": "reservasi|cek_ketersediaan|tanya_info|hubungi_admin|lainnya", "confidence": 0.92, "escalate": false, "extracted_entities": {"check_in": "2026-12-24", "check_out": "2026-12-26", "room_type": "standard-room-ac", "guests": 2}}`
2. **`POST /api/v1/rag/answer`**
   - **Request**: `{"question": "pertanyaan info kamar/kebijakan", "history": [...]}`
   - **Response 200**: `{"answer": "...", "sources": ["dokumen_owner_v1.md"], "found_in_docs": true}`
   - Jika `found_in_docs == false`, Laravel otomatis menampilkan tombol WhatsApp Pengelola berformat data pelanggan.
3. **`POST /api/v1/booking/extract` (Smart WhatsApp Extractor)**
   - **Request**: `{"raw_message": "Halo kak, saya Budi dari Bekasi mau pesan kamar Mezanin..."}`
   - **Response 200**:
     ```json
     {
       "guest_name": "Budi",
       "guest_city": "Bekasi",
       "check_in": "2026-12-12",
       "check_in_time": "14:00",
       "check_out": "2026-12-14",
       "check_out_time": "12:00",
       "nights": 2,
       "room_type": "mezanin",
       "guest_count": 4,
       "vehicle": "Mobil",
       "missing_fields": []
     }
     ```
4. **Skema Tabel `ai_logs` di Database Laravel**:
   - `id`, `service_type` (`intent`, `rag`, `booking_extract`, `chatbot_fallback`), `input_text` (tanpa nomor telepon), `output_json`, `status` (`success`, `fallback`, `error`), `http_code`, `response_time_ms`, `user_id` (nullable), `created_at`, `updated_at`.

---

## 4. Rencana Kerja Step-by-Step Full-Stack (Minggu 1 s.d. Minggu 4)

### Minggu 1 (20–26 Nov 2026) — Fondasi & Penyelarasan Aturan
- [x] Membangun aplikasi dasar Laravel 12, skema migrasi 6 unit kamar, validasi bentrok `lockForUpdate`, kalender, pembayaran, invoice PDF, dan halaman verifikasi publik.
- [ ] **[Yuslani]** Menyesuaikan nilai konfigurasi di `.env.example` dan `config/homestay.php` dengan jawaban Owner (5 November):
  - `HOMESTAY_DP_PERCENTAGE=50`
  - `HOMESTAY_DP_DEADLINE_HOURS=24`
  - `HOMESTAY_CHECKIN_CUTOFF=18:00`
  - `HOMESTAY_DP_FORFEIT_ON_NO_SHOW=true`
- [ ] **[Yuslani]** Memperbaiki bug teknis awal pada model/seeder/service:
  - Menambahkan `'is_partner'` dan `'partner_share_percent'` ke `$fillable` di `app/Models/Room.php`.
  - Memperbaiki relasi `$room->type->price_per_night` di `database/seeders/ActualReservationsSeeder.php`.
  - Memperbaiki `ReservationService::update()`, `AvailabilityService::roomStatusOn()`, dan `CalendarController::index()` agar mendukung reservasi sewa Transit (`check_in == check_out`).
- [ ] **[Yuslani & Lia]** Menginisialisasi repositori Git & mengunggah (*push*) kode dasar ke GitHub tim.

### Minggu 2 (27 Nov – 3 Des 2026) — Fitur Tahap 2 Full-Stack & Koneksi Awal AI
- [ ] **[Yuslani] Tugas 2.1 — Ekspor CSV Reservasi & Pembayaran Tanpa Data Pribadi (Anonim)**:
  - Menghapus kolom nama tamu (`guest_name`) dari ekspor CSV di `Owner\PaymentReportController`.
  - Membuat endpoint `GET /owner/reservasi/ekspor-csv` untuk mengunduh data reservasi bersih tanpa `guest_name` dan `guest_phone` guna disuplai ke tim Data Science / dasbor Streamlit.
- [ ] **[Yuslani] Tugas 2.2 — Tabel Riwayat Hasil AI (`ai_logs`)**:
  - Membuat migrasi `create_ai_logs_table` dan model `App\Models\AiLog` beserta fungsi sensor nomor telepon otomatis (`preg_replace`) sebelum menyimpan masukan ke database.
- [ ] **[Yuslani] Tugas 2.3 — Status Loading pada Tombol Aksi**:
  - Menambahkan state loading/disabled otomatis saat form dikirim pada seluruh tombol aksi (`Simpan reservasi`, `Simpan & terbitkan invoice`, `Check-in`, `Check-out`, `Tandai No-show`, `Batalkan`, `Blokir OTA`) agar pengguna melihat tanda *"Sedang diproses…"* dan mencegah klik ganda.
- [ ] **[Yuslani] Tugas 2.4 — Tombol WhatsApp Berformat Data Pelanggan Lengkap**:
  - Memperbarui `App\Services\WhatsAppLink` agar menghasilkan pesan WhatsApp dengan format 7 atribut pelanggan: *Nama, Asal, Tanggal & Jam Check-in, Jam Check-out, Tipe Kamar, Jumlah Tamu, Kendaraan*.
- [ ] **[Yuslani & Lia] Tugas 2.5 — UI & Back-end Proxy Smart WhatsApp Extractor**:
  - Menambahkan panel tempel pesan WhatsApp + tombol *"Isi Otomatis dari Pesan WhatsApp"* di `resources/views/staff/reservations/create.blade.php` & `_form.blade.php`.
  - Membuat endpoint back-end `POST /pengelola/api/ekstrak-wa` yang meneruskan teks ke FastAPI `/api/v1/booking/extract`, mencatat ke `ai_logs`, mengisi field yang ditemukan, dan memberi penanda visual kuning pada field yang kosong/tidak disebut di pesan.
- [ ] **[Lia & Yuslani] Tugas 2.6 — Panggilan Classifier Intent dari Chatbot & Aturan Ketersediaan Ber-DP**:
  - Menghubungkan `ChatbotService` ke FastAPI `/api/v1/intent/classify`.
  - Menyesuaikan query ketersediaan khusus Chatbot agar hanya reservasi ber-DP (`confirmed` & `checked_in`) yang mengurangi jumlah unit tersedia sesuai spesifikasi PDF Hal. 10 & 34.

### Minggu 3 (4–10 Des 2026) — Integrasi Penuh (Web ↔ FastAPI ↔ Streamlit)
- [ ] **[Yuslani] Tugas 3.1 — Menu Analitik Owner (Embed Dasbor Streamlit DS)**:
  - Menambahkan menu **"Analitik"** pada sidebar Owner (`resources/views/layouts/app.blade.php`).
  - Membuat `Owner\AnalyticsController` dan view `resources/views/owner/analytics.blade.php` yang menyematkan dasbor Streamlit tim Data Science melalui back-end disertai tombol unduh CSV anonim terbaru.
- [ ] **[Lia & Yuslani] Tugas 3.2 — Integrasi Akhir RAG, Smart WA Extractor, & Penanganan Error AI**:
  - Menghubungkan rute intent `tanya_info` ke `/api/v1/rag/answer` dan memastikan 3 pemicu eskalasi (intent `reservasi`/`hubungi_admin`, confidence rendah, atau tidak ada di dokumen RAG) memunculkan tombol WhatsApp berformat data pelanggan.
  - Memastikan saat layanan FastAPI dimatikan / error `503` / timeout, Chatbot otomatis beralih ke mode dasar berbasis aturan dan form Reservasi Baru tetap bisa diisi manual dengan pesan pemberitahuan yang jelas.
- [ ] **[Yuslani] Tugas 3.3 — Audit Mobile-First (Layar HP 375 px)**:
  - Menguji dan merapikan seluruh halaman publik, form input staf, kalender 6 unit, dan dashboard Owner pada lebar layar `375 px`.
- [ ] **[Lia & Yuslani] Tugas 3.4 — Deploy Awal Seluruh Layanan Secara Online**:
  - Menyiapkan hosting aplikasi Laravel + database MySQL/PostgreSQL online permanen dan menghubungkannya dengan URL online FastAPI serta Streamlit.

### Minggu 4 (11–20 Des 2026) — Pengujian Menyeluruh, Demo UMKM, & Dokumentasi Akhir
- [ ] **[Yuslani — Lead Auto-Test] Tugas 4.1 — Finalisasi Tes Otomatis (`php artisan test`)**:
  - Menjalankan dan melengkapi `ReservationConflictTest`, `PaymentFlowTest`, dan `WebAccessTest` (tambah pengujian auto-expire 24 jam, no-show 18:00, ekspor CSV anonim, `ai_logs`, dan fallback layanan AI).
- [ ] **[Yuslani & Lia] Tugas 4.2 — Eksekusi 16 Skenario Rencana Pengujian Full-Stack**:
  - Mengisi hasil uji, status, tanggal, dan tautan screenshot bukti pada spreadsheet **"Rekap Pengujian A26-CS026"**.
- [ ] **[Seluruh Tim] Tugas 4.3 — Demo bersama Owner 33HomeStay & Pengumpulan Akhir**:
  - Melakukan demo aplikasi online di ponsel bersama UMKM, memperbaiki masukan, melengkapi ERD & kamus tabel di `README.md`, serta mengumpulkan repositori final.

---

## 5. Daftar Skenario Pengujian Wajib untuk Yuslani (FS)

Mengacu pada **Bagian F. Rencana Pengujian (PDF Hal. 30–35)**, berikut skenario yang wajib dieksekusi dan dicatat oleh **Yuslani**:

1. **[PIC Tunggal] Validasi Pembayaran (Hal. 30)**: Catat DP di bawah 50% → ditolak dengan pesan batas minimal; catat nominal melebihi sisa tagihan → ditolak.
2. **[PIC Tunggal] Check-in dan Pelunasan (Hal. 31)**: Coba check-in saat status baru DP → ditolak dengan info sisa tagihan; lunasi sisa tagihan → check-in berhasil & status kamar menjadi `Terisi`.
3. **[PIC Tunggal] Hak Akses Peran / RBAC (Hal. 32)**: Login sebagai Owner lalu buka `/reservasi/buat` → ditolak (`403`); login sebagai Pengelola lalu buka `/owner/dashboard` → ditolak (`403`); buka halaman staf tanpa login → diarahkan ke `/login`.
4. **[Lead PIC] Tes Otomatis Aplikasi (Hal. 35)**: Jalankan `php artisan test` → seluruh pengujian bentrok tanggal, alur pembayaran, dan hak akses lulus 100% dan dicatat sebelum demo.
5. **[Co-PIC bersama Lia/DS/AE]**:
   - *Validasi Bentrok / Pencegahan Double Booking* (`AC-1` / `K1`: 10–12 Nov vs 11–13 Nov ditolak + saran alternatif; 12–13 Nov diterima).
   - *Cetak Invoice Digital PDF & Halaman Verifikasi Publik*.
   - *Ubah Tanggal & Perpanjang Inap* (menabrak reservasi lain ditolak; tanggal kosong diterima & tagihan dihitung ulang).
   - *Pembatalan Otomatis (lewat 24 jam) & No-Show (lewat pukul 18:00, DP hangus)*.
   - *Tampilan di Ponsel (lebar 375 px)*.
   - *Cek Ketersediaan lewat Chatbot* (unit ber-DP mengurangi ketersediaan, reservasi belum ber-DP tidak mengurangi ketersediaan, tanggal lampau ditolak).
   - *Deployment Online & Persistensi Data setelah Restart Layanan*.
