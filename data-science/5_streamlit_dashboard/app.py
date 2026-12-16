"""
Dasbor Interaktif Pemantauan Bisnis 33HomeStay (Streamlit)
Penanggung Jawab: Dewa Bagus Pradnyana Cahyadi Putra (Data Science - DS014B6Y0434)
Capstone Project: A26-CS026

Fitur (sesuai Project Plan & Rencana Pengujian):
1. Menampilkan 5 grafik EDA yang konsisten dan identik secara visual/angka dengan eda_analysis.py.
2. Indikator bisnis utama: tingkat okupansi, estimasi pendapatan harian/bulanan, dan rasio DP/Lunas.
3. Filter interaktif: rentang periode, tipe kamar, dan kanal pemesanan.
4. Unggah CSV baru (mendukung synthetic_reservations.csv maupun ekspor anonim Laravel)
   dengan validasi ketat dan penolakan pesan jelas untuk CSV yang tidak valid.
"""

from decimal import Decimal, ROUND_HALF_UP
import os
import textwrap
import matplotlib.pyplot as plt
import numpy as np
import pandas as pd
import streamlit as st

# ----------------------------- KONFIGURASI HALAMAN -----------------------------
st.set_page_config(
    page_title="Dasbor Analitik 33HomeStay",
    page_icon="🏠",
    layout="wide",
    initial_sidebar_state="expanded",
)

CURRENT_DIR = os.path.dirname(os.path.abspath(__file__))
DEFAULT_DATA_PATH = os.path.normpath(
    os.path.join(CURRENT_DIR, "..", "1_data_cleaning", "synthetic_reservations.csv")
)
DEFAULT_PNL_PATH = os.path.normpath(
    os.path.join(CURRENT_DIR, "..", "1_data_cleaning", "owner_monthly_pnl_clean.csv")
)

# ----------------------------- PALET & GAYA EDA -----------------------------
BASE = "#8FB0D3"      # batang biasa
HILITE = "#D1495B"    # satu nilai yang disorot
DARK = "#2F4B6E"      # garis omzet / donat terbesar
MID = "#5E86B5"       # donat tengah
LIGHT = "#B9CCE2"     # donat terkecil
TEAL = "#2A9D8F"      # garis laba bersih
GRAY = "#C9CED6"      # batang beban
TEXT = "#222B36"
MUTED = "#6B7480"

SRC_SYN = "Sumber: dataset sintetis terkalibrasi pola rekap owner (synthetic_reservations.csv)."
SRC_UPLOAD = "Sumber: data CSV unggahan pengguna (reservasi teranonimkan)."
SRC_PNL = "Sumber: rekap bulanan owner (data aktual)."
UPLOAD_COLUMN_ALIASES = {
    "no": "row_number",
    "kode reservasi": "reservation_code",
    "id tamu (anonim)": "guest_id",
    "asal kota": "guest_city",
    "jml tamu": "guest_count",
    "unit kamar": "room_code",
    "tipe kamar": "room_type",
    "tgl check-in": "check_in",
    "jam check-in": "check_in_time",
    "tgl check-out": "check_out",
    "durasi (malam)": "nights",
    "tipe sewa": "rental_type",
    "status reservasi": "status",
    "kanal pemesanan": "channel",
    "status pembayaran": "payment_status",
    "tarif dasar (rp)": "price_per_night",
    "total tagihan (rp)": "total_price",
    "sudah dibayar (rp)": "paid_amount",
    "sisa tagihan (rp)": "balance",
}
MONTHS_ID = ["Jan", "Feb", "Mar", "Apr", "Mei", "Jun", "Jul", "Agu", "Sep", "Okt", "Nov", "Des"]
MONTHS_FULL = [
    "Januari", "Februari", "Maret", "April", "Mei", "Juni",
    "Juli", "Agustus", "September", "Oktober", "November", "Desember",
]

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
    vals = list(values)
    if not vals:
        return []
    top = max(vals)
    return [HILITE if v == top else BASE for v in vals]


def style_figure(fig, axes, title, subtitle, source, grid_axis=None):
    """Menerapkan tata letak judul, subjudul, grid, dan catatan sumber identik dengan eda_analysis.py."""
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
    fig.text(0.01, 0.012, source, ha="left", fontsize=7.8, color=MUTED)
    axes = axes if isinstance(axes, (list, tuple)) else [axes]
    for a in axes:
        if grid_axis:
            a.grid(axis=grid_axis, alpha=0.9)
            a.set_axisbelow(True)
    fig.tight_layout(rect=(0, 0.04, 1, sub_y - 0.045 * max(sub_lines, 1) - 0.02))
    return fig


def validate_and_normalize_df(raw_df: pd.DataFrame) -> tuple[pd.DataFrame | None, str | None]:
    """Memvalidasi struktur CSV unggahan dan menormalisasi format kolom (sintetis maupun ekspor Laravel)."""
    if raw_df is None or raw_df.empty:
        return None, "CSV tidak valid: berkas kosong dan tidak memiliki baris data."

    df = raw_df.copy()
    normalized_columns = []
    for column in df.columns:
        clean_column = str(column).replace("\ufeff", "").strip()
        normalized_columns.append(UPLOAD_COLUMN_ALIASES.get(clean_column.casefold(), clean_column))
    df.columns = normalized_columns

    if not df.columns.is_unique:
        return None, "CSV tidak valid: terdapat nama kolom duplikat setelah normalisasi."

    total_marker = df.astype("string").apply(
        lambda column: column.str.strip().str.casefold().isin({"total", "total keseluruhan"})
    ).any(axis=1)
    if "reservation_code" in df.columns:
        no_reservation_code = (
            df["reservation_code"].isna()
            | df["reservation_code"].astype("string").str.strip().eq("")
        )
        total_marker &= no_reservation_code
    df = df.loc[~total_marker].copy()

    if df.empty:
        return None, "CSV tidak valid: tidak ditemukan baris reservasi setelah baris ringkasan diabaikan."

    required_cols = {"check_in", "check_out", "total_price", "room_type", "channel"}
    missing = sorted(required_cols - set(df.columns))
    if missing:
        return None, (
            "CSV tidak valid: kolom wajib berikut tidak ditemukan: "
            f"{', '.join(missing)}. Gunakan format dataset reservasi 33HomeStay."
        )

    dt_in = pd.to_datetime(df["check_in"], errors="coerce", format="%Y-%m-%d")
    dt_in = dt_in.fillna(pd.to_datetime(df["check_in"], errors="coerce", format="%d/%m/%Y"))
    dt_out = pd.to_datetime(df["check_out"], errors="coerce", format="%Y-%m-%d")
    dt_out = dt_out.fillna(pd.to_datetime(df["check_out"], errors="coerce", format="%d/%m/%Y"))
    if dt_in.isna().any() or dt_out.isna().any():
        bad_rows = int((dt_in.isna() | dt_out.isna()).sum())
        return None, (
            f"CSV tidak valid: ditemukan {bad_rows} baris dengan format tanggal "
            "`check_in` atau `check_out` yang tidak dapat dibaca (gunakan YYYY-MM-DD atau DD/MM/YYYY)."
        )

    df["dt_in"] = dt_in
    df["dt_out"] = dt_out

    if (df["dt_out"] < df["dt_in"]).any():
        bad_chrono = int((df["dt_out"] < df["dt_in"]).sum())
        return None, (
            f"CSV tidak valid: terdapat {bad_chrono} baris dengan `check_out` lebih awal daripada `check_in`."
        )

    df["total_price"] = pd.to_numeric(df["total_price"], errors="coerce")
    if df["total_price"].isna().any() or (df["total_price"] < 0).any():
        return None, "CSV tidak valid: kolom `total_price` harus berupa angka bernilai >= 0."

    if "room_code" not in df.columns:
        df["room_code"] = df["room_type"]
    df["room_code"] = df["room_code"].fillna("-").astype(str).str.strip()
    df["room_type"] = df["room_type"].fillna("Tidak diketahui").astype(str).str.strip()

    if "guest_city" not in df.columns:
        df["guest_city"] = "Tidak tercatat"
    df["guest_city"] = df["guest_city"].fillna("Tidak tercatat").astype(str).str.strip()

    if "nights" not in df.columns:
        df["nights"] = (df["dt_out"] - df["dt_in"]).dt.days
    else:
        df["nights"] = pd.to_numeric(df["nights"], errors="coerce").fillna(
            (df["dt_out"] - df["dt_in"]).dt.days
        ).astype(int)

    if "rental_type" not in df.columns:
        df["rental_type"] = np.where(df["nights"] == 0, "transit", "daily")
    else:
        df["rental_type"] = (
            df["rental_type"].astype(str).str.strip().str.lower()
            .replace({"harian": "daily", "transit (day-use)": "transit", "day-use": "transit"})
        )

    # Normalisasi channel & ota_name (mendukung format sintetis & ekspor Laravel)
    raw_ch = df["channel"].fillna("Tidak tercatat").astype(str).str.strip()
    ch_lower = raw_ch.str.lower()
    ota_map = {
        "agoda": "Agoda",
        "agoda (ota)": "Agoda",
        "traveloka": "Traveloka",
        "traveloka (ota)": "Traveloka",
        "tiketcom": "Tiket.com",
        "tiket.com": "Tiket.com",
        "tiket.com (ota)": "Tiket.com",
    }

    norm_channels = []
    norm_ota_names = []
    existing_ota = df["ota_name"].astype(str).tolist() if "ota_name" in df.columns else [None] * len(df)
    for c_orig, c_low, o_ex in zip(raw_ch, ch_lower, existing_ota):
        if c_low in ota_map:
            norm_channels.append("OTA")
            norm_ota_names.append(ota_map[c_low])
        elif c_low == "ota":
            norm_channels.append("OTA")
            norm_ota_names.append(o_ex if o_ex and o_ex not in ("nan", "None", "Non-OTA") else "Lainnya")
        elif c_low in ("whatsapp", "whatsapp business"):
            norm_channels.append("WhatsApp")
            norm_ota_names.append("Non-OTA")
        elif c_low in ("walk_in", "walk-in"):
            norm_channels.append("Walk-In")
            norm_ota_names.append("Non-OTA")
        else:
            norm_channels.append(c_orig)
            norm_ota_names.append(o_ex if o_ex and o_ex not in ("nan", "None") else "Non-OTA")

    df["channel"] = norm_channels
    df["ota_name"] = norm_ota_names

    # Klasifikasi status pembayaran (Lunas vs DP vs Belum Bayar / Batal)
    if "payment_status" in df.columns:
        ps = df["payment_status"].fillna("").astype(str).str.lower()
        pay_cat = np.where(ps.isin(["paid", "lunas", "paid_off", "full"]), "Lunas",
                  np.where(ps.isin(["dp", "partial", "dp_paid"]), "DP", "Belum Lunas"))
    elif "paid_amount" in df.columns:
        paid = pd.to_numeric(df["paid_amount"], errors="coerce").fillna(0)
        pay_cat = np.where(paid >= df["total_price"], "Lunas",
                  np.where(paid > 0, "DP", "Belum Lunas"))
    elif "status" in df.columns:
        st_col = df["status"].fillna("").astype(str).str.upper()
        pay_cat = np.where(st_col.isin(["PAID_OFF", "CHECKED_OUT", "CHECKED_IN"]), "Lunas",
                  np.where(st_col.isin(["CONFIRMED", "DP_PAID"]), "DP", "Belum Lunas"))
    else:
        pay_cat = np.array(["Lunas"] * len(df))

    df["pay_category"] = pay_cat
    return df, None


@st.cache_data
def load_default_data():
    df_raw = pd.read_csv(DEFAULT_DATA_PATH)
    df, err = validate_and_normalize_df(df_raw)
    if err:
        raise ValueError(err)
    pnl = pd.read_csv(DEFAULT_PNL_PATH) if os.path.exists(DEFAULT_PNL_PATH) else None
    return df, pnl


# ----------------------------- FUNGSI PLOT 5 GRAFIK -----------------------------
def build_chart_1(df: pd.DataFrame, date_min: pd.Timestamp, date_max: pd.Timestamp, source_note: str):
    df_c = df.copy()
    df_c["is_weekend"] = df_c["dt_in"].dt.dayofweek.isin([5, 6])
    all_days = pd.Series(pd.date_range(date_min, date_max))
    n_wend_days = max(1, int(all_days.dt.dayofweek.isin([5, 6]).sum()))
    n_wday_days = max(1, len(all_days) - n_wend_days)
    cnt_wday = int((~df_c["is_weekend"]).sum())
    cnt_wend = int(df_c["is_weekend"].sum())
    avg_wday = cnt_wday / n_wday_days
    avg_wend = cnt_wend / n_wend_days
    ratio = (avg_wend / avg_wday) if avg_wday > 0 else 0.0

    n_units = max(1, df_c["room_code"].nunique())
    fig, ax = plt.subplots(figsize=(8.5, 5))
    labels = ["Hari Kerja (Senin-Jumat)", "Akhir Pekan (Sabtu-Minggu)"]
    vals = [avg_wday, avg_wend]
    avg_decimals = 2 if max(vals) < 1 else 1
    bars = ax.bar(labels, vals, color=hilite(vals), width=0.5)
    for bar, v, c, d in zip(bars, vals, [cnt_wday, cnt_wend], [n_wday_days, n_wend_days]):
        ax.text(
            bar.get_x() + bar.get_width() / 2,
            v + max(vals) * 0.02 if max(vals) > 0 else 0.1,
            f"{id_num(v, avg_decimals)} reservasi/hari\n(total {id_num(c)} reservasi dalam {d} hari)",
            ha="center", va="bottom", fontsize=10, fontweight="bold", color=TEXT,
        )
    ax.set_ylim(0, max(vals) * 1.3 if max(vals) > 0 else 1)
    ax.set_ylabel("Rata-rata reservasi per hari")
    ax.set_xlabel(f"Berdasarkan tanggal check-in, seluruh {n_units} unit kamar")
    return style_figure(
        fig, ax,
        f"Pola Pemesanan: Hari Kerja vs Akhir Pekan (Seluruh {n_units} Unit Kamar)",
        f"Per hari, akhir pekan rata-rata {id_num(ratio, 1)}x lebih ramai, meskipun total reservasinya lebih sedikit karena hanya 2 hari per minggu.",
        source_note, grid_axis="y",
    )


def build_chart_2(df: pd.DataFrame, source_note: str):
    rev = df.groupby("room_code")["total_price"].sum().sort_values(ascending=True)
    total = rev.sum()
    tipe = df.drop_duplicates("room_code").set_index("room_code")["room_type"]
    y_labels = [f"{c} ({tipe[c]})" for c in rev.index]
    n_units = len(rev)

    fig, ax = plt.subplots(figsize=(9.5, 5.2))
    bars = ax.barh(y_labels, rev.values / 1e6, color=hilite(rev.values), height=0.62)
    for bar, v in zip(bars, rev.values):
        share = (v / total * 100) if total > 0 else 0.0
        ax.text(
            bar.get_width() + max(rev.values) / 1e6 * 0.012,
            bar.get_y() + bar.get_height() / 2,
            f"Rp {id_num(v / 1e6, 2)} Jt ({'<1' if 0 < share < 1 else id_num(share, 1)}%)",
            va="center", fontsize=10, fontweight="bold", color=TEXT,
        )
    ax.set_xlim(0, max(rev.values) / 1e6 * 1.3 if len(rev) > 0 else 1)
    ax.set_xlabel("Pendapatan (Juta IDR)")
    ax.set_ylabel("Unit kamar")
    top = rev.idxmax()
    ac_codes = [c for c in ["K1", "K2", "K5"] if c in rev.index]
    if ac_codes and total > 0:
        ac_share = rev[ac_codes].sum() / total * 100
        sub_txt = f"{top} memberi pendapatan terbesar. Unit Standard Room AC ({', '.join(ac_codes)}) menyumbang {id_num(ac_share, 1)}% total."
    else:
        sub_txt = f"{top} memberi pendapatan terbesar pada cakupan filter terpilih."

    return style_figure(
        fig, ax,
        f"Kontribusi Pendapatan per Unit Kamar (Total: Rp {id_num(total / 1e6, 2)} Jt | {n_units} Unit Aktif)",
        sub_txt, source_note, grid_axis="x",
    )


def build_chart_3(df: pd.DataFrame, source_note: str):
    ch = df["channel"].value_counts()
    ota = df[df["channel"] == "OTA"]["ota_name"].value_counts()
    has_ota = len(ota) > 0

    if has_ota:
        fig, (a1, a2) = plt.subplots(1, 2, figsize=(11.5, 5.2), gridspec_kw={"width_ratios": [1.15, 1]})
    else:
        fig, a1 = plt.subplots(1, 1, figsize=(7.5, 5.0))
        a2 = None

    pie_colors = [DARK, MID, LIGHT, "#D4E2F1"][:len(ch)]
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

    axes_to_grid = []
    if has_ota and a2 is not None:
        o = ota.sort_values(ascending=False)
        bars = a2.bar(o.index, o.values, color=hilite(o.values), width=0.5)
        for b in bars:
            a2.text(b.get_x() + b.get_width() / 2, b.get_height() + max(o.values) * 0.02, f"{int(b.get_height())}", ha="center", va="bottom", fontsize=10.5, fontweight="bold")
        a2.set_title(f"Rincian Platform OTA ({int(o.sum())} Trx)", fontsize=11.5, fontweight="bold", pad=8, color=TEXT)
        a2.set_ylabel("Jumlah transaksi")
        a2.set_xlabel("Platform OTA")
        a2.set_ylim(0, o.max() + max(2, o.max() * 0.15))
        axes_to_grid = [a2]

    ota_pct = (ch.get("OTA", 0) / ch.sum() * 100) if ch.sum() > 0 else 0.0
    sub_msg = (
        "Komposisi saluran pada dataset sintetis adalah asumsi kalibrasi, bukan pengamatan tamu asli."
        if source_note == SRC_SYN
        else "Distribusi saluran masuk dihitung dari data CSV unggahan."
    )
    return style_figure(
        fig, axes_to_grid,
        f"{ch.idxmax()} adalah saluran pemesanan terbanyak ({id_num(ch.max() / ch.sum() * 100, 1)}%); OTA hanya {id_num(ota_pct, 1)}%",
        sub_msg, source_note, grid_axis="y",
    )


def build_chart_4(df: pd.DataFrame, source_note: str):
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
    ax.set_ylim(0, city.max() * 1.2 if len(city) > 0 else 1)
    ax.set_ylabel("Jumlah transaksi")
    ax.set_xlabel("Kota asal tamu")
    sub_msg = (
        f"{city.idxmax()} adalah kota asal terbanyak. Kota asal pada dataset sintetis ditentukan oleh generator, bukan pengamatan tamu asli."
        if source_note == SRC_SYN
        else f"{city.idxmax()} adalah kota asal terbanyak pada data terpilih."
    )
    return style_figure(
        fig, ax,
        f"Top {len(city)} Demografi Kota Asal Tamu ({id_num(len(df))} Reservasi)",
        sub_msg, source_note, grid_axis="y",
    )


def build_chart_5_actual(pnl: pd.DataFrame, last_day: pd.Timestamp):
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
    return style_figure(
        fig, ax,
        "Kinerja Keuangan 33HomeStay: Omzet, Biaya & Laba Bersih (Jan-Nov 2026)",
        f"Omzet tertinggi pada {MONTHS_FULL[pk]}. Laba bersih = omzet - beban operasional. *November: data parsial s.d. {last_day.day} November, tidak dibandingkan.",
        SRC_PNL, grid_axis="y",
    )


def build_chart_5_dynamic(df: pd.DataFrame, source_note: str):
    df_m = df.copy()
    df_m["ym"] = df_m["dt_in"].dt.to_period("M")
    monthly = df_m.groupby("ym")["total_price"].sum().sort_index() / 1e6
    x = list(range(len(monthly)))
    labels = [f"{MONTHS_ID[p.month - 1]} {str(p.year)[2:]}" for p in monthly.index]
    last_check_in = df_m["dt_in"].max()
    month_may_be_partial = last_check_in < last_check_in + pd.offsets.MonthEnd(0)
    if month_may_be_partial:
        labels[-1] += "*"
        coverage_note = (
            f"Bulan terakhir mungkin belum lengkap; tanggal check-in terakhir dalam file "
            f"{last_check_in.day} {MONTHS_FULL[last_check_in.month - 1]} {last_check_in.year}."
        )
    else:
        coverage_note = "Total setiap bulan dihitung dari nilai tagihan reservasi berdasarkan tanggal check-in."

    fig, ax = plt.subplots(figsize=(10.5, 5.2))
    ax.plot(x, monthly.values, marker="o", color=DARK, linewidth=2.5, zorder=3, label="Pendapatan Reservasi")
    if len(monthly) > 0:
        pk = int(np.argmax(monthly.values))
        ax.plot(pk, monthly.values[pk], marker="o", markersize=11, color=HILITE, zorder=4)
        ax.annotate(
            f"Puncak {labels[pk]}\nRp {id_num(monthly.values[pk], 2)} Jt",
            (pk, monthly.values[pk]), textcoords="offset points", xytext=(0, 12),
            ha="center", fontsize=9.5, fontweight="bold", color=HILITE,
        )
    ax.set_xticks(x)
    ax.set_xticklabels(labels)
    ax.set_ylim(0, max(monthly.values) * 1.25 if len(monthly) > 0 and max(monthly.values) > 0 else 10)
    ax.set_ylabel("Juta Rupiah (IDR)")
    ax.set_xlabel("Bulan")
    ax.legend(frameon=False, loc="upper left")
    return style_figure(
        fig, ax,
        "Tren Pendapatan Reservasi Bulanan (Data Terfilter / Unggahan)",
        f"Menampilkan agregasi nilai tagihan reservasi per bulan. {coverage_note}",
        source_note, grid_axis="y",
    )


# ----------------------------- ANTARMUKA UTAMA -----------------------------
def main():
    df_default, pnl_default = load_default_data()

    st.title("Dasbor Pemantauan Bisnis 33HomeStay")
    st.caption("Sistem Reservasi Terpusat A26-CS026 — Modul Analitik Data Science")

    # Sidebar: Unggah CSV & Filter
    with st.sidebar:
        st.header("Sumber Data & Filter")
        uploaded = st.file_uploader(
            "Unggah CSV Reservasi (Opsional)",
            type=["csv"],
            help="Mendukung synthetic_reservations.csv maupun ekspor CSV anonim dari Laravel.",
        )

        is_uploaded = False
        active_df = df_default
        source_note = SRC_SYN

        if uploaded is not None:
            try:
                raw_up = pd.read_csv(uploaded, sep=None, engine="python", encoding="utf-8-sig")
                parsed_up, err_msg = validate_and_normalize_df(raw_up)
                if err_msg:
                    st.error(err_msg)
                    st.info("Menampilkan dataset bawaan sebagai cadangan karena berkas unggahan ditolak.")
                else:
                    active_df = parsed_up
                    is_uploaded = True
                    source_note = SRC_UPLOAD
                    st.success(f"CSV valid dimuat ({id_num(len(active_df))} baris).")
            except Exception as exc:
                st.error(f"CSV tidak valid: gagal membaca berkas ({exc}).")
                st.info("Menampilkan dataset bawaan sebagai cadangan.")

        min_d = active_df["dt_in"].min().date()
        max_d = active_df["dt_in"].max().date()

        date_range = st.date_input(
            "Periode Check-In",
            value=(min_d, max_d),
            min_value=min_d,
            max_value=max_d,
        )
        if isinstance(date_range, tuple) and len(date_range) == 2:
            start_d, end_d = date_range
        else:
            start_d, end_d = min_d, max_d

        room_types = sorted(active_df["room_type"].unique().tolist())
        sel_room_types = st.multiselect("Tipe Kamar", options=room_types, default=room_types)

        channels = sorted(active_df["channel"].unique().tolist())
        sel_channels = st.multiselect("Kanal Pemesanan", options=channels, default=channels)

    # Terapkan filter
    mask = (
        (active_df["dt_in"].dt.date >= start_d)
        & (active_df["dt_in"].dt.date <= end_d)
        & (active_df["room_type"].isin(sel_room_types))
        & (active_df["channel"].isin(sel_channels))
    )
    df_filt = active_df[mask].copy()

    is_unfiltered = (
        not is_uploaded
        and start_d == min_d
        and end_d == max_d
        and set(sel_room_types) == set(room_types)
        and set(sel_channels) == set(channels)
    )

    if df_filt.empty:
        st.warning("Tidak ada transaksi yang cocok dengan kombinasi filter saat ini. Silakan perluas filter.")
        return

    # ----------------------------- KPI INDIKATOR BISNIS -----------------------------
    total_trx = len(df_filt)
    total_rev = df_filt["total_price"].sum()
    n_days_range = max(1, (end_d - start_d).days + 1)
    n_months_range = max(1.0, n_days_range / 30.4375)
    est_daily_rev = total_rev / n_days_range
    est_monthly_rev = total_rev / n_months_range

    # Okupansi: Kamar-hari terisi / (jumlah unit kamar * jumlah hari kalender)
    room_days_occupied = int(np.where(df_filt["nights"] == 0, 1, df_filt["nights"]).sum())
    n_active_rooms = max(1, active_df[active_df["room_type"].isin(sel_room_types)]["room_code"].nunique())
    occupancy_pct = min(100.0, (room_days_occupied / (n_active_rooms * n_days_range)) * 100)

    lunas_cnt = int((df_filt["pay_category"] == "Lunas").sum())
    dp_cnt = int((df_filt["pay_category"] == "DP").sum())
    lunas_pct = (lunas_cnt / total_trx * 100) if total_trx > 0 else 0.0
    dp_pct = (dp_cnt / total_trx * 100) if total_trx > 0 else 0.0

    c1, c2, c3, c4 = st.columns(4)
    c1.metric("Total Reservasi", f"{id_num(total_trx)} trx", f"{id_num((df_filt['rental_type']=='daily').sum())} daily · {id_num((df_filt['rental_type']=='transit').sum())} transit")
    c2.metric("Tingkat Okupansi", f"{id_num(occupancy_pct, 1)}%", f"{id_num(room_days_occupied)} kamar-hari / {n_active_rooms} unit")
    c3.metric("Estimasi Pendapatan", f"Rp {id_num(total_rev / 1e6, 2)} Jt", f"~Rp {id_num(est_daily_rev / 1e3, 0)} rb/hari · ~Rp {id_num(est_monthly_rev / 1e6, 2)} Jt/bln")
    c4.metric("Rasio Lunas / DP", f"{id_num(lunas_pct, 1)}% Lunas", f"DP: {id_num(dp_pct, 1)}% ({id_num(dp_cnt)} trx)")

    st.divider()

    # ----------------------------- 5 GRAFIK EDA -----------------------------
    tab1, tab2, tab3 = st.tabs([
        "📊 Keuangan & Pendapatan Kamar",
        "📅 Pola Kunjungan & Saluran",
        "🗺️ Demografi & Tabel Data",
    ])

    with tab1:
        if is_unfiltered and pnl_default is not None:
            fig5 = build_chart_5_actual(pnl_default, active_df["dt_in"].max())
        else:
            fig5 = build_chart_5_dynamic(df_filt, source_note)
        st.pyplot(fig5, use_container_width=True)
        plt.close(fig5)

        fig2 = build_chart_2(df_filt, source_note)
        st.pyplot(fig2, use_container_width=True)
        plt.close(fig2)

    with tab2:
        fig1 = build_chart_1(df_filt, pd.Timestamp(start_d), pd.Timestamp(end_d), source_note)
        st.pyplot(fig1, use_container_width=True)
        plt.close(fig1)

        fig3 = build_chart_3(df_filt, source_note)
        st.pyplot(fig3, use_container_width=True)
        plt.close(fig3)

    with tab3:
        fig4 = build_chart_4(df_filt, source_note)
        st.pyplot(fig4, use_container_width=True)
        plt.close(fig4)

        with st.expander("Pratinjau Data Terfilter (Anonim, 50 Baris Pertama)"):
            preview_cols = [
                c for c in [
                    "reservation_code", "room_code", "room_type", "check_in",
                    "check_out", "nights", "rental_type", "total_price",
                    "channel", "guest_city", "pay_category",
                ] if c in df_filt.columns
            ]
            st.dataframe(df_filt[preview_cols].head(50), use_container_width=True, hide_index=True)


if __name__ == "__main__":
    main()
