<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OutboxEvent extends Model
{
    protected $fillable = [
        'event_id',
        'routing_key',
        'payload',
        'published_at',
        'attempts',
    ];

    protected $casts = [
        'payload' => 'array',
        'published_at' => 'datetime',
        'attempts' => 'integer',
    ];
}
