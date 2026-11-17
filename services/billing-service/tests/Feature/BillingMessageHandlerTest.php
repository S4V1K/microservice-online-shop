<?php

namespace Tests\Feature;

use App\Consumer\BillingMessageHandler;
use App\Jobs\ReceiptCreatedJob;
use App\Services\BillingService;
use Company\EventBus\Envelope;
use Company\EventBus\Exceptions\AlreadyProcessed;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class BillingMessageHandlerTest extends TestCase
{
    use DatabaseMigrations, WithFaker;

    public function test_billing_happy(): void
    {
        $qty = 5;
        $unitPrice = 49.99;
        $total = bcmul($qty, $unitPrice, 2);
        $tax = BillingService::taxFromTotal($total);

        $data = [
            'order_id' => 42,
            'user_id' => 1,
            'items' => [[
                'product_id' => fake()->numberBetween(),
                'qty' => $qty,
                'unit_price' => $unitPrice,
            ]],
            'total' => $total,
        ];
        Http::fake(Http::response(['data' => $data], 200));
        Queue::fake();

        $envelope = Envelope::make('payment.succeeded', ['order_id' => 42]);
        app(BillingMessageHandler::class)->handle($envelope);

        Http::assertSent(fn ($request) => str_contains($request->url(), '/api/v1/order/42'));
        Queue::assertPushed(ReceiptCreatedJob::class);

        $this->assertDataBaseHas('receipts', [
            'order_id' => 42,
            'user_id' => 1,
            'total' => $data['total'],
            'tax_total' => $tax,
            'currency' => 'ROUBLES',
            'status' => 'CREATED',
        ]);
    }

    public function test_billing_happy_dedupe(): void
    {
        $qty = 5;
        $unitPrice = 49.99;
        $total = bcmul($qty, $unitPrice, 2);
        $tax = BillingService::taxFromTotal($total);

        $data = [
            'order_id' => 42,
            'user_id' => 1,
            'items' => [[
                'product_id' => fake()->numberBetween(),
                'qty' => $qty,
                'unit_price' => $unitPrice,
            ]],
            'total' => $total,
        ];
        Http::fake(Http::response(['data' => $data], 200));
        Queue::fake();

        $envelope = Envelope::make('payment.succeeded', ['order_id' => 42]);
        app(BillingMessageHandler::class)->handle($envelope);

        Http::assertSent(fn ($request) => str_contains($request->url(), '/api/v1/order/42'));
        Queue::assertPushed(ReceiptCreatedJob::class);

        $this->assertDataBaseHas('receipts', [
            'order_id' => 42,
            'user_id' => 1,
            'total' => $data['total'],
            'tax_total' => $tax,
            'currency' => 'ROUBLES',
            'status' => 'CREATED',
        ]);
        $this->expectException(AlreadyProcessed::class);
        app(BillingMessageHandler::class)->handle($envelope);
    }

    public function test_billing_some_other_event(): void
    {
        $qty = 5;
        $unitPrice = 49.99;

        $data = [
            'order_id' => 42,
            'user_id' => 1,
            'items' => [[
                'product_id' => fake()->numberBetween(),
                'qty' => $qty,
                'unit_price' => $unitPrice,
            ]],
            'total' => bcmul($qty, $unitPrice, 2),
        ];
        Http::fake(Http::response(['data' => $data], 200));

        $envelope = Envelope::make('some.other.event', ['order_id' => 42]);
        app(BillingMessageHandler::class)->handle($envelope);

        Http::assertNothingSent();

        $this->assertDataBaseEmpty('receipts');
    }
}
