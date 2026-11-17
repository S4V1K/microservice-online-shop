<?php

namespace App\Services;

use App\Exceptions\CartQuantityLimitExceeded;
use Illuminate\Support\Facades\Redis;

class CartService
{
    private const int TTL = 30 * 86400;

    private const MAX_QTY_PER_ITEM = 99;

    public function get(int $userId): array
    {
        $cart = Redis::hGetAll($this->key($userId));

        if (! $cart) {
            $cart = [];
        }

        $items = [];
        foreach ($cart as $field => $value) {
            $items[] = [
                'product_id' => (int) $field,
                'qty' => (int) $value,
            ];
        }

        return $items;
    }

    public function add(int $userId, int $productId, int $qty): void
    {
        $key = $this->key($userId);
        $products = (int) Redis::hGet($key, (string) $productId);

        if (($products + $qty) > self::MAX_QTY_PER_ITEM) {
            throw new CartQuantityLimitExceeded($userId, $productId);
        }

        Redis::hIncrBy($key, (string) $productId, $qty);
        Redis::expire($key, self::TTL);
    }

    public function setQty(int $userId, int $productId, int $qty): void
    {
        $key = $this->key($userId);

        Redis::hSet($key, (string) $productId, $qty);
        Redis::expire($key, self::TTL);
    }

    public function remove(int $userId, int $productId): void
    {
        Redis::hDel($this->key($userId), (string) $productId);
        Redis::expire($this->key($userId), self::TTL);
    }

    public function clear(int $userId): void
    {
        Redis::del($this->key($userId));
    }

    private function key(int $userId): string
    {
        return "user:{$userId}:cart";
    }
}
