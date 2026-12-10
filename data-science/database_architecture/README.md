# Perancangan Arsitektur & Skema Database 33HomeStay
## Centralized Reservation System with Automated Double-Booking Prevention

* **Program:** Capstone Project Asah 2026 (Dicoding & GoTo)
* **ID Tim:** A26-CS026
* **Penanggung Jawab:** **Dewa Bagus Pradnyana Cahyadi Putra (Data Science - DS014B6Y0434)**
* **Kategori Deliverable:** Wajib (Perancangan Arsitektur & Skema Database)
* **Status Implementasi:** 100% Terimplementasi via Laravel Database Migrations & Teruji

---

## 1. Diagram Relasi Entitas (Entity-Relationship Diagram / ERD)

Berikut adalah diagram relasi entitas lengkap dari 8 tabel sistem reservasi 33HomeStay, digambarkan menggunakan standar notasi Mermaid:

```mermaid
erDiagram
    USERS ||--o{ RESERVATIONS : "mencatat / memperbarui"
    USERS ||--o{ PAYMENTS : "menerima"
    USERS ||--o{ INVOICES : "menerbitkan"
    USERS ||--o{ EXPENSES : "mencatat pengeluaran"
    USERS ||--o{ ACTIVITY_LOGS : "melakukan aksi"

    ROOM_TYPES ||--|{ ROOMS : "memiliki varian unit"
    
    ROOMS ||--o{ RESERVATIONS : "dialokasikan untuk"
    
    RESERVATIONS ||--o{ PAYMENTS : "memiliki riwayat bayar"
    RESERVATIONS ||--o{ INVOICES : "diterbitkan dokumen tagihan"
    
    PAYMENTS ||--o| INVOICES : "menjadi dasar faktur"

    USERS {
        bigint id PK
        string name
        string email UK
        string phone
        string role "owner | pengelola | staf"
        boolean is_active
        string password
        string remember_token
        timestamp created_at
        timestamp updated_at
    }

    ROOM_TYPES {
        bigint id PK
        string name
        string slug UK
        tinyint capacity
        int price_per_night
        text description
        json facilities
        boolean is_active
        smallint sort_order
        timestamp created_at
        timestamp updated_at
    }

    ROOM_TYPES {
        bigint id PK
        string name
        string slug UK
        tinyint capacity
        int price_per_night
        int weekend_price_per_night "tarif akhir pekan (Sabtu-Minggu)"
        text description
        json facilities
        boolean is_active
        smallint sort_order
        timestamp created_at
        timestamp updated_at
    }

    ROOMS {
        bigint id PK
        bigint room_type_id FK
        string code UK "K1, K2, K3, K4, K5, TH1 (6 unit aktif)"
        string status "ready | cleaning | maintenance"
        text notes
        boolean is_active
        boolean is_partner "kamar mitra bagi hasil"
        tinyint partner_share_percent "persentase mitra 0-100"
        timestamp created_at
        timestamp updated_at
    }

    RESERVATIONS {
        bigint id PK
        string code UK "33H-2026-XXXX"
        bigint room_id FK "nullable (historis)"
        string guest_name
        string guest_city
        string guest_phone
        tinyint guest_count
        date check_in
        date check_out
        time check_in_time "wajib pada reservasi baru (default 14:00 harian / 13:00 transit)"
        time check_out_time "opsional (default 12:00 harian / 17:00 transit)"
        smallint nights
        smallint weekday_nights "malam hari kerja (Sen-Jum)"
        smallint weekend_nights "malam akhir pekan (Sab-Min)"
        int price_per_night
        int weekday_rate
        int weekend_rate
        bigint total_price
        string status "pending_dp | confirmed | checked_in | checked_out | cancelled | no_show"
        string channel "whatsapp | agoda | tiketcom | traveloka | walk_in"
        string rental_type "harian | transit"
        string cash_flow_status "uang_di_pengelola | disetor_owner | settled"
        datetime dp_deadline
        datetime ota_blocked_at
        datetime ota_unblocked_at
        text notes
        string cancel_reason
        bigint refund_amount
        boolean dp_forfeited
        datetime checked_in_at
        datetime checked_out_at
        datetime cancelled_at
        bigint created_by FK
        bigint updated_by FK
        timestamp created_at
        timestamp updated_at
    }

    PAYMENTS {
        bigint id PK
        bigint reservation_id FK
        string type "dp | pelunasan | full"
        bigint amount
        string method "transfer | cash | qris | ota"
        datetime paid_at
        string note
        bigint received_by FK
        timestamp created_at
        timestamp updated_at
    }

    INVOICES {
        bigint id PK
        string number UK "INV-YYYYMM-XXXX"
        string token UK "token verifikasi publik"
        bigint reservation_id FK
        bigint payment_id FK
        string type "dp | pelunasan | full"
        bigint amount
        datetime issued_at
        bigint issued_by FK
        timestamp created_at
        timestamp updated_at
    }

    ACTIVITY_LOGS {
        bigint id PK
        bigint user_id FK "nullable"
        string action "create, update, cancel, double_booking_prevented"
        string subject_type "Model class"
        bigint subject_id "Model ID"
        text description
        json properties
        string ip_address
        timestamp created_at
        timestamp updated_at
    }

    EXPENSES {
        bigint id PK
        string type "tetap (fixed) | variabel (variable)"
        string category "gaji, listrik, wifi, netflix, sampah, dll"
        string name "deskripsi item pengeluaran"
        bigint amount
        date expense_date
        string room_code "K1-K5 atau NULL (biaya umum)"
        string paid_to
        text notes
        bigint created_by FK
        timestamp created_at
        timestamp updated_at
    }
```

---

## 2. Kamus Tabel Lengkap (Database Data Dictionary)

### 2.1. Tabel `users`
Menyimpan kredensial pengguna aplikasi, otorisasi peran (*Role-Based Access Control* / RBAC), dan kontak staf homestay.

| Nama Kolom | Tipe Data | Nullable | Keterangan & Batasan Bisnis |
|:---|:---|:---:|:---|
| `id` | BIGINT UNSIGNED (PK) | No | Auto-increment identifier unik pengguna. |
| `name` | VARCHAR(255) | No | Nama lengkap staf / pemilik homestay. |
| `email` | VARCHAR(255) | No | Alamat email unik untuk autentikasi login web. |
| `phone` | VARCHAR(30) | Yes | Nomor WhatsApp aktif staf operasional. |
| `role` | VARCHAR(20) | No | Peran akses pengguna: `owner` (pemantau/audit) atau `pengelola` (operasional harian). Default: `pengelola`. Indexed. |
| `is_active` | BOOLEAN | No | Status aktif akun pengguna. Default: `true`. |
| `password` | VARCHAR(255) | No | Hash kata sandi terenkripsi (Bcrypt). |
| `remember_token` | VARCHAR(100) | Yes | Token sesi *remember me*. |
| `created_at` / `updated_at`| TIMESTAMP | Yes | Jejak waktu pencatatan dan perubahan akun. |

---

### 2.2. Tabel `room_types`
Menyimpan master katalog tipe kamar, kapasitas resmi, tarif dasar standar per malam, dan fasilitas.

| Nama Kolom | Tipe Data | Nullable | Keterangan & Batasan Bisnis |
|:---|:---|:---:|:---|
| `id` | BIGINT UNSIGNED (PK) | No | Auto-increment identifier unik tipe kamar. |
| `name` | VARCHAR(255) | No | Nama tampilan resmi tipe kamar (contoh: *Standard Room AC*). |
| `slug` | VARCHAR(255) | No | Slug unik URL dan kode identifikasi sistem (contoh: `standard-room-ac`, `mezanin`). |
| `capacity` | TINYINT UNSIGNED | No | Kapasitas maksimal tamu per kamar (2, 4, atau 6 orang untuk TH1). |
| `price_per_night` | INT UNSIGNED | No | Tarif dasar resmi hari kerja per malam (IDR). Contoh: Rp 300.000 (AC), Rp 350.000 (Mezanin), Rp 800.000 (TH1). |
| `weekend_price_per_night` | INT UNSIGNED | Yes | Tarif khusus malam akhir pekan (Sabtu–Minggu). Jika NULL, mengikuti `price_per_night`. |
| `description` | TEXT | Yes | Penjelasan naratif keunggulan tipe kamar untuk website publik. |
| `facilities` | JSON | Yes | Daftar fasilitas kamar dalam format JSON array (AC, WiFi, TV, dsb). |
| `is_active` | BOOLEAN | No | Penanda aktif dalam katalog. Default: `true` (seluruh 4 tipe termasuk Tera House `TH1` aktif). |
| `sort_order` | SMALLINT UNSIGNED| No | Urutan prioritas penayangan di website dan form. |

---

### 2.3. Tabel `rooms`
Menyimpan data fisik setiap unit kamar di homestay beserta status operasional dan skema bagi hasil kemitraan.

| Nama Kolom | Tipe Data | Nullable | Keterangan & Batasan Bisnis |
|:---|:---|:---:|:---|
| `id` | BIGINT UNSIGNED (PK) | No | Auto-increment identifier unik unit kamar. |
| `room_type_id` | BIGINT UNSIGNED (FK) | No | Referensi ke tabel `room_types.id` (*restrict on delete*). |
| `code` | VARCHAR(30) | No | Kode fisik kamar unik: **6 unit aktif (`K1`, `K2`, `K3`, `K4`, `K5`, `TH1`)**. |
| `status` | VARCHAR(20) | No | Status kesiapan fisik: `ready` (siap huni), `cleaning` (sedang dibersihkan), `maintenance` (perbaikan). Default: `ready`. |
| `notes` | TEXT | Yes | Catatan fisik unit (posisi lantai, inventaris khusus). |
| `is_active` | BOOLEAN | No | Penanda unit dapat disewa. Default: `true`. |
| `is_partner` | BOOLEAN | No | Penanda kamar kemitraan bagi hasil (contoh: K4 dikelola mitra Bahri). Default: `false`. |
| `partner_share_percent` | TINYINT UNSIGNED | No | Porsi bagi hasil pendapatan milik mitra (0–100%). Default: `0` (K4: 50%). |

---

### 2.4. Tabel `reservations`
Tabel transaksi utama sistem yang menyimpan data tamu, waktu sewa, kalkulasi finansial, status operasional, dan kanal masuk.

| Nama Kolom | Tipe Data | Nullable | Keterangan & Batasan Bisnis |
|:---|:---|:---:|:---|
| `id` | BIGINT UNSIGNED (PK) | No | Identifier transaksi reservasi. |
| `code` | VARCHAR(30) | No | Kode transaksi unik format `33H-YYYY-XXXX` (Unique Key). |
| `room_id` | BIGINT UNSIGNED (FK) | Yes | Referensi ke `rooms.id` (*null on delete*). Nullable untuk reservasi historis kamar tak tercatat. |
| `guest_name` | VARCHAR(100) | No | Nama lengkap pemesan / tamu (disensor `Tamu-XXXX` untuk privasi). |
| `guest_city` | VARCHAR(80) | Yes | Kota asal domisili pemesan untuk analisis segmentasi pasar. |
| `guest_phone` | VARCHAR(30) | Yes | Nomor WhatsApp aktif tamu untuk invoice. Tersensor `08XXXXXXXXXX`. |
| `guest_count` | TINYINT UNSIGNED | No | Jumlah orang menginap (validasi $\le$ kapasitas kamar). Default: 1. |
| `check_in` | DATE | No | Tanggal mulai sewa (format ISO `YYYY-MM-DD`). Indexed. |
| `check_out` | DATE | No | Tanggal selesai sewa (eksklusif, tamu keluar tanggal ini). Indexed. |
| `check_in_time` | TIME | Yes | Jam check-in tamu (wajib diisi pada form reservasi baru). Pada dataset sintetis diisi asumsi `14:00` (harian) / `13:00` (transit). |
| `check_out_time` | TIME | Yes | Jam check-out tamu. Pada dataset sintetis diisi asumsi `12:00` (harian) / `17:00` (transit). |
| `nights` | SMALLINT UNSIGNED| No | Durasi malam menginap ($\ge 0$). 0 = sewa transit. |
| `weekday_nights` | SMALLINT UNSIGNED | Yes | Jumlah malam hari kerja (Senin–Jumat), null pada sewa transit. |
| `weekend_nights` | SMALLINT UNSIGNED | Yes | Jumlah malam akhir pekan (Sabtu–Minggu), null pada sewa transit. |
| `price_per_night` | INT UNSIGNED | No | Tarif sewa kamar per malam yang disepakati saat reservasi dibuat. |
| `weekday_rate` | INT UNSIGNED | Yes | Tarif per malam hari kerja yang berlaku saat transaksi dibuat. |
| `weekend_rate` | INT UNSIGNED | Yes | Tarif per malam akhir pekan yang berlaku saat transaksi dibuat. |
| `total_price` | BIGINT UNSIGNED | No | Total kewajiban pembayaran tamu (IDR). |
| `status` | VARCHAR(20) | No | Siklus reservasi: `pending_dp`, `confirmed`, `checked_in`, `checked_out`, `cancelled`, `no_show`. Indexed. |
| `channel` | VARCHAR(20) | No | Kanal reservasi: `whatsapp`, `agoda`, `tiketcom`, `traveloka`, `walk_in`. Default: `whatsapp`. |
| `rental_type` | VARCHAR(20) | No | Klasifikasi sewa: `harian` ($\ge 1$ malam) atau `transit` (0 malam/day-use). Default: `harian`. |
| `cash_flow_status` | VARCHAR(30) | No | Posisi dana: `uang_di_pengelola`, `disetor_owner`, `settled`. Default: `settled`. |
| `dp_deadline` | DATETIME | Yes | Batas waktu pembayaran DP (otomatis batal jika terlewati). |
| `ota_blocked_at` | DATETIME | Yes | Waktu staf menandai checklist pemblokiran tanggal di portal OTA. |
| `ota_unblocked_at` | DATETIME | Yes | Waktu staf membuka kembali blokir OTA pasca check-out/batal. |
| `notes` | TEXT | Yes | Catatan lapangan (titipan pengelola, parkir mobil, permintaan extrabed). |
| `cancel_reason` | VARCHAR(255) | Yes | Alasan pembatalan jika status `cancelled`. |
| `refund_amount` | BIGINT UNSIGNED | No | Besaran pengembalian dana jika ada pembatalan resmi. Default: 0. |
| `dp_forfeited` | BOOLEAN | No | Penanda DP hangus pada kasus `no_show`. Default: `false`. |
| `checked_in_at` | DATETIME | Yes | Waktu fisik tamu melakukan check-in dan serah terima kunci. |
| `checked_out_at` | DATETIME | Yes | Waktu fisik tamu menyelesaikan sewa dan check-out. |
| `cancelled_at` | DATETIME | Yes | Jejak waktu saat reservasi dibatalkan. |
| `created_by` | BIGINT UNSIGNED (FK) | Yes | Staf pembuat reservasi (`users.id`). |
| `updated_by` | BIGINT UNSIGNED (FK) | Yes | Staf terakhir yang memperbarui reservasi (`users.id`). |

---

### 2.5. Tabel `payments`
Mencatat seluruh arus kas pembayaran masuk (uang muka DP, pelunasan, atau pembayaran penuh) secara transparan.

| Nama Kolom | Tipe Data | Nullable | Keterangan & Batasan Bisnis |
|:---|:---|:---:|:---|
| `id` | BIGINT UNSIGNED (PK) | No | Auto-increment identifier pembayaran. |
| `reservation_id` | BIGINT UNSIGNED (FK) | No | Referensi ke transaksi reservasi terkait (`reservations.id`). |
| `type` | VARCHAR(20) | No | Tipe setoran: `dp` (uang muka), `pelunasan` (sisa tagihan), `full` (lunas sekaligus). |
| `amount` | BIGINT UNSIGNED | No | Nominal uang yang disetorkan (IDR). Validasi: $\le$ sisa tagihan. |
| `method` | VARCHAR(20) | No | Saluran bayar: `transfer` (BCA/Bank), `cash` (tunai staf), `qris`, `ota` (virtual card). |
| `paid_at` | DATETIME | No | Waktu pembayaran terverifikasi oleh staf. Indexed. |
| `note` | VARCHAR(255) | Yes | Keterangan mutasi bank atau nomor referensi transfer. |
| `received_by` | BIGINT UNSIGNED (FK) | Yes | Staf kasir yang menerima dan memverifikasi pembayaran (`users.id`). |

---

### 2.6. Tabel `invoices`
Menyimpan data faktur digital PDF otomatis yang diterbitkan untuk setiap pembayaran sah, dilengkapi token verifikasi publik.

| Nama Kolom | Tipe Data | Nullable | Keterangan & Batasan Bisnis |
|:---|:---|:---:|:---|
| `id` | BIGINT UNSIGNED (PK) | No | Auto-increment identifier invoice. |
| `number` | VARCHAR(40) | No | Nomor dokumen resmi unik format `INV-YYYYMM-XXXX` (Unique Key). |
| `token` | VARCHAR(40) | No | Token acak kriptografis unik 40 karakter untuk tautan verifikasi keaslian publik. |
| `reservation_id` | BIGINT UNSIGNED (FK) | No | Referensi ke `reservations.id`. |
| `payment_id` | BIGINT UNSIGNED (FK) | No | Referensi ke transaksi setoran spesifik (`payments.id`). |
| `type` | VARCHAR(20) | No | Tipe invoice: `dp`, `pelunasan`, `full`. |
| `amount` | BIGINT UNSIGNED | No | Nilai nominal pada faktur pembayaran tersebut. |
| `issued_at` | DATETIME | No | Waktu resmi penerbitan invoice PDF. |
| `issued_by` | BIGINT UNSIGNED (FK) | Yes | Staf yang mencetak / menerbitkan invoice (`users.id`). |

---

### 2.7. Tabel `activity_logs`
Merekam seluruh riwayat perubahan status, pembuatan reservasi, transaksi keuangan, dan percobaan *double booking* yang berhasil dicegah.

| Nama Kolom | Tipe Data | Nullable | Keterangan & Batasan Bisnis |
|:---|:---|:---:|:---|
| `id` | BIGINT UNSIGNED (PK) | No | Auto-increment identifier log. |
| `user_id` | BIGINT UNSIGNED (FK) | Yes | Staf yang mengeksekusi aksi. Nullable bila sistem otomatis. |
| `action` | VARCHAR(60) | No | Kategori aksi: `create_reservation`, `record_payment`, `cancel_reservation`, `double_booking_prevented`. Indexed. |
| `subject_type` | VARCHAR(255) | Yes | Nama kelas model yang diubah (contoh: `App\Models\Reservation`). |
| `subject_id` | BIGINT UNSIGNED | Yes | Primary key entitas subjek yang diubah. |
| `description` | TEXT | No | Deskripsi deskriptif peristiwa perubahan untuk pelacakan owner. |
| `properties` | JSON | Yes | Nilai *payload* sebelum (*old*) dan sesudah (*new*) perubahan dalam format JSON. |
| `ip_address` | VARCHAR(45) | Yes | Alamat IP perangkat pengguna (IPv4 / IPv6). |
| `created_at` | TIMESTAMP | Yes | Waktu terjadinya aksi. Indexed. |

---

### 2.8. Tabel `expenses`
Mencatat seluruh beban operasional pengeluaran homestay (tetap & variabel) sesuai struktur buku kas aktual owner.

| Nama Kolom | Tipe Data | Nullable | Keterangan & Batasan Bisnis |
|:---|:---|:---:|:---|
| `id` | BIGINT UNSIGNED (PK) | No | Auto-increment identifier biaya. |
| `type` | VARCHAR(20) | No | Jenis beban: `tetap` (fixed) atau `variabel` (variable). Default: `variabel`. |
| `category` | VARCHAR(30) | No | Klasifikasi biaya: `gaji`, `listrik`, `wifi`, `netflix`, `sampah`, `makanan`, `oprasional`, `barang`, `sewa_kamar`, `lainnya`. Indexed. |
| `name` | VARCHAR(150) | No | Nama item pengeluaran riil (contoh: *Token Listrik K1*, *Gaji Sadam*, *Galon Aqua 5x*). |
| `amount` | BIGINT UNSIGNED | No | Nominal pengeluaran (IDR). |
| `expense_date` | DATE | No | Tanggal pengeluaran kas dicatat. |
| `room_code` | VARCHAR(20) | Yes | Kode kamar terkait (`K1`–`K5`) jika biaya spesifik per unit. `NULL` jika beban umum homestay. |
| `paid_to` | VARCHAR(80) | Yes | Nama penerima pembayaran (staf, toko listrik, tukang). |
| `notes` | TEXT | Yes | Rincian kuitansi pengeluaran. |
| `created_by` | BIGINT UNSIGNED (FK) | Yes | Staf pembuat catatan (`users.id`). |

---

## 3. Strategi Pengindeksan & Logika Pencegahan Bentrok (Conflict Prevention)

### 3.1. Compound Index Rentang Tanggal
Untuk menjamin performa pencarian ketersediaan kamar dan pengecekan bentrok jadwal secara instan (< 10 ms), skema database mengimplementasikan indeks majemuk (*compound index*):
```sql
INDEX reservations_room_id_check_in_check_out_index (`room_id`, `check_in`, `check_out`);
```

### 3.2. Formulasi Logika Deteksi Bentrok Jadwal
Dua reservasi aktif $A$ dan $B$ pada unit kamar yang sama dinyatakan **bentrok / tumpang tindih (*overlap*)** apabila memenuhi kondisi deterministik berikut:

$$\text{check\_in}_A < \text{check\_out}_B \quad \land \quad \text{check\_out}_A > \text{check\_in}_B$$

* **Kasus Check-in Sama dengan Check-out Sebelumnya:** Jika Tamu A keluar tanggal 12 November ($\text{check\_out}_A = 12$) dan Tamu B masuk tanggal 12 November ($\text{check\_in}_B = 12$), maka $12 < 12$ bernilai `False` $\rightarrow$ **Tidak Bentrok (Sah)**.
* **Pencegahan Race Condition:** Pada level aplikasi, pemeriksaan dijalankan di dalam transaksi database dengan klausa pesimistik:
  ```php
  $room = Room::where('id', $roomId)->lockForUpdate()->first();
  ```
  Ini mengunci baris unit kamar sehingga dua admin yang menginput pesanan secara bersamaan tidak akan pernah berhasil membuat *double booking*.

---

*Dokumen ini disusun untuk memenuhi Deliverable Wajib Data Science Capstone Project A26-CS026.*
