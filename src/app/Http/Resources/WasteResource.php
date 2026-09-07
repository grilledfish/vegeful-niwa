<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class WasteResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'waste_no' => $this->waste_no, 'ingredient_id' => $this->ingredient_id, 'ingredient' => $this->whenLoaded('ingredient', fn () => ['ingredient_code' => $this->ingredient->ingredient_code, 'name' => $this->ingredient->name]), 'quantity' => $this->quantity, 'unit' => $this->unit, 'unit_cost' => $this->unit_cost, 'cost' => $this->cost, 'reason_code' => $this->reason_code, 'reason_text' => $this->reason_text, 'business_date' => $this->business_date->format('Y-m-d'), 'wasted_at' => $this->wasted_at->toISOString(), 'remarks' => $this->remarks, 'status' => $this->status->value, 'created_by' => $this->created_by, 'confirmed_by' => $this->confirmed_by, 'confirmed_at' => $this->confirmed_at?->toISOString(), 'cancelled_by' => $this->cancelled_by, 'cancelled_at' => $this->cancelled_at?->toISOString(), 'cancellation_reason' => $this->cancellation_reason];
    }
}
