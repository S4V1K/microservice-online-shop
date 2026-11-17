<?php

namespace Tests\Feature;

use App\Enums\ReceiptStatus;
use App\Models\Receipt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_get_receipt(): void
    {
        $receipt = Receipt::factory()->create();

        $response = $this->get("/api/v1/receipts/{$receipt->id}");
        $response->assertJsonPath('data.receipt_id', $receipt->id);
        $response->assertStatus(200);
    }

    public function test_get_non_existing_receipt(): void
    {
        $response = $this->get('/api/v1/receipts/1');
        $response->assertStatus(404);
    }

    public function test_get_receipt_by_order(): void
    {
        $receipt = Receipt::factory()->create();

        $response = $this->get("/api/v1/orders/{$receipt->order_id}/receipt");
        $response->assertJsonPath('data.receipt_id', $receipt->id);
        $response->assertStatus(200);
    }

    public function test_get_non_existing_receipt_by_order(): void
    {
        $response = $this->get('/api/v1/orders/1/receipt');
        $response->assertStatus(404);
    }

    public function test_get_receipts_by_user(): void
    {
        $userId = 5;
        Receipt::factory(2)->create(['user_id' => $userId]);

        $response = $this->get("/api/v1/users/{$userId}/receipts");
        $response->assertJsonCount(2, 'data');
        $response->assertJsonStructure(['data' => [['receipt_id', 'order_id', 'total', 'status']]]);
        $response->assertJsonFragment(['user_id' => $userId]);
        $response->assertStatus(200);
    }

    public function test_get_empty_receipts_by_user(): void
    {
        $response = $this->get('/api/v1/users/1/receipts');
        $response->assertStatus(200);
    }

    public function test_get_pdf(): void
    {
        $receipt = Receipt::factory()->create();
        $response = $this->get("/api/v1/receipts/{$receipt->id}/pdf");
        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/pdf');
        $response->assertHeaderContains('Content-Disposition', "receipt-{$receipt->id}.pdf");
        $this->assertDatabaseHas(
            'receipts',
            ['id' => $receipt->id, 'status' => ReceiptStatus::PRINTED->value]
        );
    }
}
