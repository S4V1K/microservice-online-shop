<?php

namespace Database\Seeders;

use App\Enums\Currency;
use App\Models\Price;
use Illuminate\Database\Seeder;

class PriceSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Price::updateOrCreate([
            'product_id' => 1,
            'unit_price' => 49.99,
            'currency' => Currency::ROUBLES->value,
        ]);

        Price::updateOrCreate([
            'product_id' => 2,
            'unit_price' => 99.99,
            'currency' => Currency::ROUBLES->value,
        ]);

        Price::updateOrCreate([
            'product_id' => 3,
            'unit_price' => 149.99,
            'currency' => Currency::ROUBLES->value,
        ]);
    }
}
