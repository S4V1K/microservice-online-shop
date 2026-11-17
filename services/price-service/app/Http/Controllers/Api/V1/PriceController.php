<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\IdPriceRequest;
use App\Http\Requests\PriceRequest;
use App\Http\Requests\UpdatePriceRequest;
use App\Http\Resources\PriceResource;
use App\Services\PriceService;

class PriceController extends Controller
{
    public function __construct(private PriceService $service) {}

    public function index()
    {
        $prices = $this->service->index();

        return PriceResource::collection($prices);
    }

    public function store(PriceRequest $request)
    {
        $price = $this->service->store($request->validated());

        return new PriceResource($price);
    }

    public function show(int $product_id)
    {
        return new PriceResource($this->service->show($product_id));
    }

    public function destroy(int $product_id)
    {
        return $this->service->destroy($product_id);
    }

    public function update(int $product_id, UpdatePriceRequest $request)
    {
        $price = $this->service->update($product_id, $request->validated());

        return new PriceResource($price);
    }

    public function getBatch(IdPriceRequest $request)
    {
        $prices = $this->service->getBatch($request->input('ids'));

        return PriceResource::collection($prices);
    }
}
