<?php

namespace App\Models;

use App\Enums\EventStatus;
use App\Enums\SagaState;
use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    protected $fillable = ['user_id', 'total', 'status', 'saga_state', 'items'];

    protected $casts = ['items' => 'array',
        'saga_state' => SagaState::class,
        'status' => EventStatus::class,
    ];
}
