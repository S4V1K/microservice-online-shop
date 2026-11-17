<?php

namespace App\Consumer;

use App\Broadcasting\Channels;
use Company\Consumer\MessageHandler;
use Company\EventBus\Envelope;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Log;

class WSMessageHandler implements MessageHandler
{
    public function handle(Envelope $envelope): void
    {
        $channel = $this->channelFor($envelope);

        if ($channel === null) {
            return;
        }

        Broadcast::private($channel)
            ->as($envelope->eventType)
            ->with($this->payloadFor($envelope))
            ->sendNow();
    }

    private function channelFor(Envelope $envelope): ?string
    {
        $userId = filter_var($envelope->data['user_id'] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);

        if ($userId === false) {
            $this->reject($envelope, 'missing or invalid user_id');

            return null;
        }

        $channel = match ($envelope->eventType) {
            'order.created',
            'order.awaiting_payment',
            'order.paid',
            'order.cancelled',
            'order.failed' => Channels::orders($userId),
            'receipt.created' => Channels::receipts($userId),
            default => null,
        };

        if ($channel === null) {
            $this->reject($envelope, 'unknown event_type');
        }

        return $channel;
    }

    private function payloadFor(Envelope $envelope): array
    {
        return [
            'event_id' => $envelope->eventId,
            'event_type' => $envelope->eventType,
            'occurred_at' => $envelope->timestamp,
            'data' => $envelope->data,
        ];
    }

    private function reject(Envelope $envelope, string $reason): void
    {
        Log::warning('ws.event.rejected', [
            'reason' => $reason,
            'event_id' => $envelope->eventId,
            'event_type' => $envelope->eventType,
            'source' => $envelope->source,
        ]);
    }
}
