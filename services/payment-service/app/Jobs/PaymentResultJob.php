<?php

namespace App\Jobs;

use App\Enums\PaymentStatus;
use Company\EventBus\Envelope;
use Company\EventBus\EventBus;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class PaymentResultJob implements ShouldQueue
{
    use Queueable;

    private string $routingKey = 'payment.';

    public function __construct(private readonly int $orderId, PaymentStatus $status)
    {
        $this->routingKey = $this->routingKey.strtolower($status->value);
    }

    public function handle(): void
    {
        app(EventBus::class)->publish(Envelope::make($this->routingKey, [
            'order_id' => $this->orderId,
        ]));
    }
}
