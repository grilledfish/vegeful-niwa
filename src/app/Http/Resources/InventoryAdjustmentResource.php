<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InventoryAdjustmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'adjustment_no' => $this->adjustment_no, 'ingredient_id' => $this->ingredient_id, 'ingredient' => $this->whenLoaded('ingredient', fn () => ['ingredient_code' => $this->ingredient->ingredient_code, 'name' => $this->ingredient->name]), 'quantity' => $this->quantity, 'business_date' => $this->business_date->format('Y-m-d'), 'occurred_at' => $this->occurred_at->toISOString(), 'reason' => $this->reason, 'remarks' => $this->remarks, 'status' => $this->status?->value, 'created_by' => $this->created_by, 'confirmed_by' => $this->confirmed_by, 'confirmed_at' => $this->confirmed_at?->toISOString(), 'cancelled_by' => $this->cancelled_by, 'cancelled_at' => $this->cancelled_at?->toISOString(), 'cancellation_reason' => $this->cancellation_reason];
    }
}
