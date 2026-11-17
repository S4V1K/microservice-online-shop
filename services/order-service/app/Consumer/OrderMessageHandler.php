<?php

namespace App\Consumer;

use App\Services\Saga\SagaManager;
use Company\Consumer\MessageHandler;
use Company\EventBus\Envelope;

class OrderMessageHandler implements MessageHandler
{
    public function __construct(private SagaManager $sagaManager) {}

    public function handle(Envelope $envelope): void
    {
        match ($envelope->eventType) {
            'stock.reserved' => $this->sagaManager->handleEvent($envelope),
            'stock.reservation_failed' => $this->sagaManager->handleEvent($envelope),
            'payment.succeeded' => $this->sagaManager->handleEvent($envelope),
            'payment.failed' => $this->sagaManager->handleEvent($envelope),
            default => null,
        };

    }
}
