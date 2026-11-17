<?php

namespace App\Services;

use App\Enums\ReceiptStatus;
use App\Jobs\ReceiptCreatedJob;
use App\Models\Receipt;
use Barryvdh\DomPDF\Facade\Pdf;
use Company\EventBus\Exceptions\AlreadyProcessed;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class BillingService
{
    public function __construct()
    {
        //
    }

    public function receiptForOrder(array $data)
    {
        try {
            $receipt = Receipt::create([
                'order_id' => $data['order_id'],
                'user_id' => $data['user_id'],
                'items' => $data['items'],
                'total' => $data['total'],
                'tax_total' => $this::taxFromTotal($data['total']),
                'currency' => 'ROUBLES',
                'status' => ReceiptStatus::CREATED,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw new AlreadyProcessed($data['order_id']);
        }

        DB::afterCommit(fn () => dispatch(new ReceiptCreatedJob($receipt->id)));

        return $receipt;
    }

    public function show($id)
    {
        return Receipt::findOrFail($id);
    }

    public function byOrder($order_id)
    {
        return Receipt::where(['order_id' => $order_id])->firstOrFail();
    }

    public function byUser($user_id)
    {
        return Receipt::where(['user_id' => $user_id])->get();
    }

    public function makePdf($id)
    {
        $receipt = $this->show($id);

        $receipt->status = ReceiptStatus::PRINTED;
        $receipt->save();

        return Cache::tags(['billing'])->remember(
            "receipt:pdf:{$id}",
            now()->addDays(7),
            function () use ($receipt) {
                $view = Pdf::loadView('receipts.pdf', ['receipt' => $receipt])
                    ->output();

                return $view;

            }
        );
    }

    public static function taxFromTotal($total)
    {
        return ceil($total * 100 / 6) / 100;
    }
}
