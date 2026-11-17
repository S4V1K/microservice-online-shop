<?php

namespace Database\Seeders;

use App\Models\Inventory;
use Illuminate\Database\Seeder;

class InventorySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Inventory::updateOrCreate([
            'product_id' => 1,
            'qty' => 100,
        ]);

        Inventory::updateOrCreate([
            'product_id' => 2,
            'qty' => 100,
        ]);

        Inventory::updateOrCreate([
            'product_id' => 3,
            'qty' => 100,
        ]);

    }
}
