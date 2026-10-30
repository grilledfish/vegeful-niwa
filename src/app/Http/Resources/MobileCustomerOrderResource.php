<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MobileCustomerOrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id, 'order_no' => $this->order_no, 'store_id' => (string) $this->store_id,
            'pickup_slot_id' => (string) $this->pickup_slot_id, 'status' => $this->status->value,
            'pickup_at' => $this->pickup_at?->utc()->toISOString(), 'payment_expires_at' => $this->payment_expires_at?->utc()->toISOString(),
            'subtotal' => $this->subtotal, 'tax_amount' => $this->tax_amount, 'total_amount' => $this->total_amount, 'version' => $this->version,
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item) => [
                'id' => (string) $item->id, 'offering_id' => $item->product_recipe_offering_id ? (string) $item->product_recipe_offering_id : null,
                'product_id' => (string) $item->product_id, 'listing_id' => $item->recipe_market_listing_id ? (string) $item->recipe_market_listing_id : null,
                'recipe_version_id' => (string) $item->recipe_version_id, 'quantity' => $item->quantity, 'unit_price' => $item->unit_price,
                'amount' => $item->amount, 'tax_rate' => $item->tax_rate, 'product_snapshot' => $item->product_snapshot_json,
                'recipe_snapshot' => $item->recipe_snapshot_json, 'market_snapshot' => $item->market_snapshot_json, 'allergen_snapshot' => $item->allergen_snapshot_json,
            ])),
            'created_at' => $this->created_at?->utc()->toISOString(),
        ];
    }
}
