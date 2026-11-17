<?php

namespace App\Consumer;

use App\Services\PaymentService;
use Company\Consumer\MessageHandler;
use Company\EventBus\Envelope;

class PaymentMessageHandler implements MessageHandler
{
    public function __construct(private PaymentService $service) {}

    public function handle(Envelope $envelope): void
    {
        match ($envelope->eventType) {
            'order.awaiting_payment' => $this->service->store($envelope->data),
            default => null,
        };
    }
}
