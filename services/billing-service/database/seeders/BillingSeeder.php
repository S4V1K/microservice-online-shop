<?php

namespace Database\Seeders;

use App\Models\Receipt;
use App\Services\BillingService;
use Illuminate\Database\Seeder;

class BillingSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $this->upsertReceipt(0, 1, 1, 5, 49.99, 249.95);
        $this->upsertReceipt(1, 2, 2, 5, 99.99, 499.95);
        $this->upsertReceipt(2, 3, 3, 5, 149.99, 749.95);
    }

    /**
     * Идемпотентная вставка/обновление чека. Налог — единой формулой сервиса.
     */
    private function upsertReceipt(
        int $orderId,
        int $userId,
        int $productId,
        string $qty,
        float $unitPrice,
        float $total,
    ): void {
        Receipt::updateOrCreate(
            ['id' => $orderId],
            [
                'order_id' => $orderId,
                'user_id' => $userId,
                'items' => [[
                    'product_id' => $productId,
                    'qty' => $qty,
                    'unit_price' => $unitPrice,
                ]],
                'total' => $total,
                'tax_total' => BillingService::taxFromTotal($total),
                'currency' => 'ROUBLES',
                'status' => 'CREATED',
            ],
        );
    }
}