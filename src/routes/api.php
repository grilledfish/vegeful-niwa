<?php

use App\Http\Controllers\Api\IngredientController;
use App\Http\Controllers\Api\InventoryAdjustmentController;
use App\Http\Controllers\Api\InventoryController;
use App\Http\Controllers\Api\InventoryCountController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\PurchaseController;
use App\Http\Controllers\Api\ReceiptController;
use App\Http\Controllers\Api\RecipeController;
use App\Http\Controllers\Api\RecipeIngredientController;
use App\Http\Controllers\Api\RecipeVersionController;
use App\Http\Controllers\Api\RecipeVersionItemController;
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
    Route::get('recipe-ingredients', [RecipeIngredientController::class, 'index']);
    Route::post('recipes/{recipe}/duplicate', [RecipeController::class, 'duplicate']);
    Route::get('recipes/{recipe}/versions', [RecipeVersionController::class, 'index']);
    Route::post('recipes/{recipe}/versions', [RecipeVersionController::class, 'store']);
    Route::post('recipe-versions/{recipeVersion}/publish', [RecipeVersionController::class, 'publish']);
    Route::get('recipe-versions/{recipeVersion}', [RecipeVersionController::class, 'show']);
    Route::match(['put', 'patch'], 'recipe-versions/{recipeVersion}', [RecipeVersionController::class, 'update']);
    Route::post('recipe-versions/{recipeVersion}/items', [RecipeVersionItemController::class, 'store']);
    Route::match(['put', 'patch'], 'recipe-version-items/{item}', [RecipeVersionItemController::class, 'update']);
    Route::delete('recipe-version-items/{item}', [RecipeVersionItemController::class, 'destroy']);
    Route::apiResource('recipes', RecipeController::class);
});
