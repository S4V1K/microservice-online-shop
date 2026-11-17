<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SagaEvent extends Model
{
    protected $fillable = ['order_id', 'event_id', 'event_type', 'payload', 'status'];

    protected $casts = ['payload' => 'array'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
