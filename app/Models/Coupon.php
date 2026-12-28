<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Coupon extends Model
{
    protected $fillable = [
        'code',
        'type',
        'value',
        'min_order',
        'uses',
        'max_uses',
        'is_active',
    ];

    protected $casts = [
        'value' => 'float',
        'min_order' => 'float',
        'is_active' => 'boolean',
    ];
}
