<?php

use App\Http\Controllers\Api\IngredientController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\SupplierController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function (): void {
    Route::apiResource('products', ProductController::class)->except('destroy');
    Route::apiResource('ingredients', IngredientController::class)->except('destroy');
    Route::apiResource('suppliers', SupplierController::class)->except('destroy');
});
