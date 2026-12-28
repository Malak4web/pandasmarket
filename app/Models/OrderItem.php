<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{
    protected $fillable = [
        'order_id',
        'product_id',
        'taager_sku',
        'title',
        'variant_label',
        'quantity',
        'unit_price',
        'wholesale_price',
        'line_total',
        'is_upsell',
    ];

    protected $casts = [
        'unit_price' => 'float',
        'wholesale_price' => 'float',
        'line_total' => 'float',
        'is_upsell' => 'boolean',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
