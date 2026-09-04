<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InventoryCountItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'ingredient_id' => $this->ingredient_id, 'ingredient' => $this->whenLoaded('ingredient', fn () => ['ingredient_code' => $this->ingredient->ingredient_code, 'name' => $this->ingredient->name]), 'theoretical_quantity' => $this->theoretical_quantity, 'actual_quantity' => $this->actual_quantity, 'difference_quantity' => $this->difference_quantity, 'unit' => $this->unit];
    }
}
