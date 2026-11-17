<?php

use App\Http\Controllers\Api\V1\CartController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/cart/{user}', [CartController::class, 'show'])
        ->whereNumber('user');
    Route::post('/cart/{user}/items', [CartController::class, 'store'])
        ->whereNumber('user');
    Route::patch('/cart/{user}/items', [CartController::class, 'setQty'])
        ->whereNumber('user');
    Route::delete('/cart/{user}/items/{product}', [CartController::class, 'destroy'])
        ->whereNumber(['user', 'product']);
    Route::delete('/cart/{user}', [CartController::class, 'clear'])
        ->whereNumber('user');
});
