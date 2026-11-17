<?php

namespace App\Broadcasting;

class Channels
{
    public const ORDERS = 'user.{id}.orders';

    public const RECEIPTS = 'user.{id}.receipts';

    public static function orders(int $id): string
    {
        return str_replace('{id}', (string) $id, self::ORDERS);
    }

    public static function receipts(int $id): string
    {
        return str_replace('{id}', (string) $id, self::RECEIPTS);
    }
}
