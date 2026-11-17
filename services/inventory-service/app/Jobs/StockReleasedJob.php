<?php

namespace App\Jobs;

use Company\EventBus\Envelope;
use Company\EventBus\EventBus;
use App\Models\StockReservation;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class StockReleasedJob implements ShouldQueue
{
    use Queueable;

    /**
     * Create a new job instance.
     */
    public function __construct(private array $reservationIds)
    {
        //
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        foreach ($this->reservationIds as $id) {
            $reservation = StockReservation::find($id);

            app(EventBus::class)->publish(Envelope::make('stock.released', [
                'order_id' => $reservation->order_id,
                'product_id' => $reservation->product_id,
            ]));
        }

    }
}
