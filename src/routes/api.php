<?php

use App\Http\Controllers\Api\IngredientController;
use App\Http\Controllers\Api\InventoryController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\PurchaseController;
use App\Http\Controllers\Api\ReceiptController;
use App\Http\Controllers\Api\SupplierController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function (): void {
    Route::apiResource('products', ProductController::class)->except('destroy');
    Route::apiResource('ingredients', IngredientController::class)->except('destroy');
    Route::apiResource('suppliers', SupplierController::class)->except('destroy');
    Route::post('purchases/{purchase}/confirm', [PurchaseController::class, 'confirm']);
    Route::post('purchases/{purchase}/cancel', [PurchaseController::class, 'cancel']);
    Route::apiResource('purchases', PurchaseController::class)->except('destroy');
    Route::post('receipts/{receipt}/confirm', [ReceiptController::class, 'confirm']);
    Route::post('receipts/{receipt}/cancel', [ReceiptController::class, 'cancel']);
    Route::apiResource('receipts', ReceiptController::class)->except('destroy');
    Route::get('inventory', [InventoryController::class, 'index']);
    Route::get('ingredients/{ingredient}/stock-movements', [InventoryController::class, 'movements']);
});
