<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case PENDING = 'PENDING';
    case SUCCEEDED = 'SUCCEEDED';
    case FAILED = 'FAILED';
    case REFUNDED = 'REFUNDED';

    public static function match(string $string)
    {
        return match ($string) {
            'succeeded' => self::SUCCEEDED,
            'failed' => self::FAILED,
            'refunded' => self::REFUNDED,
            default => null,
        };
    }
}
