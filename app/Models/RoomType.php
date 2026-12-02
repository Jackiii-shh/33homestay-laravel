<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class RoomType extends Model
{
    protected $fillable = [
        'name', 'slug', 'capacity', 'price_per_night', 'weekend_price_per_night', 'description',
        'facilities', 'is_active', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'facilities' => 'array',
            'is_active' => 'boolean',
            'capacity' => 'integer',
            'price_per_night' => 'integer',
            'weekend_price_per_night' => 'integer',
        ];
    }

    public function rooms(): HasMany
    {
        return $this->hasMany(Room::class);
    }

    /** Harga weekend efektif (Sabtu & Minggu malam); fallback ke harga weekday bila null. */
    public function effectiveWeekendPrice(): int
    {
        return (int) ($this->weekend_price_per_night ?? $this->price_per_night);
    }

    /** Apakah tipe kamar ini memiliki harga weekend yang berbeda dari weekday. */
    public function hasDifferentWeekendPrice(): bool
    {
        return $this->effectiveWeekendPrice() !== (int) $this->price_per_night;
    }

    /** Harga terendah di antara weekday dan weekend (untuk tampilan "Mulai dari"). */
    public function startingPrice(): int
    {
        return min((int) $this->price_per_night, $this->effectiveWeekendPrice());
    }

    /**
     * Tarif per malam untuk tanggal menginap tertentu.
     * Weekend = Sabtu & Minggu malam; Weekday = Senin–Jumat malam.
     */
    public function priceForNight(Carbon|string $date): int
    {
        return Carbon::parse($date)->isWeekend()
            ? $this->effectiveWeekendPrice()
            : (int) $this->price_per_night;
    }

    /**
     * Hitung rincian dan total biaya menginap untuk rentang [check_in, check_out).
     *
     * @return array{
     *     nights: int,
     *     weekday_nights: int,
     *     weekend_nights: int,
     *     weekday_rate: int,
     *     weekend_rate: int,
     *     total_price: int,
     *     average_price_per_night: int,
     *     breakdown_text: string
     * }
     */
    public function calculateStayPricing(Carbon|string $checkIn, Carbon|string $checkOut): array
    {
        $cursor = Carbon::parse($checkIn)->startOfDay();
        $end = Carbon::parse($checkOut)->startOfDay();

        $weekdayNights = 0;
        $weekendNights = 0;

        while ($cursor->lt($end)) {
            if ($cursor->isWeekend()) {
                $weekendNights++;
            } else {
                $weekdayNights++;
            }
            $cursor->addDay();
        }

        $nights = $weekdayNights + $weekendNights;
        $weekdayRate = (int) $this->price_per_night;
        $weekendRate = $this->effectiveWeekendPrice();
        $totalPrice = ($weekdayNights * $weekdayRate) + ($weekendNights * $weekendRate);
        $avgPrice = $nights > 0 ? (int) round($totalPrice / $nights) : $weekdayRate;

        return [
            'nights' => $nights,
            'weekday_nights' => $weekdayNights,
            'weekend_nights' => $weekendNights,
            'weekday_rate' => $weekdayRate,
            'weekend_rate' => $weekendRate,
            'total_price' => $totalPrice,
            'average_price_per_night' => $avgPrice,
            'breakdown_text' => self::formatPriceBreakdown($weekdayNights, $weekendNights, $weekdayRate, $weekendRate),
        ];
    }

    public static function formatPriceBreakdown(int $weekdayNights, int $weekendNights, int $weekdayRate, int $weekendRate): string
    {
        $totalNights = $weekdayNights + $weekendNights;
        if ($totalNights <= 0) {
            return '0 malam';
        }

        if ($weekdayRate === $weekendRate) {
            return $totalNights.' malam × '.rupiah($weekdayRate);
        }

        $parts = [];
        if ($weekdayNights > 0) {
            $parts[] = $weekdayNights.' malam weekday × '.rupiah($weekdayRate);
        }
        if ($weekendNights > 0) {
            $parts[] = $weekendNights.' malam weekend × '.rupiah($weekendRate);
        }

        return implode(' + ', $parts);
    }
}
