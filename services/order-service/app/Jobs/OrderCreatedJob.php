<?php

namespace App\Jobs;

use App\Models\Order;
use Company\EventBus\Envelope;
use Company\EventBus\EventBus;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class OrderCreatedJob implements ShouldQueue
{
    use Queueable;

    private string $routingKey = 'order.created';

    public function __construct(private int $id) {}

    public function handle(): void
    {
        $order = Order::findOrFail($this->id);
        app(EventBus::class)->publish(Envelope::make($this->routingKey, [
            'order_id' => $order->id,
            'items' => $order->items,
            'user_id' => $order->user_id,
        ]));
    }
}
