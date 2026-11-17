<?php

use App\Http\Controllers\Api\V1\ReservedStockController;
use App\Http\Controllers\Api\V1\StockController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/stock', [StockController::class, 'index']);
    Route::get('/stock/{id}', [StockController::class, 'show']);
    Route::get('/stock/{id}/available', [StockController::class, 'available']);
    Route::post('/stock', [StockController::class, 'store']);
    Route::patch('/stock/{id}', [StockController::class, 'patch']);
    Route::post('/stock/reserve', [StockController::class, 'reserve']);

    Route::post('/reserved/deduct', [ReservedStockController::class, 'deduct']);
    Route::post('/reserved/release', [ReservedStockController::class, 'release']);
});
