<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\CartQuantityLimitExceeded;
use App\Http\Controllers\Controller;
use App\Http\Requests\AddItemRequest;
use App\Http\Resources\CartResource;
use App\Services\CartService;
use Illuminate\Validation\ValidationException;

class CartController extends Controller
{
    public function __construct(private readonly CartService $service) {}

    public function show(int $userId)
    {
        return new CartResource([
            'user_id' => $userId,
            'items' => $this->service->get($userId),
        ]);
    }

    public function store(int $userId, AddItemRequest $request)
    {
        try {
            $this->service->add(
                $userId,
                $request->validated('product_id'),
                $request->validated('qty')
            );
        } catch (CartQuantityLimitExceeded) {
            throw ValidationException::withMessages([
                'qty' => 'Можно взять не более 99 единиц одного товара',
            ]);
        }

        return new CartResource([
            'user_id' => $userId,
            'items' => $this->service->get($userId),
        ]);
    }

    public function setQty(int $userId, AddItemRequest $request)
    {
        $this->service->setQty(
            $userId,
            $request->validated('product_id'),
            $request->validated('qty')
        );

        return new CartResource([
            'user_id' => $userId,
            'items' => $this->service->get($userId),
        ]);
    }

    public function destroy(int $userId, int $productId)
    {
        $this->service->remove($userId, $productId);

        return response()->noContent();
    }

    public function clear(int $userId)
    {
        $this->service->clear($userId);

        return response()->noContent();
    }
}
