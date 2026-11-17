<?php

namespace App\Enums;

enum SagaState: string
{
    case CREATED = 'CREATED';
    case STOCK_RESERVED = 'STOCK_RESERVED';
    case PAYMENT_SUCCEEDED = 'PAYMENT_SUCCEEDED';
    case CANCELLED = 'CANCELLED';
    case FAILED = 'FAILED';
}
