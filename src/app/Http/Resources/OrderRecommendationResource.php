<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderRecommendationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'business_date' => $this->business_date->format('Y-m-d'),
            'weekday' => $this->business_date->locale('ja')->isoFormat('ddd'),
            'observed_at' => $this->observed_at->toISOString(), 'weather_code' => $this->weather_code,
            'weather_note' => $this->weather_note, 'status' => $this->status->value,
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item): array => [
                'id' => $item->id, 'order_setting_id' => $item->order_setting_id,
                'supplier_id' => $item->supplier_id, 'supplier_name' => $item->supplier?->name,
                'ingredient_id' => $item->ingredient_id, 'ingredient_name' => $item->ingredient?->name,
                'observed_stock_quantity' => $item->observed_stock_quantity,
                'forecast_demand_quantity' => $item->forecast_demand_quantity,
                'safety_stock_quantity' => $item->safety_stock_quantity, 'unreceived_quantity' => $item->unreceived_quantity,
                'coverage_days' => $item->coverage_days, 'order_unit_type' => $item->order_unit_type,
                'units_per_case' => $item->units_per_case, 'raw_recommended_quantity' => $item->raw_recommended_quantity,
                'recommended_order_quantity' => $item->recommended_order_quantity,
                'recommended_order_units' => $item->recommended_order_units,
                'actual_order_quantity' => $item->actual_order_quantity, 'estimated_unit_price' => $item->estimated_unit_price,
                'difference_reason' => $item->difference_reason,
            ])->values()),
            'purchase_ids' => $this->whenLoaded('purchases', fn () => $this->purchases->pluck('id')->values()),
            'created_by' => $this->created_by, 'approved_by' => $this->approved_by,
            'approved_at' => $this->approved_at?->toISOString(), 'rejected_by' => $this->rejected_by,
            'rejected_at' => $this->rejected_at?->toISOString(), 'rejection_reason' => $this->rejection_reason,
        ];
    }
}
