<?php

namespace Database\Seeders;

use App\Models\Payment;
use Illuminate\Database\Seeder;

class PaymentSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Payment::updateOrCreate(
            ['id' => 0],
            [
                'order_id' => 0,
                'amount' => 249.95,
                'status' => 'SUCCEEDED',
            ],
        );

        Payment::updateOrCreate(
            ['id' => 1],
            [
                'order_id' => 1,
                'amount' => 499.95,
                'status' => 'SUCCEEDED',
            ],
        );

        Payment::updateOrCreate(
            ['id' => 2],
            [
                'order_id' => 2,
                'amount' => 749.95,
                'status' => 'SUCCEEDED',
            ],
        );
    }
}
