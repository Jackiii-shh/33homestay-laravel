# Kartu model: classifier intent 33HomeStay (percobaan 5)

Versi `intent-percobaan5-86783451d8db`. Semua angka dibaca dari `laporan/` dan `model/`; data sintetis AI, bukan chat pelanggan asli.

## 1. Penggunaan
Menyaring pesan tamu ke lima intent dan menandai pesan yang harus ke admin. Rute: reservasi dan hubungi_admin ke WhatsApp admin, cek_ketersediaan ke database, tanya_info ke RAG, lainnya ditolak sopan; `escalate` true selalu ke admin.
Masukan: teks 1 sampai 600 karakter; selain itu `ok: false`, kode 422. `extracted_entities` selalu null.

## 2. Model
LinearSVC pada TF-IDF kata (1-2) dan karakter char_wb (3-6), C 0,3, bobot kelas seimbang, dilatih dari nol. Kebijakan eskalasi: bias admin 0.8, tau 0.0, tanpa kata kunci, skala 0.9391.
Model produksi dilatih pada 3395 pesan (A, B, C, E, DS, D). **Model produksi tidak punya evaluasi jujur**; estimasi jujur berasal dari model beku tanpa D.

## 3. Hasil uji batch D (809 pesan, 413 skenario; model beku)
| Butir | Hasil | Vonis |
|---|---|---|
| S1 macro-F1 | 0.905 (0.883-0.925) | terpenuhi |
| S2 akurasi rute | 0.827 (0.794-0.857) | tidak terpenuhi |
| S3 akurasi akhir | 0.802 (0.768-0.834) | apa adanya |
| K1 kebocoran admin | 0.016 (batas atas 0.046) | terpenuhi |
| K2 akurasi pada pesan dijawab | 0.967 (0.949-0.983) | terpenuhi |
| K3 dialihkan total | 0.404 | tidak terpenuhi |
| K4 dialihkan tidak perlu | 0.270 | terpenuhi |

Tidak terpenuhi: S2 tidak terpenuhi, K3 tidak terpenuhi. Vonis terhadap target 0,90: S1 terpenuhi, S2 tidak terpenuhi; kriteria yang gagal ditulis gagal.

## 4. Batasan
- batch D berasal dari keluarga sumber yang sama dengan A, B, C (prompt dan topik berbeda), sehingga skor cenderung lebih optimistis daripada chat asli
- satu pesan batch D (gen2_0_ulan_16) berlabel reservasi padahal menurut definisi cek_ketersediaan; tidak dikoreksi (0,12% batch)
- batas cek_ketersediaan dan reservasi pada kalimat "masih bisa booking?" dapat menimbulkan noise label sekitar 1 sampai 2%
- batch E dirancang setelah melihat topik lemah di pengembangan dan memakai daftar topik batch D hanya sebagai daftar pengecualian; kemiripan E terhadap D dilaporkan di Sel 9
- batch E hanya dari dua generator dan komposisi kelasnya tidak seimbang, sehingga prior kelas pengembangan bergeser; hasil dilaporkan juga per sumber
- batch E dilabel dengan definisi final oleh pembuat prompt, sehingga konsistensi labelnya lebih tinggi daripada data lain dan bukan bukti ketepatan definisi
- Pembuka dan penutup menaikkan kebocoran admin pada pengembangan dari 1.9% menjadi 9.5% (uji tekanan).
- Permintaan kontak untuk bagian tertentu tanpa kata admin (misalnya bagian keuangan) masih dapat lolos; pesan luar konteks sering dialihkan ke admin, bukan ditolak.
- Normalisasi tanggal dapat menelan angka sesudah tanggal ("12 desember 2 orang"); dipertahankan agar sama dengan model beku.
- Laravel tidak menyensor "+62 812-3456-7890"; modul menanganinya. Ambang Laravel 0,60 lebih agresif daripada 0,50 (rekomendasi: 0,50 atau lebih rendah).

## 5. Pemantauan
Acuan: model beku pada batch D (809 pesan). Mingguan: PSI margin (waspada 0.1, bahaya 0.25), rentang dialihkan (±10%), proporsi intent, kata asing, panjang pesan. 50 pesan per minggu dilabel manusia; batas atas Clopper-Pearson kebocoran admin dihitung bergulir 4 minggu (waspada bila titik > 3% atau batas atas > 5%). Ambang dipilih sebelum ada data produksi dan ditinjau setelahnya.