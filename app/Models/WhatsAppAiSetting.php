<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WhatsAppAiSetting extends Model
{
    protected $table = 'whatsapp_ai_settings';

    protected $fillable = [
        'enabled',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
        ];
    }

    public static function current(): self
    {
        return static::query()->findOrFail(1);
    }
}
