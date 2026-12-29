<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Governorate extends Model
{
    protected $fillable = [
        'taager_province_id',
        'safka_city_id',
        'name',
        'shipping_fee',
        'delivery_days',
        'is_active',
    ];

    protected $casts = [
        'shipping_fee' => 'float',
        'is_active' => 'boolean',
    ];
}
