<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CustomerOrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'order_no' => $this->order_no,
            'user_id' => $this->user_id,
            'store' => $this->whenLoaded('store', fn () => ['id' => $this->store->id, 'code' => $this->store->code, 'name' => $this->store->name]),
            'pickup_slot_id' => $this->pickup_slot_id,
            'sale_id' => $this->sale_id,
            'status' => $this->status->value,
            'pickup_at' => $this->pickup_at?->toIso8601String(),
            'payment_expires_at' => $this->payment_expires_at?->toIso8601String(),
            'subtotal' => $this->subtotal,
            'tax_amount' => $this->tax_amount,
            'total_amount' => $this->total_amount,
            'version' => $this->version,
            'accepted_at' => $this->accepted_at?->toIso8601String(),
            'preparing_at' => $this->preparing_at?->toIso8601String(),
            'ready_at' => $this->ready_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'cancellation_reason' => $this->cancellation_reason,
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item) => [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'offering_id' => $item->product_recipe_offering_id,
                'listing_id' => $item->recipe_market_listing_id,
                'recipe_version_id' => $item->recipe_version_id,
                'quantity' => $item->quantity,
                'unit_price' => $item->unit_price,
                'amount' => $item->amount,
                'cost_amount' => $item->cost_amount,
                'gross_profit' => $item->gross_profit,
                'tax_rate' => $item->tax_rate,
                'product_snapshot' => $item->product_snapshot_json,
                'recipe_snapshot' => $item->recipe_snapshot_json,
                'market_snapshot' => $item->market_snapshot_json,
                'material_snapshot' => $item->material_snapshot_json,
                'allergen_snapshot' => $item->allergen_snapshot_json,
            ])),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
