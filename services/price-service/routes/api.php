<?php

use App\Http\Controllers\Api\V1\PriceController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/price', [PriceController::class, 'index']);
    Route::get('/price/get-batch', [PriceController::class, 'getBatch']);
    Route::get('/price/{product_id}', [PriceController::class, 'show']);
    Route::post('/price', [PriceController::class, 'store']);
    Route::patch('/price/{product_id}', [PriceController::class, 'update']);
    Route::delete('/price/{product_id}', [PriceController::class, 'destroy']);
});
