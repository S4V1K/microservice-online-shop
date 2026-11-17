<?php

namespace App\Exceptions;

use Exception;

class NoPriceException extends Exception
{
    public function __construct(private readonly int $productId)
    {
        parent::__construct("No price for {$productId}");
    }

    public function context()
    {
        return ['message' => 'No price', 'product_id' => $this->productId];
    }
}
