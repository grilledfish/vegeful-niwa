<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class IngredientResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'ingredient_code' => $this->ingredient_code, 'name' => $this->name, 'base_unit' => $this->base_unit, 'standard_cost' => $this->standard_cost, 'moving_avg_cost' => $this->moving_avg_cost, 'minimum_stock' => $this->minimum_stock, 'safety_stock' => $this->safety_stock, 'active' => $this->active, 'created_at' => $this->created_at?->toISOString(), 'updated_at' => $this->updated_at?->toISOString()];
    }
}
