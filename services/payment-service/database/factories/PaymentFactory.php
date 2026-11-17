<?php

namespace Database\Factories;

use App\Models\Payment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'order_id' => fake()->unique()->randomDigitNotNull(),
            'amount' => fake()->numberBetween(500, 20000) / 100,
            'currency' => 'ROUBLES',
            'status' => 'SUCCEEDED',
            'bank_payment_id' => fake()->unique()->randomDigitNotNull(),
        ];
    }
}
