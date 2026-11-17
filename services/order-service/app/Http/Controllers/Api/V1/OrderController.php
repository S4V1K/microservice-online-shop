<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreOrderRequest;
use App\Http\Resources\OrderResource;
use App\Services\OrderService;

class OrderController extends Controller
{
    public function __construct(private readonly OrderService $service) {}

    public function store(StoreOrderRequest $request)
    {
        $order = $this->service->create($request->validated());

        return new OrderResource($order);
    }

    public function index()
    {
        $orders = $this->service->index();

        return OrderResource::collection($orders);
    }

    public function show(int $id)
    {
        return new OrderResource($this->service->get($id));
    }
}
