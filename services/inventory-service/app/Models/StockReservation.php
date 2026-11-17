<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockReservation extends Model
{
    protected $fillable = [
        'product_id',
        'qty',
        'order_id',
        'expires_at',
        'status',
    ];
}
