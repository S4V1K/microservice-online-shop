<?php

namespace App\Services;

use App\Enums\SagaState;
use App\Exceptions\NoPriceException;
use App\Jobs\OrderCreatedJob;
use App\Models\Order;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class OrderService
{
    /**
     * Create a new class instance.
     */
    public function __construct()
    {
        //
    }

    public function create(array $data)
    {
        $ids = collect($data['items'])->pluck('product_id')->all();

        $request = Http::get(config('services.price.url').'/api/v1/price/get-batch', ['ids' => $ids]);
        $request->throw();
        $prices = $request->json('data');
        $prices = new Collection($prices)->keyBy('product_id');

        foreach ($data['items'] as &$item) {
            if ($id = $item['product_id']) {
                if (empty($prices[$id])) {
                    throw new NoPriceException($id);
                }
                $item['unit_price'] = $prices[$id]['unit_price'];
            }
        }

        $total = '0';
        foreach ($data['items'] as $item) {
            $total = bcadd($total, bcmul((string) $item['qty'], (string) $item['unit_price'], 2), 2);
        }

        $order = Order::create([
            'user_id' => $data['user_id'],
            'total' => $total,
            'status' => 'PENDING',
            'saga_state' => SagaState::CREATED,
            'items' => $data['items'],
        ]);

        DB::afterCommit(function () use ($order) {
            dispatch(new OrderCreatedJob($order->id));
        });

        return $order;
    }

    public function index(int $itemsPerPage = 20)
    {
        $orders = Order::paginate($itemsPerPage);

        return $orders;
    }

    public function get(int $id)
    {
        return Order::findOrFail($id);
    }
}
