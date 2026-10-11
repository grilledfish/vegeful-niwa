<?php

namespace App\Services;

use App\Models\DailyProductDemandAggregate;
use App\Models\DemandForecastDecision;
use App\Models\DemandForecastEvaluation;
use App\Models\DemandForecastItem;
use App\Models\DemandForecastRun;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DemandForecastEvaluationService
{
    public function decide(DemandForecastItem $item, string $quantity, ?string $reason, User $actor): DemandForecastDecision
    {
        if ($item->forecast_quantity === null) {
            throw ValidationException::withMessages(['quantity' => '予測不可明細は採用できません。']);
        }
        if (bccomp((string) $item->forecast_quantity, $quantity, 3) !== 0 && blank($reason)) {
            throw ValidationException::withMessages(['reason' => '予測値を修正する場合は理由が必要です。']);
        }

        return DB::transaction(function () use ($item, $quantity, $reason, $actor): DemandForecastDecision {
            DemandForecastItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
            $revision = DemandForecastDecision::query()->where('forecast_item_id', $item->id)->max('revision') + 1;

            return DemandForecastDecision::query()->create(['forecast_item_id' => $item->id, 'revision' => $revision, 'adopted_quantity' => $quantity, 'reason' => $reason, 'decided_by' => $actor->id, 'decided_at' => now()]);
        });
    }

    /** @return array<string, int> */
    public function evaluate(DemandForecastRun $run): array
    {
        if ($run->target_date->isToday() || $run->target_date->isFuture()) {
            throw ValidationException::withMessages(['forecast' => '対象日終了後に評価してください。']);
        }
        $created = 0;
        $replayed = 0;
        DB::transaction(function () use ($run, &$created, &$replayed): void {
            $run = DemandForecastRun::query()->whereKey($run->id)->lockForUpdate()->firstOrFail();
            foreach ($run->items()->whereNotNull('forecast_quantity')->get() as $item) {
                $actual = DailyProductDemandAggregate::query()->where(['store_id' => $run->store_id, 'product_id' => $item->product_id, 'business_date' => $run->target_date->format('Y-m-d')])->whereIn('data_status', ['OBSERVED', 'ZERO'])->first();
                if (! $actual) {
                    continue;
                }
                $decision = DemandForecastDecision::query()->where('forecast_item_id', $item->id)->latest('revision')->first();
                $adopted = (string) ($decision?->adopted_quantity ?? $item->forecast_quantity);
                $input = ['forecast' => (string) $item->forecast_quantity, 'adopted' => $adopted, 'actual' => (string) $actual->sold_quantity, 'decision_id' => $decision?->id, 'aggregate_updated_at' => $actual->updated_at?->toJSON()];
                $hash = hash('sha256', json_encode($input, JSON_THROW_ON_ERROR));
                if (DemandForecastEvaluation::query()->where(['forecast_item_id' => $item->id, 'input_hash' => $hash])->exists()) {
                    $replayed++;

                    continue;
                }
                $signed = bcsub((string) $actual->sold_quantity, $adopted, 3);
                $systemSigned = bcsub((string) $actual->sold_quantity, (string) $item->forecast_quantity, 3);
                $absolute = $this->absolute($signed);
                $systemAbsolute = $this->absolute($systemSigned);
                $revision = DemandForecastEvaluation::query()->where('forecast_item_id', $item->id)->max('revision') + 1;
                DemandForecastEvaluation::query()->where('forecast_item_id', $item->id)->update(['current' => false]);
                DemandForecastEvaluation::query()->create([
                    'forecast_item_id' => $item->id, 'decision_id' => $decision?->id, 'revision' => $revision, 'input_hash' => $hash, 'current' => true,
                    'system_forecast_quantity' => $item->forecast_quantity, 'adopted_quantity' => $adopted, 'actual_quantity' => $actual->sold_quantity,
                    'signed_error' => $signed, 'absolute_error' => $absolute, 'error_rate' => $this->rate($absolute, (string) $actual->sold_quantity),
                    'system_signed_error' => $systemSigned, 'system_absolute_error' => $systemAbsolute, 'system_error_rate' => $this->rate($systemAbsolute, (string) $actual->sold_quantity),
                    'context_snapshot_json' => ['input' => $input, 'factors' => $run->factor_snapshot_json, 'rule_version' => $run->rule_version], 'evaluated_at' => now(),
                ]);
                $created++;
            }
        });

        return ['created' => $created, 'replayed' => $replayed];
    }

    private function absolute(string $value): string
    {
        return str_starts_with($value, '-') ? substr($value, 1) : $value;
    }

    private function rate(string $absolute, string $actual): ?string
    {
        return bccomp($actual, '0', 3) === 0 ? null : bcdiv($absolute, $actual, 6);
    }
}
