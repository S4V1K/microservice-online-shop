<?php

namespace Database\Factories;

use App\Enums\Currency;
use App\Models\Price;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Price>
 */
class PriceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id' => fake()->unique()->numberBetween(0, 500),
            'unit_price' => fake()->numberBetween(500, 10000) / 100,
            'currency' => Currency::ROUBLES->value,
        ];
    }
}
