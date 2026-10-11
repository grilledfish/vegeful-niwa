<?php

namespace App\Services;

use App\Models\DemandForecastRule;
use App\Models\Phase03DailyJob;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class Phase03DailyJobService
{
    public function __construct(private readonly DemandForecastService $forecasts) {}

    public function run(Store $store, string $targetDate, DemandForecastRule $rule, User $actor): Phase03DailyJob
    {
        $job = DB::transaction(function () use ($store, $targetDate, $actor): Phase03DailyJob {
            Store::query()->whereKey($store->id)->lockForUpdate()->firstOrFail();
            $existing = Phase03DailyJob::query()->where(['job_type' => 'DEMAND_FORECAST', 'store_id' => $store->id, 'target_date' => $targetDate])->first();

            return $existing ?? Phase03DailyJob::query()->create(['job_type' => 'DEMAND_FORECAST', 'store_id' => $store->id, 'target_date' => $targetDate, 'status' => 'RUNNING', 'started_at' => now(), 'executed_by' => $actor->id]);
        });
        if ($job->status !== 'RUNNING' || $job->wasRecentlyCreated === false) {
            return $job;
        }
        try {
            $run = $this->forecasts->run($store, $targetDate, $rule, [], $actor);
            $processed = $run->items->count();
            $success = $run->items->whereIn('status', ['READY', 'FALLBACK'])->count();
            $job->update(['status' => 'SUCCEEDED', 'finished_at' => now(), 'processed_count' => $processed, 'success_count' => $success, 'failure_count' => $processed - $success, 'result_json' => ['forecast_run_id' => $run->id, 'rule_version' => $run->rule_version]]);
        } catch (\Throwable $exception) {
            report($exception);
            $job->update(['status' => 'FAILED', 'finished_at' => now(), 'failure_count' => 1, 'error_summary' => mb_substr($exception->getMessage(), 0, 1000)]);
        }

        return $job->fresh();
    }
}
