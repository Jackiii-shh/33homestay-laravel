<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

class RoomType extends Model
{
    public const DEFAULT_PHOTO_FALLBACK = 'https://images.unsplash.com/photo-1611892440504-42a792e24d32?auto=format&fit=crop&w=800&q=80';

    public const DEFAULT_PHOTOS = [
        'standard-room-ac' => 'https://images.unsplash.com/photo-1611892440504-42a792e24d32?auto=format&fit=crop&w=800&q=80',
        'standard-room-kipas' => 'https://images.unsplash.com/photo-1598928506311-c55ded91a20c?auto=format&fit=crop&w=800&q=80',
        'mezanin' => 'https://images.unsplash.com/photo-1582719478250-c89cae4dc85b?auto=format&fit=crop&w=800&q=80',
        'tera-house' => 'https://images.unsplash.com/photo-1564013799919-ab600027ffc6?auto=format&fit=crop&w=800&q=80',
    ];

    protected $fillable = [
        'name', 'slug', 'capacity', 'price_per_night', 'weekend_price_per_night', 'description',
        'facilities', 'photo_path', 'is_active', 'sort_order',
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

    /** Apakah tipe kamar ini memiliki foto unggahan khusus. */
    public function hasCustomPhoto(): bool
    {
        return ! empty($this->photo_path) && Storage::disk('public')->exists($this->photo_path);
    }

    /** URL foto tipe kamar untuk halaman publik maupun dashboard. */
    public function photoUrl(): string
    {
        if ($this->hasCustomPhoto()) {
            return route('room-types.photo', [
                'roomType' => $this->id,
                'v' => $this->updated_at?->timestamp ?? 0,
            ]);
        }

        return self::DEFAULT_PHOTOS[$this->slug] ?? self::DEFAULT_PHOTO_FALLBACK;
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
