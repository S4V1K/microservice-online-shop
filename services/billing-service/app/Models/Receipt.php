<?php

namespace App\Models;

use App\Enums\ReceiptStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Receipt extends Model
{
    use HasFactory;

    protected $fillable = [
        'items',
        'status',
        'order_id',
        'user_id',
        'total',
        'tax_total',
        'currency',
    ];

    protected $casts = [
        'items' => 'array',
        'status' => ReceiptStatus::class,
    ];
}
