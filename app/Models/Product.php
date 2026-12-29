<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    protected $fillable = [
        'taager_product_id',
        'taager_sku',
        'category_id',
        'title',
        'slug',
        'short_pitch',
        'description',
        'features',
        'faqs',
        'reviews',
        'primary_image',
        'gallery',
        'variants',
        'taager_wholesale_price',
        'selling_price',
        'base_selling_price',
        'compare_at_price',
        'profit',
        'bundle_offers',
        'stock',
        'confirmation_rate',
        'badge',
        'is_featured',
        'is_active',
        'taager_raw',
        'synced_at',
    ];

    protected $casts = [
        'features' => 'array',
        'faqs' => 'array',
        'reviews' => 'array',
        'gallery' => 'array',
        'variants' => 'array',
        'bundle_offers' => 'array',
        'taager_raw' => 'array',
        'taager_wholesale_price' => 'float',
        'selling_price' => 'float',
        'base_selling_price' => 'float',
        'compare_at_price' => 'float',
        'profit' => 'float',
        'is_featured' => 'boolean',
        'is_active' => 'boolean',
        'synced_at' => 'datetime',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function crossSellLinks(): HasMany
    {
        return $this->hasMany(ProductCrossSell::class, 'product_id')->orderBy('sort_order');
    }
}
