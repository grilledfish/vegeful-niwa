<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InventoryCountResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'inventory_no' => $this->count_batch_no, 'count_batch_no' => $this->count_batch_no, 'status' => $this->status->value, 'business_date' => $this->business_date->format('Y-m-d'), 'counted_at' => $this->counted_at->toISOString(), 'remarks' => $this->remarks, 'items' => InventoryCountItemResource::collection($this->whenLoaded('items')), 'counted_by' => $this->counted_by, 'confirmed_by' => $this->confirmed_by, 'confirmed_at' => $this->confirmed_at?->toISOString(), 'cancelled_by' => $this->cancelled_by, 'cancelled_at' => $this->cancelled_at?->toISOString(), 'cancellation_reason' => $this->cancellation_reason];
    }
}
