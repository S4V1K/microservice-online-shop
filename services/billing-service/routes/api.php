<?php

use App\Http\Controllers\BillingController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/receipts/{id}', [BillingController::class, 'show']);
    Route::get('/orders/{order_id}/receipt', [BillingController::class, 'byOrder']);
    Route::get('/users/{user_id}/receipts', [BillingController::class, 'byUser']);
    Route::get('/receipts/{id}/pdf', [BillingController::class, 'pdf']);
});
