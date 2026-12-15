"""
Generator Dataset Intent Pesan Pelanggan WhatsApp 33HomeStay (5 Kelas)
Penanggung Jawab: Dzakwan Muzakki (Data Science - DS014B6Y0494)
Kategori: Tambahan / Opsional (Penyediaan & Formatisasi Data untuk Model AI)
"""

import os
import random
import pandas as pd

CURRENT_DIR = os.path.dirname(os.path.abspath(__file__))
RANDOM_SEED = 42
TARGET_COUNT_PER_INTENT = 45

messages_by_intent = {
    "reservasi": [
        "Halo admin, saya mau booking kamar Standard AC untuk tanggal 15 Agustus ya",
        "Bisa pesan Tera House buat malam tahun baru tgl 31 Des - 2 Jan?",
        "Saya mau pesan kamar Mezanin 1 malam untuk hari Sabtu ini, atas nama Budi",
        "Mau booking 2 kamar AC untuk rombongan keluarga 4 orang tgl 20 November",
        "Kak, tolong keep kamar Standard Kipas untuk besok malam ya, saya langsung transfer DP",
        "Saya fix ambil Tera House ya kak buat tgl 12-14 September, mohon kirim nomor rekening",
        "Mau reservasi kamar AC-1 atas nama Hendra Wijaya dari Jakarta",
        "Tolong buatkan pesanan untuk kamar Mezanin check in jumat check out minggu",
        "Booking kamar kipas untuk 1 malam hari ini bisa?",
        "Halo kak, mau sewa satu villa tera house untuk liburan kantor tgl 5 Oktober",
        "Saya mau pesan kamar yang ada AC nya 1 unit, tgl 24-25 Agustus",
        "Bisa reservasi sekarang untuk weekend depan kak? Mau ambil Mezanin",
        "Kak saya mau booking kamar Standard AC buat 2 orang tgl 18 Des",
        "Tolong pesankan kamar tera house buat keluarga besar kami, check in sabtu sore",
        "Saya konfirmasi ambil 1 kamar kipas untuk tanggal 10 ya min",
        "Mau booking kamar AC untuk 2 malam, tanggal 7 sampai 9 September",
        "Min, tolong catat pemesanan atas nama Ibu Rina kamar Mezanin tgl 22",
        "Mau pesan kamar buat liburan akhir pekan tgl 28, ambil yang Standard AC",
        "Halo 33HomeStay, saya mau pesan 1 unit Tera House untuk tanggal 14-16 Agustus",
        "Tolong bookingkan kamar AC yang dekat parkiran ya kak untuk besok lusa",
        "Saya mau sewa kamar Mezanin untuk 4 orang tgl 30 November ini",
        "Bisa pesanin kamar standar ac buat malam minggu ini mas?",
        "Mau book kamar kipas buat transit 1 malam bisa gak ya kak?",
        "Kak mau booking homestaynya dong, yang kamar Mezanin tgl 19-20 Oktober",
        "Tolong kunci kamar Tera House buat rombongan kami tgl 2-3 November",
        "Saya mau fix pesan kamar AC 1 malam ini ya",
        "Pesan kamar ac buat tanggal 12 dong min, dp nya berapa?",
        "Mau booking villa tera house dari tanggal 25 sampai 27 Desember ya",
        "Keep kamar mezanin atas nama Dimas tgl 8 ya kak, saya siap bayar DP",
        "Halo kak saya mau pesan kamar standard ac 2 unit tgl 15-16 Nov"
    ],
    "cek_ketersediaan": [
        "Halo kak, apakah tanggal 17 Agustus kamar AC masih ada yang kosong?",
        "Untuk weekend ini kamar Mezanin masih available gak ya min?",
        "Mau tanya, Tera House ready gak untuk tanggal 25-27 September?",
        "Apakah ada kamar yang kosong untuk malam ini? Kami butuh 1 kamar AC",
        "Min, cek ketersediaan kamar kipas untuk besok dong",
        "Kak, tanggal 12 Desember homestay nya masih ada unit yang kosong?",
        "Kira-kira Mezanin available gak ya buat tanggal merah minggu depan?",
        "Cek kamar kosong dong kak buat weekend besok, buat 4 orang",
        "Halo, apakah Standard Room AC masih tersedia untuk tanggal 5-6 Oktober?",
        "Bisa tolong cek apakah Tera House sudah terisi di hari Sabtu ini?",
        "Kamar untuk 2 orang tanggal 20 ready gak kak?",
        "Min, homestay masih ada slot kosong gak buat rombongan 8 orang tanggal 14?",
        "Apakah ada kamar yang ready check-in siang ini?",
        "Kak tgl 28-29 Agustus kamar mezanin nya udah keisi belum ya?",
        "Permisi, mau cek kamar AC-1 dan AC-2 masih kosong gak buat sabtu?",
        "Cek kamar kipas buat jumat malam kosong gak min?",
        "Apakah tanggal 1-2 Januari homestay sudah full booked?",
        "Halo min, weekend ini ada kamar kosong apa aja ya?",
        "Mau nanya kamar untuk 4 orang dewasa tanggal 15 masih ready?",
        "Tera House tgl 10 Nov udah ada yang sewa belum kak?",
        "Min, slot kamar AC tanggal 18 masih ada gak?",
        "Apakah ada unit yang available untuk check-in tgl 22 sore?",
        "Kak, homestay nya tanggal 9 kosong gak ya?",
        "Bisa tolong lihatin jadwal kalender tanggal 23 masih kosong?",
        "Kamar Mezanin hari Sabtu besok masih bisa dipesan gak min?"
    ],
    "tanya_info": [
        "Fasilitas di kamar Mezanin dapat apa saja ya kak?",
        "Jarak dari 33HomeStay ke pantai pasir putih Anyer berapa menit?",
        "Berapa harga sewa kamar Standard AC per malamnya kak?",
        "Boleh minta foto asli bagian dalam kamar Tera House?",
        "Apakah di homestay disediakan wifi dan air panas buat mandi?",
        "Jam check-in dan check-out nya jam berapa ya kak ketentuannya?",
        "Kapasitas kamar Tera House maksimal bisa muat berapa orang?",
        "Apakah boleh bawa hewan peliharaan (kucing/anjing) ke penginapan?",
        "Lokasi homestay persisnya di sebelah mana ya? Boleh share loc?",
        "Apakah ada fasilitas dapur bersama untuk masak mie atau air panas?",
        "Kamar Standard Kipas ada kamar mandi di dalam atau di luar ya min?",
        "Berapa tarif extra bed kalau nambah 1 orang di kamar AC?",
        "Parkiran mobilnya luas gak kak? Muat untuk mobil elf rombongan?",
        "Apakah ada kolam renang atau view pantai dari balkon homestay?",
        "Ketentuan DP nya berapa persen ya kak sebelum check in?",
        "Boleh minta rincian harga semua tipe kamar yang ada di 33HomeStay?",
        "Apakah dekat dengan tempat makan seafood atau minimarket?",
        "Di kamar ada fasilitas handuk dan sabun mandi gak ya?",
        "Kamar Mezanin itu tingkat atau satu lantai ya modelnya?",
        "Apakah ada pembatalan gratis kalau ada kendala mendadak?"
    ],
    "hubungi_admin": [
        "Boleh minta nomor telepon WhatsApp pengelola yang bisa dihubungi?",
        "Bisa bicara langsung dengan owner atau pengelola homestay?",
        "Admin tolong telepon saya ya, nomor ini penting mau konfirmasi",
        "Minta kontak staf lapangan yang jaga di Anyer hari ini dong",
        "Halo saya mau ngomong sama mas Taufiq pengelola 33HomeStay",
        "Nomor call center pengelolanya berapa ya kak yang fast respon?",
        "Bisa hubungi saya via telepon sekarang kak?",
        "Minta nomor WA admin yang pegang kunci kamar ya",
        "Admin, tolong forward pesan saya ke bagian pengelola villa",
        "Ada nomor kontak penginapan yang bisa dihubungi lewat telepon biasa?",
        "Saya butuh nomor resepsionis atau penjaga malam 33HomeStay",
        "Halo pengelola, tolong respon nomor saya di WhatsApp ini ya",
        "Tolong sambungkan ke admin reservasi dong",
        "Ada kontak WhatsApp lain yang aktif gak min selain bot ini?",
        "Minta nomor PIC yang bertugas di lokasi Anyer dong"
    ],
    "lainnya": [
        "Selamat pagi kak, salam kenal",
        "Terima kasih banyak atas informasinya ya min, sangat membantu",
        "Oke baik kak nanti saya diskusikan dulu sama keluarga",
        "Halo selamat siang",
        "Sip makasih infonya kak",
        "Siap, terima kasih ya admin",
        "Oke kak, nanti kalau jadi saya hubungi lagi",
        "Selamat malam",
        "Tes tes, apakah pesan ini masuk?",
        "Terima kasih atas pelayanannya yang ramah",
        "Baik kak, noteds",
        "Oke terimakasih banyak ya mas",
        "Halo assalamualaikum",
        "Walaikumsalam, halo",
        "Baik terimakasih kak infonya"
    ]
}

def normalize_text(text):
    return " ".join(text.casefold().split())


def split_template_groups(group_count, class_index):
    group_indices = list(range(group_count))
    random.Random(RANDOM_SEED + class_index).shuffle(group_indices)

    train_count = max(1, round(group_count * 0.70))
    val_count = max(1, round(group_count * 0.15))
    if train_count + val_count >= group_count:
        train_count = group_count - 2
        val_count = 1

    assignments = {}
    for group_index in group_indices[:train_count]:
        assignments[group_index] = "train"
    for group_index in group_indices[train_count:train_count + val_count]:
        assignments[group_index] = "val"
    for group_index in group_indices[train_count + val_count:]:
        assignments[group_index] = "test"
    return assignments


def make_unique_variation(base_message, rng, used_texts, base_texts):
    prefixes = ["Permisi ", "Halo ", "Siang kak, ", "Malam min, ", "Pagi, ", ""]
    suffixes = [" ya kak", " terimakasih", " min", " tolong infonya", " 🙏", ""]
    variations = [
        (prefix, suffix)
        for prefix in prefixes
        for suffix in suffixes
        if prefix or suffix
    ]
    rng.shuffle(variations)

    for prefix, suffix in variations:
        candidate = (prefix + base_message.lower() + suffix).strip()
        normalized = normalize_text(candidate)
        if normalized not in used_texts and normalized not in base_texts:
            used_texts.add(normalized)
            return candidate

    raise ValueError(f"Tidak dapat membuat variasi unik untuk: {base_message}")


def validate_splits(full_df, split_frames):
    expected_labels = set(messages_by_intent)
    for split_name, split_df in split_frames.items():
        if set(split_df["intent"]) != expected_labels:
            raise ValueError(f"Split {split_name} tidak mencakup semua label intent.")

    split_names = list(split_frames)
    for index, first_name in enumerate(split_names):
        first_df = split_frames[first_name]
        first_groups = set(first_df["source_group"])
        first_texts = {normalize_text(text) for text in first_df["text"]}
        for second_name in split_names[index + 1:]:
            second_df = split_frames[second_name]
            if first_groups & set(second_df["source_group"]):
                raise ValueError(f"Source group bocor antara {first_name} dan {second_name}.")
            if first_texts & {normalize_text(text) for text in second_df["text"]}:
                raise ValueError(f"Teks duplikat bocor antara {first_name} dan {second_name}.")

    if len(full_df) != sum(len(split_df) for split_df in split_frames.values()):
        raise ValueError("Jumlah baris split tidak sama dengan dataset penuh.")


# Assign each base prompt to one split before generating its variations.
extended_records = []
used_texts = set()
base_texts = {
    normalize_text(message)
    for messages in messages_by_intent.values()
    for message in messages
}
variation_rng = random.Random(RANDOM_SEED)
sample_id = 1

for class_index, (intent, msg_list) in enumerate(messages_by_intent.items()):
    base_len = len(msg_list)
    group_splits = split_template_groups(base_len, class_index)

    for index in range(TARGET_COUNT_PER_INTENT):
        base_index = index % base_len
        base_message = msg_list[base_index]
        source_group = f"{intent}-{base_index + 1:02d}"
        split_name = group_splits[base_index]

        if index < base_len:
            message = base_message
            normalized = normalize_text(message)
            if normalized in used_texts:
                raise ValueError(f"Template pesan duplikat ditemukan: {message}")
            used_texts.add(normalized)
        else:
            message = make_unique_variation(
                base_message,
                variation_rng,
                used_texts,
                base_texts,
            )

        extended_records.append({
            "message_id": f"MSG-{sample_id:04d}",
            "source_group": source_group,
            "split": split_name,
            "text": message,
            "intent": intent,
            "char_length": len(message),
            "word_count": len(message.split()),
        })
        sample_id += 1

df = pd.DataFrame(extended_records)
df = df.sample(frac=1.0, random_state=RANDOM_SEED).reset_index(drop=True)
split_frames = {
    split_name: df[df["split"] == split_name].copy().reset_index(drop=True)
    for split_name in ("train", "val", "test")
}
validate_splits(df, split_frames)

full_path = os.path.join(CURRENT_DIR, "intent_dataset_full.csv")
df.to_csv(full_path, index=False)
print(f"Dataset intent lengkap tersimpan: {full_path} ({len(df)} baris)")

for split_name, filename in (
    ("train", "train.csv"),
    ("val", "val.csv"),
    ("test", "test.csv"),
):
    output_path = os.path.join(CURRENT_DIR, filename)
    split_frames[split_name].to_csv(output_path, index=False)
    print(
        f"{split_name.title()} split: {len(split_frames[split_name])} baris "
        f"({len(split_frames[split_name]) / len(df):.1%}) -> {output_path}"
    )

print("\nDistribusi Kelas pada Dataset:")
print(df["intent"].value_counts())
