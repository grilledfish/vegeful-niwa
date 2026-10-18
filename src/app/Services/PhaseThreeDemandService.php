<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Enums\SaleStatus;
use App\Models\DailyProductDemand;
use App\Models\DemandFactor;
use App\Models\DemandForecastEvaluation;
use App\Models\DemandForecastItem;
use App\Models\DemandForecastRule;
use App\Models\DemandForecastRun;
use App\Models\Product;
use App\Models\SaleItem;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PhaseThreeDemandService
{
    public function __construct(private readonly AuditLogService $audit) {}

    public function saveFactor(array $data, User $user): DemandFactor
    {
        $date = CarbonImmutable::parse($data['business_date'], 'Asia/Tokyo');

        return DB::transaction(function () use ($data, $date, $user): DemandFactor {
            $key = ['store_id' => $data['store_id'], 'business_date' => $date->toDateString(), 'data_type' => $data['data_type']];
            $factor = DemandFactor::query()->firstOrNew($key);
            $before = $factor->exists ? $factor->attributesToArray() : [];
            $factor->fill([...$data, 'weekday' => $date->dayOfWeekIso, 'source' => $data['source'] ?? 'MANUAL', 'created_by' => $user->id])->save();
            $this->audit->record($before ? AuditAction::Update : AuditAction::Create, 'DEMAND_FACTOR', $factor->id, $before, $factor->fresh()->attributesToArray(), [], $user);

            return $factor->fresh();
        });
    }

    public function importFactors(array $rows, User $user): array
    {
        $results = [];
        foreach ($rows as $i => $row) {
            try {
                $results[] = ['row' => $i + 1, 'status' => 'IMPORTED', 'id' => $this->saveFactor($row, $user)->id];
            } catch (\Throwable $e) {
                $results[] = ['row' => $i + 1, 'status' => 'FAILED', 'message' => $e instanceof ValidationException ? $e->getMessage() : '入力行を処理できません。'];
            }
        }

        return ['results' => $results, 'imported' => collect($results)->where('status', 'IMPORTED')->count(), 'failed' => collect($results)->where('status', 'FAILED')->count()];
    }

    public function aggregate(string $from, string $to, ?int $storeId, User $user): array
    {
        $start = CarbonImmutable::parse($from, 'Asia/Tokyo');
        $end = CarbonImmutable::parse($to, 'Asia/Tokyo');
        $products = Product::query()->where('active', true)->get(['id']);
        $count = 0;
        DB::transaction(function () use ($start, $end, $products, $storeId, &$count): void {
            for ($date = $start; $date->lte($end); $date = $date->addDay()) {
                $factor = $storeId ? DemandFactor::query()->where('store_id', $storeId)->whereDate('business_date', $date)->where('data_type', 'ACTUAL')->first() : null;
                foreach ($products as $product) {
                    $dayStart = $date->startOfDay()->utc();
                    $nextDay = $date->addDay()->startOfDay()->utc();
                    $quantity = SaleItem::query()->where('product_id', $product->id)->whereHas('sale', fn ($q) => $q->where('status', SaleStatus::Confirmed)->where('sold_at', '>=', $dayStart)->where('sold_at', '<', $nextDay))->get(['quantity'])->reduce(fn (string $sum, $item) => bcadd($sum, $item->quantity, 3), '0.000');
                    DailyProductDemand::query()->updateOrCreate(['store_id' => $storeId, 'product_id' => $product->id, 'business_date' => $date->toDateString()], ['sold_quantity' => $quantity, 'day_status' => bccomp($quantity, '0.000', 3) === 0 ? ($factor ? 'ZERO' : 'MISSING') : 'OBSERVED', 'factor_snapshot' => $factor?->attributesToArray(), 'aggregated_at' => now()]);
                    $count++;
                }
            }
        });
        $this->audit->record(AuditAction::Update, 'DAILY_PRODUCT_DEMAND', null, [], ['from' => $from, 'to' => $to, 'count' => $count], [], $user);

        return ['processed_count' => $count, 'from' => $from, 'to' => $to];
    }

    public function demandSummary(array $filters): Collection
    {
        return DailyProductDemand::query()->with('product')->when($filters['from'] ?? null, fn ($q, $v) => $q->whereDate('business_date', '>=', $v))->when($filters['to'] ?? null, fn ($q, $v) => $q->whereDate('business_date', '<=', $v))->when($filters['product_id'] ?? null, fn ($q, $v) => $q->where('product_id', $v))->orderBy('business_date')->get()->map(fn ($row) => ['business_date' => $row->business_date->format('Y-m-d'), 'weekday' => $row->business_date->dayOfWeekIso, 'product_id' => $row->product_id, 'product_name' => $row->product?->name, 'quantity' => $row->sold_quantity, 'status' => $row->day_status, 'factors' => $row->factor_snapshot]);
    }

    public function saveRule(array $data, User $user): DemandForecastRule
    {
        return DemandForecastRule::query()->create([...$data, 'created_by' => $user->id]);
    }

    public function runForecast(array $data, User $user): DemandForecastRun
    {
        return DB::transaction(function () use ($data, $user): DemandForecastRun {
            $rule = DemandForecastRule::query()->where('active', true)->findOrFail($data['rule_id']);
            $target = CarbonImmutable::parse($data['target_date'], 'Asia/Tokyo');
            $factor = DemandFactor::query()->where('store_id', $data['store_id'])->whereDate('business_date', $target)->where('data_type', 'FORECAST')->first();
            $run = DemandForecastRun::query()->firstOrCreate(['store_id' => $data['store_id'], 'target_date' => $target->toDateString(), 'rule_id' => $rule->id], ['status' => 'RUNNING', 'started_at' => now(), 'executed_by' => $user->id, 'factor_snapshot' => $factor?->attributesToArray()]);
            if ($run->status === 'COMPLETED') {
                return $run->load('items.product');
            }
            foreach (Product::query()->where('active', true)->get() as $product) {
                $samples = DailyProductDemand::query()->where('product_id', $product->id)->where('store_id', $data['store_id'])->whereIn('day_status', ['OBSERVED', 'ZERO'])->whereDate('business_date', '<', $target)->whereDate('business_date', '>=', $target->subWeeks($rule->reference_weeks))->get()->filter(fn ($row) => $row->business_date->dayOfWeekIso === $target->dayOfWeekIso)->values();
                $fallback = ($data['fallbacks'] ?? [])[$product->id] ?? null;
                if ($samples->count() < $rule->minimum_samples && $fallback === null) {
                    $run->items()->updateOrCreate(['product_id' => $product->id], ['result_status' => 'UNAVAILABLE', 'result_reason' => 'INSUFFICIENT_SAMPLES', 'input_snapshot' => ['sample_count' => $samples->count(), 'reference_weeks' => $rule->reference_weeks]]);

                    continue;
                }
                $base = $fallback !== null ? bcadd((string) $fallback, '0', 3) : bcdiv($samples->reduce(fn (string $sum, $row) => bcadd($sum, $row->sold_quantity, 3), '0.000'), (string) $samples->count(), 3);
                $multiplier = $this->multiplier($rule->coefficients, $factor);
                $forecast = $this->round3(bcmul($base, $multiplier, 6));
                $run->items()->updateOrCreate(['product_id' => $product->id], ['base_quantity' => $base, 'factor_multiplier' => $multiplier, 'forecast_quantity' => $forecast, 'adopted_quantity' => $forecast, 'result_status' => $fallback !== null ? 'FALLBACK' : 'FORECASTED', 'result_reason' => $fallback !== null ? 'MANUAL_FALLBACK' : null, 'input_snapshot' => ['sample_count' => $samples->count(), 'sample_ids' => $samples->pluck('id')->all(), 'rule_version' => $rule->version, 'factor' => $factor?->attributesToArray()]]);
            }
            $run->update(['status' => 'COMPLETED', 'completed_at' => now()]);

            return $run->fresh('items.product');
        });
    }

    public function adjust(DemandForecastItem $item, string $quantity, string $reason, User $user): DemandForecastItem
    {
        if (blank($reason)) {
            throw ValidationException::withMessages(['reason' => '予測修正理由が必要です。']);
        }
        $item->update(['adopted_quantity' => $quantity, 'adjustment_reason' => $reason]);
        $this->audit->record(AuditAction::Adjust, 'DEMAND_FORECAST_ITEM', $item->id, ['adopted_quantity' => $item->getOriginal('adopted_quantity')], ['adopted_quantity' => $quantity], ['reason' => $reason], $user);

        return $item->fresh('product');
    }

    public function evaluate(DemandForecastRun $run, User $user): array
    {
        $created = [];
        foreach ($run->items()->whereIn('result_status', ['FORECASTED', 'FALLBACK'])->get() as $item) {
            $actual = DailyProductDemand::query()->where('store_id', $run->store_id)->where('product_id', $item->product_id)->whereDate('business_date', $run->target_date)->first();
            if (! $actual || in_array($actual->day_status, ['MISSING', 'CLOSED'], true)) {
                continue;
            }
            $basis = $item->adopted_quantity ?? $item->forecast_quantity;
            $signed = bcsub($actual->sold_quantity, $basis, 3);
            $absolute = ltrim($signed, '-') ?: '0.000';
            $rate = bccomp($actual->sold_quantity, '0.000', 3) === 0 ? null : bcmul(bcdiv($absolute, $actual->sold_quantity, 6), '100', 4);
            $revision = ((int) $item->evaluations()->max('revision_no')) + 1;
            $created[] = DemandForecastEvaluation::query()->create(['forecast_item_id' => $item->id, 'revision_no' => $revision, 'actual_quantity' => $actual->sold_quantity, 'signed_error' => $signed, 'absolute_error' => $absolute, 'error_rate' => $rate, 'factor_snapshot' => $actual->factor_snapshot, 'evaluated_at' => now(), 'evaluated_by' => $user->id]);
        }

        return $created;
    }

    public function accuracy(): array
    {
        $rows = DemandForecastEvaluation::query()->get();
        $count = $rows->count();
        $absolute = $rows->reduce(fn (string $sum, $row) => bcadd($sum, $row->absolute_error, 3), '0.000');

        return ['sample_count' => $count, 'mean_absolute_error' => $count ? bcdiv($absolute, (string) $count, 3) : null, 'small_sample_warning' => $count < 5];
    }

    public function ingredientDemand(DemandForecastRun $run): array
    {
        $totals = [];
        $ruleVersion = DemandForecastRule::query()->whereKey($run->rule_id)->value('version');
        foreach ($run->items()->whereIn('result_status', ['FORECASTED', 'FALLBACK'])->with('product.standardRecipe.activeVersion.items')->get() as $item) {
            $version = $item->product?->standardRecipe?->activeVersion;
            if (! $version) {
                continue;
            }
            foreach ($version->items as $recipeItem) {
                $quantity = bcmul($item->adopted_quantity ?? $item->forecast_quantity, $recipeItem->quantity, 3);
                $totals[$recipeItem->ingredient_id] = bcadd($totals[$recipeItem->ingredient_id] ?? '0.000', $quantity, 3);
            }
        }

        return collect($totals)->map(fn ($quantity, $ingredientId) => ['ingredient_id' => (int) $ingredientId, 'forecast_demand_quantity' => $quantity, 'run_id' => $run->id, 'rule_version' => $ruleVersion])->values()->all();
    }

    private function multiplier(array $coefficients, ?DemandFactor $factor): string
    {
        $result = '1.0000';
        if (! $factor) {
            return $result;
        }
        foreach ([$factor->weather_code ? 'weather:'.$factor->weather_code : null, $factor->event_code ? 'event:'.$factor->event_code : null, $factor->promotion ? 'promotion' : null] as $key) {
            if ($key && isset($coefficients[$key])) {
                $result = bcmul($result, (string) $coefficients[$key], 4);
            }
        }

        return $result;
    }

    private function round3(string $value): string
    {
        return bcadd($value, '0.0005', 3);
    }
}
