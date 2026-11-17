<?php

namespace App\Exceptions;

use Exception;

class CartQuantityLimitExceeded extends Exception
{
    public function __construct(private readonly int $userId, private readonly int $productId)
    {
        parent::__construct("User {$userId} ordered too many {$productId}");
    }

    public function context()
    {
        return [
            'message' => 'Too many items were ordered',
            'user_id' => $this->userId,
            'product_id' => $this->productId,
        ];
    }
}
