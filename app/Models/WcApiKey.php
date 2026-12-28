<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WcApiKey extends Model
{
    protected $fillable = [
        'app_name',
        'external_user_id',
        'consumer_key',
        'consumer_secret',
        'permissions',
        'callback_url',
        'return_url',
        'last_used_at',
    ];

    protected $casts = [
        'last_used_at' => 'datetime',
    ];
}
