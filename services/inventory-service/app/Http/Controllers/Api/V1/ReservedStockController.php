<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\StockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReservedStockController extends Controller
{
    public function __construct(private readonly StockService $stockService) {}

    public function deduct(Request $request): JsonResponse
    {
        $data = $request->validate([
            'order_id' => ['required', 'integer'],
        ]);

        $this->stockService->deduct($data);

        return response()->json(['status' => 'deducted']);
    }

    public function release(Request $request): JsonResponse
    {
        $data = $request->validate([
            'order_id' => ['required', 'integer'],
        ]);

        $this->stockService->release($data);

        return response()->json(['status' => 'released']);
    }
}
