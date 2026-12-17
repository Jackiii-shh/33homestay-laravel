<?php

/*
|--------------------------------------------------------------------------
| Profil & aturan operasional 33HomeStay
|--------------------------------------------------------------------------
| Nilai bertanda [USULAN] belum dikonfirmasi saat interview dengan Owner.
| Konfirmasikan ke Pak Taufiq sebelum dipakai operasional.
*/
return [
    'name' => env('HOMESTAY_NAME', '33HomeStay'),
    'tagline' => 'Penginapan nyaman untuk keluarga, pasangan, dan grup kecil',
    'whatsapp' => preg_replace('/\D+/', '', (string) env('HOMESTAY_WHATSAPP', '6283851517910')),
    'instagram' => env('HOMESTAY_INSTAGRAM', 'villadianyer'),
    'tiktok' => env('HOMESTAY_TIKTOK', 'villadianyer'),
    'address' => env('HOMESTAY_ADDRESS', 'Kp. Tambang Ayam, Desa Tambang Ayam, Kec. Anyar, Kab. Serang, Banten (dekat Pantai Sambolo 2 Anyer & Hotel Patra Jasa Anyer)'),
    'maps_url' => env('HOMESTAY_MAPS_URL', 'https://maps.google.com'),

    'checkin_time' => '14:00',
    'checkout_time' => '11:00',

    // Biaya tamu tambahan & extra bed per malam (konfirmasi Owner)
    'extra_guest_fee' => (int) env('HOMESTAY_EXTRA_GUEST_FEE', 25000),
    'extra_bed_fee' => (int) env('HOMESTAY_EXTRA_BED_FEE', 50000),

    // Persentase DP minimum dari total tagihan (konfirmasi Owner: 50%)
    'dp_percentage' => (int) env('HOMESTAY_DP_PERCENTAGE', 50),
    // Batas waktu DP sejak reservasi disimpan (jam). Konfirmasi Owner: 1x24 jam
    'dp_deadline_hours' => (int) env('HOMESTAY_DP_DEADLINE_HOURS', 24),
    // Batas jam check-in pada hari H (konfirmasi Owner: 18:00); lewat batas boleh ditandai no-show
    'checkin_cutoff' => env('HOMESTAY_CHECKIN_CUTOFF', '18:00'),
    // DP hangus bila tamu no-show
    'dp_forfeit_on_no_show' => filter_var(env('HOMESTAY_DP_FORFEIT_ON_NO_SHOW', true), FILTER_VALIDATE_BOOLEAN),

    'max_stay_nights' => 14,
    'max_advance_days' => 365,
];
