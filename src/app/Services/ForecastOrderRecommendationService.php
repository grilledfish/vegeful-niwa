<?php

namespace App\Services;

use App\Models\DemandForecastDecision;
use App\Models\DemandForecastRun;
use App\Models\OrderRecommendation;
use App\Models\Product;
use App\Models\SupplierIngredientOrderSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ForecastOrderRecommendationService
{
    public function __construct(private readonly OrderRecommendationService $recommendations) {}

    /** @param array<string, mixed> $data */
    public function create(DemandForecastRun $run, array $data, User $actor): OrderRecommendation
    {
        if ($run->target_date->format('Y-m-d') !== $data['business_date']) {
            throw ValidationException::withMessages(['business_date' => '予測対象日と発注推奨業務日が一致しません。']);
        }

        return DB::transaction(function () use ($run, $data, $actor): OrderRecommendation {
            $enabled = (bool) config('demand_forecast.order_recommendation_enabled');
            $conversion = $enabled ? $this->convert($run) : [];
            $items = [];
            $itemSnapshots = [];
            $fallbacks = [];
            foreach ($data['items'] as $input) {
                $setting = SupplierIngredientOrderSetting::query()->findOrFail($input['order_setting_id']);
                $ingredientId = $setting->ingredient_id;
                $source = $conversion[$ingredientId] ?? null;
                if ($source) {
                    $daily = $source['quantity'];
                    $snapshot = ['source' => 'FORECAST', 'forecast_run_id' => $run->id, 'rule_version' => $run->rule_version, 'ingredient_id' => $ingredientId, 'daily_quantity' => $daily, 'conversions' => $source['conversions']];
                } else {
                    if (! isset($input['manual_daily_forecast_quantity'])) {
                        throw ValidationException::withMessages(['items' => '予測不可または変換不可の原材料には手入力需要が必要です。']);
                    }
                    $daily = $input['manual_daily_forecast_quantity'];
                    $reason = $enabled ? 'FORECAST_UNAVAILABLE_OR_NO_ACTIVE_RECIPE' : 'FORECAST_FEATURE_DISABLED';
                    $snapshot = ['source' => 'MANUAL_FALLBACK', 'reason' => $reason, 'forecast_run_id' => $run->id, 'ingredient_id' => $ingredientId, 'daily_quantity' => $daily];
                    $fallbacks[] = $reason;
                }
                $items[] = [
                    'order_setting_id' => $setting->id, 'observed_stock_quantity' => $input['observed_stock_quantity'],
                    'daily_forecast_quantity' => $daily, 'coverage_days' => $input['coverage_days'] ?? null,
                    'estimated_unit_price' => $input['estimated_unit_price'] ?? null,
                ];
                $itemSnapshots[$ingredientId] = $snapshot;
            }
            $items = array_map(fn (array $item): array => array_filter($item, fn ($value): bool => $value !== null), $items);
            $recommendation = $this->recommendations->create([
                'business_date' => $data['business_date'], 'observed_at' => $data['observed_at'],
                'weather_code' => $data['weather_code'], 'weather_note' => $data['weather_note'] ?? null, 'items' => $items,
            ], $actor);
            $recommendation->update([
                'forecast_run_id' => $run->id, 'forecast_rule_version' => $run->rule_version,
                'forecast_source' => $fallbacks ? 'MIXED_OR_FALLBACK' : 'FORECAST',
                'forecast_fallback_reason' => $fallbacks ? implode(',', array_values(array_unique($fallbacks))) : null,
                'forecast_conversion_snapshot_json' => ['forecast_run_id' => $run->id, 'rule_version' => $run->rule_version, 'target_date' => $run->target_date->format('Y-m-d'), 'enabled' => $enabled, 'items' => array_values($itemSnapshots)],
            ]);
            foreach ($recommendation->items as $item) {
                $item->update(['forecast_source_snapshot_json' => $itemSnapshots[$item->ingredient_id]]);
            }

            return $recommendation->refresh()->load(['items.ingredient', 'items.supplier', 'purchases', 'createdBy', 'approvedBy', 'rejectedBy']);
        });
    }

    /** @return array<int, array{quantity: string, conversions: array<int, array<string, mixed>>}> */
    private function convert(DemandForecastRun $run): array
    {
        $result = [];
        $items = $run->items()->whereIn('status', ['READY', 'FALLBACK'])->whereNotNull('forecast_quantity')->get()->keyBy('product_id');
        $products = Product::query()->with('standardRecipe.activeVersion.items')->whereIn('id', $items->keys())->get();
        foreach ($products as $product) {
            $version = $product->standardRecipe?->activeVersion;
            if (! $version) {
                continue;
            }
            $forecast = $items->get($product->id);
            $decision = DemandForecastDecision::query()->where('forecast_item_id', $forecast->id)->latest('revision')->first();
            $productQuantity = (string) ($decision?->adopted_quantity ?? $forecast->forecast_quantity);
            foreach ($version->items as $recipeItem) {
                $quantity = bcmul($productQuantity, (string) $recipeItem->quantity, 3);
                $result[$recipeItem->ingredient_id]['quantity'] = bcadd($result[$recipeItem->ingredient_id]['quantity'] ?? '0.000', $quantity, 3);
                $result[$recipeItem->ingredient_id]['conversions'][] = ['product_id' => $product->id, 'forecast_item_id' => $forecast->id, 'forecast_quantity' => $productQuantity, 'recipe_version_id' => $version->id, 'recipe_item_id' => $recipeItem->id, 'ingredient_quantity_per_product' => $recipeItem->quantity, 'converted_quantity' => $quantity];
            }
        }

        return $result;
    }
}
