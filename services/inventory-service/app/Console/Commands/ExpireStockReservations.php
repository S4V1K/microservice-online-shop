<?php

namespace App\Console\Commands;

use App\Jobs\StockReleasedJob;
use App\Models\StockReservation;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('stock:expire-reservations')]
#[Description('Expires stock reservations')]
class ExpireStockReservations extends Command
{
    public function handle(): int
    {
        $ids = StockReservation::where('status', 'ACTIVE')
            ->where('expires_at', '<', now())
            ->pluck('id');

        if ($ids->isEmpty()) {
            return self::SUCCESS;
        }

        DB::transaction(function () use ($ids) {
            StockReservation::whereIn('id', $ids)->update(['status' => 'EXPIRED']);
            DB::afterCommit(fn () => dispatch(new StockReleasedJob($ids->all())));
        });

        return self::SUCCESS;
    }
}
