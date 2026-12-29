<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TaagerSetting extends Model
{
    protected $fillable = [
        'api_base_url',
        'country_code',
        'email',
        'taager_id',
        'api_key',
        'bearer_token',
        'password_encrypted',
        'default_markup_percent',
        'min_profit_egp',
        'free_shipping_threshold',
        'auto_push_orders',
        'webhook_secret',
        'cron_secret',
        'daily_sync_enabled',
        'daily_sync_time',
        'last_sync_at',
        'last_sync_status',
    ];

    protected $casts = [
        'free_shipping_threshold' => 'float',
        'auto_push_orders' => 'boolean',
        'daily_sync_enabled' => 'boolean',
        'last_sync_at' => 'datetime',
    ];

    public static function current(): self
    {
        return static::firstOrCreate(
            ['id' => 1],
            [
                'api_base_url' => config('taager.base_url', 'https://merchant.api.taager.com'),
                'country_code' => config('taager.country', 'EGY'),
                'email' => config('taager.email', 'amrsleeem1@gmail.com'),
                'taager_id' => config('taager.taager_id', '34439'),
                'api_key' => config('taager.api_key'),
                'bearer_token' => config('taager.bearer_token'),
                'default_markup_percent' => 35,
                'min_profit_egp' => 60,
                'free_shipping_threshold' => 999,
                'auto_push_orders' => true,
                'webhook_secret' => config('taager.webhook_secret', 'panda_taager_webhook_2026'),
            ]
        );
    }
}
