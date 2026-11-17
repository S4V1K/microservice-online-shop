<?php

namespace Database\Factories;

use App\Models\Receipt;
use App\Services\BillingService;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Receipt>
 */
class ReceiptFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $unitPrice = 49.99;
        $qty = fake()->randomDigitNotZero();
        $total = bcmul($unitPrice, $qty, 2);
        $tax = BillingService::taxFromTotal($total);

        return [
            'order_id' => fake()->unique()->numberBetween(1, 500),
            'user_id' => fake()->unique()->numberBetween(1, 500),
            'items' => [[
                'product_id' => fake()->numberBetween,
                'qty' => $qty,
                'unit_price' => $unitPrice,
            ]],
            'total' => $total,
            'tax_total' => $tax,
            'currency' => 'ROUBLES',
            'status' => 'CREATED',
        ];
    }
}
