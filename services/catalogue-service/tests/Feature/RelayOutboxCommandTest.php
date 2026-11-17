<?php

namespace Tests\Feature;

use App\Models\OutboxEvent;
use Company\EventBus\Envelope;
use Company\EventBus\EventBus;
use Company\EventBus\FakeEventBus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class RelayOutboxCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_success_publishes_pending_event(): void
    {
        $event = OutboxEvent::create([
            'event_id' => (string) Str::uuid(),
            'routing_key' => 'catalogue.product.created',
            'payload' => ['id' => 42, 'name' => 'Электроника'],
        ]);

        $fake = new FakeEventBus;
        $this->instance(EventBus::class, $fake);
        $this->artisan('outbox:relay')->assertExitCode(0);
        $this->assertCount(1, $fake->published);

        $envelope = $fake->published[0];

        $this->assertSame($event->event_id, $envelope->eventId);
        $this->assertSame('catalogue.product.created', $envelope->eventType);
        $this->assertSame(config('app.name'), $envelope->source);
        $this->assertSame($event->created_at->toIso8601String(), $envelope->timestamp);
        $this->assertSame(['id' => 42, 'name' => 'Электроника'], $envelope->data);
        $this->assertNotNull($event->fresh()->published_at);
    }

    public function test_already_published_are_skipped(): void
    {
        OutboxEvent::create([
            'event_id' => (string) Str::uuid(),
            'routing_key' => 'catalogue.product.created',
            'payload' => ['id' => 1],
            'published_at' => now(),
        ]);

        $pending = OutboxEvent::create([
            'event_id' => (string) Str::uuid(),
            'routing_key' => 'catalogue.product.updated',
            'payload' => ['id' => 2],
        ]);

        $fake = new FakeEventBus;
        $this->instance(EventBus::class, $fake);

        $this->artisan('outbox:relay')->assertExitCode(0);

        $this->assertCount(1, $fake->published);
        $this->assertSame($pending->event_id, $fake->published[0]->eventId);
    }

    public function test_failing_bus_returns_failure(): void
    {
        $event = OutboxEvent::create([
            'event_id' => (string) Str::uuid(),
            'routing_key' => 'catalogue.product.created',
            'payload' => ['id' => 42],
        ]);

        $this->instance(EventBus::class, new class implements EventBus
        {
            public function publish(Envelope $envelope): void
            {
                throw new \RuntimeException('broker down');
            }
        });

        $this->artisan('outbox:relay')->assertExitCode(1);

        $fresh = $event->fresh();

        $this->assertSame(1, $fresh->attempts);
        $this->assertNull($fresh->published_at);
    }
}
