# Integrasi WhatsApp Bot 33HomeStay — WAHA + Laravel

Panduan ini menjelaskan fungsi folder `ai-service/wa-bot`, setup WAHA dengan
Docker, serta integrasinya dengan Laravel WhatsApp Inbox dan AI Service.

> **Penting:** WAHA, Laravel, dan AI Service adalah tiga proses yang berbeda.
> WAHA menjaga koneksi WhatsApp dan menyediakan API; Laravel menerima webhook,
> menyimpan percakapan, menjalankan aturan AI Mode, dan mengirim balasan; FastAPI
> (opsional) mengklasifikasikan pesan, mencari jawaban knowledge base, dan
> mengekstrak informasi reservasi.

## 1. Fungsi folder ini

Folder `ai-service/wa-bot/` bukan source code model AI dan bukan aplikasi Laravel.
Folder ini digunakan untuk dokumentasi serta konfigurasi/data lokal WAHA:

| Lokasi | Fungsi |
|---|---|
| `README.md` | Panduan setup Docker dan integrasi WhatsApp |
| `.env` | Konfigurasi lokal WAHA: API key, autentikasi Dashboard/Swagger, dan opsi server |
| `sessions/` | Database dan profil browser session WAHA yang sudah dipasangkan |

File `.env` mengandung kredensial. Folder `sessions/` dapat mengandung data
autentikasi perangkat tertaut WhatsApp. Keduanya diabaikan Git dan **tidak boleh
dihapus atau di-commit**. Menghapus `sessions/` dapat memutus pairing dan
mengharuskan QR dipindai ulang.

Lokasi folder di project:

```text
33homestay-laravel/
└── ai-service/
    └── wa-bot/
        ├── README.md
        ├── .env                 # lokal, rahasia, tidak di Git
        └── sessions/            # data persisten, tidak di Git
```

Folder ini belum menyertakan Docker Compose file. Panduan di bawah memberikan
contoh perintah Docker untuk instalasi baru. Jika menggunakan instalasi yang
sudah terhubung, jangan jalankan langkah inisialisasi atau membuat container
duplikat.

## 2. Alur integrasi WhatsApp bot

```text
HP pelanggan
    |
    | pesan masuk
    v
WhatsApp Business yang tertaut ke WAHA
    |
    v
WAHA Docker :3000
    |
    | event POST + HMAC melalui Cloudflare Tunnel
    v
Laravel POST /webhooks/waha
    |
    +-- validasi signature, session, deduplikasi message ID
    +-- simpan pesan ke database WhatsApp Inbox
    +-- jika AI Mode OFF: berhenti, Pengelola membalas manual
    +-- jika AI Mode ON: panggil FastAPI sesuai intent
            |
            +-- intent classification
            +-- RAG dari knowledge base 33HomeStay
            +-- booking extraction jika relevan
            +-- escalate=true / perlu admin -> jangan jawab otomatis
    |
    v
Laravel WahaApiService -> WAHA sendText -> WhatsApp pelanggan
```

WAHA webhook echo untuk pesan keluar dideduplikasi agar pesan yang dikirim dari
Laravel tidak diproses kembali sebagai pesan masuk. Meta Cloud API tetap
merupakan integrasi terpisah; pesan dari provider Meta tetap melalui jalur Meta
yang sudah ada.

### Pembagian tanggung jawab

| Bagian | Tanggung jawab |
|---|---|
| WAHA Docker | Pairing perangkat, session WhatsApp, API kirim/terima, event webhook |
| Cloudflare Tunnel | Membuat endpoint HTTPS publik agar WAHA dapat mengakses Laravel lokal |
| Laravel | HMAC webhook, Inbox/database, status session, AI Mode, eskalasi dan pengiriman WAHA |
| AI Service FastAPI | Classify, RAG, booking extract; tidak mengirim pesan WhatsApp sendiri |

AI Mode hanya mengatur **balasan otomatis**. Mode tersebut tidak seharusnya
menentukan apakah Pengelola dapat membalas manual. Jika AI gagal, pesan harus
tetap ada di Inbox untuk penanganan Pengelola.

## 3. Status instalasi yang diketahui

Catatan terminal yang ditempel untuk dokumentasi menyebut:

| Pemeriksaan pada catatan tersebut | Hasil yang dicatat |
|---|---|
| Docker CLI | Versi `29.10.2` terlihat |
| Image `devlikeapro/waha:latest` | Berhasil diunduh |
| Perintah `init-waha` | `.env` berhasil dibuat |
| Container bernama `waha` | Dibuat dan saat itu terlihat `Up` |
| Port container | `3000` dipetakan ke host |
| Session `33homestay` | Belum dibuktikan oleh catatan itu |
| QR pairing, webhook, pesan masuk/keluar nyata | Belum dibuktikan oleh catatan itu |

Status di atas adalah **snapshot dari catatan yang ditempel**, bukan pemeriksaan
status Docker saat ini. Container berstatus `Up` hanya membuktikan server Docker
berjalan; itu tidak membuktikan WhatsApp sudah tertaut, webhook berfungsi, atau
pesan benar-benar terkirim.

## 4. Prasyarat

- Windows 10/11 dan Docker Desktop yang sedang berjalan.
- PowerShell.
- Project Laravel di
  `C:\Users\Asus\Downloads\capstone_asah\33homestay-laravel`.
- Port `3000` tersedia untuk API WAHA lokal.
- PHP 8.2 tersedia pada `C:\php82\php.exe`.
- `cloudflared` untuk menerima event WAHA pada Laravel lokal.
- Python 3.11 hanya diperlukan jika AI Service akan dijalankan.
- Ponsel/nomor WhatsApp yang berwenang untuk dihubungkan sebagai perangkat tertaut.

Periksa Docker:

```powershell
docker --version
docker compose version
docker ps
docker ps -a
```

`docker ps` yang kosong berarti tidak ada container yang sedang berjalan;
periksa `docker ps -a` untuk melihat container yang berhenti.

## 5. Setup WAHA baru melalui Docker

Bagian ini hanya untuk instalasi baru. Sebelum membuat container, pastikan
container dengan nama `waha` belum ada dan tidak ada session aktif yang harus
dipertahankan. Untuk instance aktif, lewati ke
[Menjalankan container yang sudah ada](#6-menjalankan-container-yang-sudah-ada).

### 5.1 Periksa nama container dan port

```powershell
docker ps -a --filter "name=^/waha$"
```

Jika container `waha` sudah ada, jangan menjalankan perintah `docker run`
langkah 5.4. Periksa dan jalankan container lama sesuai bagian 6.

### 5.2 Masuk ke folder dan siapkan penyimpanan

Di komputer ini folder project yang dimaksud:

```powershell
cd "$env:USERPROFILE\Downloads\capstone_asah\33homestay-laravel\ai-service\wa-bot"
New-Item -ItemType Directory -Force -Path .\sessions | Out-Null
```

Folder tersebut sudah menyimpan `.env` dan `sessions/` pada lingkungan kerja
saat dokumentasi dibuat. **Jangan jalankan ulang `init-waha` di folder ini**
jika ingin mempertahankan konfigurasi dan pairing yang ada. Untuk instalasi
baru yang benar-benar terpisah, siapkan directory deployment kosong terpisah
dan jalankan langkah berikut dari directory itu.

### 5.3 Unduh image dan buat `.env` untuk instalasi baru saja

Unduh image resmi:

```powershell
docker pull devlikeapro/waha
```

Pada directory deployment yang baru dan kosong, buat `.env` satu kali dengan
initializer resmi:

```powershell
docker run --rm `
  --mount "type=bind,source=$((Get-Location).Path),target=/app/env" `
  devlikeapro/waha init-waha /app/env
```

Perintah ini dapat menampilkan API key dan password di terminal. Jalankan hanya
di terminal lokal yang tidak direkam atau dibagikan. Jangan menyalin nilainya
ke README, GitHub, screenshot, issue, chat, atau log. Pastikan `.env` diabaikan
Git sebelum melanjutkan.

`WAHA_API_KEY` digunakan oleh Laravel untuk mengakses API WAHA. Kredensial
`WAHA_DASHBOARD_USERNAME/PASSWORD` dan `WHATSAPP_SWAGGER_USERNAME/PASSWORD`
digunakan untuk UI; kredensial tersebut bukan API key Laravel.

Image `latest` dapat berubah. Untuk pemakaian stabil/production, pilih tag
versi yang diuji, pin tag tersebut pada perintah berikutnya, dan baca panduan
resmi [Install & Update](https://waha.devlike.pro/docs/how-to/install/).

### 5.4 Buat container pertama kali

Jalankan hanya jika:

- `docker ps -a --filter "name=^/waha$"` tidak menemukan container lama;
- konfigurasi `.env` untuk instalasi baru sudah siap; dan
- direktori `sessions/` dibuat.

Dari folder deployment yang berisi `.env` dan `sessions/`:

```powershell
$sessionPath = (Resolve-Path .\sessions).Path
docker run -d `
  --env-file .env `
  --mount "type=bind,source=$sessionPath,target=/app/.sessions" `
  --restart unless-stopped `
  --publish 127.0.0.1:3000:3000 `
  --name waha `
  devlikeapro/waha
```

Port dibatasi ke loopback host karena Laravel lokal saja yang perlu memanggil
API. Jangan mengekspos port API WAHA ke jaringan publik. Untuk server remote,
gunakan firewall, HTTPS/reverse proxy, autentikasi, dan panduan keamanan WAHA.

| Opsi | Fungsi |
|---|---|
| `-d` | Menjalankan container di background |
| `--env-file .env` | Memuat konfigurasi WAHA secara lokal |
| Mount `sessions` ke `/app/.sessions` | Mempertahankan login/session di host |
| `--restart unless-stopped` | Menjalankan ulang container setelah restart Docker |
| `127.0.0.1:3000:3000` | Membuka API hanya pada host lokal |
| `--name waha` | Memberi nama container |

### 5.5 Verifikasi server

```powershell
docker ps
docker logs --tail 100 waha
```

Untuk mengikuti log tanpa menghentikan container:

```powershell
docker logs -f waha
```

Tekan `Ctrl+C` untuk berhenti melihat log. Jangan membagikan log mentah sebelum
memeriksa bahwa tidak ada data sensitif atau QR di dalamnya.

## 6. Menjalankan container yang sudah ada

Periksa instance:

```powershell
docker ps -a --filter "name=^/waha$"
```

Jika `waha` ada dan berstatus `Exited`, jalankan container yang sama:

```powershell
docker start waha
```

Jangan membuat container duplikat. Lihat status dan log:

```powershell
docker ps
docker logs --tail 100 waha
```

Dashboard lokal: <http://127.0.0.1:3000/dashboard>
Swagger UI WAHA: <http://127.0.0.1:3000/#/chatting>

Gunakan kredensial Dashboard/Swagger lokal; gunakan `WAHA_API_KEY` untuk
otorisasi request API. URL Swagger dan endpoint dapat berbeda menurut image
WAHA yang dipasang; gunakan dokumentasi API dari server yang sedang berjalan
sebagai acuan terakhir.

## 7. Periksa API WAHA tanpa membuka secret

Perintah PowerShell ini membaca API key dari `.env` ke environment process
tanpa mencetak nilainya:

```powershell
cd "$env:USERPROFILE\Downloads\capstone_asah\33homestay-laravel\ai-service\wa-bot"
$line = Get-Content .env |
    Where-Object { $_ -match '^WAHA_API_KEY=' } |
    Select-Object -First 1

if (-not $line) {
    throw 'WAHA_API_KEY tidak ditemukan di .env'
}

$env:WAHA_API_KEY = ($line -replace '^WAHA_API_KEY=', '').Trim().Trim('"')
$headers = @{ 'X-Api-Key' = $env:WAHA_API_KEY }

Invoke-RestMethod `
    -Uri 'http://127.0.0.1:3000/api/server/version' `
    -Headers $headers

Invoke-RestMethod `
    -Uri 'http://127.0.0.1:3000/api/sessions/' `
    -Headers $headers
```

Response version membuktikan API menjawab. Response daftar session digunakan
untuk melihat apakah `33homestay` sudah ada. Jangan mem-post session baru
sebelum memeriksa daftar tersebut.

## 8. Buat/pair session WhatsApp `33homestay`

Laravel menggunakan nama session `33homestay`. Buat atau jalankan hanya satu
session dengan nama tersebut.

**Disarankan untuk project ini:** atur Laravel, tunnel, dan secret webhook
terlebih dahulu; kemudian gunakan menu Pengelola → WhatsApp. Integrasi Laravel
memeriksa session yang ada, memperbarui konfigurasi bila perlu, dan menghindari
pembuatan session duplikat. Jika membuat session lewat Dashboard, pastikan
session bernama tepat `33homestay` dan jangan membuat session kedua dari
halaman Laravel.

Saat status meminta QR:

1. Pastikan session yang dipilih adalah `33homestay`.
2. Tampilkan QR aktif dari Dashboard atau halaman koneksi Laravel.
3. Di ponsel, buka WhatsApp → **Perangkat tertaut** → **Tautkan perangkat**.
4. Scan QR tersebut.
5. Tunggu status server berubah menjadi `WORKING`.

Status umum:

| Status | Arti/tindakan |
|---|---|
| `SCAN_QR_CODE` | Menunggu QR dipindai |
| `STARTING` | Session sedang dimulai; tunggu dan periksa lagi |
| `WORKING` | Session terhubung dan siap digunakan |
| `FAILED` | Periksa response API, detail session, dan log WAHA |

Nama status dapat berbeda antarversi/engine. QR bersifat sensitif—jangan
mengirim atau mempublikasikannya.

## 9. Menghubungkan webhook WAHA ke Laravel

Webhook WAHA perlu alamat HTTPS yang dapat dijangkau container. Untuk Laravel
lokal, Cloudflare Tunnel menyediakan hostname publik sementara.

### 9.1 Jalankan Laravel

Dari root project, di terminal pertama:

```powershell
cd "$env:USERPROFILE\Downloads\capstone_asah\33homestay-laravel"
& 'C:\php82\php.exe' artisan serve --host=127.0.0.1 --port=8080
```

### 9.2 Jalankan Cloudflare Tunnel

Di terminal kedua, jika tunnel belum berjalan:

```powershell
cloudflared tunnel --url http://127.0.0.1:8080
```

Salin hostname HTTPS yang diberikan Cloudflare. Quick Tunnel dapat memberikan
hostname yang berbeda pada proses berikutnya.

### 9.3 Atur `.env` Laravel

Di `.env` root Laravel, nilai harus menggunakan URL dan key WAHA yang sesuai:

```dotenv
WAHA_BASE_URL=http://127.0.0.1:3000
WAHA_API_KEY=<samakan-dengan-WAHA_API_KEY-container>
WAHA_SESSION_NAME=33homestay
WAHA_WEBHOOK_URL=https://<hostname-tunnel-aktif>/webhooks/waha
WAHA_WEBHOOK_SECRET=<secret-HMAC-kuat-dan-terpisah>
```

`WAHA_WEBHOOK_SECRET` adalah secret HMAC, bukan `WAHA_API_KEY`. Jangan
menampilkan salah satunya di log, chat, JavaScript, atau laporan. Terapkan
konfigurasi Laravel:

```powershell
& 'C:\php82\php.exe' artisan optimize:clear
```

Kemudian gunakan halaman Pengelola → WhatsApp untuk menerapkan webhook pada
session yang sudah ada. Jika hostname tunnel berubah, perbarui
`WAHA_WEBHOOK_URL`, bersihkan config cache, lalu terapkan ulang ke session
`33homestay` yang sama. Jangan membuat session baru hanya untuk mengganti URL.

Detail event, signature, dan validasi tersedia di
[`../../docs/waha-webhook.md`](../../docs/waha-webhook.md).

## 10. Menghubungkan AI Service dan alur auto-reply

AI Service opsional. Untuk menjalankannya, ikuti
[`../../ai-engineer/README.md`](../../ai-engineer/README.md). Variabel Laravel:

```dotenv
FASTAPI_URL=http://127.0.0.1:8000
FASTAPI_KEY=<samakan-dengan-AI_API_KEY-service>
FASTAPI_TIMEOUT=15
```

`FASTAPI_KEY` berbeda dari `WAHA_API_KEY` dan `WAHA_WEBHOOK_SECRET`.

Urutan kerja saat AI Mode ON:

1. WAHA meneruskan event pesan pelanggan ke `POST /webhooks/waha`.
2. Laravel memvalidasi HMAC, session, dan message ID; event duplikat tidak
   disimpan atau dijawab dua kali.
3. Laravel menyimpan pesan di tabel Inbox yang sudah ada.
4. Laravel memeriksa AI Mode global dan mode percakapan.
5. Laravel memanggil FastAPI untuk klasifikasi intent.
6. Untuk pertanyaan informasi yang layak, Laravel memakai RAG dari knowledge
   base; ekstraksi booking dipakai saat relevan.
7. Jika `escalate=true`, informasi tidak ditemukan, atau AI gagal, pesan
   diteruskan ke Pengelola dan tidak dibuatkan jawaban palsu.
8. Jika jawaban aman tersedia, Laravel mengirimnya melalui WahaApiService yang
   sama dengan jalur balasan manual.
9. Hasil pengiriman dan message ID disimpan di Inbox; webhook echo dideduplikasi.

Saat AI Mode OFF, Laravel tetap menyimpan pesan masuk, tetapi tidak meminta
balasan otomatis. Pengelola tetap dapat membalas manual. AI tidak mengontrol
koneksi WhatsApp dan kegagalan FastAPI seharusnya tidak memutus session WAHA.

## 11. Menjalankan seluruh layanan

Jalankan setiap proses di terminal tersendiri:

| Terminal | Komponen | Perintah/keterangan |
|---|---|---|
| 1 | WAHA Docker | `docker start waha` jika container lama berhenti; jangan buat duplikat |
| 2 | Laravel | `& 'C:\php82\php.exe' artisan serve --host=127.0.0.1 --port=8080` |
| 3 | Cloudflare Tunnel | `cloudflared tunnel --url http://127.0.0.1:8080` |
| 4 | FastAPI AI | Jalankan Uvicorn dari `ai-engineer` bila fitur AI akan digunakan |

Sebelum demo, cek:

1. Docker container `waha` berstatus `Up`.
2. API WAHA merespons dengan autentikasi yang benar.
3. Session `33homestay` `WORKING`.
4. Laravel status WhatsApp tidak menunjukkan error konfigurasi webhook.
5. Cloudflare Tunnel aktif dan URL yang terpasang masih sama.
6. FastAPI health dan key cocok jika AI Mode akan diaktifkan.
7. AI Mode tetap OFF untuk pengujian manual awal, lalu aktifkan hanya saat siap.

## 12. Pengujian

### Tes otomatis dengan HTTP mock

Dari root Laravel:

```powershell
& 'C:\php82\php.exe' artisan test `
    tests/Feature/WahaWebhookTest.php `
    tests/Feature/WhatsAppInboxActionsTest.php
```

Tes tersebut memeriksa alur webhook, deduplikasi, validasi, payload, chat ID,
AI Mode, serta response kirim WAHA menggunakan HTTP mock. Tes mock **tidak**
membuktikan pesan sampai ke ponsel.

### Tes runtime tanpa mengirim pesan

Gunakan API `GET /api/server/version` dan `GET /api/sessions/` pada bagian 7,
lalu periksa status session di halaman Laravel. Request tersebut hanya membaca
status server/session.

### Uji pesan nyata

Jangan kirim pesan ke pelanggan untuk smoke test. Minta izin eksplisit sebelum
mengirim pesan nyata; gunakan nomor uji yang dikendalikan sendiri. Setelah
request:

- periksa status pesan dan message ID di Inbox;
- periksa log/response WAHA tanpa membocorkan API key;
- pastikan pesan benar-benar diterima di ponsel tujuan;
- jangan retry bila hasil request belum pasti.

`HTTP 200` atau message ID dari WAHA hanya menunjukkan request diterima API,
bukan bukti perangkat penerima sudah menerima pesan.

## 13. Menjalankan ulang dan menghentikan

Jalankan kembali container yang sudah ada:

```powershell
docker start waha
docker ps -a --filter "name=^/waha$"
```

Hentikan tanpa menghapus data:

```powershell
docker stop waha
```

Hentikan tampilan log dengan `Ctrl+C`; ini tidak menghentikan container.

Jangan gunakan `docker rm -f waha`, `docker compose down -v`, atau menghapus
folder `sessions/` sebagai troubleshooting rutin. Perintah tersebut berisiko
menghilangkan container/config/state dan dapat memaksa pairing ulang.

## 14. Troubleshooting

| Gejala | Pemeriksaan |
|---|---|
| `docker` tidak dikenali | Jalankan Docker Desktop, pastikan Docker CLI terpasang, lalu buka ulang PowerShell |
| `docker ps` kosong | Lihat `docker ps -a`; container mungkin berhenti, bukan hilang |
| Container name `waha` sudah digunakan | Jalankan `docker start waha`; jangan membuat container bernama sama |
| Container `Exited` | Periksa `docker logs --tail 100 waha` sebelum tindakan lain |
| Dashboard tidak terbuka | Pastikan container hidup, port 3000 dipetakan, dan UI/API aktif di image |
| HTTP 401 dari WAHA | Cocokkan `WAHA_API_KEY` dan header `X-Api-Key`; jangan menonaktifkan auth |
| Session meminta QR | Pastikan session `33homestay` yang benar; scan QR aktif melalui Perangkat Tertaut |
| Container `Up`, tetapi session tidak `WORKING` | Status container bukan status WhatsApp; periksa endpoint session dan proses pairing |
| Webhook tidak sampai ke Laravel | Periksa tunnel, hostname aktif, URL berakhiran `/webhooks/waha`, outbound internet Docker, dan log Laravel |
| Webhook HTTP 401 | Periksa signature HMAC dan secret; jangan mematikan validasi |
| Cloudflare 502 | Pastikan Laravel listen di port 8080 dan tunnel menuju `127.0.0.1:8080` |
| HTTP 405 saat membuka webhook via browser | Wajar bila route hanya menerima POST; jangan menyimpulkan webhook gagal hanya dari GET |
| Laravel `429` | Jangan klik berulang/retry cepat; tunggu limiter pulih dan periksa middleware/route |
| `No LID for user` saat mengirim | Gunakan chat ID asli dari event masuk; jangan mengubah `@lid` ke `@c.us` secara paksa |
| Status pesan ambigu/gagal | Jangan retry otomatis sebelum memastikan request sebelumnya gagal, agar tidak mengirim duplikat |
| AI Disconnected | Cek FastAPI health, `FASTAPI_URL`, kecocokan key, dan config cache Laravel |

## 15. Keamanan dan pemulihan

- `.env` lokal dan seluruh isi `sessions/` harus tetap di luar Git.
- Jangan menaruh API key, password Dashboard/Swagger, HMAC secret, QR, token,
  atau isi chat pelanggan di dokumentasi/log/screenshot.
- Batasi API WAHA ke localhost untuk pengembangan lokal; jangan membuka port
  3000 secara publik.
- Gunakan HTTPS untuk webhook. Jangan menghilangkan HMAC saat mengatasi 401.
- Backup `sessions/` secara aman sebelum upgrade container; backup tersebut
  tetap mengandung data autentikasi yang sensitif.
- Catatan instalasi yang ditempel menyebut kredensial pernah muncul di
  terminal/chat yang dibagikan. Perlakukan kredensial lama sebagai berpotensi
  terekspos: rotasi API key dan password Dashboard/Swagger sebelum penggunaan
  nomor WhatsApp sebenarnya, kemudian samakan API key baru pada konfigurasi
  Laravel. Jangan mencetak nilai lama atau baru.
- Setelah rotasi environment WAHA, container mungkin perlu dibuat ulang agar
  mengambil variabel baru. Lakukan hanya setelah backup, pertahankan
  `sessions/`, dan pastikan dampaknya pada session diketahui; jangan melakukan
  logout atau membuat pairing baru secara tidak sengaja.

## 16. Checklist integrasi

- [ ] Docker Desktop aktif dan hanya satu instance WAHA yang memakai port 3000.
- [ ] `.env` tersedia secara lokal, rahasia, dan tidak masuk Git.
- [ ] Container WAHA berjalan dan API merespons dengan key yang benar.
- [ ] Session `33homestay` ada dan berstatus `WORKING`.
- [ ] Laravel memakai URL, API key, dan session name yang sama.
- [ ] Tunnel HTTPS aktif dan `WAHA_WEBHOOK_URL` berakhir `/webhooks/waha`.
- [ ] Secret HMAC disetel dan event webhook tervalidasi.
- [ ] Pesan masuk tersimpan satu kali dan tampil di Inbox.
- [ ] AI Mode OFF tidak memicu auto-reply; balasan manual tetap dapat digunakan.
- [ ] AI Mode hanya diuji setelah FastAPI Connected dan jalur manual dinyatakan aman.
- [ ] Tes pesan nyata dilakukan hanya dengan izin, lalu dikonfirmasi diterima ponsel.

## 17. Referensi

- [WAHA Quick Start resmi](https://waha.devlike.pro/docs/overview/quick-start/)
- [WAHA Install & Update](https://waha.devlike.pro/docs/how-to/install/)
- [WAHA Configuration](https://waha.devlike.pro/docs/how-to/config/)
- [WAHA Dashboard](https://waha.devlike.pro/docs/how-to/dashboard/)
- [WAHA Security](https://waha.devlike.pro/docs/how-to/security/)
- Swagger lokal: <http://127.0.0.1:3000/#/chatting>
- [Webhook WAHA pada project](../../docs/waha-webhook.md)
- [AI Engineer/FastAPI](../../ai-engineer/README.md)
