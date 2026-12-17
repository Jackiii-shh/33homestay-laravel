# Kontrak API layanan AI 33HomeStay (v1.0)

Dokumen ini menjelaskan kontrak antara **layanan AI (FastAPI)** dan **backend Laravel**. Isinya disusun dari implementasi yang berjalan pada 11 Desember 2026 (`ai-engineer/service/main.py` dan pemanggilan di `ChatbotService.php` serta `WhatsAppExtractorService.php`), dengan contoh respons yang diambil dari layanan itu sendiri. Dokumen ini menggambarkan kontrak **sebagaimana digunakan**.

- Dokumentasi interaktif (Swagger): `https://three3homestay-laravel.onrender.com/docs`
- Basis URL: `https://three3homestay-laravel.onrender.com` (lokal: `http://127.0.0.1:8000`)
- Semua endpoint di bawah `/api/v1`, JSON, UTF-8.

## 1. Aturan umum

| Hal | Ketentuan |
|---|---|
| Autentikasi | Header `X-API-Key` berisi nilai yang sama dengan `AI_API_KEY` layanan (di Laravel: `FASTAPI_KEY`). Pengecualian: `GET /health` tanpa kunci. |
| Panggilan dari | **Hanya backend Laravel.** Frontend/browser tidak memanggil layanan ini, sehingga kunci dan URL tidak terbuka. |
| Batas teks | `text` / `question` berupa string, 1 sampai 600 karakter. Backend memotong dan menyamarkan nomor telepon sebelum mengirim. |
| Batas laju | 120 permintaan per menit per kunci (`AI_RATE_LIMIT_PER_MENIT`). |
| Format galat | Selalu `{"ok": false, "kode_galat": <angka>, "pesan": "<teks>"}` (lihat bagian 4). |
| Keberhasilan | Selalu memuat `"ok": true`, kecuali `GET /health`. |
| Batas waktu sisi Laravel | `FASTAPI_TIMEOUT=25` detik (`/chat/understand`: 6 detik). Gemini di dalam layanan dibatasi 20 detik total (`GEMINI_BATAS_TOTAL`). |

## 2. Endpoint

### 2.1 `POST /api/v1/intent/classify`
Mengklasifikasikan satu pesan tamu ke salah satu intent: `tanya_info`, `cek_ketersediaan`, `reservasi`, `hubungi_admin`, `lainnya`.

Request:
```json
{"text": "Mau booking kamar AC tanggal 12-14 Januari untuk 2 orang"}
```

Response 200:
```json
{
  "ok": true,
  "intent": "reservasi",
  "confidence": 1.0,
  "escalate": false,
  "alasan_dialih": null,
  "margin": 3.4382,
  "skor": {"reservasi": 2.5856, "cek_ketersediaan": -0.8526, "tanya_info": -1.6197, "hubungi_admin": -2.24, "lainnya": -3.1328},
  "peringatan": [],
  "extracted_entities": null,
  "entities": {"check_in": "2027-01-12", "check_out": "2027-01-14", "guests": 2, "room_type": "standard-room-ac"},
  "versi_model": "intent-percobaan5-86783451d8db"
}
```

| Field | Arti |
|---|---|
| `intent` | salah satu dari 5 intent di atas |
| `confidence` | 0 sampai 1 (terkalibrasi) |
| `escalate` | `true` bila pesan harus dialihkan ke admin (urusan admin atau model ragu). **Backend memakai `escalate`, bukan `confidence`, sebagai penentu utama.** |
| `alasan_dialih` | `null`, `"diprediksi hubungi_admin"`, `"bias admin kebijakan"`, atau `"margin rendah"` |
| `peringatan` | daftar teks; nilai yang ada: `banyak_kata_asing`, `keyakinan_di_bawah_ambang_laravel` |
| `entities` | hanya berisi yang disebut jelas di pesan: `check_in`, `check_out` (format `YYYY-MM-DD`), `guests` (angka), `room_type` (`standard-room-ac`, `standard-room-kipas`, `mezanin`, `tera-house`). Tanggal tanpa tahun diisi tahun berikutnya yang paling dekat ke depan. `extracted_entities` adalah nama lama dan selalu `null`. |
| `versi_model` | versi model yang dibekukan |

### 2.2 `POST /api/v1/rag/answer`
Menjawab pertanyaan dari dokumen pengetahuan owner (RAG).

Request (`question` atau `text`, salah satunya wajib; `history` diterima tetapi tidak dipakai):
```json
{"question": "internet nya ada", "history": []}
```

Response 200 (dijawab Gemini):
```json
{
  "ok": true,
  "found_in_docs": true,
  "answer": "Halo Kak 😊 Setiap kamar di 33HomeStay sudah dilengkapi dengan fasilitas WiFi.",
  "skor": 0.395,
  "sumber": ["fasilitas"],
  "alasan": null,
  "answer_source": "gemini",
  "retrieval": "vektor+tfidf",
  "konteks": ["fasilitas", "layanan", "sekitar", "transit"],
  "model": "gemini-3.5-flash-lite",
  "reply": "Halo Kak 😊 Setiap kamar di 33HomeStay sudah dilengkapi dengan fasilitas WiFi."
}
```
Response bila tidak ada di dokumen: `"found_in_docs": false`, `"answer": ""`, `"reply": ""`, `"alasan": "tidak ada di dokumen"`.

| Field | Arti |
|---|---|
| `found_in_docs` | `true` bila ada jawaban dari dokumen owner |
| `answer` / `reply` | teks jawaban (sama); kosong bila tidak ditemukan |
| `answer_source` | `gemini`, `gemini_cadangan`, atau `extractive` (kutipan langsung dari dokumen) |
| `skor` | kecocokan TF-IDF 0 sampai 1 (`>= 0.90` berarti teks owner dikembalikan langsung tanpa Gemini) |
| `sumber`, `konteks` | id potongan dokumen yang dipakai / dikirim ke Gemini |
| `retrieval` | `vektor+tfidf`, `dokumen_penuh`, atau `null` (jalur langsung) |

**Aturan pemakaian di backend untuk intent `lainnya`:** jawaban RAG hanya diterima bila `answer_source` diawali `gemini` atau `skor >= 0.90`. Selain itu pesan ditolak sopan atau diteruskan ke admin.

### 2.3 `POST /api/v1/chat/understand`
Membaca pesan lanjutan (tipe kamar dan tanggal) saat bot sedang menunggu tanggal dari tamu.

Request: `{"text": "20-22 desember", "history": [{"role": "assistant", "content": "..."}], "today": "2026-12-11"}` (`today` opsional, untuk uji; `history` maksimal 6 pesan terakhir tanpa pesan yang sedang dibahas).

Response 200:
```json
{"ok": true, "sumber": "aturan", "menunggu_tanggal": true, "room_type": null,
 "check_in": "2026-12-20", "check_out": "2026-12-22", "guests": null,
 "kurang": [], "pertanyaan_balik": null}
```
`kurang` berisi nama data yang belum ada; `pertanyaan_balik` berisi kalimat untuk menanyakannya.

### 2.4 `POST /api/v1/booking/extract`
Mengekstrak data reservasi dari pesan WhatsApp (untuk mengisi form Reservasi Baru). Tidak menebak: yang tidak disebut diisi `null` dan dicantumkan di `missing_fields`.

Request: `{"text": "Halo kak saya Budi mau pesan kamar AC 2 orang tgl 24-26 des"}` (`raw_message` diterima sebagai alias; `today` opsional).

Response 200:
```json
{"ok": true,
 "data": {"guest_name": null, "guest_city": null, "guest_phone": null,
          "check_in": "2026-12-24", "check_in_time": null, "check_out": "2026-12-26", "check_out_time": null,
          "nights": 2, "room_type": "standard-room-ac", "guest_count": 2, "vehicle": null},
 "missing_fields": ["guest_name", "guest_city", "check_in_time", "vehicle"]}
```

### 2.5 `GET /api/v1/health`
Tanpa kunci. `{"status": "ok", "versi_model": "intent-percobaan5-86783451d8db"}`; `503` bila model belum termuat.

## 3. Alur penggunaan di backend (ChatbotService)

1. `POST /intent/classify`. Bila gagal, backend memakai mode dasar berbasis aturan.
2. `escalate = true`, atau `confidence` di bawah `FASTAPI_CONFIDENCE_THRESHOLD` (0,50), atau intent `reservasi` / `hubungi_admin` -> balasan dengan tombol WhatsApp admin.
3. `cek_ketersediaan` -> tanggal dari `entities` (atau dari `/chat/understand`), **ketersediaan dan harga dibaca dari database**, bukan dari layanan AI.
4. `tanya_info` -> `POST /rag/answer`; bila `found_in_docs=false`, tamu diarahkan ke admin.
5. `lainnya` -> dicoba ke RAG lebih dulu dengan syarat pada bagian 2.2; bila tidak lolos, ditolak sopan.

## 4. Kode galat

| Kode | Arti | Contoh pesan |
|---|---|---|
| 401 | kunci API salah atau tidak ada | `kunci API salah atau tidak ada` |
| 422 | masukan tidak valid | `teks kosong`; `teks wajib berupa string 1 sampai 600 karakter`; `today harus YYYY-MM-DD` |
| 429 | melebihi batas permintaan per menit | `terlalu banyak permintaan, coba lagi sebentar` |
| 503 | layanan atau model belum siap | `model tidak dapat dimuat`; `layanan belum dikonfigurasi (AI_API_KEY)` |

Bila layanan lambat atau mati, backend tidak boleh berhenti: ia memakai mode dasar berbasis aturan atau mengarahkan tamu ke WhatsApp admin. Di dalam layanan, kegagalan Gemini (timeout, kuota, galat server) tidak menghasilkan galat HTTP, melainkan jatuh ke jawaban ekstraktif (`answer_source: extractive`).

## 5. Konfigurasi sisi Laravel

| Variabel | Nilai |
|---|---|
| `FASTAPI_URL` | `https://three3homestay-laravel.onrender.com` (lokal `http://127.0.0.1:8000`) |
| `FASTAPI_KEY` | sama dengan `AI_API_KEY` di layanan (jangan disimpan di repo) |
| `FASTAPI_TIMEOUT` | `25` |
| `FASTAPI_CONFIDENCE_THRESHOLD` | `0.50` |

Layanan di paket gratis Render tidur setelah sekitar 15 menit tanpa lalu lintas dan panggilan pertama bisa lambat (hingga sekitar 50 detik).
