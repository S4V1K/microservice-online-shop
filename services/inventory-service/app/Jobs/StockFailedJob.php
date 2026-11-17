<?php

namespace App\Jobs;

use Company\EventBus\Envelope;
use Company\EventBus\EventBus;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class StockFailedJob implements ShouldQueue
{
    use Queueable;

    public function __construct(private array $data, private $orderId, private string $routingKey) {}

    public function handle(): void
    {
        app(EventBus::class)->publish(Envelope::make($this->routingKey, [
            'order_id' => $this->orderId,
            'items' => $this->data['items'] ?? [],
            'reason' => $this->data['error_message'] ?? 'insufficient stock',
        ]));
    }
}