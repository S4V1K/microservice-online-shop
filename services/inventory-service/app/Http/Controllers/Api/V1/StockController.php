<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\StockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StockController extends Controller
{
    public function __construct(private readonly StockService $stockService) {}

    public function index(): JsonResponse
    {
        return response()->json($this->stockService->getAll());
    }

    public function show(int $id): JsonResponse
    {
        return response()->json($this->stockService->getOne($id));
    }

    public function available(int $id): JsonResponse
    {
        return response()->json(['available' => $this->stockService->available($id)]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer', 'unique:inventory,product_id'],
            'qty' => ['required', 'integer', 'min:0'],
        ]);

        return response()->json($this->stockService->create($data), 201);
    }

    public function patch(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'qty' => ['sometimes', 'integer', 'min:0'],
        ]);

        return response()->json($this->stockService->update($id, $data));
    }

    public function reserve(Request $request): JsonResponse
    {
        $data = $request->validate([
            'order_id' => ['required', 'integer'],
            'product_id' => ['required', 'integer'],
            'qty' => ['required', 'integer', 'min:1'],
        ]);

        $this->stockService->reserve($data);

        return response()->json(['status' => 'reserved'], 202);
    }
}
