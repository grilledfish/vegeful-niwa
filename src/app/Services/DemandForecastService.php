<?php

namespace App\Services;

use App\Models\DailyProductDemandAggregate;
use App\Models\DemandFactorCalendarEntry;
use App\Models\DemandForecastRule;
use App\Models\DemandForecastRun;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DemandForecastService
{
    /** @param array<int, array<string, mixed>> $fallbacks */
    public function run(Store $store, string $targetDate, DemandForecastRule $rule, array $fallbacks, User $actor): DemandForecastRun
    {
        if ($rule->status !== 'APPROVED') {
            throw ValidationException::withMessages(['rule_version' => '承認済みルールを指定してください。']);
        }
        $target = CarbonImmutable::parse($targetDate, 'Asia/Tokyo');
        $referenceTo = $target->subDay();
        $referenceFrom = $target->subDays($rule->lookback_days);
        $factor = DemandFactorCalendarEntry::query()->where(['store_id' => $store->id, 'business_date' => $targetDate, 'record_type' => 'FORECAST'])->first();
        $factorSnapshot = $factor?->only(['business_date', 'weekday', 'weather_code', 'minimum_temperature_c', 'maximum_temperature_c', 'season_code', 'event_code', 'event_note', 'promotion_flag', 'source']) ?? [];
        $fallbackMap = collect($fallbacks)->keyBy('product_id');

        return DB::transaction(function () use ($store, $targetDate, $rule, $actor, $target, $referenceFrom, $referenceTo, $factorSnapshot, $fallbackMap): DemandForecastRun {
            Store::query()->whereKey($store->id)->lockForUpdate()->firstOrFail();
            $existing = DemandForecastRun::query()->where(['store_id' => $store->id, 'target_date' => $targetDate, 'rule_id' => $rule->id])->lockForUpdate()->first();
            if ($existing) {
                return $existing->load('items');
            }
            $run = DemandForecastRun::query()->create([
                'store_id' => $store->id, 'target_date' => $targetDate, 'rule_id' => $rule->id, 'rule_version' => $rule->version,
                'reference_from' => $referenceFrom->format('Y-m-d'), 'reference_to' => $referenceTo->format('Y-m-d'), 'frozen_at' => now(),
                'executed_by' => $actor->id, 'factor_snapshot_json' => $factorSnapshot,
            ]);
            foreach (Product::query()->where('active', true)->get(['id']) as $product) {
                $history = DailyProductDemandAggregate::query()->where(['store_id' => $store->id, 'product_id' => $product->id, 'weekday' => $target->dayOfWeek])
                    ->whereBetween('business_date', [$referenceFrom->format('Y-m-d'), $referenceTo->format('Y-m-d')])->whereIn('data_status', ['OBSERVED', 'ZERO'])
                    ->orderByDesc('business_date')->limit($rule->recent_sample_count)->get(['business_date', 'sold_quantity']);
                $fallback = $fallbackMap->get($product->id);
                if ($history->count() < $rule->minimum_sample_count) {
                    $run->items()->create($fallback ? [
                        'product_id' => $product->id, 'status' => 'FALLBACK', 'sample_count' => $history->count(), 'forecast_quantity' => $fallback['quantity'],
                        'reason' => $fallback['reason'], 'evidence_snapshot_json' => ['history' => $history->toArray(), 'fallback' => $fallback],
                    ] : [
                        'product_id' => $product->id, 'status' => 'UNAVAILABLE', 'sample_count' => $history->count(), 'reason' => '履歴件数が承認済み最低母数未満です。',
                        'evidence_snapshot_json' => ['history' => $history->toArray(), 'minimum_sample_count' => $rule->minimum_sample_count],
                    ]);

                    continue;
                }
                $base = $this->median($history->pluck('sold_quantity')->all());
                $coefficient = $this->coefficient($rule->coefficients_json, $factorSnapshot);
                $corrected = bcmul($base, $coefficient, 6);
                $forecast = bcadd($corrected, '0', 3);
                $run->items()->create([
                    'product_id' => $product->id, 'status' => 'READY', 'sample_count' => $history->count(), 'base_quantity' => $base,
                    'correction_factor' => $coefficient, 'corrected_quantity' => $forecast, 'forecast_quantity' => $forecast,
                    'reason' => '同曜日の直近実績中央値×承認済み補正係数', 'evidence_snapshot_json' => ['history' => $history->toArray(), 'factor' => $factorSnapshot, 'rule' => $rule->only(['version', 'lookback_days', 'recent_sample_count', 'minimum_sample_count', 'coefficients_json'])],
                ]);
            }

            return $run->load('items');
        });
    }

    /** @param array<int, string> $values */
    private function median(array $values): string
    {
        usort($values, fn (string $a, string $b): int => bccomp($a, $b, 3));
        $count = count($values);
        $middle = intdiv($count, 2);

        return $count % 2 === 1 ? bcadd($values[$middle], '0', 3) : bcdiv(bcadd($values[$middle - 1], $values[$middle], 3), '2', 3);
    }

    /** @param array<string, mixed> $coefficients @param array<string, mixed> $factor */
    private function coefficient(array $coefficients, array $factor): string
    {
        $result = (string) ($coefficients['default'] ?? '1.000000');
        if (($factor['promotion_flag'] ?? false) && isset($coefficients['promotion'])) {
            $result = bcmul($result, (string) $coefficients['promotion'], 6);
        }
        $weather = $factor['weather_code'] ?? null;
        if ($weather && isset($coefficients['weather'][$weather])) {
            $result = bcmul($result, (string) $coefficients['weather'][$weather], 6);
        }

        return $result;
    }
}
