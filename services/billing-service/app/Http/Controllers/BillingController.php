<?php

namespace App\Http\Controllers;

use App\Http\Resources\ReceiptResource;
use App\Services\BillingService;

class BillingController extends Controller
{
    public function __construct(private BillingService $service) {}

    public function show($id)
    {
        $receipt = $this->service->show($id);

        return new ReceiptResource($receipt);
    }

    public function byOrder($order_id)
    {
        $receipt = $this->service->byOrder($order_id);

        return new ReceiptResource($receipt);
    }

    public function byUser($user_id)
    {
        $receipts = $this->service->byUser($user_id);

        return ReceiptResource::collection($receipts);
    }

    public function pdf($id)
    {
        $pdf = $this->service->makePdf($id);

        return response($pdf, 200)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', "attachment; filename=\"receipt-{$id}.pdf\"");
    }
}
