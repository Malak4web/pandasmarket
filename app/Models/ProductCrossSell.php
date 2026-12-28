<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductCrossSell extends Model
{
    protected $fillable = [
        'product_id',
        'cross_sell_product_id',
        'type',
        'discount_percent',
        'pitch',
        'sort_order',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function crossSellProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'cross_sell_product_id');
    }
}
