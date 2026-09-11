<?php

namespace App\Http\Resources;

use App\Enums\SaleStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SaleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $total = $this->relationLoaded('items')
            ? $this->items->reduce(fn (string $sum, $item): string => bcadd($sum, $item->amount, 2), '0.00')
            : null;
        $confirmed = $this->status === SaleStatus::Confirmed;
        $totalCost = $confirmed && $this->relationLoaded('items')
            ? $this->items->flatMap->costs->reduce(fn (string $sum, $row): string => bcadd($sum, $row->cost, 2), '0.00')
            : null;
        $grossProfit = $total !== null && $totalCost !== null ? bcsub($total, $totalCost, 2) : null;

        return [
            'id' => $this->id, 'sold_at' => $this->sold_at->toISOString(), 'status' => $this->status->value, 'note' => $this->note, 'negative_stock_reason' => $this->negative_stock_reason,
            'item_count' => $this->relationLoaded('items') ? $this->items->count() : null, 'total_amount' => $total,
            'total_cost' => $totalCost, 'gross_profit' => $grossProfit,
            'gross_margin_percent' => $grossProfit === null ? null : $this->grossMargin($grossProfit, $total),
            'items' => SaleItemResource::collection($this->whenLoaded('items')),
            'created_by' => $this->created_by, 'customer_user_id' => $this->customer_user_id, 'creator' => $this->whenLoaded('createdBy', fn () => ['id' => $this->createdBy->id, 'display_name' => $this->createdBy->display_name]),
            'confirmed_at' => $this->confirmed_at?->toISOString(), 'confirmed_by' => $this->confirmed_by,
            'cancelled_at' => $this->cancelled_at?->toISOString(), 'cancelled_by' => $this->cancelled_by, 'cancellation_reason' => $this->cancellation_reason,
            'confirmer' => $this->whenLoaded('confirmedBy', fn () => $this->confirmedBy ? ['id' => $this->confirmedBy->id, 'display_name' => $this->confirmedBy->display_name] : null),
            'created_at' => $this->created_at?->toISOString(), 'updated_at' => $this->updated_at?->toISOString(),
        ];
    }

    private function grossMargin(string $grossProfit, string $amount): ?string
    {
        if (bccomp($amount, '0.00', 2) === 0) {
            return null;
        }

        $percent = bcdiv(bcmul($grossProfit, '100', 4), $amount, 4);

        return bccomp($percent, '0', 4) < 0
            ? bcsub($percent, '0.005', 2)
            : bcadd($percent, '0.005', 2);
    }
}
