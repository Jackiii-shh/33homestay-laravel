<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class WhatsAppIntegration extends Model
{
    protected $table = 'whatsapp_integrations';

    public const PRIMARY_KEY = 'primary';
    public const STATUS_CONNECTED = 'CONNECTED';
    public const STATUS_DISCONNECTED = 'DISCONNECTED';
    public const STATUS_ERROR = 'ERROR';
    public const STATUS_PENDING = 'PENDING';

    protected $fillable = [
        'integration_key',
        'waba_id',
        'phone_number_id',
        'business_name',
        'display_phone_number',
        'platform_type',
        'is_on_biz_app',
        'status',
        'access_token',
        'access_token_expires_at',
        'coexistence_connected_at',
        'last_checked_at',
        'last_webhook_received_at',
        'last_webhook_field',
        'contacts_sync_status',
        'contacts_sync_request_id',
        'contacts_sync_requested_at',
        'contacts_sync_consented_at',
        'contacts_sync_consented_by',
        'history_sync_status',
        'history_sync_request_id',
        'history_sync_progress',
        'history_sync_requested_at',
        'history_sync_consented_at',
        'history_sync_consented_by',
    ];

    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'is_on_biz_app' => 'boolean',
            'access_token_expires_at' => 'datetime',
            'coexistence_connected_at' => 'datetime',
            'last_checked_at' => 'datetime',
            'last_webhook_received_at' => 'datetime',
            'contacts_sync_requested_at' => 'datetime',
            'contacts_sync_consented_at' => 'datetime',
            'history_sync_requested_at' => 'datetime',
            'history_sync_consented_at' => 'datetime',
        ];
    }

    public function scopePrimary(Builder $query): Builder
    {
        return $query->where('integration_key', self::PRIMARY_KEY);
    }

    public function scopeConnected(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_CONNECTED);
    }
}
