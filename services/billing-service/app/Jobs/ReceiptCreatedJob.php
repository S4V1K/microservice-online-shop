<?php

namespace App\Jobs;

use App\Models\Receipt;
use Company\EventBus\Envelope;
use Company\EventBus\EventBus;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ReceiptCreatedJob implements ShouldQueue
{
    use Queueable;

    private string $routingKey = 'receipt.created';

    public function __construct(public $id)
    {
        //
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $receipt = Receipt::findOrFail($this->id);

        app(EventBus::class)->publish(Envelope::make($this->routingKey, [
            'receipt_id' => $receipt->id,
            'order_id' => $receipt->order_id,
            'total' => $receipt->total,
            'user_id' => $receipt->user_id,
        ]));
    }
}
