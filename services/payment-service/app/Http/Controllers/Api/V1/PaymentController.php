<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\PaymentStoreRequest;
use App\Http\Requests\PaymentWebhookRequest;
use App\Http\Resources\PaymentResource;
use App\Services\PaymentService;

class PaymentController extends Controller
{
    public function __construct(private PaymentService $service) {}

    public function store(PaymentStoreRequest $request)
    {
        $payment = $this->service->store($request->validated());

        return new PaymentResource($payment);
    }

    public function show(int $id)
    {
        $payment = $this->service->show($id);

        return new PaymentResource($payment);
    }

    public function webhook(int $id, PaymentWebhookRequest $request)
    {
        $this->service->handleWebhook($id, $request->validated());

        return response()->noContent();
    }
}
