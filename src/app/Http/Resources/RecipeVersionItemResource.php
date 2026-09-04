<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RecipeVersionItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'recipe_version_id' => $this->recipe_version_id, 'ingredient_id' => $this->ingredient_id, 'ingredient' => $this->whenLoaded('ingredient', fn () => ['id' => $this->ingredient->id, 'ingredient_code' => $this->ingredient->ingredient_code, 'name' => $this->ingredient->name, 'base_unit' => $this->ingredient->base_unit, 'active' => $this->ingredient->active]), 'quantity' => $this->quantity, 'sort_order' => $this->sort_order, 'created_at' => $this->created_at?->toISOString(), 'updated_at' => $this->updated_at?->toISOString()];
    }
}
