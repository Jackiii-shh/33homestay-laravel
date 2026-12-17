# Data Mentah Intent

Folder ini berisi salinan data mentah yang kami pakai untuk melatih dan menguji klasifikasi intent chatbot 33HomeStay. Semua pesannya sintetis, dibuat dengan model AI, jadi tidak ada chat pelanggan asli dan tidak ada data pribadi. Nomor telepon di dalam pesan hanya nomor contoh, misalnya `081234567890`.

## Asal data

Model yang dipakai: `gen1` Gemini, `gen2` ChatGPT, `gen3` Claude, `gen4` Grok.

| Batch | Folder | Model | Dijalankan oleh |
|---|---|---|---|
| A, B, C (pengembangan) | `txt/`, `out_txt/` | gen1 sampai gen4 | Tim Data Science |
| D (uji terpisah) | `batch_d/` | gen1 sampai gen4 | Tim Data Science |
| E (pengembangan) | `E/` | gen1 dan gen3 | AI Engineer, 7 Des 2026 |

## Jangan ubah isinya

Notebook memeriksa data ini dengan hash (fungsi `md5_12` dan `gabung_hash` di Sel 1), jadi berkasnya tidak dapat diubah, termasuk spasi dan akhir baris.

- Data pengembangan, 48 berkas (24 `txt/spec_*.txt`, 16 `out_txt/out2_*.txt`, 8 `E/*.txt`): `85d5cbb5e94d`
- Batch D, 23 berkas (20 `batchd_*.txt` ditambah `topik_batch_d.json`, `batch_d_bersih.csv`, `batch_d_laporan.csv`): `db3bb65d962c`

Tiga berkas lain ikut disimpan tapi tidak masuk hash: `txt/keterangan.png`, `batch_d/batch_d_dibuang.csv`, `batch_d/sampel_label_ganda.csv`.

## Letaknya di Drive dan di repo

| Drive | Repo |
|---|---|
| `Capstone_asah/resource/txt/` | `data-science/4_ai_dataset_intent/resource/txt/` |
| `Capstone_asah/resource/out_txt/` | `data-science/4_ai_dataset_intent/resource/out_txt/` |
| `Capstone_asah/resource/E/` | `data-science/4_ai_dataset_intent/resource/E/` |
| `Capstone_asah/resource/batch_d/` | `data-science/4_ai_dataset_intent/resource/batch_d/` |
| `Capstone_asah/resource/ds_intent/` | `data-science/4_ai_dataset_intent/intent_dataset_full.csv` (tidak digandakan) |

## Menjalankan ulang notebook

Folder ini hanya arsip. Notebook (`ai-engineer/notebook/klasifikasi_intent_percobaan5.ipynb`) kami jalankan di Google Colab dengan data di Drive. Kalau mau menjalankannya di tempat lain:

1. Salin `txt/`, `out_txt/`, `E/`, dan `batch_d/` ke `<ROOT>/resource/`, lalu atur `CAPSTONE_ROOT` ke `<ROOT>`.
2. Salin `data-science/4_ai_dataset_intent/intent_dataset_full.csv` ke `<ROOT>/resource/ds_intent/` (dipakai Sel 5 dan Sel 14).
3. Notebook juga membaca hasil percobaan 4 dari `<ROOT>/intent` (gerbang G13). Folder itu tidak ada di sini, jadi notebook tidak bisa dijalankan penuh hanya dari repo.

Untuk sekadar memeriksa data tidak berubah, hitung `md5_12` dan `gabung_hash` seperti di Sel 1 dan bandingkan dengan hash di atas. Data bersih hasil olahan notebook ada di `ai-engineer/processed/`.

## Soal akhir baris

Berkas di sini campuran `CRLF` dan `LF`. Supaya Git tidak mengubahnya (dan merusak hash), `.gitattributes` di root repo punya aturan `data-science/4_ai_dataset_intent/resource/** -text`.