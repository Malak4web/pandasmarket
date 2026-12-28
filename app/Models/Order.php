<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    protected $fillable = [
        'order_number',
        'taager_order_id',
        'taager_status',
        'taager_sync_status',
        'taager_response',
        'customer_name',
        'customer_phone',
        'customer_alt_phone',
        'governorate_id',
        'governorate_name',
        'city_zone',
        'address',
        'notes',
        'subtotal',
        'discount_amount',
        'shipping_fee',
        'total',
        'total_profit',
        'coupon_code',
        'status',
        'source_product_id',
        'upsell_accepted',
    ];

    protected $casts = [
        'taager_response' => 'array',
        'subtotal' => 'float',
        'discount_amount' => 'float',
        'shipping_fee' => 'float',
        'total' => 'float',
        'total_profit' => 'float',
        'upsell_accepted' => 'boolean',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function governorate(): BelongsTo
    {
        return $this->belongsTo(Governorate::class);
    }
}
