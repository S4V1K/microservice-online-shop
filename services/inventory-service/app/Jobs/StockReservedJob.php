<?php

namespace App\Jobs;

use Company\EventBus\Envelope;
use Company\EventBus\EventBus;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class StockReservedJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public array $data, public string $routingKey) {}

    public function handle(): void
    {
        app(EventBus::class)->publish(Envelope::make($this->routingKey, [
            'order_id' => $this->data['order_id'],
            'items' => $this->data['items'],
        ]));
    }
}
