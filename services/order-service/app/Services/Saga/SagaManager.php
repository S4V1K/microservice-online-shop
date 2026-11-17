<?php

namespace App\Services\Saga;

use App\Enums\EventStatus;
use App\Enums\SagaState;
use App\Exceptions\InvalidSagaTransition;
use App\Jobs\OrderAwaitingPaymentJob;
use App\Jobs\OrderCancelledJob;
use App\Jobs\OrderFailedJob;
use App\Jobs\OrderPaidJob;
use App\Models\Order;
use App\Models\SagaEvent;
use Company\EventBus\Envelope;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class SagaManager
{
    /**
     * Create a new class instance.
     */
    public function __construct()
    {
        //
    }

    public function handleEvent(Envelope $envelope): void
    {
        $orderId = $envelope->data['order_id'];
        $order = Order::findOrFail($orderId);

        if (SagaEvent::where('event_id', $envelope->eventId)->exists()) {
            return;
        }

        DB::transaction(function () use ($order, $envelope) {
            SagaEvent::create([
                'order_id' => $order->id,
                'event_id' => $envelope->eventId,
                'event_type' => $envelope->eventType,
                'payload' => $envelope->data,
                'status' => EventStatus::PROCESSED,
            ]);

            match (true) {
                $envelope->eventType === 'stock.reserved'
                && $order->saga_state === SagaState::CREATED => $this->onStockReserved($order),

                $envelope->eventType === 'stock.reservation_failed'
                && $order->saga_state === SagaState::CREATED => $this->onStockFailed($order),

                $envelope->eventType === 'payment.succeeded'
                && $order->saga_state === SagaState::STOCK_RESERVED => $this->onPaymentSucceeded($order),

                $envelope->eventType === 'payment.failed'
                    && $order->saga_state === SagaState::STOCK_RESERVED => $this->onPaymentFailed($order),

                default => throw new InvalidSagaTransition($envelope->eventId, $order->id),
            };

            $order->save();
        });
    }

    private function onStockReserved(Order $order): void
    {
        $order->saga_state = SagaState::STOCK_RESERVED;

        DB::afterCommit(function () use ($order) {
            $lock = Cache::lock("order:saga:{$order->id}", 10);
            try {
                if ($lock->get()) {
                    $order->refresh();
                    if ($order->saga_state !== SagaState::STOCK_RESERVED) {
                        return;
                    }

                    dispatch(new OrderAwaitingPaymentJob($order->id));
                }
            } finally {
                $lock->release();
            }
        });
    }

    private function onStockFailed(Order $order): void
    {
        $order->saga_state = SagaState::FAILED;
        $order->status = EventStatus::FAILED;

        DB::afterCommit(fn () => dispatch(new OrderFailedJob($order->id)));
    }

    private function onPaymentSucceeded(Order $order): void
    {
        $order->saga_state = SagaState::PAYMENT_SUCCEEDED;
        $order->status = EventStatus::PAID;

        DB::afterCommit(fn () => dispatch(new OrderPaidJob($order->id)));
    }

    private function onPaymentFailed(Order $order): void
    {
        $order->saga_state = SagaState::CANCELLED;
        $order->status = EventStatus::CANCELLED;

        DB::afterCommit(fn () => dispatch(new OrderCancelledJob($order->id)));
    }
}
