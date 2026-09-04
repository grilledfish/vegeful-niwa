<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PurchaseItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'ingredient_id' => $this->ingredient_id,
            'ingredient' => $this->whenLoaded('ingredient', fn () => ['id' => $this->ingredient->id, 'ingredient_code' => $this->ingredient->ingredient_code, 'name' => $this->ingredient->name, 'base_unit' => $this->ingredient->base_unit, 'active' => $this->ingredient->active]),
            'quantity' => $this->ordered_quantity, 'unit' => $this->whenLoaded('ingredient', fn () => $this->ingredient->base_unit),
            'unit_price' => $this->unit_price, 'line_amount' => $this->amount, 'received_quantity' => $this->received_quantity,
            'remaining_quantity' => bcsub($this->ordered_quantity, $this->received_quantity, 3),
        ];
    }
}
