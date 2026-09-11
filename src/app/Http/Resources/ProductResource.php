<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'product_code' => $this->product_code, 'name' => $this->name, 'category_code' => $this->category_code, 'standard_recipe_id' => $this->standard_recipe_id, 'standard_recipe' => $this->whenLoaded('standardRecipe', fn () => $this->standardRecipe ? ['id' => $this->standardRecipe->id, 'name' => $this->standardRecipe->name, 'active_version_id' => $this->standardRecipe->activeVersion?->id, 'active_version_no' => $this->standardRecipe->activeVersion?->version_no] : null), 'selling_price' => $this->selling_price, 'tax_rate' => $this->tax_rate, 'active' => $this->active, 'point_eligible' => $this->point_eligible, 'created_at' => $this->created_at?->toISOString(), 'updated_at' => $this->updated_at?->toISOString()];
    }
}
