<?php

namespace App\Consumer;

use App\Services\StockService;
use Company\Consumer\MessageHandler;
use Company\EventBus\Envelope;

class StockMessageHandler implements MessageHandler
{
    public function __construct(
        public StockService $stockService,
    ) {}

    public function handle(Envelope $envelope): void
    {
        match ($envelope->eventType) {
            'order.created' => $this->stockService->reserve($envelope->data),
            'payment.succeeded' => $this->stockService->deduct($envelope->data),
            'order.cancelled' => $this->stockService->release($envelope->data),
            default => null,
        };
    }
}
