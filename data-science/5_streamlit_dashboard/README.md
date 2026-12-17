# Dasbor Interaktif Pemantauan Bisnis 33HomeStay (Streamlit)

* **Penanggung Jawab:** Dewa Bagus Pradnyana Cahyadi Putra (Data Science - DS014B6Y0434)
* **Capstone Project:** A26-CS026

## Fitur Utama
1. **Indikator Bisnis (KPI):** Tingkat okupansi, estimasi pendapatan harian & bulanan, serta rasio Lunas vs DP.
2. **5 Grafik EDA Konsisten:** Identik secara tata letak, palet warna, catatan sumber, dan perhitungan dengan `2_business_insights/eda_analysis.py`.
3. **Filter Interaktif:** Periode tanggal *check-in*, tipe kamar, dan kanal pemesanan.
4. **Unggah CSV Baru:** Mendukung `synthetic_reservations.csv` maupun ekspor CSV anonim dari Laravel (`laporan-reservasi-anonim-*.csv`), disertai validasi struktur dan tanggal.

Dataset sintetis tetap menjadi sumber bawaan dan tidak ditimpa oleh unggahan. CSV Laravel dipakai sebagai sumber analisis untuk sesi unggahan tersebut saja; file tidak diimpor kembali ke database Laravel. Ekspor Laravel berformat laporan (header Indonesia, pemisah `;`, tanggal `DD/MM/YYYY`, dan baris total) dinormalisasi saat dibaca.

## Menjalankan Secara Lokal
```powershell
pip install -r data-science/5_streamlit_dashboard/requirements.txt
streamlit run data-science/5_streamlit_dashboard/app.py
```

## Deploy ke Streamlit Community Cloud & Embed di Laravel
1. Pastikan seluruh perubahan sudah di-push ke GitHub (`branch: second`).
2. Buka [share.streamlit.io](https://share.streamlit.io/) dan login menggunakan GitHub.
3. Klik **New app** / **Create app**, lalu isi:
   - **Repository:** `Jackiii-shh/33homestay-laravel`
   - **Branch:** `second`
   - **Main file path:** `data-science/5_streamlit_dashboard/app.py`
4. Klik **Deploy!** dan tunggu proses instalasi `requirements.txt` selesai.
5. URL produksi saat ini adalah `https://33homestay.streamlit.app`. Untuk tampilan yang disematkan, tambahkan `?embed=true` dan atur variabel berikut pada `.env` Laravel:
   ```env
   STREAMLIT_URL=https://33homestay.streamlit.app/?embed=true
   ```
   `embed=true` mengaktifkan mode embed Streamlit; URL tersebut tetap dapat dibuka langsung di browser.
6. Buka menu **Analitik** di dashboard Owner Laravel untuk melihat dasbor Streamlit tersemat langsung. Pastikan `STREAMLIT_URL` tersedia pada environment deployment Laravel juga, bukan hanya `.env` lokal.
