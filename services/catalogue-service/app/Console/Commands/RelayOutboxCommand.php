<?php

namespace App\Console\Commands;

use App\Models\OutboxEvent;
use Company\EventBus\Envelope;
use Company\EventBus\EventBus;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('outbox:relay')]
#[Description('Transactional outbox')]
class RelayOutboxCommand extends Command
{
    public function handle()
    {
        $batch = OutboxEvent::whereNull('published_at')->orderBy('id')->limit(100)->get();

        if ($batch->isEmpty()) {
            return self::SUCCESS;
        }

        try {
            $bus = app(EventBus::class);
        } catch (\Throwable $e) {
            logger()->error('outbox: RabbitMQ недоступен: '.$e->getMessage());

            return self::FAILURE;
        }

        $errorCount = 0;

        foreach ($batch as $unit) {
            try {
                $envelope = new Envelope(
                    $unit->event_id,
                    $unit->routing_key,
                    config('app.name'),
                    $unit->created_at->toIso8601String(),
                    $unit->payload,
                );

                $bus->publish($envelope);

                $unit->update(['published_at' => now()]);
            } catch (\Throwable $e) {
                $unit->increment('attempts');
                logger()->warning("outbox: {$e->getMessage()}", [
                    'event_id' => $unit->event_id,
                    'routing_key' => $unit->routing_key,
                    'payload' => $unit->payload,
                ]);
                $errorCount++;
            }
        }

        if ($errorCount > 0) {
            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
