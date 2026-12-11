<?php

namespace App\Services;

use Illuminate\Support\Carbon;

/** Pembuat tautan WhatsApp Business pengelola dengan pesan terisi otomatis. */
class WhatsAppLink
{
    /**
     * @param  array{check_in?:?string, check_out?:?string, room_type?:?string, guests?:?int, name?:?string, city?:?string, check_in_time?:?string, check_out_time?:?string, vehicle?:?string}  $inquiry
     */
    public static function inquiry(array $inquiry = []): string
    {
        $parts = ['Halo '.config('homestay.name').', saya ingin memesan kamar'];

        if (! empty($inquiry['room_type'])) {
            $parts[0] .= ' '.$inquiry['room_type'];
        }
        if (! empty($inquiry['guests'])) {
            $parts[] = 'untuk '.(int) $inquiry['guests'].' orang';
        }
        if (! empty($inquiry['check_in']) && ! empty($inquiry['check_out'])) {
            $ciText = 'check-in '.Carbon::parse($inquiry['check_in'])->translatedFormat('d F Y');
            if (! empty($inquiry['check_in_time'])) {
                $ciText .= ' pukul '.substr((string) $inquiry['check_in_time'], 0, 5).' WIB';
            }
            $parts[] = $ciText.', check-out '.Carbon::parse($inquiry['check_out'])->translatedFormat('d F Y');
        }

        $text = implode(', ', $parts).'. Mohon info ketersediaan dan prosedur DP. Terima kasih.';
        if (! empty($inquiry['name'])) {
            $text .= ' (a.n. '.$inquiry['name'].')';
        }

        return 'https://wa.me/'.config('homestay.whatsapp').'?text='.rawurlencode($text);
    }

    /**
     * Tombol WhatsApp dengan format data pelanggan lengkap (7 atribut sesuai Project Plan Hal. 15).
     *
     * @param  array{name?:?string, city?:?string, check_in?:?string, check_in_time?:?string, check_out?:?string, check_out_time?:?string, room_type?:?string, guests?:?int, vehicle?:?string}  $data
     */
    public static function customerTemplate(array $data = []): string
    {
        $ciDate = ! empty($data['check_in'])
            ? Carbon::parse($data['check_in'])->translatedFormat('d F Y')
            : '(isi tanggal check-in)';
        $coDate = ! empty($data['check_out'])
            ? Carbon::parse($data['check_out'])->translatedFormat('d F Y')
            : '(isi tanggal check-out)';

        $ciTime = $data['check_in_time'] ?? config('homestay.checkin_time', '14:00');
        $coTime = $data['check_out_time'] ?? config('homestay.checkout_time', '11:00');

        $lines = [
            'Halo Admin '.config('homestay.name').', saya ingin memesan / menanyakan reservasi dengan data berikut:',
            '- Nama: '.($data['name'] ?? '(isi nama)'),
            '- Asal Kota: '.($data['city'] ?? '(isi asal kota)'),
            "- Tanggal & Jam Check-in: {$ciDate} ({$ciTime} WIB)",
            "- Jam Check-out: {$coDate} ({$coTime} WIB)",
            '- Tipe Kamar: '.($data['room_type'] ?? '(Standard AC / Standard Kipas / Mezanin / Tera House)'),
            '- Jumlah Tamu: '.(! empty($data['guests']) ? (int) $data['guests'].' orang' : '(isi jumlah tamu)'),
            '- Kendaraan: '.($data['vehicle'] ?? '(Motor / Mobil / Tanpa kendaraan)'),
            '',
            'Mohon informasi ketersediaan dan prosedur pembayaran DP. Terima kasih.',
        ];

        return 'https://wa.me/'.config('homestay.whatsapp').'?text='.rawurlencode(implode("\n", $lines));
    }

    public static function general(): string
    {
        return self::inquiry();
    }
}
