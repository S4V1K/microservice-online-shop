<?php

namespace App\Exceptions;

use Exception;

class NoStatusException extends Exception
{
    public function __construct(private readonly int $paymentId, private readonly string $status)
    {
        parent::__construct("No status for payment {$paymentId}: {$status}");
    }

    public function context()
    {
        return ['message' => 'No status', 'payment_id' => $this->paymentId, 'status' => $this->status];
    }
}
