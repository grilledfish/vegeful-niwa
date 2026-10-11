<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SupplierIngredientOrderSettingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'supplier_id' => $this->supplier_id,
            'supplier_name' => $this->whenLoaded('supplier', fn () => $this->supplier->name),
            'ingredient_id' => $this->ingredient_id,
            'ingredient_name' => $this->whenLoaded('ingredient', fn () => $this->ingredient->name),
            'order_unit_type' => $this->order_unit_type,
            'units_per_case' => $this->units_per_case,
            'minimum_order_quantity' => $this->minimum_order_quantity,
            'order_quantity_increment' => $this->order_quantity_increment,
            'default_coverage_days' => $this->default_coverage_days,
            'active' => $this->active,
        ];
    }
}
