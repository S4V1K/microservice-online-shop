<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ProductRequest;
use App\Http\Requests\ProductSearchRequest;
use App\Http\Resources\ProductResource;
use App\Services\ProductService;

class ProductController extends Controller
{
    public function __construct(private ProductService $service) {}

    public function index(ProductSearchRequest $request)
    {
        $products = $this->service->getAll($request->validated());

        return ProductResource::collection($products);
    }

    public function show(int $id)
    {
        $product = $this->service->getOne($id);

        return new ProductResource($product);
    }

    public function store(ProductRequest $request)
    {
        $product = $this->service->create($request->validated());

        return (new ProductResource($product))->response()->setStatusCode(201);
    }

    public function update(int $id, ProductRequest $request)
    {
        $product = $this->service->update($id, $request->validated());

        return new ProductResource($product);
    }

    public function destroy(int $id)
    {
        $this->service->destroy($id);

        return response()->noContent();
    }
}
