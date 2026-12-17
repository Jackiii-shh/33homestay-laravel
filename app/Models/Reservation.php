<?php

namespace App\Models;

use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Reservation extends Model
{
    public const STATUS_PENDING = 'pending_dp';
    public const STATUS_CONFIRMED = 'confirmed';
    public const STATUS_CHECKED_IN = 'checked_in';
    public const STATUS_CHECKED_OUT = 'checked_out';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_NO_SHOW = 'no_show';

    /** Status yang MEMBLOKIR tanggal kamar (dipakai validasi bentrok). */
    public const ACTIVE_STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_CONFIRMED,
        self::STATUS_CHECKED_IN,
    ];

    /** [label, kelas Tailwind badge] */
    public const STATUS_META = [
        self::STATUS_PENDING => ['Menunggu DP', 'bg-amber-50 text-amber-800 ring-amber-600/20'],
        self::STATUS_CONFIRMED => ['Terkonfirmasi', 'bg-sky-50 text-sky-800 ring-sky-600/20'],
        self::STATUS_CHECKED_IN => ['Check-in', 'bg-emerald-50 text-emerald-800 ring-emerald-600/20'],
        self::STATUS_CHECKED_OUT => ['Selesai', 'bg-slate-100 text-slate-700 ring-slate-500/20'],
        self::STATUS_CANCELLED => ['Dibatalkan', 'bg-rose-50 text-rose-800 ring-rose-600/20'],
        self::STATUS_NO_SHOW => ['No-show', 'bg-orange-50 text-orange-800 ring-orange-600/20'],
    ];

    public const RENTAL_TYPE_HARIAN = 'harian';
    public const RENTAL_TYPE_TRANSIT = 'transit';

    public const CHANNELS = [
        'whatsapp' => 'WhatsApp Business',
        'agoda' => 'Agoda (OTA)',
        'tiketcom' => 'Tiket.com (OTA)',
        'traveloka' => 'Traveloka (OTA)',
        'walk_in' => 'Walk-in',
    ];

    /** Kanal OTA: sudah terbayar via OTA & tanggal tidak perlu diblokir manual di OTA. */
    public const OTA_CHANNELS = ['agoda', 'tiketcom', 'traveloka'];

    protected $fillable = [
        'code', 'room_id', 'guest_name', 'guest_city', 'guest_phone', 'guest_count',
        'check_in', 'check_out', 'check_in_time', 'check_out_time', 'nights', 'weekday_nights', 'weekend_nights',
        'price_per_night', 'weekday_rate', 'weekend_rate', 'total_price',
        'status', 'channel', 'rental_type', 'cash_flow_status', 'dp_deadline', 'ota_blocked_at', 'ota_unblocked_at',
        'notes', 'cancel_reason', 'refund_amount', 'dp_forfeited',
        'checked_in_at', 'checked_out_at', 'cancelled_at', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'check_in' => DateOnly::class,
            'check_out' => DateOnly::class,
            'dp_deadline' => 'datetime',
            'ota_blocked_at' => 'datetime',
            'ota_unblocked_at' => 'datetime',
            'checked_in_at' => 'datetime',
            'checked_out_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'dp_forfeited' => 'boolean',
            'guest_count' => 'integer',
            'nights' => 'integer',
            'weekday_nights' => 'integer',
            'weekend_nights' => 'integer',
            'price_per_night' => 'integer',
            'weekday_rate' => 'integer',
            'weekend_rate' => 'integer',
            'total_price' => 'integer',
            'refund_amount' => 'integer',
        ];
    }

    // ---------------------------------------------------------------- relasi
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    // --------------------------------------------------------------- helper
    public static function generateCode(): string
    {
        do {
            $code = 'RSV-'.now()->format('ymd').'-'.strtoupper(Str::random(4));
        } while (static::where('code', $code)->exists());

        return $code;
    }

    public function statusLabel(): string
    {
        return self::STATUS_META[$this->status][0] ?? $this->status;
    }

    public function statusClasses(): string
    {
        return 'inline-flex items-center whitespace-nowrap ring-inset '.(self::STATUS_META[$this->status][1] ?? 'bg-slate-100 text-slate-700 ring-slate-500/20');
    }

    public function channelLabel(): string
    {
        return self::CHANNELS[$this->channel] ?? $this->channel;
    }

    public function isActiveBooking(): bool
    {
        return in_array($this->status, self::ACTIVE_STATUSES, true);
    }

    public function isOtaChannel(): bool
    {
        return in_array($this->channel, self::OTA_CHANNELS, true);
    }

    /** Total yang sudah dibayar (pakai relasi yang sudah dimuat bila ada). */
    public function getPaidAmountAttribute(): int
    {
        if (array_key_exists('payments_sum_amount', $this->attributes)) {
            return (int) $this->attributes['payments_sum_amount'];
        }

        return (int) ($this->relationLoaded('payments')
            ? $this->payments->sum('amount')
            : $this->payments()->sum('amount'));
    }

    public function getBalanceAttribute(): int
    {
        return max(0, (int) $this->total_price - $this->paid_amount);
    }

    /** belum_bayar | dp | lunas */
    public function getPaymentStatusAttribute(): string
    {
        $paid = $this->paid_amount;

        if ($paid <= 0) {
            return 'belum_bayar';
        }

        return $paid >= $this->total_price ? 'lunas' : 'dp';
    }

    public function paymentStatusLabel(): string
    {
        return ['belum_bayar' => 'Belum bayar', 'dp' => 'DP', 'lunas' => 'Lunas'][$this->payment_status];
    }

    public function paymentStatusClasses(): string
    {
        return 'inline-flex items-center whitespace-nowrap ring-inset '.[
            'belum_bayar' => 'bg-rose-50 text-rose-800 ring-rose-600/20',
            'dp' => 'bg-amber-50 text-amber-800 ring-amber-600/20',
            'lunas' => 'bg-emerald-50 text-emerald-800 ring-emerald-600/20',
        ][$this->payment_status];
    }

    /** DP minimum (dibulatkan ke atas). */
    public function minimumDp(): int
    {
        $pct = max(1, min(100, (int) config('homestay.dp_percentage', 50)));

        return (int) ceil($this->total_price * $pct / 100);
    }

    /** Batas jam check-in pada hari H (untuk penentuan no-show). */
    public function checkInCutoff(): \Illuminate\Support\Carbon
    {
        return \Illuminate\Support\Carbon::parse(
            $this->check_in->toDateString().' '.config('homestay.checkin_cutoff', '22:00')
        );
    }

    /** Perlu diblokir manual di OTA? (kanal WhatsApp / walk-in, reservasi aktif, belum diblokir) */
    public function needsOtaBlock(): bool
    {
        return ! $this->isOtaChannel()
            && $this->isActiveBooking()
            && $this->ota_blocked_at === null
            && $this->check_out->gte(today());
    }

    /** Perlu dibuka lagi di OTA? (batal / no-show setelah sempat diblokir) */
    public function needsOtaUnblock(): bool
    {
        return in_array($this->status, [self::STATUS_CANCELLED, self::STATUS_NO_SHOW], true)
            && $this->ota_blocked_at !== null
            && $this->ota_unblocked_at === null
            && $this->check_out->gte(today());
    }

    /** Apakah reservasi ini memiliki kombinasi malam weekday dan weekend dengan tarif berbeda. */
    public function hasMixedWeekdayWeekendRates(): bool
    {
        return $this->rental_type !== self::RENTAL_TYPE_TRANSIT
            && $this->weekday_nights > 0
            && $this->weekend_nights > 0
            && $this->weekday_rate !== null
            && $this->weekend_rate !== null
            && $this->weekday_rate !== $this->weekend_rate;
    }

    /** Ringkasan rincian tarif per malam (weekday/weekend atau transit). */
    public function priceBreakdownLabel(): string
    {
        if ($this->rental_type === self::RENTAL_TYPE_TRANSIT || (int) $this->nights === 0) {
            return 'Transit (Day-Use) · '.rupiah($this->total_price);
        }

        if ($this->weekday_nights !== null && $this->weekend_nights !== null
            && $this->weekday_rate !== null && $this->weekend_rate !== null
            && ($this->weekday_nights * $this->weekday_rate + $this->weekend_nights * $this->weekend_rate) === (int) $this->total_price) {
            return RoomType::formatPriceBreakdown(
                $this->weekday_nights,
                $this->weekend_nights,
                $this->weekday_rate,
                $this->weekend_rate,
            );
        }

        return $this->nights.' malam × '.rupiah($this->price_per_night);
    }

    /** Jam check-in berformat HH:MM untuk input HTML time. */
    public function checkInTimeInput(): string
    {
        if (! $this->check_in_time) {
            return '';
        }

        return substr((string) $this->check_in_time, 0, 5);
    }

    /** Jam check-in berformat "HH:MM WIB" untuk tampilan pengelola/invoice. */
    public function formattedCheckInTime(): ?string
    {
        $hhmm = $this->checkInTimeInput();

        return $hhmm !== '' ? $hhmm.' WIB' : null;
    }
}
