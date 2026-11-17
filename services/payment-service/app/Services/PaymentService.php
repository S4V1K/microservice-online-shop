<?php

namespace App\Services;

use App\Enums\CurrencyEnum;
use App\Enums\PaymentStatus;
use App\Exceptions\NoStatusException;
use App\Jobs\PaymentResultJob;
use App\Models\Payment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class PaymentService
{
    public function store(array $data)
    {
        $payment = Payment::create([
            'order_id' => $data['order_id'],
            'amount' => $data['amount'],
            'currency' => $data['currency'],
            'status' => PaymentStatus::PENDING,
        ]);

        $payload = [
            'order_id' => $payment->order_id,
            'amount' => $payment->amount,
            'currency' => CurrencyEnum::ROUBLES->value,
            'account_id' => config('services.mock_bank.default_account_id'),
            'webhook_url' => "http://payment-nginx/api/v1/payment/{$payment->id}/webhook",
            'status' => null,
        ];

        try {
            $request = Http::post(config('services.mock_bank.url').'/api/payments', $payload);
            $request->throw();
            $payment->bank_payment_id = $request->json('payment_id');
            $payment->update();
        } catch (ConnectionException|RequestException) {
            $payment->status = PaymentStatus::FAILED;
            $payment->update();
            DB::afterCommit(function () use ($payment) {
                dispatch(new PaymentResultJob($payment->order_id, PaymentStatus::FAILED));
            });
        }

        return $payment;
    }

    public function show(int $id)
    {
        return Payment::findOrFail($id);
    }

    public function handleWebhook(int $id, array $data)
    {
        $payment = Payment::findOrFail($id);
        $newStatus = PaymentStatus::match($data['status']);

        if (is_null($newStatus)) {
            throw new NoStatusException($payment->id, $data['status']);
        }

        $updated = Payment::query()
            ->where(['id' => $payment->id])
            ->where(['status' => PaymentStatus::PENDING->value])
            ->update([
                'status' => $newStatus->value,
                'bank_payment_id' => $data['id'],
            ]);

        if ($updated === 1) {
            DB::afterCommit(fn () => dispatch(new PaymentResultJob($payment->order_id, $newStatus)));
        }

        return 200;
    }
}
