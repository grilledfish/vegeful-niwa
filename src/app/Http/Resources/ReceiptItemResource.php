<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReceiptItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'purchase_item_id' => $this->purchase_item_id, 'ingredient_id' => $this->ingredient_id, 'ingredient' => $this->whenLoaded('ingredient', fn () => ['ingredient_code' => $this->ingredient->ingredient_code, 'name' => $this->ingredient->name, 'base_unit' => $this->ingredient->base_unit, 'active' => $this->ingredient->active, 'moving_avg_cost' => $this->ingredient->moving_avg_cost]), 'quantity' => $this->quantity, 'unit' => $this->unit, 'unit_price' => $this->unit_cost];
    }
}
