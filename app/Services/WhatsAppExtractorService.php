<?php

namespace App\Services;

use App\Models\AiLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Smart WhatsApp Extractor (Project Plan Hal. 14 & 25).
 *
 * Mengekstrak pesan WhatsApp pelanggan menjadi JSON terstruktur untuk mengisi form Reservasi Baru:
 * - nama, asal kota, tanggal & jam check-in, tanggal & jam check-out, durasi malam,
 *   tipe kamar (4 tipe), jumlah tamu, dan kendaraan.
 * - Bagian yang TIDAK disebut dikosongkan (null) dan ditandai di missing_fields, BUKAN ditebak.
 * - Hasil (tanpa nomor telepon) dan durasi respons dicatat ke tabel ai_logs.
 */
class WhatsAppExtractorService
{
    public const TRACKED_FIELDS = [
        'guest_name' => 'Nama Tamu',
        'guest_city' => 'Asal Kota',
        'check_in' => 'Tanggal Check-in',
        'check_in_time' => 'Jam Check-in',
        'check_out' => 'Tanggal Check-out',
        'check_out_time' => 'Jam Check-out',
        'nights' => 'Durasi Malam',
        'room_type' => 'Tipe Kamar',
        'guest_count' => 'Jumlah Tamu',
        'vehicle' => 'Kendaraan',
    ];

    /**
     * @return array{extracted: array<string, mixed>, missing_fields: array<int, string>, missing_labels: array<int, string>, mode: string, notice: string}
     */
    public function extract(string $rawMessage): array
    {
        $start = microtime(true);
        $fastApiUrl = (string) config('services.fastapi.url');
        $anthropicKey = (string) config('services.anthropic.key');

        // 1. Prioritas utama: Layanan FastAPI Tim AI Engineer (/api/v1/booking/extract)
        if ($fastApiUrl !== '') {
            try {
                $extracted = $this->callFastApi($fastApiUrl, $rawMessage);
                $payload = $this->finalize($extracted, 'fastapi', 'Data berhasil diekstrak melalui layanan AI FastAPI. Silakan periksa kolom yang ditandai sebelum menyimpan.');
                $this->log($rawMessage, $payload, 'success', $start);

                return $payload;
            } catch (\Throwable $e) {
                report($e);
                $fallback = $this->finalize(
                    $this->parseWithRules($rawMessage),
                    'fallback',
                    'Layanan AI sedang tidak dapat diakses. Form diisi menggunakan ekstraktor aturan dasar — silakan periksa dan lengkapi secara manual.'
                );
                $this->log($rawMessage, ['error' => $e->getMessage(), 'fallback' => $fallback['extracted']], 'fallback', $start);

                return $fallback;
            }
        }

        // 2. Prioritas kedua: API Generatif Proprietary (Anthropic) dengan keluaran JSON terstruktur
        if ($anthropicKey !== '') {
            try {
                $extracted = $this->callAnthropic($rawMessage);
                $payload = $this->finalize($extracted, 'ai', 'Data berhasil diekstrak oleh AI. Kolom yang tidak disebut di pesan dikosongkan dan ditandai.');
                $this->log($rawMessage, $payload, 'success', $start);

                return $payload;
            } catch (\Throwable $e) {
                report($e);
                $fallback = $this->finalize(
                    $this->parseWithRules($rawMessage),
                    'fallback',
                    'Layanan AI gagal merespons. Form diisi dengan ekstraktor dasar — silakan periksa kembali.'
                );
                $this->log($rawMessage, ['error' => $e->getMessage(), 'fallback' => $fallback['extracted']], 'fallback', $start);

                return $fallback;
            }
        }

        // 3. Mode ekstraktor terstruktur lokal (ketika API key / FastAPI belum dikonfigurasi)
        $extracted = $this->parseWithRules($rawMessage);
        $payload = $this->finalize(
            $extracted,
            'basic',
            'Form diisi otomatis (mode ekstraktor terstruktur). Kolom yang tidak disebut di pesan dikosongkan dan ditandai untuk dilengkapi.'
        );
        $this->log($rawMessage, $payload, 'success', $start);

        return $payload;
    }

    private function callFastApi(string $baseUrl, string $rawMessage): array
    {
        $response = Http::withHeaders([
            'X-API-Key' => (string) config('services.fastapi.key'),
            'Accept' => 'application/json',
        ])->timeout((int) config('services.fastapi.timeout', 15))
            ->post($baseUrl.'/api/v1/booking/extract', [
                'text' => AiLog::sanitizePhone($rawMessage),
                'raw_message' => AiLog::sanitizePhone($rawMessage),
            ]);

        if ($response->failed()) {
            throw new RuntimeException('FastAPI booking/extract error '.$response->status());
        }

        $json = $response->json();

        return is_array($json['data'] ?? null) ? $json['data'] : (is_array($json) ? $json : []);
    }

    private function callAnthropic(string $rawMessage): array
    {
        $today = today()->toDateString();
        $prompt = <<<PROMPT
Ekstrak pesan WhatsApp pelanggan 33HomeStay berikut menjadi objek JSON murni (tanpa markdown).
Hari ini: {$today}.
ATURAN KERAS: Jangan menebak! Jika suatu informasi TIDAK disebutkan secara eksplisit di dalam pesan, isi nilainya dengan null.

Skema JSON wajib:
{
  "guest_name": string|null,
  "guest_city": string|null,
  "check_in": "YYYY-MM-DD"|null,
  "check_in_time": "HH:MM"|null,
  "check_out": "YYYY-MM-DD"|null,
  "check_out_time": "HH:MM"|null,
  "nights": integer|null,
  "room_type": "standard-room-ac"|"standard-room-kipas"|"mezanin"|"tera-house"|null,
  "guest_count": integer|null,
  "vehicle": string|null
}

Pesan pelanggan:
"""
{$rawMessage}
"""
PROMPT;

        $response = Http::withHeaders([
            'x-api-key' => (string) config('services.anthropic.key'),
            'anthropic-version' => (string) config('services.anthropic.version', '2023-06-01'),
            'content-type' => 'application/json',
        ])->timeout((int) config('services.anthropic.timeout', 30))
            ->post('https://api.anthropic.com/v1/messages', [
                'model' => config('services.anthropic.model'),
                'max_tokens' => 400,
                'messages' => [['role' => 'user', 'content' => $prompt]],
            ]);

        if ($response->failed()) {
            throw new RuntimeException('Anthropic extractor error '.$response->status());
        }

        $text = collect($response->json('content', []))->where('type', 'text')->pluck('text')->implode("\n");
        if (preg_match('/\{[\s\S]*\}/', $text, $m)) {
            $decoded = json_decode($m[0], true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        throw new RuntimeException('Gagal mengurai JSON dari respons model.');
    }

    /**
     * Parser deterministik Bahasa Indonesia untuk format tombol WhatsApp maupun teks chat bebas.
     * Hanya mengekstrak atribut yang benar-benar tertulis (tidak menebak).
     */
    public function parseWithRules(string $text): array
    {
        $clean = trim($text);
        $lower = Str::lower($clean);

        $name = null;
        if (preg_match('/(?:nama\s*[:\-]\s*|saya\s+|a\.n\.?\s+)([a-zA-Z\s\.]{2,40}?)(?:,|\n|\r|\sdari\s|\smau\s|\singin\s|\(|$)/iu', $clean, $m)) {
            $candidate = trim($m[1]);
            if (! Str::contains(Str::lower($candidate), ['isi nama', 'ingin', 'mau', 'pesan'])) {
                $name = Str::title($candidate);
            }
        }

        $city = null;
        if (preg_match('/(?:asal(?:\s+kota)?\s*[:\-]\s*|dari\s+kota\s+|dari\s+)([a-zA-Z\s]{3,35}?)(?:,|\n|\r|\smau\s|\singin\s|\suntuk\s|\scheck|\(|$)/iu', $clean, $m)) {
            $candidate = trim($m[1]);
            if (! Str::contains(Str::lower($candidate), ['isi asal', 'tanggal', 'jam', 'sini'])) {
                $city = Str::title($candidate);
            }
        }

        $phone = null;
        if (preg_match('/((?:\+62|62|0)8[\d\s\-]{7,14}\d)/', $clean, $m)) {
            $phone = normalize_phone($m[1]);
        }

        // Tipe kamar (4 tipe resmi)
        $roomType = null;
        if (preg_match('/\b(tera\s*house|teras\s*house|villa|th-?1)\b/i', $lower)) {
            $roomType = 'tera-house';
        } elseif (preg_match('/\b(mezanin|mezzanine)\b/i', $lower)) {
            $roomType = 'mezanin';
        } elseif (preg_match('/\b(kipas|standard\s*room\s*kipas|standard\s*kipas)\b/i', $lower)) {
            $roomType = 'standard-room-kipas';
        } elseif (preg_match('/\b(standard\s*room\s*ac|standard\s*ac|kamar\s*ac|\bac\b)\b/i', $lower)) {
            $roomType = 'standard-room-ac';
        }

        // Jumlah tamu
        $guestCount = null;
        if (preg_match('/(?:jumlah\s*tamu\s*[:\-]?\s*|untuk\s+|ber\s*)(\d{1,2})\s*(?:orang|org|tamu|pax|dewasa)/i', $clean, $m)) {
            $guestCount = (int) $m[1];
        }

        // Kendaraan
        $vehicle = null;
        if (preg_match('/(?:kendaraan\s*[:\-]\s*|bawa\s+|naik\s+)(mobil|motor|bus|elf|hiace|tanpa\s+kendaraan|tidak\s+bawa)[^\n\r,]*/i', $clean, $m)) {
            $candidate = trim($m[0]);
            $candidate = preg_replace('/^(?:kendaraan\s*[:\-]\s*|bawa\s+|naik\s+)/i', '', $candidate);
            if (! Str::contains(Str::lower($candidate), ['(motor'])) {
                $vehicle = Str::ucfirst(trim($candidate));
            }
        }

        // Jam check-in & check-out
        $checkInTime = null;
        $checkOutTime = null;
        if (preg_match('/check[\s\-]?in[^\n\r]*?(?:pukul|jam|\()\s*(\d{1,2})[:\.](\d{2})/i', $clean, $m)) {
            $checkInTime = sprintf('%02d:%02d', (int) $m[1], (int) $m[2]);
        }
        if (preg_match('/check[\s\-]?out[^\n\r]*?(?:pukul|jam|\()\s*(\d{1,2})[:\.](\d{2})/i', $clean, $m)) {
            $checkOutTime = sprintf('%02d:%02d', (int) $m[1], (int) $m[2]);
        }

        // Tanggal (YYYY-MM-DD, DD/MM/YYYY, atau "12 Desember 2026")
        $dates = $this->extractDates($clean);
        $checkIn = $dates[0] ?? null;
        $checkOut = $dates[1] ?? null;

        // Durasi malam eksplisit
        $nights = null;
        if (preg_match('/(\d{1,2})\s*malam/i', $clean, $m)) {
            $nights = (int) $m[1];
        }
        if ($checkIn && ! $checkOut && $nights !== null && $nights > 0) {
            $checkOut = Carbon::parse($checkIn)->addDays($nights)->toDateString();
        } elseif ($checkIn && $checkOut && $nights === null) {
            $nights = AvailabilityService::nights($checkIn, $checkOut);
        }

        return [
            'guest_name' => $name,
            'guest_city' => $city,
            'guest_phone' => $phone,
            'check_in' => $checkIn,
            'check_in_time' => $checkInTime,
            'check_out' => $checkOut,
            'check_out_time' => $checkOutTime,
            'nights' => $nights,
            'room_type' => $roomType,
            'guest_count' => $guestCount,
            'vehicle' => $vehicle,
        ];
    }

    /** @return array<int, string> */
    private function extractDates(string $text): array
    {
        $months = [
            'januari' => 1, 'jan' => 1,
            'februari' => 2, 'feb' => 2,
            'maret' => 3, 'mar' => 3,
            'april' => 4, 'apr' => 4,
            'mei' => 5,
            'juni' => 6, 'jun' => 6,
            'juli' => 7, 'jul' => 7,
            'agustus' => 8, 'agu' => 8, 'ags' => 8,
            'september' => 9, 'sep' => 9, 'sept' => 9,
            'oktober' => 10, 'okt' => 10,
            'november' => 11, 'nov' => 11,
            'desember' => 12, 'des' => 12,
        ];

        $found = [];

        // 1. Format YYYY-MM-DD atau DD/MM/YYYY
        if (preg_match_all('/(\d{4}-\d{2}-\d{2})|(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})/', $text, $m, PREG_SET_ORDER)) {
            foreach ($m as $hit) {
                $found[] = ! empty($hit[1]) ? $hit[1] : sprintf('%04d-%02d-%02d', (int) $hit[4], (int) $hit[3], (int) $hit[2]);
            }
        }

        // 2. Format "10 Desember 2026" atau "10 Nov"
        $monthPattern = implode('|', array_keys($months));
        if (preg_match_all('/\b(\d{1,2})\s+('.$monthPattern.')(?:\s+(\d{4}))?\b/iu', $text, $m, PREG_SET_ORDER)) {
            foreach ($m as $hit) {
                $day = (int) $hit[1];
                $mon = $months[Str::lower($hit[2])] ?? 1;
                $year = ! empty($hit[3]) ? (int) $hit[3] : (int) now()->year;
                $dateStr = sprintf('%04d-%02d-%02d', $year, $mon, $day);
                if (! in_array($dateStr, $found, true)) {
                    $found[] = $dateStr;
                }
            }
        }

        return array_values($found);
    }

    private function finalize(array $raw, string $mode, string $notice): array
    {
        $normalized = [
            'guest_name' => $this->nonEmpty($raw['guest_name'] ?? $raw['nama'] ?? null),
            'guest_city' => $this->nonEmpty($raw['guest_city'] ?? $raw['asal_kota'] ?? $raw['city'] ?? null),
            'guest_phone' => $this->nonEmpty($raw['guest_phone'] ?? null),
            'check_in' => $this->nonEmpty($raw['check_in'] ?? null),
            'check_in_time' => $this->nonEmpty($raw['check_in_time'] ?? null),
            'check_out' => $this->nonEmpty($raw['check_out'] ?? null),
            'check_out_time' => $this->nonEmpty($raw['check_out_time'] ?? null),
            'nights' => isset($raw['nights']) && $raw['nights'] !== '' && $raw['nights'] !== null ? (int) $raw['nights'] : null,
            'room_type' => $this->normalizeRoomType($raw['room_type'] ?? $raw['tipe_kamar'] ?? null),
            'guest_count' => isset($raw['guest_count']) && $raw['guest_count'] !== '' && $raw['guest_count'] !== null ? (int) $raw['guest_count'] : null,
            'vehicle' => $this->nonEmpty($raw['vehicle'] ?? $raw['kendaraan'] ?? null),
        ];

        if ($normalized['check_in'] && $normalized['check_out'] && $normalized['nights'] === null) {
            $normalized['nights'] = AvailabilityService::nights($normalized['check_in'], $normalized['check_out']);
        }

        $normalized['rental_type'] = ($normalized['check_in'] && $normalized['check_out'] && $normalized['check_in'] === $normalized['check_out'])
            ? 'transit'
            : 'harian';

        $missingFields = [];
        $missingLabels = [];
        foreach (self::TRACKED_FIELDS as $key => $label) {
            if ($normalized[$key] === null || $normalized[$key] === '') {
                $missingFields[] = $key;
                $missingLabels[] = $label;
            }
        }

        return [
            'extracted' => $normalized,
            'missing_fields' => $missingFields,
            'missing_labels' => $missingLabels,
            'mode' => $mode,
            'notice' => $notice,
        ];
    }

    private function normalizeRoomType(?string $value): ?string
    {
        if (! $value) {
            return null;
        }
        $v = Str::lower(trim($value));

        if (in_array($v, ['standard-room-ac', 'standard-room-kipas', 'mezanin', 'tera-house'], true)) {
            return $v;
        }
        if (Str::contains($v, ['tera', 'villa', 'th1'])) {
            return 'tera-house';
        }
        if (Str::contains($v, ['mezanin', 'mezzanine'])) {
            return 'mezanin';
        }
        if (Str::contains($v, ['kipas'])) {
            return 'standard-room-kipas';
        }
        if (Str::contains($v, ['ac'])) {
            return 'standard-room-ac';
        }

        return null;
    }

    private function nonEmpty(mixed $val): ?string
    {
        $str = trim((string) ($val ?? ''));

        return $str !== '' ? $str : null;
    }

    private function log(string $input, array $output, string $status, float $start): void
    {
        $ms = (int) round((microtime(true) - $start) * 1000);
        AiLog::record('booking_extract', $input, $output, $status, $ms);
    }
}
