<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Enums\OrderRecommendationStatus;
use App\Enums\PurchaseStatus;
use App\Models\DemandForecastRun;
use App\Models\OrderRecommendation;
use App\Models\OrderRecommendationItem;
use App\Models\PurchaseItem;
use App\Models\SupplierIngredientOrderSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderRecommendationService
{
    public function __construct(private readonly PurchaseService $purchases, private readonly PhaseThreeDemandService $phaseThree) {}

    public function create(array $data, User $user): OrderRecommendation
    {
        return DB::transaction(function () use ($data, $user): OrderRecommendation {
            $phaseThreeDemand = isset($data['forecast_run_id'])
                ? collect($this->phaseThree->ingredientDemand(DemandForecastRun::query()->findOrFail($data['forecast_run_id'])))->keyBy('ingredient_id')
                : collect();
            $recommendation = OrderRecommendation::query()->create([
                'business_date' => $data['business_date'], 'observed_at' => $data['observed_at'],
                'weather_code' => $data['weather_code'], 'weather_note' => $data['weather_note'] ?? null,
                'status' => OrderRecommendationStatus::Proposed, 'created_by' => $user->id,
            ]);
            foreach ($data['items'] as $input) {
                $setting = SupplierIngredientOrderSetting::query()->with(['ingredient', 'supplier'])->where('active', true)->findOrFail($input['order_setting_id']);
                if (! $setting->ingredient->active || ! $setting->supplier->active) {
                    throw ValidationException::withMessages(['items' => '無効な原材料または仕入先は使用できません。']);
                }
                $coverage = $input['coverage_days'] ?? $setting->default_coverage_days;
                $converted = $phaseThreeDemand->get($setting->ingredient_id);
                $dailyForecast = $converted['forecast_demand_quantity'] ?? $input['daily_forecast_quantity'];
                $forecast = bcmul($dailyForecast, $coverage, 3);
                $unreceived = $this->unreceived($setting->ingredient_id, $setting->supplier_id);
                $raw = bcsub(bcadd($forecast, $setting->ingredient->safety_stock, 3), bcadd($input['observed_stock_quantity'], $unreceived, 3), 3);
                $raw = bccomp($raw, '0.000', 3) < 0 ? '0.000' : $raw;
                [$quantity, $units] = $this->rounded($raw, $setting);
                $recommendation->items()->create([
                    'order_setting_id' => $setting->id, 'supplier_id' => $setting->supplier_id, 'ingredient_id' => $setting->ingredient_id,
                    'observed_stock_quantity' => $input['observed_stock_quantity'], 'forecast_demand_quantity' => $forecast,
                    'safety_stock_quantity' => $setting->ingredient->safety_stock, 'unreceived_quantity' => $unreceived,
                    'coverage_days' => $coverage, 'order_unit_type' => $setting->order_unit_type, 'units_per_case' => $setting->units_per_case,
                    'raw_recommended_quantity' => $raw, 'recommended_order_quantity' => $quantity, 'recommended_order_units' => $units,
                    'actual_order_quantity' => $quantity, 'estimated_unit_price' => $input['estimated_unit_price'] ?? $setting->ingredient->moving_avg_cost,
                    'forecast_run_id' => $converted['run_id'] ?? null,
                    'forecast_rule_version' => $converted['rule_version'] ?? null,
                    'forecast_conversion_snapshot' => $converted ? ['ingredient_id' => $setting->ingredient_id, 'daily_quantity' => $dailyForecast, 'coverage_days' => $coverage] : null,
                    'forecast_source' => $converted ? 'PHASE03' : 'LEGACY',
                    'forecast_fallback_reason' => $converted ? null : (isset($data['forecast_run_id']) ? 'NO_ACTIVE_RECIPE_CONVERSION' : null),
                ]);
            }
            app(AuditLogService::class)->record(AuditAction::Create, 'ORDER_RECOMMENDATION', $recommendation->id, [], ['status' => 'PROPOSED', 'item_count' => count($data['items'])], [], $user);

            return $this->load($recommendation);
        });
    }

    public function update(OrderRecommendation $recommendation, array $data, User $user): OrderRecommendation
    {
        return DB::transaction(function () use ($recommendation, $data, $user): OrderRecommendation {
            $locked = $this->lockProposed($recommendation);
            $items = $locked->items()->lockForUpdate()->get()->keyBy('id');
            foreach ($data['items'] as $input) {
                $item = $items->get((int) $input['id']);
                if (! $item) {
                    throw ValidationException::withMessages(['items' => '対象外の推奨明細が含まれています。']);
                }
                if (bccomp($input['actual_order_quantity'], $item->recommended_order_quantity, 3) !== 0 && blank($input['difference_reason'] ?? null)) {
                    throw ValidationException::withMessages(['items' => '推奨量を変更する場合は差異理由が必要です。']);
                }
                $setting = $item->orderSetting()->firstOrFail();
                $multiple = $item->order_unit_type === 'CASE' ? $item->units_per_case : $setting->order_quantity_increment;
                if (bccomp($input['actual_order_quantity'], '0.000', 3) > 0 && bccomp(bcmod($input['actual_order_quantity'], $multiple, 3), '0.000', 3) !== 0) {
                    throw ValidationException::withMessages(['items' => $item->order_unit_type === 'CASE' ? '確定数量はケース入数の倍数にしてください。' : '確定数量は発注刻みの倍数にしてください。']);
                }
                $item->update(['actual_order_quantity' => $input['actual_order_quantity'], 'difference_reason' => $input['difference_reason'] ?? null, 'estimated_unit_price' => $input['estimated_unit_price'] ?? $item->estimated_unit_price]);
            }
            app(AuditLogService::class)->record(AuditAction::Update, 'ORDER_RECOMMENDATION', $locked->id, [], ['status' => 'PROPOSED'], [], $user);

            return $this->load($locked);
        });
    }

    public function approve(OrderRecommendation $recommendation, User $user): OrderRecommendation
    {
        return DB::transaction(function () use ($recommendation, $user): OrderRecommendation {
            $locked = $this->lockProposed($recommendation);
            $items = $locked->items()->lockForUpdate()->get()->filter(fn (OrderRecommendationItem $item): bool => bccomp($item->actual_order_quantity, '0.000', 3) > 0);
            if ($items->isEmpty()) {
                throw ValidationException::withMessages(['items' => '発注数量が1件もありません。']);
            }
            foreach ($items->groupBy('supplier_id') as $supplierId => $supplierItems) {
                $purchase = $this->purchases->create([
                    'supplier_id' => (int) $supplierId, 'purchase_date' => $locked->business_date->format('Y-m-d'),
                    'expected_date' => $locked->business_date->copy()->addDay()->format('Y-m-d'), 'remarks' => "発注推奨 #{$locked->id} から作成",
                    'items' => $supplierItems->map(fn (OrderRecommendationItem $item): array => ['ingredient_id' => $item->ingredient_id, 'quantity' => $item->actual_order_quantity, 'unit_price' => $item->estimated_unit_price])->values()->all(),
                ], $user);
                $locked->purchases()->attach($purchase->id);
            }
            $locked->update(['status' => OrderRecommendationStatus::Approved, 'approved_by' => $user->id, 'approved_at' => now()]);
            app(AuditLogService::class)->record(AuditAction::Confirm, 'ORDER_RECOMMENDATION', $locked->id, ['status' => 'PROPOSED'], ['status' => 'APPROVED'], [], $user);

            return $this->load($locked);
        });
    }

    public function reject(OrderRecommendation $recommendation, string $reason, User $user): OrderRecommendation
    {
        return DB::transaction(function () use ($recommendation, $reason, $user): OrderRecommendation {
            $locked = $this->lockProposed($recommendation);
            $locked->update(['status' => OrderRecommendationStatus::Rejected, 'rejected_by' => $user->id, 'rejected_at' => now(), 'rejection_reason' => $reason]);
            app(AuditLogService::class)->record(AuditAction::Cancel, 'ORDER_RECOMMENDATION', $locked->id, ['status' => 'PROPOSED'], ['status' => 'REJECTED'], ['reason' => $reason], $user);

            return $this->load($locked);
        });
    }

    private function unreceived(int $ingredientId, int $supplierId): string
    {
        return PurchaseItem::query()->where('ingredient_id', $ingredientId)->whereHas('purchase', fn ($q) => $q->where('supplier_id', $supplierId)->whereIn('status', [PurchaseStatus::Ordered, PurchaseStatus::Partial]))->get()
            ->reduce(fn (string $sum, PurchaseItem $item): string => bcadd($sum, bcsub($item->ordered_quantity, $item->received_quantity, 3), 3), '0.000');
    }

    private function rounded(string $raw, SupplierIngredientOrderSetting $setting): array
    {
        if (bccomp($raw, '0.000', 3) === 0) {
            return ['0.000', '0.000'];
        }
        $base = bccomp($raw, $setting->minimum_order_quantity, 3) < 0 ? $setting->minimum_order_quantity : $raw;
        $base = bcmul($this->ceilQuotient($base, $setting->order_quantity_increment), $setting->order_quantity_increment, 3);
        if ($setting->order_unit_type === 'CASE') {
            $units = $this->ceilQuotient($base, $setting->units_per_case);

            return [bcmul($units, $setting->units_per_case, 3), bcadd($units, '0', 3)];
        }

        return [$base, $base];
    }

    private function ceilQuotient(string $value, string $divisor): string
    {
        $whole = bcdiv($value, $divisor, 0);

        return bccomp(bcmul($whole, $divisor, 3), $value, 3) < 0 ? bcadd($whole, '1', 0) : $whole;
    }

    private function lockProposed(OrderRecommendation $recommendation): OrderRecommendation
    {
        $locked = OrderRecommendation::query()->lockForUpdate()->findOrFail($recommendation->id);
        if ($locked->status !== OrderRecommendationStatus::Proposed) {
            throw ValidationException::withMessages(['status' => '提案中の発注推奨だけを変更できます。']);
        }

        return $locked;
    }

    private function load(OrderRecommendation $recommendation): OrderRecommendation
    {
        return $recommendation->refresh()->load(['items.ingredient', 'items.supplier', 'purchases', 'createdBy', 'approvedBy', 'rejectedBy']);
    }
}
