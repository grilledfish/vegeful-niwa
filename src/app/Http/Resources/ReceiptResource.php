<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReceiptResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'receipt_no' => $this->receipt_no, 'purchase_id' => $this->purchase_id, 'purchase' => $this->whenLoaded('purchase', fn () => ['id' => $this->purchase->id, 'purchase_no' => $this->purchase->purchase_no, 'status' => $this->purchase->status->value, 'supplier' => $this->purchase->relationLoaded('supplier') ? ['supplier_code' => $this->purchase->supplier->supplier_code, 'name' => $this->purchase->supplier->name] : null]), 'status' => $this->status->value, 'received_at' => $this->received_at->toISOString(), 'business_date' => $this->business_date->format('Y-m-d'), 'remarks' => $this->remarks, 'items' => ReceiptItemResource::collection($this->whenLoaded('items')), 'received_by' => $this->received_by, 'confirmed_by' => $this->confirmed_by, 'confirmed_at' => $this->confirmed_at?->toISOString(), 'cancelled_by' => $this->cancelled_by, 'cancelled_at' => $this->cancelled_at?->toISOString(), 'cancellation_reason' => $this->cancellation_reason, 'created_at' => $this->created_at?->toISOString(), 'updated_at' => $this->updated_at?->toISOString()];
    }
}
