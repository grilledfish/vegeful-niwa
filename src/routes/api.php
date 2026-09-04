<?php

use App\Http\Controllers\Api\IngredientController;
use App\Http\Controllers\Api\InventoryAdjustmentController;
use App\Http\Controllers\Api\InventoryController;
use App\Http\Controllers\Api\InventoryCountController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\PurchaseController;
use App\Http\Controllers\Api\ReceiptController;
use App\Http\Controllers\Api\SupplierController;
use App\Http\Controllers\Api\WasteController;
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
    Route::post('inventory-counts/{inventoryCount}/confirm', [InventoryCountController::class, 'confirm']);
    Route::post('inventory-counts/{inventoryCount}/cancel', [InventoryCountController::class, 'cancel']);
    Route::apiResource('inventory-counts', InventoryCountController::class, ['parameters' => ['inventory-counts' => 'inventoryCount']])->except('destroy');
    Route::post('wastes/{waste}/confirm', [WasteController::class, 'confirm']);
    Route::post('wastes/{waste}/cancel', [WasteController::class, 'cancel']);
    Route::apiResource('wastes', WasteController::class)->except('destroy');
    Route::apiResource('inventory-adjustments', InventoryAdjustmentController::class, ['parameters' => ['inventory-adjustments' => 'inventoryAdjustment']])->only(['index', 'store', 'show']);
});
