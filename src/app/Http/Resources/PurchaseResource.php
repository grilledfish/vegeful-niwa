<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PurchaseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'purchase_no' => $this->purchase_no, 'supplier_id' => $this->supplier_id,
            'supplier' => $this->whenLoaded('supplier', fn () => ['id' => $this->supplier->id, 'supplier_code' => $this->supplier->supplier_code, 'name' => $this->supplier->name, 'active' => $this->supplier->active]),
            'status' => $this->status->value, 'source_type' => $this->source_type->value, 'purchase_date' => $this->purchase_date->format('Y-m-d'), 'expected_date' => $this->expected_date?->format('Y-m-d'), 'ordered_at' => $this->ordered_at?->toISOString(), 'purchased_at' => $this->purchased_at?->toISOString(),
            'total_amount' => $this->total_amount, 'remarks' => $this->remarks, 'direct_purchase_reason' => $this->direct_purchase_reason, 'items' => PurchaseItemResource::collection($this->whenLoaded('items')),
            'created_by' => $this->created_by, 'creator' => $this->whenLoaded('createdBy', fn () => ['id' => $this->createdBy->id, 'display_name' => $this->createdBy->display_name]),
            'confirmed_by' => $this->confirmed_by, 'confirmed_at' => $this->confirmed_at?->toISOString(),
            'cancelled_by' => $this->cancelled_by, 'cancelled_at' => $this->cancelled_at?->toISOString(), 'cancellation_reason' => $this->cancellation_reason,
            'created_at' => $this->created_at?->toISOString(), 'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
