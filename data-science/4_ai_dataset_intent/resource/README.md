# Arsip Data Mentah Intent (`resource/`)

Folder ini berisi arsip data mentah **sintetis** yang dipakai untuk melatih dan menguji model klasifikasi intent chatbot 33HomeStay (capstone A26-CS026).

## Privasi dan Sifat Data

Semua pesan di folder ini sintetis: tidak ada chat pelanggan asli dan tidak ada data pribadi nyata. Nomor telepon yang muncul di dalam pesan adalah nomor contoh (misalnya `081234567890`).

## Asal Data

| Batch | Folder | Model Generator | Pelaksana |
|---|---|---|---|
| Batch A, B, C (pengembangan) | `txt/`, `out_txt/` | Empat model AI: `gen1` (Gemini), `gen2` (ChatGPT), `gen3` (Claude), `gen4` (Grok) | Tim Data Science |
| Batch D (uji terpisah) | `batch_d/` | Empat model AI: `gen1` (Gemini), `gen2` (ChatGPT), `gen3` (Claude), `gen4` (Grok) | Tim Data Science |
| Batch E (pengembangan) | `E/` | Gemini (`gen1`) dan Claude (`gen3`) | AI Engineer, 7 Des 2026 |

## Hash Kunci (Jangan Ubah Berkas)

Berkas data mentah di folder ini **tidak boleh diubah**, termasuk spasi dan akhir baris. Keutuhannya diperiksa dengan fungsi `md5_12` dan `gabung_hash` di Sel 1 notebook pelatihan:

- **Data pengembangan (48 berkas: 24 `txt/spec_*.txt`, 16 `out_txt/out2_*.txt`, 8 `E/*.txt`):** `85d5cbb5e94d`
- **Batch D (20 `batchd_*.txt` + `topik_batch_d.json`, `batch_d_bersih.csv`, `batch_d_laporan.csv`):** `db3bb65d962c`

Tiga berkas ikut diarsipkan tetapi tidak termasuk dalam kedua hash di atas: `txt/keterangan.png`, `batch_d/batch_d_dibuang.csv`, dan `batch_d/sampel_label_ganda.csv`.

## Pemetaan Drive ke Repositori

| Jalur di Google Drive | Jalur di Repositori |
|---|---|
| `Capstone_asah/resource/txt/` | `data-science/4_ai_dataset_intent/resource/txt/` |
| `Capstone_asah/resource/out_txt/` | `data-science/4_ai_dataset_intent/resource/out_txt/` |
| `Capstone_asah/resource/E/` | `data-science/4_ai_dataset_intent/resource/E/` |
| `Capstone_asah/resource/batch_d/` | `data-science/4_ai_dataset_intent/resource/batch_d/` |
| `Capstone_asah/resource/ds_intent/` | `data-science/4_ai_dataset_intent/intent_dataset_full.csv` *(tidak digandakan)* |

## Cara Memakai Arsip Ini

Arsip ini adalah bukti asal dan keutuhan data, bukan paket untuk menjalankan ulang seluruh notebook. Notebook (`ai-engineer/notebook/klasifikasi_intent_percobaan5.ipynb`) dijalankan di Google Colab dengan data di Google Drive. Untuk menjalankannya di tempat lain:

1. Salin keempat folder (`txt/`, `out_txt/`, `E/`, `batch_d/`) ke `<ROOT>/resource/`, lalu atur variabel lingkungan `CAPSTONE_ROOT` ke `<ROOT>`.
2. Salin `data-science/4_ai_dataset_intent/intent_dataset_full.csv` ke `<ROOT>/resource/ds_intent/` (dipakai Sel 5 dan Sel 14).
3. Notebook juga membaca hasil percobaan 4 dari `<ROOT>/intent` (gerbang G13). Folder itu tidak ada di arsip ini, sehingga notebook tidak bisa dijalankan penuh hanya dari repositori.

Keutuhan data bisa diperiksa tanpa menjalankan notebook: hitung `md5_12` dan `gabung_hash` sesuai Sel 1, lalu bandingkan dengan hash di atas.

Data bersih hasil pemrosesan notebook ada di `ai-engineer/processed/`.

## Catatan Akhir Baris (`CRLF`/`LF`)

Berkas data mentah memakai akhir baris campuran `CRLF` dan `LF`. Agar Git tidak menormalisasinya (yang mengubah byte dan merusak hash di atas), `.gitattributes` di root repositori memuat aturan `data-science/4_ai_dataset_intent/resource/** -text`.