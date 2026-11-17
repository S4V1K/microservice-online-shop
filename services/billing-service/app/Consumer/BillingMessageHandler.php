<?php

namespace App\Consumer;

use App\Services\BillingService;
use Company\Consumer\MessageHandler;
use Company\EventBus\Envelope;
use Illuminate\Support\Facades\Http;

class BillingMessageHandler implements MessageHandler
{
    /**
     * Create a new class instance.
     */
    public function __construct(private BillingService $service)
    {
        //
    }

    public function handle(Envelope $envelope): void
    {
        match ($envelope->eventType) {
            'payment.succeeded' => $this->billing($envelope->data),
            default => null,
        };
    }

    private function billing(array $data): void
    {
        $response = Http::get(config('services.order.url').'/api/v1/order/'.$data['order_id']);
        $response->throw();
        $this->service->receiptForOrder($response->json('data'));
    }
}
