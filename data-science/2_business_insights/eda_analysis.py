"""
Skrip Analisis Data Eksploratif (EDA) & Visualisasi Bisnis 33HomeStay
Menggunakan Dataset Sintetis Terkalibrasi Pola Aktual (Januari - November 2026)
Mencakup 6 Unit Kamar Aktif: K1, K2, K3, K4, K5, dan TH1 (Tera House)
Penanggung Jawab:
- Dewa Bagus Pradnyana Cahyadi Putra (Data Science - DS014B6Y0434)
- Dzakwan Muzakki (Data Science - DS014B6Y0494)
Capstone Project: A26-CS026

ATURAN WARNA YANG DIPAKAI (REVISI)
  - Grafik peringkat / perbandingan kategori : SEMUA batang satu warna dasar (BASE),
    dan HANYA SATU batang yang menjadi pesan grafik (umumnya tertinggi) diberi warna sorot (HILITE).
  - Grafik garis / deret waktu : satu warna per variabel (DARK, TEAL), batang beban abu-abu (GRAY),
    warna sorot hanya untuk titik puncak.
  - Grafik komposisi (donat)   : satu rona biru bergradasi (tua = terbesar), tanpa warna acak.
  - Warna yang sama = arti yang sama di semua grafik.
  - Setiap grafik menyebut sumber data (sintetis / aktual) dan menandai bulan parsial.
"""

import os
import textwrap
from decimal import Decimal, ROUND_HALF_UP
import numpy as np
import pandas as pd
import matplotlib.pyplot as plt

CURRENT_DIR = os.path.dirname(os.path.abspath(__file__))
DATA_PATH = os.path.join(CURRENT_DIR, "..", "1_data_cleaning", "synthetic_reservations.csv")
PNL_PATH = os.path.join(CURRENT_DIR, "..", "1_data_cleaning", "owner_monthly_pnl_clean.csv")
CHARTS_DIR = os.path.join(CURRENT_DIR, "charts")
os.makedirs(CHARTS_DIR, exist_ok=True)

# ----------------------------- PALET ------------------------------------
BASE = "#8FB0D3"      # batang biasa
HILITE = "#D1495B"    # satu nilai yang disorot
DARK = "#2F4B6E"      # garis omzet / donat terbesar
MID = "#5E86B5"       # donat tengah
LIGHT = "#B9CCE2"     # donat terkecil
TEAL = "#2A9D8F"      # garis laba bersih
GRAY = "#C9CED6"      # batang beban
TEXT = "#222B36"
MUTED = "#6B7480"
SHOW_SOURCE = True

SRC_SYN = "Sumber: dataset sintetis terkalibrasi pola rekap owner (synthetic_reservations.csv)."
SRC_PNL = "Sumber: rekap bulanan owner (data aktual)."
MONTHS_ID = ["Jan", "Feb", "Mar", "Apr", "Mei", "Jun", "Jul", "Agu", "Sep", "Okt", "Nov", "Des"]
MONTHS_FULL = ["Januari", "Februari", "Maret", "April", "Mei", "Juni", "Juli", "Agustus", "September", "Oktober", "November", "Desember"]

plt.rcParams.update({
    "font.family": "sans-serif",
    "font.size": 10,
    "axes.spines.top": False,
    "axes.spines.right": False,
    "axes.edgecolor": "#9AA3AE",
    "axes.labelcolor": TEXT,
    "xtick.color": TEXT,
    "ytick.color": TEXT,
    "axes.grid": False,
    "grid.color": "#E3E7EC",
    "grid.linewidth": 0.8,
})


def id_num(x, dec=0):
    """Format angka Indonesia: 1.234,5 (pembulatan half-up)."""
    q = Decimal(1).scaleb(-dec)
    d = Decimal(str(round(float(x), 6))).quantize(q, rounding=ROUND_HALF_UP)
    s = f"{d:,.{dec}f}"
    return s.replace(",", "X").replace(".", ",").replace("X", ".")


def hilite(values):
    """Satu warna dasar; hanya nilai tertinggi yang disorot."""
    top = max(values)
    return [HILITE if v == top else BASE for v in values]


def finish(fig, axes, title, subtitle, source, filename, grid_axis=None):
    """Judul + subjudul pesan + catatan sumber, lalu simpan."""
    wrapped = textwrap.fill(title, 80)
    n = wrapped.count("\n") + 1
    top = 0.985
    fig.text(0.01, top, wrapped, ha="left", va="top", fontsize=13, fontweight="bold", color=TEXT)
    sub_y = top - 0.056 * n - 0.004
    sub_lines = 0
    if subtitle:
        sub = textwrap.fill(subtitle, 115)
        sub_lines = sub.count("\n") + 1
        fig.text(0.01, sub_y, sub, ha="left", va="top", fontsize=9.5, color=MUTED)
    if SHOW_SOURCE:
        fig.text(0.01, 0.012, source, ha="left", fontsize=7.8, color=MUTED)
    axes = axes if isinstance(axes, (list, tuple)) else [axes]
    for a in axes:
        if grid_axis:
            a.grid(axis=grid_axis, alpha=0.9)
            a.set_axisbelow(True)
    fig.tight_layout(rect=(0, 0.04, 1, sub_y - 0.045 * max(sub_lines, 1) - 0.02))
    path = os.path.join(CHARTS_DIR, filename)
    fig.savefig(path, dpi=150)
    plt.close(fig)
    return path


def run_eda():
    print("=" * 70)
    print("ANALISIS DATA EKSPLORATIF (EDA) 33HOMESTAY — DATASET SINTETIS LENGKAP")
    print("=" * 70)

    df = pd.read_csv(DATA_PATH)
    df["dt_in"] = pd.to_datetime(df["check_in"])
    df["dt_out"] = pd.to_datetime(df["check_out"])
    last_day = df["dt_in"].max()

    # ----------------------------------------------------
    # GRAFIK 1: Hari Kerja (Senin-Jumat) vs Akhir Pekan (Sabtu-Minggu) -> Q3
    # ----------------------------------------------------
    df["is_weekend"] = df["dt_in"].dt.dayofweek.isin([5, 6])
    all_days = pd.Series(pd.date_range(df["dt_in"].min(), last_day))
    n_wend_days = int(all_days.dt.dayofweek.isin([5, 6]).sum())
    n_wday_days = len(all_days) - n_wend_days
    cnt_wday, cnt_wend = int((~df["is_weekend"]).sum()), int(df["is_weekend"].sum())
    avg_wday, avg_wend = cnt_wday / n_wday_days, cnt_wend / n_wend_days
    ratio = avg_wend / avg_wday

    fig, ax = plt.subplots(figsize=(8.5, 5))
    labels = ["Hari Kerja (Senin-Jumat)", "Akhir Pekan (Sabtu-Minggu)"]
    vals = [avg_wday, avg_wend]
    bars = ax.bar(labels, vals, color=hilite(vals), width=0.5)
    for bar, v, c, d in zip(bars, vals, [cnt_wday, cnt_wend], [n_wday_days, n_wend_days]):
        ax.text(
            bar.get_x() + bar.get_width() / 2,
            v + max(vals) * 0.02,
            f"{id_num(v, 1)} reservasi/hari\n(total {id_num(c)} reservasi dalam {d} hari)",
            ha="center", va="bottom", fontsize=10, fontweight="bold", color=TEXT,
        )
    ax.set_ylim(0, max(vals) * 1.3)
    ax.set_ylabel("Rata-rata reservasi per hari")
    ax.set_xlabel("Berdasarkan tanggal check-in, seluruh 6 unit kamar")
    p1 = finish(
        fig, ax,
        "Pola Pemesanan: Hari Kerja vs Akhir Pekan (Seluruh 6 Unit Kamar)",
        f"Per hari, akhir pekan rata-rata {id_num(ratio, 1)}x lebih ramai, meskipun total reservasinya lebih sedikit karena hanya 2 hari per minggu.",
        SRC_SYN, "01_occupancy_weekend_vs_weekday.png", grid_axis="y",
    )
    print(f"[Grafik 1] Berhasil diperbarui: {p1}")

    # ----------------------------------------------------
    # GRAFIK 2: Pendapatan per Unit & Tipe Kamar (K1-K5 + TH1) -> Q2
    # ----------------------------------------------------
    rev = df.groupby("room_code")["total_price"].sum().sort_values(ascending=True)
    total = rev.sum()
    tipe = df.drop_duplicates("room_code").set_index("room_code")["room_type"]
    y_labels = [f"{c} ({tipe[c]})" for c in rev.index]
    fig, ax = plt.subplots(figsize=(9.5, 5.2))
    bars = ax.barh(y_labels, rev.values / 1e6, color=hilite(rev.values), height=0.62)
    for bar, v in zip(bars, rev.values):
        share = v / total * 100
        ax.text(
            bar.get_width() + max(rev.values) / 1e6 * 0.012,
            bar.get_y() + bar.get_height() / 2,
            f"Rp {id_num(v / 1e6, 2)} Jt ({'<1' if share < 1 else id_num(share, 1)}%)",
            va="center", fontsize=10, fontweight="bold", color=TEXT,
        )
    ax.set_xlim(0, max(rev.values) / 1e6 * 1.3)
    ax.set_xlabel("Pendapatan (Juta IDR)")
    ax.set_ylabel("Unit kamar")
    top = rev.idxmax()
    p2 = finish(
        fig, ax,
        f"Kontribusi Pendapatan per Unit Kamar (Total: Rp {id_num(total / 1e6, 2)} Jt | 6 Unit Aktif)",
        f"{top} memberi pendapatan terbesar. Tiga unit Standard Room AC (K1, K2, K5) menyumbang {id_num(rev[['K1', 'K2', 'K5']].sum() / total * 100, 1)}% total.",
        SRC_SYN, "02_revenue_by_room_type.png", grid_axis="x",
    )
    print(f"[Grafik 2] Berhasil diperbarui: {p2}")

    # ----------------------------------------------------
    # GRAFIK 3: Saluran Pemesanan (WhatsApp, Walk-In, OTA) + rincian OTA -> Q4
    # ----------------------------------------------------
    ch = df["channel"].value_counts()
    ota = df[df["channel"] == "OTA"]["ota_name"].value_counts()
    fig, (a1, a2) = plt.subplots(1, 2, figsize=(11.5, 5.2), gridspec_kw={"width_ratios": [1.15, 1]})
    pie_colors = [DARK, MID, LIGHT][:len(ch)]
    wedges, _ = a1.pie(
        ch.values, startangle=140, colors=pie_colors, counterclock=False,
        wedgeprops=dict(width=0.58, edgecolor="white", linewidth=2),
    )
    for w, name, v in zip(wedges, ch.index, ch.values):
        ang = np.deg2rad((w.theta1 + w.theta2) / 2)
        pct = v / ch.sum() * 100
        xe, ye = np.cos(ang), np.sin(ang)
        xt, yt = 1.22 * xe, 1.22 * ye
        a1.annotate(
            f"{name}\n{id_num(v)} trx ({id_num(pct, 1)}%)",
            xy=(xe, ye), xytext=(xt, yt),
            ha="left" if xt > 0 else "right", va="center",
            fontsize=10, fontweight="bold", color=TEXT,
            arrowprops=dict(arrowstyle="-", color=MUTED, lw=0.8),
        )
    a1.text(0, 0, f"{id_num(len(df))}\ntransaksi", ha="center", va="center", fontsize=11, fontweight="bold", color=TEXT)
    a1.set_xlim(-1.9, 1.9)
    a1.set_title(f"Pangsa Saluran Masuk Reservasi ({id_num(len(df))} Trx)", fontsize=11.5, fontweight="bold", loc="center", pad=8, color=TEXT)
    a1.set_aspect("equal")

    if len(ota) > 0:
        o = ota.sort_values(ascending=False)
        bars = a2.bar(o.index, o.values, color=hilite(o.values), width=0.5)
        for b in bars:
            a2.text(b.get_x() + b.get_width() / 2, b.get_height() + 0.15, f"{int(b.get_height())}", ha="center", va="bottom", fontsize=10.5, fontweight="bold")
        a2.set_title(f"Rincian Platform OTA ({int(o.sum())} Trx)", fontsize=11.5, fontweight="bold", pad=8, color=TEXT)
        a2.set_ylabel("Jumlah transaksi")
        a2.set_xlabel("Platform OTA")
        a2.set_ylim(0, o.max() + 2)

    p3 = finish(
        fig, [a2],
        f"{ch.idxmax()} adalah saluran pemesanan terbanyak ({id_num(ch.max() / ch.sum() * 100, 1)}%); OTA hanya {id_num(ch['OTA'] / ch.sum() * 100, 1)}%",
        "Komposisi saluran pada dataset sintetis adalah asumsi kalibrasi, bukan pengamatan tamu asli.",
        SRC_SYN, "03_booking_channel_distribution.png", grid_axis="y",
    )
    print(f"[Grafik 3] Berhasil diperbarui: {p3}")

    # ----------------------------------------------------
    # GRAFIK 4: Demografi Kota Asal Tamu (Top 8 Kota) -> Q5
    # ----------------------------------------------------
    city = df["guest_city"].value_counts().head(8)
    fig, ax = plt.subplots(figsize=(9.5, 5))
    bars = ax.bar(city.index, city.values, color=hilite(city.values), width=0.6)
    for bar, v in zip(bars, city.values):
        ax.text(
            bar.get_x() + bar.get_width() / 2,
            v + city.max() * 0.015,
            f"{id_num(v)}\n({id_num(v / len(df) * 100, 1)}%)",
            ha="center", va="bottom", fontsize=9.5, fontweight="bold", color=TEXT,
        )
    ax.set_ylim(0, city.max() * 1.2)
    ax.set_ylabel("Jumlah transaksi")
    ax.set_xlabel("Kota asal tamu")
    p4 = finish(
        fig, ax,
        f"Top 8 Demografi Kota Asal Tamu ({id_num(len(df))} Reservasi)",
        f"{city.idxmax()} adalah kota asal terbanyak. Kota asal pada dataset sintetis ditentukan oleh generator, bukan pengamatan tamu asli.",
        SRC_SYN, "04_origin_city_demographics.png", grid_axis="y",
    )
    print(f"[Grafik 4] Berhasil diperbarui: {p4}")

    # ----------------------------------------------------
    # GRAFIK 5: Kinerja Keuangan Bulanan (Omzet, Beban & Laba Bersih) -> Q1
    # ----------------------------------------------------
    if os.path.exists(PNL_PATH):
        pnl = pd.read_csv(PNL_PATH)
        om, bi, la = pnl["omzet"] / 1e6, pnl["total_biaya"] / 1e6, pnl["profit_bersih"] / 1e6
        x = list(range(len(pnl)))
        fig, ax = plt.subplots(figsize=(10.5, 5.5))
        ax.bar(x, bi, color=GRAY, width=0.5, zorder=1, label="Beban Operasional")
        ax.plot(x[:-1], om[:-1], marker="o", color=DARK, linewidth=2.5, zorder=3, label="Omzet Bruto")
        ax.plot(x[:-1], la[:-1], marker="s", color=TEAL, linewidth=2.5, zorder=3, label="Laba Bersih")
        for s_, c, m_ in ((om, DARK, "o"), (la, TEAL, "s")):
            ax.plot(x[-1], s_.iloc[-1], marker=m_, markerfacecolor="white", markeredgecolor=c, markersize=8, markeredgewidth=2, zorder=3)
        pk = int(om[:-1].idxmax())
        ax.plot(pk, om[pk], marker="o", markersize=11, color=HILITE, zorder=4)
        ax.annotate(
            f"Puncak omzet {MONTHS_FULL[pk]}\nRp {id_num(om[pk], 2)} Jt",
            (pk, om[pk]), textcoords="offset points", xytext=(0, 14),
            ha="center", fontsize=9.5, fontweight="bold", color=HILITE,
        )
        ax.annotate(
            f"Laba Rp {id_num(la[pk], 2)} Jt",
            (pk, la[pk]), textcoords="offset points", xytext=(12, -3),
            ha="left", fontsize=8.5, color=TEAL,
        )
        ax.annotate(
            "Nov*: data parsial",
            (x[-1], om.iloc[-1]), textcoords="offset points", xytext=(0, 14),
            ha="center", fontsize=8, color=MUTED,
        )
        ax.set_xticks(x)
        ax.set_xticklabels([MONTHS_ID[i] + ("*" if i == len(pnl) - 1 else "") for i in x])
        ax.set_ylim(0, 48)
        ax.set_ylabel("Juta Rupiah (IDR)")
        ax.set_xlabel("Bulan (2026)")
        ax.legend(frameon=False, loc="upper left", ncol=3)
        p5 = finish(
            fig, ax,
            "Kinerja Keuangan 33HomeStay: Omzet, Biaya & Laba Bersih (Jan-Nov 2026)",
            f"Omzet tertinggi pada {MONTHS_FULL[pk]}. Laba bersih = omzet - beban operasional. *November: data parsial s.d. {last_day.day} November, tidak dibandingkan.",
            SRC_PNL, "05_actual_monthly_pnl_trend.png", grid_axis="y",
        )
        print(f"[Grafik 5] Berhasil diperbarui: {p5}")

    print("\n" + "=" * 70)
    print("RINGKASAN METRIK BISNIS (DATASET SINTETIS 6 UNIT):")
    print(f" - Total Reservasi : {len(df)} baris")
    print(f" - Total Omzet     : Rp {df['total_price'].sum():,}")
    print(f" - Rata-rata/Trx   : Rp {df['total_price'].mean():,.0f}")
    print(f" - Sewa Harian     : {(df['rental_type'] == 'daily').sum()} baris ({(df['rental_type'] == 'daily').mean() * 100:.1f}%)")
    print(f" - Sewa Transit    : {(df['rental_type'] == 'transit').sum()} baris ({(df['rental_type'] == 'transit').mean() * 100:.1f}%)")
    print(f" - Hari Kerja (Sen-Jum): {cnt_wday} reservasi / {n_wday_days} hari = {avg_wday:.2f} per hari")
    print(f" - Akhir Pekan (Sab-Min): {cnt_wend} reservasi / {n_wend_days} hari = {avg_wend:.2f} per hari  (rasio {ratio:.2f}x)")
    print("=" * 70)


if __name__ == "__main__":
    run_eda()
