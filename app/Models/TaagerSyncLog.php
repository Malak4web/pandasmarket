<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TaagerSyncLog extends Model
{
    protected $fillable = [
        'action',
        'status',
        'summary',
        'request_payload',
        'response_payload',
        'error_message',
    ];

    protected $casts = [
        'request_payload' => 'array',
        'response_payload' => 'array',
    ];
}
