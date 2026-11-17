<?php

namespace Database\Factories;

use App\Models\Order;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $price = fake()->numberBetween(100, 50000) / 100;
        $qty = fake()->randomDigitNotNull();
        $total = bcmul($price, $qty, 2);

        return [
            'user_id' => fake()->randomDigit(),
            'total' => $total,
            'status' => 'PENDING',
            'saga_state' => 'CREATED',
            'items' => [['proudct_id' => fake()->randomDigit(), 'qty' => $qty, 'price' => $price]],
        ];
    }
}
