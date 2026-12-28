<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WcWebhook extends Model
{
    protected $fillable = [
        'name',
        'status',
        'topic',
        'delivery_url',
        'secret',
        'api_version',
    ];
}
