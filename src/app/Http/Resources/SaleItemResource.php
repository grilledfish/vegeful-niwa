<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SaleItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'sale_id' => $this->sale_id, 'product_id' => $this->product_id,
            'product' => $this->whenLoaded('product', fn () => ['id' => $this->product->id, 'product_code' => $this->product->product_code, 'name' => $this->product->name]),
            'quantity' => $this->quantity, 'unit_price' => $this->unit_price, 'amount' => $this->amount, 'sort_order' => $this->sort_order,
            'recipe_version_id' => $this->recipe_version_id,
            'recipe_version' => $this->whenLoaded('recipeVersion', fn () => $this->recipeVersion ? ['id' => $this->recipeVersion->id, 'version_no' => $this->recipeVersion->version_no, 'recipe_id' => $this->recipeVersion->recipe_id, 'recipe_name' => $this->recipeVersion->recipe->name] : null),
            'created_at' => $this->created_at?->toISOString(), 'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
