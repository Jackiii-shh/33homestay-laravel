<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WhatsAppWebhookBatch extends Model
{
    protected $table = 'whatsapp_webhook_batches';

    protected $fillable = [
        'waba_id',
        'phone_number_id',
        'field',
        'payload',
        'status',
        'processed_items',
        'error_type',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'encrypted:array',
            'processed_items' => 'integer',
            'processed_at' => 'datetime',
        ];
    }
}
