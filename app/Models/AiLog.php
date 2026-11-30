<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Riwayat hasil pemanggilan layanan AI lewat back-end (tanpa nomor telepon).
 */
class AiLog extends Model
{
    protected $fillable = [
        'service_type',
        'input_text',
        'output_payload',
        'status',
        'response_time_ms',
        'user_id',
    ];

    protected function casts(): array
    {
        return [
            'response_time_ms' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Sensor seluruh pola nomor telepon (+62 / 628 / 08xx) sebelum disimpan ke database.
     */
    public static function sanitizePhone(?string $text): string
    {
        $clean = trim((string) $text);
        if ($clean === '') {
            return '';
        }

        return (string) preg_replace(
            '/(?:\+62|62|0)8[\d\s\-]{7,15}\d/',
            '[NO_HP_DISENSOR]',
            $clean
        );
    }

    public static function record(
        string $serviceType,
        string $input,
        mixed $output,
        string $status = 'success',
        int $responseTimeMs = 0,
        ?int $userId = null
    ): self {
        $payload = is_string($output)
            ? $output
            : json_encode($output, JSON_UNESCAPED_UNICODE);

        return static::create([
            'service_type' => $serviceType,
            'input_text' => Str::limit(static::sanitizePhone($input), 2000, ''),
            'output_payload' => Str::limit((string) $payload, 4000, ''),
            'status' => $status,
            'response_time_ms' => max(0, $responseTimeMs),
            'user_id' => $userId ?? auth()->id(),
        ]);
    }
}
