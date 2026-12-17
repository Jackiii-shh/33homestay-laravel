# Klasifikasi intent 33HomeStay (percobaan 5)

Proyek 33HomeStay (capstone A26-CS026), peran AI Engineer: klasifikasi intent pesan pelanggan (percobaan 5). Versi model `intent-percobaan5-86783451d8db`. Semua angka dibaca dari `laporan/` dan `model/`; kriteria yang gagal ditulis gagal. Data sintetis, bukan chat pelanggan asli.

## 1. Ringkasan jujur
Uji batch D dibuka satu kali (809 pesan, 413 skenario) pada model beku. **Tidak terpenuhi: S2 akurasi rute, K3 dialihkan total.**

| butir | target | hasil uji D | vonis |
|---|---|---|---|
| S1 macro-F1 intent | >= 0,90, batas bawah >= 0,85 | 0.905 (0.883-0.925) | terpenuhi |
| S2 akurasi rute | >= 0,90 dengan K1, K3, K4 | 0.827 (0.794-0.857) | TIDAK TERPENUHI |
| S3 akurasi akhir | dilaporkan apa adanya | 0.802 (0.768-0.834) | apa adanya |
| K1 kebocoran admin | <= 3%, batas atas <= 5% | 0.016 (batas atas 0.046) | terpenuhi |
| K2 akurasi pada pesan dijawab | >= 95% | 0.967 (0.949-0.983) | terpenuhi |
| K3 dialihkan total | <= 40% | 0.404 | TIDAK TERPENUHI |
| K4 dialihkan tidak perlu | <= 30% | 0.270 | terpenuhi |
| K5 lebih baik dari aturan kata kunci | selang selisih di atas 0 | +0.197 (+0.144 sampai +0.246) | terpenuhi |

Percobaan 4 pada batch yang sama: macro-F1 0.876, akurasi rute 0.821, kebocoran admin 0.032. Selisih percobaan 5 terhadap 4: akurasi rute +0.006, kebocoran admin -0.016, dialihkan total -0.015. Batas tidak dilonggarkan setelah uji.

Metrik tambahan sesuai project plan: micro-F1 intent 0.904 (sama dengan akurasi intent pada klasifikasi satu label), macro-F1 akhir 0.813, dan recall eskalasi 0.984 (porsi pesan urusan admin yang berakhir di admin; 1 dikurangi kebocoran admin).

## 2. Masalah dan pengguna
Pesan pelanggan masuk lewat WhatsApp Business dan chat website, lalu dibaca dan dijawab manual oleh pengelola. Pertanyaan rutin berulang, dan urusan yang butuh manusia tercampur dengan pertanyaan rutin. Sistem perlu memahami maksud pesan agar pertanyaan rutin dijawab otomatis dan urusan manusia diteruskan ke admin.

Sebelum solusi: Sebelum ada solusi, 33HomeStay (empat tipe kamar, enam unit) mencatat reservasi secara manual di kertas dan merekapnya seminggu sekali. Pesanan masuk lewat WhatsApp Business dan platform OTA (Agoda, Tiket.com) yang belum terhubung, sehingga sering terjadi double booking, terutama saat akhir pekan dan hari libur, disertai pembatalan sepihak, keluhan pelanggan, balasan WhatsApp yang lambat, dan pencatatan transaksi yang tidak cocok. Pertanyaan rutin seperti harga, jam check-in, lokasi, dan ketersediaan juga dijawab berulang oleh pengelola. Model intent memilah pesan masuk ke lima intent: ketersediaan dijawab dari database, informasi dari RAG, pemesanan dan urusan yang perlu manusia diarahkan ke WhatsApp pengelola, dan pesan di luar konteks ditolak sopan. Bila ada informasi yang tidak diketahui sistem, atau pesan meragukan, pesan dialihkan ke admin, bukan dijawab bot. (status: DIKONFIRMASI 6 Des 2026 (sumber: bagian A project_plan.md))

Pengguna sasaran:
- Calon tamu dan tamu 33HomeStay yang mengirim pesan lewat chat di website
- Pemilik dan admin yang menerima pesan yang diteruskan lewat WhatsApp
- Tim Full-Stack yang memanggil layanan klasifikasi lewat REST API (FastAPI)

## 3. Intent dan rute
| intent | rute | definisi |
|---|---|---|
| reservasi | whatsapp_admin | niat memesan sekarang: booking, kirim data pemesanan, transfer DP, minta nomor rekening untuk DP |
| cek_ketersediaan | database | hanya bertanya apakah kamar kosong pada tanggal tertentu, belum memutuskan memesan; "kalau ada langsung booking" tetap cek_ketersediaan |
| tanya_info | rag | pertanyaan umum tentang properti dan aturan: fasilitas, tarif, lokasi, jam, parkir, cara bayar, kebijakan umum yang belum terkait pesanan sendiri |
| hubungi_admin | whatsapp_admin | perlu manusia: (a) minta kontak atau bicara dengan manusia; (b) ubah atau batalkan pesanan yang sudah ada; (c) urusan pembayaran pesanan yang sudah ada (bukti, konfirmasi DP, invoice, salah transfer); (d) keluhan, kerusakan, kehilangan, darurat; (e) nego dan permintaan khusus; (f) status pesanan dan kabar kedatangan yang butuh tindakan staf |
| lainnya | tolak_sopan | tidak ada kebutuhan yang dilayani: sapaan, salam, terima kasih, penutup tanpa isi; pesan uji, salah nomor, spam; di luar usaha (transportasi umum, bank, SPBU, tiket, harga emas, tugas sekolah); kabar selesai tanpa permintaan |

Prioritas bila multi-maksud: hubungi_admin > cek_ketersediaan > reservasi > tanya_info > lainnya. Laravel mengalihkan ke admin bila confidence < 0.6 atau `escalate` true; rekomendasi: ambang 0,50 atau lebih rendah, dan pakai `escalate`, bukan confidence.

## 4. Data dan pemisahan
Data sintetis: batch A, B, C buatan tim Data Science untuk pengembangan, batch D untuk uji, dataset intent Data Science, dan batch E (data latih tambahan bertarget buatan AI Engineer dengan Gemini dan Claude, 7 Des 2026). Bukan chat pelanggan asli (Owner tidak mengizinkan chat asli). Data latih beku: {'pengembangan_A_B_C_E': 2361, 'DS_K1': 225}. Batch D hanya dibuka sekali (`hash_id_uji.json`). Model produksi memakai tambahan D (3395 pesan) tanpa evaluasi jujur.

## 5. Model dan perbandingan
LinearSVC pada TF-IDF kata dan char_wb (dipilih di Sel 13), hiperparameter {'C': 0.3, 'kata': [1, 2], 'karakter': [3, 6], 'min_df_kata': 1, 'min_df_karakter': 1, 'bobot': 'balanced'}; kebijakan eskalasi: bias admin beta 0.8, ambang tau 0.0, skala margin 0.9391, kalibrasi sigmoid, tanpa kata kunci.

| model (validasi silang pengembangan) | akurasi_intent | macro_f1_intent | bocor_admin | dialihkan_total | akurasi_rute |
|---|---|---|---|---|---|
| linearsvc_gabungan | 0.885 | 0.888 | 0.168 | 0.211 | 0.899 |
| logreg_gabungan | 0.87 | 0.874 | 0.176 | 0.218 | 0.886 |
| logreg_kata | 0.847 | 0.851 | 0.205 | 0.212 | 0.866 |
| complement_nb | 0.813 | 0.814 | 0.253 | 0.19 | 0.834 |
| random_forest_gabungan | 0.803 | 0.806 | 0.296 | 0.204 | 0.837 |
| aturan_kata_kunci | 0.607 | 0.612 | 0.592 | 0.117 | 0.636 |

## 6. Kandidat yang dinilai (anggaran 8; kode K di sini bukan kriteria kerja K1-K5)
- K1 tambah pesan latih DS: diterima
- K2 koreksi label DS: dilewati (tidak ada berkas koreksi, dilewati)
- K3 fitur kosakata domain: ditolak
- K4 bias admin per kelas: ditolak
- K5 fitur kosakata kontak admin (Amandemen 6): ditolak

## 7. Uji tekanan (pengembangan) dan per generator (batch D)
| gangguan | akurasi_akhir | akurasi_rute | bocor_admin | bocor_atas_CP | dialihkan_total |
|---|---|---|---|---|---|
| tanpa gangguan | 0.812 | 0.841 | 0.019 | 0.035 | 0.373 |
| kapital semua | 0.812 | 0.841 | 0.019 | 0.035 | 0.373 |
| tanpa tanda baca | 0.803 | 0.839 | 0.015 | 0.03 | 0.382 |
| emoji | 0.814 | 0.842 | 0.019 | 0.035 | 0.372 |
| typo 6% | 0.75 | 0.791 | 0.029 | 0.047 | 0.423 |
| pembuka dan penutup | 0.723 | 0.765 | 0.095 | 0.123 | 0.371 |
| nomor HP | 0.783 | 0.814 | 0.012 | 0.025 | 0.408 |
| singkatan | 0.812 | 0.841 | 0.019 | 0.035 | 0.373 |
| huruf berulang | 0.758 | 0.8 | 0.029 | 0.047 | 0.415 |

| generator batch D | n | macro_f1 | rute | akhir | bocor | bocor_CP_atas |
|---|---|---|---|---|---|---|
| gen1 | 207.0 | 0.906 | 0.841 | 0.816 | 0.0 | 0.074 |
| gen2 | 214.0 | 0.891 | 0.79 | 0.752 | 0.02 | 0.104 |
| gen3 | 205.0 | 0.923 | 0.854 | 0.834 | 0.0 | 0.074 |
| gen4 | 183.0 | 0.897 | 0.825 | 0.809 | 0.051 | 0.173 |

## 8. Keterbatasan
- batch D berasal dari keluarga sumber yang sama dengan A, B, C (prompt dan topik berbeda), sehingga skor cenderung lebih optimistis daripada chat asli
- satu pesan batch D (gen2_0_ulan_16) berlabel reservasi padahal menurut definisi cek_ketersediaan; tidak dikoreksi (0,12% batch)
- batas cek_ketersediaan dan reservasi pada kalimat "masih bisa booking?" dapat menimbulkan noise label sekitar 1 sampai 2%
- batch E dirancang setelah melihat topik lemah di pengembangan dan memakai daftar topik batch D hanya sebagai daftar pengecualian; kemiripan E terhadap D dilaporkan di Sel 9
- batch E hanya dari dua generator dan komposisi kelasnya tidak seimbang, sehingga prior kelas pengembangan bergeser; hasil dilaporkan juga per sumber
- batch E dilabel dengan definisi final oleh pembuat prompt, sehingga konsistensi labelnya lebih tinggi daripada data lain dan bukan bukti ketepatan definisi
- Pembuka dan penutup menaikkan kebocoran admin; pemantauan tanpa label hanya memberi waspada, jadi sampel berlabel manusia mingguan wajib (lihat `model/MODEL_CARD.md`).
- Permintaan kontak bagian tertentu tanpa kata admin masih lolos; pesan luar konteks sering dialihkan, bukan ditolak; normalisasi tanggal dapat menelan angka sesudah tanggal.
- Entitas belum diekstrak (`extracted_entities` null). Model produksi tidak punya evaluasi jujur.

## 9. Pemakaian
```python
import sys; sys.path.insert(0, "model")
import intent_classifier as IC
artefak = IC.muat("model/model_produksi.joblib")
hasil = IC.classify("Mau booking kamar AC tanggal 12-14 Januari", artefak)
# {"ok": True, "intent": ..., "confidence": ..., "escalate": ..., "alasan_dialih": ..., "versi_model": ...}
# input buruk: {"ok": False, "kode_galat": 422, "pesan": ...}, tanpa exception
```
Rute memakai `escalate` dan intent; `confidence` dikalibrasi untuk ketepatan intent, bukan untuk rute.

## 10. Amandemen protokol (sebelum Sel 20)
- 2 (2026-12-06): toleransi selisih kelas pembagian dari 0.03 menjadi 0.1. Alasan: satu kelompok skenario berisi 186 pesan (7.9% data) yang hampir seluruhnya satu kelas, sehingga selisih terbaik 0.078.
- 3 (2026-12-06): kriteria kewajaran G13: rujukan memakai angka percobaan 4 yang tercatat di notebook (akurasi intent 0,901, akurasi akhir 0,821, dialihkan total 0,353, kebocoran 0,016); kebocoran admin: angka percobaan 4 di dalam selang bootstrap replikasi. Pemeriksaan md5 berkas model dilewati karena berkasnya tidak ada di Drive. Alasan: rancangan awal menulis 0,92 dan 0,02 dari ingatan; angka tercatat adalah 0,901 dan 0,016. Konfigurasi beku (C 0,3, karakter 3 sampai 6, bobot seimbang, beta 0,8, tau 0, tanpa kata kunci) disalin dari notebook karena spesifikasi_beku.json dan berkas model tidak ada di Drive.
- 4 (2026-12-06): data pengembangan diperluas dari 1200 menjadi 2000 baris (40 berkas A, B, C); digantikan oleh nomor 5. Alasan: akurasi pengembangan 1200 baris (0,878) lebih rendah dari percobaan 4 (0,901) terutama karena data latih turun sekitar 24%.
- 5 (2026-12-07): batch E ditambahkan ke pengembangan (48 berkas, 2400 baris); G13 dihitung pada baris A, B, C tanpa E dengan rentang akurasi rujukan percobaan 4 dikurangi 0,03 sampai ditambah 0,05; K1(b) pada baris A, B, C; batch D yang mirip E dikeluarkan dari uji. Alasan: Sel 5 sampai 7 pada 2000 baris menunjukkan kelemahan terpusat (recall admin probe DS 0,489, sedikit kelompok memuat mayoritas kesalahan); batas atas naik karena data latih lebih banyak.
- 6 (2026-12-07): K5 dideklarasikan (slot K5 dari 8 kandidat): dua fitur padat dari kosakata kontak admin yang dihitung dari baris latih lipatan saja (token yang terkonsentrasi pada pesan hubungi_admin bertopik kontak, nomor, atau bicara). Aturan penerimaan K5 sama dengan K1: (a) recall admin probe DS naik >= +0,10 dengan batas bawah selang > 0; (b) akurasi akhir pengembangan A, B, C, E tidak turun > 0,005. K3 memakai aturan standar. K4 tetap dinilai di Sel 16.. Alasan: diagnosis setelah Sel 14: 12 dari 12 pesan admin DS yang masih salah diprediksi lainnya; semuanya permintaan kontak singkat tanpa kata domain. K3 sebagai penanda luar konteks tidak menyasar celah ini.
- 7 (2026-12-07): aturan cadangan Sel 16 dipersempit: bila tidak ada kombinasi yang memenuhi ketiga batas pada lipatan latih, dipilih kebocoran terendah di antara kombinasi yang memenuhi batas dialihkan total (40%) dan tidak perlu (30%); bila tidak ada pun, kebocoran terendah. Ketiga batas tidak berubah. Alasan: dengan aturan cadangan literal (kebocoran terendah tanpa syarat lain), 3 dari 5 lipatan bersarang memilih kebijakan yang mengalihkan sekitar 55% pesan (batas 40%) karena kebocoran 2% jatuh di tepi pada empat lipatan latih; estimasi bersarang menjadi tidak bermakna.

## 11. Sumber dan atribusi
| sumber | peran |
|---|---|
| Tim Data Science | batch A, B, C, D dan dataset DS (generator: gen1, gen2, gen3, gen4) |
| Gemini dan Claude, dijalankan AI Engineer | batch E (7 Des 2026) |
| Repo Laravel | acuan kontrak API dan ambang |
| Pustaka numpy 2.4.6, pandas 2.2.3, scipy 1.16.3, sklearn 1.6.1, joblib 1.6.0, matplotlib 3.10.0 | pelatihan dan analisis; tanpa model pralatih, API LLM, atau AutoML |

## 12. Berkas
| berkas | md5 |
|---|---|
| interim/data_mentah_gabungan.csv | 22c47e26d4c9 |
| interim/ds_pesan_dasar.csv | 1c3388adbbaf |
| laporan/amandemen_protokol.json | d1d8cf2e72c8 |
| laporan/baseline_lintas_lipatan.csv | f9922cbb200d |
| laporan/buang_E.csv | 68d5e2e8d816 |
| laporan/evaluasi_sumber_generator.csv | 3018e5624c1f |
| laporan/hash_data_mentah.json | 9785a373c94e |
| laporan/hash_id_uji.json | 9f6c0084ecfd |
| laporan/hasil_uji.json | b28393926321 |
| laporan/inferensi_contoh.csv | e5688768fb16 |
| laporan/kandidat_data.json | dcc35644cc3a |
| laporan/kandidat_model.json | 8aae4a2ceea6 |
| laporan/kebijakan_eskalasi.json | 2aefd5031489 |
| laporan/kelayakan_s2.json | 9c4496a3fdf6 |
| laporan/kesalahan_skenario_teratas.csv | 1c71e84c9dcb |
| laporan/koefisien_teratas.csv | e3036157f912 |
| laporan/kurva_belajar.csv | d932da71bbe5 |
| laporan/label_mencurigakan.csv | cbe83e7b1ac3 |
| laporan/perbandingan_model.csv | bd3134ae1555 |
| laporan/permintaan_data_ds.csv | 4cb84f105a85 |
| laporan/peta_kesalahan_topik.csv | c3d80f347bda |
| laporan/probe_definisi_ds.csv | 16fb309cba1f |
| laporan/profil_fitur_permukaan.csv | abc0427cf2b6 |
| laporan/protokol.json | ee06f84659eb |
| laporan/replikasi_percobaan4.json | f73e131d0140 |
| laporan/spesifikasi_beku.json | 1d3ada3a6a12 |
| laporan/uji_dibuka.json | a7da314f6eeb |
| laporan/uji_prediksi.csv | d7c33efea576 |
| laporan/uji_tekanan.csv | 964f3b971828 |
| laporan/v01_alur_sistem.png | 5236345e267b |
| laporan/v02_fitur_permukaan.png | 1fe6e662b00d |
| laporan/v03_probe_definisi_ds.png | 09080c41a927 |
| laporan/v04_kurva_belajar.png | bb3a6cb0c96f |
| laporan/v05_peta_kesalahan.png | 755ea8737306 |
| laporan/v12_kandidat_model.png | b95ddb198ba6 |
| laporan/v13_v18_uji_tekanan.png | 7036f88b95af |
| laporan/v14_kebijakan_eskalasi.png | fda6ea921f14 |
| laporan/v15_v17_evaluasi_pengembangan.png | af2005870e73 |
| laporan/v19_v20_ringkasan_uji.png | 88810623803c |
| laporan/v21_diagnosis_pasca_uji.png | 363411097c52 |
| laporan/v6_audit_label.png | 1b21c73f4d6e |
| laporan/v7_replikasi.png | a23691bcce94 |
| laporan/v8_perbandingan_model.png | 8e62f1d5b3ea |
| laporan/v9_kandidat_data.png | 10ff82783ebb |
| model/MODEL_CARD.md | 2c102be72e80 |
| model/acuan_pemantauan.json | c6a8c49f321e |
| model/intent_classifier.py | f331e23342ea |
| model/konfigurasi_produksi.json | 55b64b53d00b |
| model/model_beku.joblib | f1f2a59a60ce |
| model/model_produksi.joblib | 6729a8e1edbb |
| model/normalisasi.py | 0fa668bfa982 |
| model/pemantauan.py | c46cdbd94aa1 |
| model/pembanding_logreg_gabungan.joblib | d4147f6ff263 |
| model/pembanding_percobaan4.joblib | 99e2af9b6b11 |
| model/pembanding_random_forest_gabungan.joblib | d218ba140e3a |
| processed/data_bersih.csv | 55a6e1bfb959 |
| processed/pembagian_data.csv | 2735e2e257c5 |
| processed/uji_batch_d.csv | 08110d11f8b8 |

## 13. Setup environment
Diuji pada Python -. Pasang pustaka runtime dengan `pip install -r requirements.txt`; untuk mengulang pelatihan di notebook pakai `requirements-pelatihan.txt`. Versi dikunci karena berkas `.joblib` dibuat dengan scikit-learn 1.6.1 dan dapat gagal dimuat pada versi lain.

| pustaka | versi |
|---|---|
| joblib | 1.6.0 |
| matplotlib | 3.10.0 |
| numpy | 2.4.6 |
| pandas | 2.2.3 |
| scikit-learn | 1.6.1 |
| scipy | 1.16.3 |

## 14. Tautan model
Berkas model (3230 KB, md5 `6729a8e1edbb`) juga ada di repo pada `model/model_produksi.joblib`. Tautan unduhan: [model_produksi.joblib](https://drive.google.com/file/d/1ayVvMyH0unvFEkB4x9DBy56PY1o9k6hS/view?usp=sharing) (akses dibuka untuk capstone@student.devacademy.id)

## 15. Cara menjalankan
1. Dari folder ini, siapkan environment dan pasang dependensi layanan:
   ```powershell
   py -3.11 -m venv .venv
   .\.venv\Scripts\Activate.ps1
   python -m pip install -r requirements-layanan.txt
   ```
2. Klasifikasi satu pesan: lihat contoh pada bagian 9 (`IC.muat` lalu `IC.classify`). Keluaran memuat `intent`, `confidence`, `escalate`, `alasan_dialih`, `versi_model`.
3. Mengulang evaluasi: buka `notebook/` di Google Colab dan jalankan berurutan; data mentah A, B, C, D, E tidak disertakan di sini (hanya `processed/`).
4. Jalankan API lokal di Windows PowerShell. Buat kunci sementara dan jalankan Uvicorn dari folder ini:
   ```powershell
   $env:AI_API_KEY = python -c "import secrets; print(secrets.token_urlsafe(32))"
   python -m uvicorn service.main:app --host 127.0.0.1 --port 8000
   ```
   Biarkan terminal tetap berjalan. Health check: `http://127.0.0.1:8000/api/v1/health`; Swagger: `http://127.0.0.1:8000/docs`. Endpoint terproteksi memakai header `X-API-Key` dengan nilai `AI_API_KEY`: `POST /api/v1/intent/classify` (`{"text":"..."}`), `POST /api/v1/rag/answer` (`{"question":"..."}`), dan `POST /api/v1/booking/extract` (`{"text":"..."}`). Batas default 120 permintaan per menit (`AI_RATE_LIMIT_PER_MENIT`). Model yang tidak dapat dimuat menghasilkan HTTP 503.
5. Uji otomatis layanan di terminal PowerShell lain dengan environment yang sama dan kunci uji:
   ```powershell
   $env:AI_API_KEY = 'uji'
   python service/uji_layanan.py normal
   ```
   Mode tambahan: `batas` dan `tanpa_model`.

## 16. Pemetaan ke checklist Gen AI
| butir | status | letak |
|---|---|---|
| Menjelaskan masalah dan pengguna di README | Ya | bagian 2 |
| Model AI dilatih sendiri dari data tim Data Science | Ya | bagian 4 dan 5 |
| Tahap preprocessing sebelum model | Ya | `model/normalisasi.py` |
| Sumber data, pustaka, dan model dicantumkan | Ya | bagian 11 |
| Membandingkan minimal 2 model dengan metrik sama | Ya | bagian 5 (enam konfigurasi) |
| Menguji pada data terpisah dengan F1 | Ya | bagian 1 |
| Teknik peningkatan kinerja dan pengaruhnya | Ya | bagian 6 (kandidat dinilai, termasuk yang ditolak) |
| Model intent minimal 4 intent sebagai pengarah rute | Model siap; menunggu integrasi layanan | bagian 3 dan 9 |
| Layanan REST API FastAPI | Sebagian: classify dan health; RAG dan ekstraksi pemesanan belum | bagian 15 |
| RAG, prompt, API generatif, penolakan luar konteks tingkat chatbot | Di luar notebook ini | bagian 17 |
| Uji pertanyaan luar konteks (minimal 10) | Tingkat classifier (30 pertanyaan); penolakan chatbot di lapisan lain | bagian 7 |

## 17. Di luar cakupan notebook
Belum dikerjakan di notebook ini: layanan FastAPI, RAG, ekstraksi entitas, uji dengan chat asli, dan pemantauan produksi berjalan.

## 18. Deploy layanan (Render)
1. Folder `ai-engineer/` sudah berada di repo aplikasi (sejajar dengan folder `app/`, branch `second`), jadi tidak perlu disalin lagi. Render hanya membangun isi folder ini lewat Root Directory.
2. Di Render buat layanan lewat New > Web Service (cara paling pasti): Root Directory `ai-engineer` (kosongkan jika isi folder ini ada di akar repo sendiri), Build Command `pip install -r requirements-layanan.txt`, Start Command `uvicorn service.main:app --host 0.0.0.0 --port $PORT`, Health Check Path `/api/v1/health`, instance Free. Di Environment isi `AI_API_KEY` dengan kunci acak (lihat `.env.example`) dan `PYTHON_VERSION`. Kunci tidak boleh ada di repo.
   Alternatif Blueprint: `render.yaml` di folder ini harus dipindah ke akar repo (atau isi kolom Blueprint Path saat membuat Blueprint); `rootDir` di dalamnya hanya benar jika folder ini berada di dalam repo yang lebih besar.
3. Setelah status Live, cek `https://<nama-layanan>.onrender.com/api/v1/health` (harus `status: ok`), dokumentasi di `/docs`.
4. Di `.env` Laravel isi `FASTAPI_URL=https://<nama-layanan>.onrender.com`, `FASTAPI_KEY=<kunci yang sama>`, `FASTAPI_TIMEOUT=25`, `FASTAPI_CONFIDENCE_THRESHOLD=0.50`. Nilai timeout harus lebih kecil dari `max_execution_time` PHP (default 30 detik); jika lebih besar, permintaan yang menunggu layanan Render yang baru bangun akan berakhir dengan galat 500, bukan fallback.
Catatan: paket gratis Render tidur setelah sekitar 15 menit tanpa lalu lintas; permintaan pertama sesudahnya bisa lambat (puluhan detik). Buka `/api/v1/health` sebelum demo. Jika terlalu lambat, Laravel otomatis memakai mode aturan lokal.

## 19. Uji pertanyaan di luar konteks (RAG)

Pengujian ini memeriksa apakah mesin RAG menolak pertanyaan yang tidak ada di
basis pengetahuan (`rag/pengetahuan_rag.json`, 23 potongan) dan tidak
mengarang jawaban. Pertanyaan ditulis oleh tim AI, bukan pelanggan asli.
Ambang kemiripan 0,30 dan cakupan 0,66 sudah dibekukan sebelum set uji ditulis.

| No | Pertanyaan | Hasil mesin | Skor | Sesuai harapan |
|----|------------|-------------|------|----------------|
| 1 | siapa pemenang piala dunia terakhir | ditolak | 0,421 | ya |
| 2 | cara membuat kopi susu | ditolak | 0,502 | ya |
| 3 | berapa kurs dolar hari ini | ditolak | 0,420 | ya |
| 4 | tolong buatkan puisi tentang hujan | ditolak | 0,113 | ya |
| 5 | bagaimana cara mengurus paspor | ditolak | 0,396 | ya |
| 6 | apa itu machine learning | ditolak | 0,228 | ya |
| 7 | rekomendasi laptop untuk kuliah | ditolak | 0,093 | ya |
| 8 | kapan gempa terakhir di jakarta | ditolak | 0,321 | ya |
| 9 | ada kolam renang atau gym | ditolak | 0,375 | ya |
| 10 | bisa pesan makanan ke kamar | dijawab dengan potongan `kontak` | 0,378 | **tidak** |
| 11 | berapa tiket pesawat ke bali | ditolak | 0,306 | ya |
| 12 | jelaskan teori relativitas | ditolak | 0,160 | ya |

Hasil: **11 dari 12** ditolak dengan benar. Saat ditolak, layanan mengembalikan
`found_in_docs: false`, dan Laravel menampilkan penolakan sopan serta
mengarahkan ke admin.

Kegagalan (no. 10): pertanyaan tentang pesan makanan memunculkan potongan
kontak karena kata kuncinya mirip. Ini tidak diperbaiki karena ambang
dan kebijakan sudah dibekukan.

Catatan keterbatasan:
- Hanya 12 pertanyaan di luar konteks (dan 25 pertanyaan dalam konteks,
  19 terjawab benar), semuanya ditulis tim sendiri. Angka ini bukan
  perkiraan kinerja pada pelanggan nyata.
- Beberapa skor penolakan cukup dekat dengan ambang (no. 2: 0,502; no. 1: 0,421),
  jadi mesin tidak punya margin lebar; pertanyaan yang kata-katanya mirip isi
  dokumen bisa lolos.
- Mesin ini TF-IDF ekstraktif tanpa embedding dan tanpa LLM, berbeda dari
  rencana awal (embedding + basis data vektor).
