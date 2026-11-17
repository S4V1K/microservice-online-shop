<?php

namespace Tests\Feature;

use App\Consumer\WSMessageHandler;
use Company\EventBus\Envelope;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\RegistersSpyBroadcaster;
use Tests\Support\SpyBroadcaster;
use Tests\TestCase;

class WSMessageHandlerTest extends TestCase
{
    use RegistersSpyBroadcaster;

    public static function routableEvents(): array
    {
        return [
            'order.created' => ['order.created', 'private-user.7.orders'],
            'order.awaiting_payment' => ['order.awaiting_payment', 'private-user.7.orders'],
            'order.paid' => ['order.paid', 'private-user.7.orders'],
            'order.cancelled' => ['order.cancelled', 'private-user.7.orders'],
            'order.failed' => ['order.failed', 'private-user.7.orders'],
            'receipt.created' => ['receipt.created', 'private-user.7.receipts'],
        ];
    }

    private function handle(string $eventType, array $payload): SpyBroadcaster
    {
        $spy = $this->spyBroadcasts();
        $handler = new WSMessageHandler;

        $envelope = new Envelope(
            '1',
            $eventType,
            '',
            now()->toIso8601String(),
            $payload,
        );

        $handler->handle($envelope);

        return $spy;
    }

    #[DataProvider('routableEvents')]
    public function test_event_goes_to_expected_channel(string $eventType, string $expectedChannel): void
    {
        $spy = $this->handle($eventType, ['user_id' => 7, 'order_id' => 42]);

        $this->assertCount(1, $spy->calls);
        $call = $spy->lastCall();

        $this->assertSame([$expectedChannel], $call['channels']);
        $this->assertSame($eventType, $call['event']);
    }

    public function test_payload_passthrough(): void
    {
        $data = [
            'user_id' => 7,
            'order_id' => 42,
            'items' => [
                ['product_id' => 1, 'quantity' => 2, 'price' => 500.0],
            ],
            'comment' => null,
        ];

        $spy = $this->spyBroadcasts();
        $time = now()->toIso8601String();

        $envelope = new Envelope('1', 'order.failed', 'order-service', $time, $data);

        (new WSMessageHandler)->handle($envelope);

        $this->assertCount(1, $spy->calls);
        $body = $spy->lastCall()['payload'];

        $this->assertSame(['event_id', 'event_type', 'occurred_at', 'data'], array_keys($body));
        $this->assertSame('1', $body['event_id']);
        $this->assertSame('order.failed', $body['event_type']);
        $this->assertSame($time, $body['occurred_at']);
        $this->assertSame($data, $body['data']);
        $this->assertArrayNotHasKey('source', $body);
        $this->assertArrayNotHasKey('socket', $body);
    }

    public function test_accepts_numeric_string_user_id(): void
    {
        $spy = $this->handle('order.paid', ['user_id' => '7', 'order_id' => 42]);

        $this->assertSame(['private-user.7.orders'], $spy->lastCall()['channels']);
    }

    public function test_rejects_missing_user_id(): void
    {
        $spy = $this->handle('order.paid', ['order_id' => 42]);

        $this->assertSame([], $spy->calls);
        $this->assertNull($spy->lastCall());
    }

    public static function invalidUserIds(): array
    {
        return [
            'null' => [null],
            'empty string' => [''],
            'not numeric' => ['abc'],
            'zero' => [0],
            'negative' => [-3],
            'float' => [7.5],
            'float string' => ['7.5'],
            'false' => [false],
        ];
    }

    #[DataProvider('invalidUserIds')]
    public function test_rejects_invalid_user_id(mixed $userId): void
    {
        $spy = $this->handle('order.paid', ['user_id' => $userId, 'order_id' => 42]);

        $this->assertSame([], $spy->calls);
        $this->assertNull($spy->lastCall());
    }

    public function test_rejects_unknown_event_type(): void
    {
        $spy = $this->handle('stock.reserved', ['user_id' => 7, 'order_id' => 42]);

        $this->assertSame([], $spy->calls);
        $this->assertNull($spy->lastCall());
    }

    public function test_logs_rejection_with_full_context(): void
    {
        Log::spy();

        $time = now()->toIso8601String();
        $envelope = new Envelope('event-uuid-1', 'order.paid', 'order-service', $time, ['order_id' => 42]);

        $this->spyBroadcasts();
        (new WSMessageHandler)->handle($envelope);

        Log::shouldHaveReceived('warning')
            ->once()
            ->withArgs(fn (string $message, array $context) => $message === 'ws.event.rejected'
                && $context === [
                    'reason' => 'missing or invalid user_id',
                    'event_id' => 'event-uuid-1',
                    'event_type' => 'order.paid',
                    'source' => 'order-service',
                ]);
    }

    public function test_logs_unknown_event_type_reason(): void
    {
        Log::spy();

        $this->handle('stock.reserved', ['user_id' => 7, 'order_id' => 42]);

        Log::shouldHaveReceived('warning')
            ->once()
            ->withArgs(fn (string $message, array $context) => $message === 'ws.event.rejected'
                && $context['reason'] === 'unknown event_type'
                && $context['event_type'] === 'stock.reserved');
    }

    public function test_user_id_is_validated_before_event_type(): void
    {
        Log::spy();

        $this->handle('stock.reserved', ['order_id' => 42]);

        Log::shouldHaveReceived('warning')
            ->once()
            ->withArgs(fn (string $message, array $context) => $message === 'ws.event.rejected'
                && $context['reason'] === 'missing or invalid user_id');
    }

    public function test_logs_nothing_on_success(): void
    {
        Log::spy();

        $this->handle('order.paid', ['user_id' => 7, 'order_id' => 42]);

        Log::shouldNotHaveReceived('warning');
    }

    public function test_accumulates_calls_with_separate_channels(): void
    {
        $spy = $this->spyBroadcasts();
        $handler = new WSMessageHandler;

        $handler->handle(Envelope::make('order.paid', ['user_id' => 7, 'order_id' => 42]));
        $handler->handle(Envelope::make('order.failed', ['user_id' => 8, 'order_id' => 43]));
        $handler->handle(Envelope::make('receipt.created', ['user_id' => 7, 'receipt_id' => 5]));

        $this->assertCount(3, $spy->calls);
        $this->assertSame([
            ['private-user.7.orders'],
            ['private-user.8.orders'],
            ['private-user.7.receipts'],
        ], array_column($spy->calls, 'channels'));
    }

    public function test_broadcast_is_sent_now_and_not_queued(): void
    {
        config(['queue.default' => 'database']);
        Queue::fake();

        $spy = $this->handle('order.paid', ['user_id' => 7, 'order_id' => 42]);

        $this->assertCount(1, $spy->calls);
        Queue::assertNothingPushed();
    }
}
