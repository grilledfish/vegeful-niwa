<?php

namespace App\Http\Resources;

use App\Enums\SaleStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SaleItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $confirmed = $this->sale?->status === SaleStatus::Confirmed;
        $cost = $confirmed && $this->relationLoaded('costs')
            ? $this->costs->reduce(fn (string $sum, $row): string => bcadd($sum, $row->cost, 2), '0.00')
            : null;
        $grossProfit = $cost === null ? null : bcsub($this->amount, $cost, 2);

        return [
            'id' => $this->id, 'sale_id' => $this->sale_id, 'product_id' => $this->product_id,
            'product' => $this->whenLoaded('product', fn () => ['id' => $this->product->id, 'product_code' => $this->product->product_code, 'name' => $this->product->name]),
            'quantity' => $this->quantity, 'unit_price' => $this->unit_price, 'amount' => $this->amount, 'sort_order' => $this->sort_order,
            'recipe_version_id' => $this->recipe_version_id,
            'recipe_market_listing_id' => $this->recipe_market_listing_id,
            'market_snapshot' => $this->when($confirmed, $this->market_snapshot),
            'recipe_version' => $this->whenLoaded('recipeVersion', fn () => $this->recipeVersion ? ['id' => $this->recipeVersion->id, 'version_no' => $this->recipeVersion->version_no, 'recipe_id' => $this->recipeVersion->recipe_id, 'recipe_name' => $this->recipeVersion->recipe->name] : null),
            'cost_of_goods_sold' => $cost,
            'gross_profit' => $grossProfit,
            'gross_margin_percent' => $grossProfit === null ? null : $this->grossMargin($grossProfit, $this->amount),
            'cost_breakdown' => $this->when($confirmed && $this->relationLoaded('costs'), fn () => $this->costs->map(fn ($row): array => [
                'id' => $row->id,
                'ingredient_id' => $row->ingredient_id,
                'ingredient_name' => $row->ingredient->name,
                'unit' => $row->ingredient->base_unit,
                'quantity' => $row->quantity,
                'unit_cost' => $row->unit_cost,
                'cost' => $row->cost,
            ])->values()),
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
