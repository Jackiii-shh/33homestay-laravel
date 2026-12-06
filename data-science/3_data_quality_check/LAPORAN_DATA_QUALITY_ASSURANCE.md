# Laporan Pemeriksaan Ketepatan Data (Data Quality Assurance Report)

* **Nama Proyek:** Centralized Reservation System 33HomeStay Anyer
* **Kode Proyek:** A26-CS026
* **Tim Pemeriksa (Data Science):**
  1. **Dewa Bagus Pradnyana Cahyadi Putra (DS014B6Y0434)** — *Lead Data Quality Engineer*
  2. **Dzakwan Muzakki (DS014B6Y0494)** — *Data Science Collaborator*
* **Kategori Deliverable:** Wajib (Pemeriksaan Ketepatan Data / Data Quality Check)
* **Dataset yang Diuji:** `synthetic_reservations.csv` (1.214 baris hasil wrangling dari `synthetic_reservations_raw.csv`, 6 unit kamar aktif termasuk `TH1`)
* **Status Hasil Uji:** **100.0% LOLOS AUDIT (10/10 Uji Lolos)**

---

## 1. Ringkasan Pipeline Data Wrangling (Main Quest)
Untuk menjaga privasi tamu asli sekaligus mendokumentasikan proses *data wrangling* secara nyata dan jujur:
1. **Tahap 1 (`generate_raw_synthetic.py` → `synthetic_reservations_raw.csv`):** Membangkitkan 1.225 baris data mentah kotor (mengandung 11 duplikat persis, format tanggal campur, singkatan kota, kode kamar tidak baku, format nominal teks, serta tumpang tindih jadwal).
2. **Tahap 2 (`wrangle_synthetic_data.py` → `synthetic_reservations.csv`):** Menjalankan deduplikasi (11 duplikat dibuang), standardisasi kamar/kota/telepon/nominal, penjadwalan bebas bentrok (599 jadwal di-reschedule hingga **0 tumpang tindih**), penambahan kolom jam (`check_in_time`, `check_out_time`) serta `weekday_nights`/`weekend_nights`, dan kalibrasi omzet bulanan (**Rp 317.164.000**, selisih Rp 0 terhadap rekap PnL owner).

---

## 2. Matriks Hasil Pemeriksaan Data (`data_quality_check.py`)

| No | Dimensi | Pengujian | Hasil Aktual | Status |
|:---:|:---|:---|:---|:---:|
| 1 | **Completeness** | Tidak ada nilai `NaN` atau placeholder `"-"` | `NaN: 0`, `"-": 0` | **PASS [OK]** |
| 2 | **Uniqueness** | Kode reservasi unik 100% | `0` duplikat | **PASS [OK]** |
| 3 | **Validity** | Format tanggal ISO-8601 (`YYYY-MM-DD`) | 100% valid | **PASS [OK]** |
| 4 | **Validity** | `guest_count` antara `1` s.d. `room_capacity` | 100% valid | **PASS [OK]** |
| 5 | **Consistency** | Kronologi `check_out >= check_in`, `nights`, `rental_type`, `total_price > 0` | 100% konsisten | **PASS [OK]** |
| 6 | **Integrity** | Seluruh kamar terpetakan ke `K1`–`K5` & `TH1`, `0 Unassigned` | 6 unit aktif, `0 Unassigned` | **PASS [OK]** |
| 7 | **Completeness** | Saluran masuk lengkap (`WhatsApp`, `Walk-In`, `OTA`) | `0` label `"Tidak tercatat"` | **PASS [OK]** |
| 8 | **Reconciliation** | Omzet bulanan & total cocok 100% dengan PnL owner | Total Rp 317.164.000, max selisih bulanan Rp 0 | **PASS [OK]** |
| 9 | **Zero-Conflict** | Tidak ada tumpang tindih jadwal kamar (`daily-daily`, `daily-transit`, `transit-transit`) | `0` tumpang tindih di seluruh kamar | **PASS [OK]** |
| 10 | **Schema Completeness** | Kolom `check_in_time`, `check_out_time` (`HH:MM`), `weekday_nights`, `weekend_nights` valid | 100% terisi & konsisten | **PASS [OK]** |
