<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StockMovementResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'ingredient_id' => $this->ingredient_id, 'movement_type' => $this->movement_type->value, 'quantity' => $this->quantity, 'unit_cost' => $this->unit_cost, 'reference_type' => $this->reference_type, 'reference_id' => $this->reference_id, 'occurred_at' => $this->occurred_at->toISOString(), 'business_date' => $this->business_date->format('Y-m-d'), 'reason' => $this->reason, 'created_by' => $this->created_by, 'created_at' => $this->created_at?->toISOString()];
    }
}
