<?php

namespace App\Services;

use App\Models\Price;

class PriceService
{
    public function __construct() {}

    public function index()
    {
        $prices = Price::query()->paginate();

        return $prices;
    }

    public function show(int $product_id)
    {
        $price = Price::where(['product_id' => $product_id])->firstOrFail();

        return $price;
    }

    public function store(array $data)
    {
        $price = Price::create([
            'product_id' => $data['product_id'],
            'unit_price' => $data['unit_price'],
            'currency' => $data['currency'] ?? 'ROUBLES',
        ]);

        return $price;
    }

    public function update(int $product_id, array $data)
    {
        $price = Price::where('product_id', $product_id)->firstOrFail();

        $price->update([
            'unit_price' => $data['unit_price'],
            'currency' => $data['currency'] ?? $price->currency,
        ]);

        return $price;

    }

    public function destroy(int $product_id)
    {
        return Price::where('product_id', $product_id)->delete();
    }

    public function getBatch(array $ids)
    {
        $prices = Price::whereIn('product_id', $ids)->get();

        return $prices;
    }
}
