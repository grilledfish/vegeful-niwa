<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SaleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $total = $this->relationLoaded('items')
            ? $this->items->reduce(fn (string $sum, $item): string => bcadd($sum, $item->amount, 2), '0.00')
            : null;

        return [
            'id' => $this->id, 'sold_at' => $this->sold_at->toISOString(), 'status' => $this->status->value, 'note' => $this->note,
            'item_count' => $this->relationLoaded('items') ? $this->items->count() : null, 'total_amount' => $total,
            'items' => SaleItemResource::collection($this->whenLoaded('items')),
            'created_by' => $this->created_by, 'creator' => $this->whenLoaded('createdBy', fn () => ['id' => $this->createdBy->id, 'display_name' => $this->createdBy->display_name]),
            'confirmed_at' => $this->confirmed_at?->toISOString(), 'confirmed_by' => $this->confirmed_by,
            'confirmer' => $this->whenLoaded('confirmedBy', fn () => $this->confirmedBy ? ['id' => $this->confirmedBy->id, 'display_name' => $this->confirmedBy->display_name] : null),
            'created_at' => $this->created_at?->toISOString(), 'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
