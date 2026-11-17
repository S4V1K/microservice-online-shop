<?php

use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\ProductController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('catalogue/categories', [CategoryController::class, 'index']);
    Route::get('catalogue/categories/{id}', [CategoryController::class, 'show'])->whereNumber('id');
    Route::post('catalogue/categories', [CategoryController::class, 'store']);
    Route::patch('catalogue/categories/{id}', [CategoryController::class, 'update'])->whereNumber('id');
    Route::delete('catalogue/categories/{id}', [CategoryController::class, 'destroy'])->whereNumber('id');
    Route::get('catalogue/products', [ProductController::class, 'index']);
    Route::get('catalogue/products/{id}', [ProductController::class, 'show'])->whereNumber('id');
    Route::post('catalogue/products', [ProductController::class, 'store']);
    Route::patch('catalogue/products/{id}', [ProductController::class, 'update'])->whereNumber('id');
    Route::delete('catalogue/products/{id}', [ProductController::class, 'destroy'])->whereNumber('id');
});
