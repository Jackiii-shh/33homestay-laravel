# 33HomeStay — Sistem Informasi Ketersediaan & Reservasi Terpusat (Laravel)

Web app internal untuk mencegah **double booking** di 33HomeStay (Capstone A26-CS026), dibuat berdasarkan hasil interview UMKM, Template Use Case, dan activity diagram final (aktor: **Customer / Calon Tamu, Sistem, Pengelola, Owner**).

> **Prinsip utama:** customer **tidak bisa memesan sendiri**. Website publik hanya menampilkan **informasi**
> (kamar, harga, ketersediaan) dan **chatbot AI**. Saat customer siap memesan, ia diarahkan ke
> **WhatsApp Business Pengelola**. Seluruh pencatatan reservasi dilakukan Pengelola di dashboard.

## Fitur per aktor

| Aktor | Fitur |
|---|---|
| **Customer / Calon Tamu** (publik, tanpa login) | Landing page lengkap · cek ketersediaan per tanggal/tipe/jumlah tamu (informasi saja, termasuk hitungan tamu tambahan) · chatbot AI (info kamar, harga, ketersediaan dari DB, arahan ke WhatsApp) · tombol "Pesan via WhatsApp" dengan format 7 atribut pelanggan · verifikasi keaslian invoice via tautan |
| **Sistem** | Validasi bentrok tanggal otomatis (transaksi + lock baris kamar) · blokir tanggal saat reservasi disimpan · batal otomatis bila DP terlambat · penerbitan invoice PDF bernomor unik · status kamar (Tersedia/Dibooking/Terisi/Dibersihkan/Maintenance) · audit trail & log AI (`ai_logs`, nomor HP disensor) |
| **Pengelola** (Admin Sosmed + Admin Lapangan) | Dashboard operasional · Smart WhatsApp Extractor (isi form otomatis dari chat WA) · reservasi baru (WhatsApp/OTA/walk-in) dengan pemilih kamar tersedia & opsi tamu tambahan/extra bed · ubah tanggal/perpanjang/batal (selalu diperiksa ulang) · catat DP & pelunasan + invoice PDF + kirim via WhatsApp · check-in (wajib lunas) / check-out / no-show · checklist blokir-buka tanggal OTA manual · kalender ketersediaan · status kamar |
| **Owner** | Dashboard pemantau real-time (pendapatan, okupansi, double booking yang dicegah, piutang, grafik) · kalender & reservasi (read-only) · laporan pembayaran + ekspor CSV anonim · analitik & log AI · log aktivitas (audit) · kelola tipe/harga kamar, unit kamar, pengguna |

## Persyaratan
PHP **8.2+** (ekstensi: `mbstring`, `xml`, `curl`, `sqlite3` atau `pdo_mysql`, `gd`/`dom` untuk PDF), Composer 2.
Frontend memakai **Tailwind, Alpine.js, Chart.js lewat CDN** sehingga **tidak perlu npm / build**.

## Instalasi
```bash
composer install
cp .env.example .env            # Windows: copy .env.example .env
php artisan key:generate
# Jika memakai SQLite:
touch database/database.sqlite  # Windows: type nul > database\database.sqlite
php artisan migrate --seed      # seed = akun staf/owner + kamar + dataset sintetis terkalibrasi
php artisan serve               # buka http://localhost:8000
```
Agar reservasi "Menunggu DP" yang terlambat batal otomatis, jalankan scheduler:
```bash
php artisan schedule:work       # lokal
# server: tambahkan cron  * * * * * cd /path/app && php artisan schedule:run >> /dev/null 2>&1
```
Tes otomatis: `php artisan test`

### Akun Awal & Keamanan
Akun staf dan owner awal dibuat oleh `database/seeders/UserSeeder.php` untuk keperluan pengembangan lokal. **Jangan menyimpan kata sandi di dokumentasi publik** — lihat `UserSeeder.php` untuk detail seeding lokal dan **wajib ganti kata sandi** melalui menu *Profil* setelah login pertama.
Login staf: `/login` (tautan "Login Staf" di footer website).

### Memakai MySQL
Ubah di `.env`: `DB_CONNECTION=mysql`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, lalu `php artisan migrate --seed`.
(Pengunci baris `lockForUpdate` bekerja penuh di MySQL/InnoDB; SQLite cocok untuk demo/pengembangan.)

## Konfigurasi penting (`.env`, `config/homestay.php`, `config/services.php`)
- `HOMESTAY_WHATSAPP`: nomor WhatsApp Business pengelola (format internasional tanpa `+`, mis. `6283851517910`).
- `HOMESTAY_ADDRESS`, `HOMESTAY_MAPS_URL`, `HOMESTAY_INSTAGRAM`, `HOMESTAY_TIKTOK`.
- **Aturan operasional (konfirmasi Owner):**
  - Check-in mulai `14:00` WIB, check-out maksimal `11:00` WIB.
  - `HOMESTAY_DP_PERCENTAGE=50` (DP minimum 50% dari total tagihan).
  - `HOMESTAY_DP_DEADLINE_HOURS=24` (batas waktu DP 1×24 jam).
  - `HOMESTAY_CHECKIN_CUTOFF=18:00` (batas jam check-in hari H sebelum dapat ditandai no-show; DP hangus bila `HOMESTAY_DP_FORFEIT_ON_NO_SHOW=true`).
  - Tamu tambahan di atas kapasitas standar dikenakan `HOMESTAY_EXTRA_GUEST_FEE=25000` (Rp25.000/orang/malam) + opsi extra bed `HOMESTAY_EXTRA_BED_FEE=50000` (Rp50.000/malam).
- **Unit & tarif kamar (6 unit, sesuai `RoomSeeder`):**
  - **Standard Room AC** (3 unit: K1, K2, K5 · kap. 2 org): Weekday Rp270.000 · Weekend Rp300.000
  - **Standard Room Kipas** (1 unit: K4 mitra · kap. 2 org): Weekday & Weekend Rp200.000
  - **Mezanin** (1 unit: K3 · kap. 4 org): Weekday Rp300.000 · Weekend Rp350.000
  - **Tera House** (1 unit: TH1 · kap. 2 org): Weekday Rp300.000 · Weekend Rp350.000

### Layanan AI (FastAPI) & Mode Dasar
Aplikasi terintegrasi dengan layanan REST API FastAPI tim AI Engineer untuk klasifikasi intent chatbot, RAG tanya-jawab, dan Smart WhatsApp Extractor. Dokumentasi model, metrik evaluasi, dan kontrak endpoint lengkap tersedia di **[ai-engineer/README.md](ai-engineer/README.md)**.

Konfigurasi di `.env`:
- `FASTAPI_URL`: URL base layanan FastAPI (kosongkan untuk memakai mode dasar berbasis aturan).
- `FASTAPI_KEY`: API key (`X-API-Key`) untuk autentikasi ke FastAPI.
- `FASTAPI_TIMEOUT=25`: batas waktu tunggu request (detik).
- `FASTAPI_CONFIDENCE_THRESHOLD=0.50`: ambang keyakinan minimum sebelum pesan dialihkan ke admin WhatsApp.

Tanpa layanan FastAPI aktif, chatbot dan Smart WhatsApp Extractor otomatis berjalan pada **mode dasar berbasis aturan** (tetap membaca ketersediaan langsung dari database; hanya reservasi ber-DP yang menahan kamar di chatbot). Batas wajar chatbot: 20 pesan/menit per IP, riwayat 10 pesan, panjang pesan 600 karakter. Seluruh log AI disensor nomor HP-nya sebelum disimpan ke `ai_logs`.

## Aturan bisnis inti
1. **Anti double booking:** dua reservasi aktif (Menunggu DP / Terkonfirmasi / Check-in) pada unit sama bentrok bila `A.check_in < B.check_out` **dan** `A.check_out > B.check_in`. Check-out & check-in di hari yang sama **tidak** bentrok.
2. Validasi dijalankan saat **simpan, ubah tanggal, pindah kamar, dan perpanjang**, di dalam transaksi dengan kunci baris kamar (`lockForUpdate`). Percobaan yang ditolak tercatat (*"Double booking dicegah"*) dan dihitung di dashboard Owner.
3. **Tarif Weekday vs Weekend:** Weekday berlaku Senin–Jumat malam, Weekend berlaku Sabtu & Minggu malam (`RoomType::calculateStayPricing()`).
4. **Jam Check-in wajib:** Reservasi wajib menyertakan perkiraan jam kedatangan (`check_in_time`, format `HH:MM`).
5. **DP & Pembatalan:** Reservasi baru → **Menunggu DP**, tanggal langsung terblokir. DP ≥ 50% → **Terkonfirmasi**. Lewat 24 jam tanpa DP → **batal otomatis**.
6. **Check-in wajib lunas**; **check-out wajib tanpa sisa tagihan**. Setiap pembayaran menerbitkan invoice PDF bernomor unik + halaman verifikasi publik (`/verifikasi-invoice/{nomor}/{token}`).
7. **Privasi & Audit:** Ekspor CSV reservasi bersifat anonim tanpa PII; semua perubahan penting dicatat di **log aktivitas**.

## Struktur penting
```
app/Services/AvailabilityService.php      # sumber kebenaran ketersediaan & aturan bentrok
app/Services/ReservationService.php       # buat/ubah/batal/check-in/out/no-show (transaksi + lock)
app/Services/PaymentService.php           # pembayaran + invoice
app/Services/ChatbotService.php           # integrasi FastAPI intent/RAG + fallback berbasis aturan
app/Services/WhatsAppExtractorService.php # Smart WhatsApp Extractor (/api/v1/booking/extract)
app/Services/WhatsAppLink.php             # pembuat tautan WA berformat 7 atribut
ai-engineer/                              # layanan FastAPI, model klasifikasi intent & dokumentasi
data-science/                             # dataset sintetis terkalibrasi & analisis bisnis
routes/web.php   resources/views/{public,staff,owner,pdf}   database/{migrations,seeders}
tests/Feature                             # pengujian bentrok tanggal, tarif, alur pembayaran, RBAC
```

## Catatan keamanan
Set `APP_DEBUG=false` di produksi · gunakan HTTPS · isi `APP_URL` dengan domain asli (dipakai untuk tautan invoice bertanda tangan) · batasi akses file `.env` · jangan menyimpan KTP atau data identitas sensitif tamu.

## Sudah di Hosting
https://settled-lightgoldenrodyellow-pheasant-82.hostingersite.com/
 