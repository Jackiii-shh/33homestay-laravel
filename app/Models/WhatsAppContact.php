<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WhatsAppContact extends Model
{
    protected $table = 'whatsapp_contacts';

    protected $fillable = [
        'waba_id',
        'phone_number_id',
        'user_id',
        'parent_user_id',
        'phone_number',
        'first_name',
        'full_name',
        'username',
        'synced_at',
    ];

    protected function casts(): array
    {
        return [
            'phone_number' => 'encrypted',
            'first_name' => 'encrypted',
            'full_name' => 'encrypted',
            'username' => 'encrypted',
            'synced_at' => 'datetime',
        ];
    }
}
