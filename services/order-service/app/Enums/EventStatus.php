<?php

namespace App\Enums;

enum EventStatus: string
{
    case PROCESSED = 'PROCESSED';
    case FAILED = 'FAILED';
    case CANCELLED = 'CANCELLED';
    case PENDING = 'PENDING';
    case PAID = 'PAID';
}
