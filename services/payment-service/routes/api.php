<?php

use App\Http\Controllers\Api\V1\PaymentController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/payment/{id}', [PaymentController::class, 'show']);
    Route::post('/payment', [PaymentController::class, 'store']);
    Route::post('/payment/{id}/webhook', [PaymentController::class, 'webhook']);
});
