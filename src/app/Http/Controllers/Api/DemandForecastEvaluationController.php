<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DemandForecastEvaluation;
use App\Models\DemandForecastItem;
use App\Models\DemandForecastRun;
use App\Services\DemandForecastEvaluationService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DemandForecastEvaluationController extends Controller
{
    public function __construct(private readonly DemandForecastEvaluationService $service) {}

    public function decide(Request $request, DemandForecastItem $item)
    {
        abort_unless($request->user()->hasAnyRole(['ADMIN', 'OWNER', 'BUYER']), 403);
        $data = $request->validate(['quantity' => ['required', 'numeric', 'min:0'], 'reason' => ['nullable', 'string', 'max:500']]);

        return response()->json(['data' => $this->service->decide($item, (string) $data['quantity'], $data['reason'] ?? null, $request->user())], 201);
    }

    public function evaluate(Request $request, DemandForecastRun $forecast)
    {
        abort_unless($request->user()->hasAnyRole(['ADMIN', 'OWNER', 'BUYER']), 403);

        return response()->json(['data' => $this->service->evaluate($forecast)]);
    }

    public function index(Request $request)
    {
        abort_unless($request->user()->hasAnyRole(['ADMIN', 'OWNER', 'BUYER', 'REVIEWER']), 403);
        $data = $request->validate(['current' => ['sometimes', 'boolean'], 'group_by' => ['sometimes', Rule::in(['product_id', 'weekday', 'weather_code', 'temperature_band', 'event_code', 'promotion_flag', 'rule_version'])]]);
        $rows = DemandForecastEvaluation::query()->with('item.run')->when($data['current'] ?? true, fn ($query) => $query->where('current', true))->get();
        if (! isset($data['group_by'])) {
            return response()->json(['data' => $rows]);
        }
        $keyName = $data['group_by'];
        $groups = $rows->groupBy(fn ($row) => (string) $this->groupValue($row, $keyName))->map(function ($items, $key): array {
            $absolute = $items->reduce(fn (string $carry, $row): string => bcadd($carry, (string) $row->absolute_error, 3), '0.000');

            return ['key' => $key, 'sample_count' => $items->count(), 'small_sample_warning' => $items->count() < 5, 'mean_absolute_error' => bcdiv($absolute, (string) $items->count(), 3)];
        })->values();

        return response()->json(['data' => $groups, 'meta' => ['group_by' => $keyName]]);
    }

    public function csv(Request $request)
    {
        abort_unless($request->user()->hasAnyRole(['ADMIN', 'OWNER', 'BUYER', 'REVIEWER']), 403);
        $rows = DemandForecastEvaluation::query()->with('item.run')->where('current', true)->get();
        $lines = ['target_date,rule_version,product_id,system_forecast,adopted,actual,signed_error,absolute_error,error_rate'];
        foreach ($rows as $row) {
            $lines[] = implode(',', [$row->item->run->target_date->format('Y-m-d'), $row->item->run->rule_version, $row->item->product_id, $row->system_forecast_quantity, $row->adopted_quantity, $row->actual_quantity, $row->signed_error, $row->absolute_error, $row->error_rate]);
        }

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function groupValue(DemandForecastEvaluation $evaluation, string $key): mixed
    {
        $run = $evaluation->item->run;
        if ($key === 'product_id') {
            return $evaluation->item->product_id;
        }
        if ($key === 'weekday') {
            return $run->target_date->dayOfWeek;
        }
        if ($key === 'rule_version') {
            return $run->rule_version;
        }

        return data_get($run->factor_snapshot_json, $key, 'UNSPECIFIED');
    }
}
