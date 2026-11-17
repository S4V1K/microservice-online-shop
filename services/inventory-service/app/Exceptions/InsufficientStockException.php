<?php

namespace App\Exceptions;

use Exception;

class InsufficientStockException extends Exception
{
    public function __construct(private readonly int $qty)
    {
        parent::__construct("Insufficient stock for qty {$qty}");
    }

    public function context()
    {
        return ['message' => 'Insufficient stock', 'qty' => $this->qty];
    }
}
