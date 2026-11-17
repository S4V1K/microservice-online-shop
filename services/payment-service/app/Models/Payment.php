<?php

namespace App\Models;

use App\Enums\CurrencyEnum;
use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    protected $fillable = [
        'order_id',
        'amount',
        'currency',
        'status',
        'bank_payment_id',
    ];

    protected $casts = [
        'currency' => CurrencyEnum::class,
        'status' => PaymentStatus::class,
    ];
}
