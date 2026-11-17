<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class OrderSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::table('orders')->updateOrInsert(['id' => 0], [
            'user_id' => 1,
            'status' => 'PAID',
            'saga_state' => 'PAYMENT_SUCCEEDED',
            'items' => json_encode([[
                'product_id' => 1,
                'qty' => '5',
                'unit_price' => 49.99,
            ]]),
            'total' => 249.95,
        ]);

        DB::table('orders')->updateOrInsert(['id' => 1], [
            'user_id' => 2,
            'status' => 'PAID',
            'saga_state' => 'PAYMENT_SUCCEEDED',
            'items' => json_encode([[
                'product_id' => 2,
                'qty' => '5',
                'unit_price' => 99.99,
            ]]),
            'total' => 499.95,
        ]);

        DB::table('orders')->updateOrInsert(['id' => 2], [
            'user_id' => 3,
            'status' => 'PAID',
            'saga_state' => 'PAYMENT_SUCCEEDED',
            'items' => json_encode([[
                'product_id' => 3,
                'qty' => '5',
                'unit_price' => 149.99,
            ]]),
            'total' => 749.95,
        ]);
    }
}
