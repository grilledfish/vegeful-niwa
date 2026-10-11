<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DemandForecastRule;
use App\Models\DemandForecastRun;
use App\Models\Store;
use App\Services\DemandForecastService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DemandForecastController extends Controller
{
    public function __construct(private readonly DemandForecastService $service) {}

    public function storeRule(Request $request)
    {
        abort_unless($request->user()->hasAnyRole(['ADMIN', 'OWNER']), 403);
        $data = $request->validate([
            'version' => ['required', 'string', 'max:40', 'unique:demand_forecast_rules,version'], 'name' => ['required', 'string', 'max:120'],
            'lookback_days' => ['required', 'integer', 'between:7,366'], 'recent_sample_count' => ['required', 'integer', 'between:1,52'],
            'minimum_sample_count' => ['required', 'integer', 'between:1,52', 'lte:recent_sample_count'], 'coefficients_json' => ['required', 'array'],
            'coefficients_json.default' => ['required', 'numeric', 'between:0,10'], 'status' => ['required', Rule::in(['DRAFT', 'APPROVED'])],
            'coefficients_json.promotion' => ['sometimes', 'numeric', 'between:0,10'],
            'coefficients_json.weather' => ['sometimes', 'array'], 'coefficients_json.weather.*' => ['numeric', 'between:0,10'],
        ]);
        $rule = DemandForecastRule::query()->create($data + ($data['status'] === 'APPROVED' ? ['approved_by' => $request->user()->id, 'approved_at' => now()] : []));

        return response()->json(['data' => $rule], 201);
    }

    public function run(Request $request)
    {
        abort_unless($request->user()->hasAnyRole(['ADMIN', 'OWNER', 'BUYER']), 403);
        $data = $request->validate([
            'store_id' => ['required', 'integer', 'exists:stores,id'], 'target_date' => ['required', 'date_format:Y-m-d'],
            'rule_version' => ['required', 'string', 'exists:demand_forecast_rules,version'], 'fallbacks' => ['sometimes', 'array'],
            'fallbacks.*.product_id' => ['required', 'integer', 'distinct', 'exists:products,id'], 'fallbacks.*.quantity' => ['required', 'numeric', 'min:0'],
            'fallbacks.*.reason' => ['required', 'string', 'max:500'],
        ]);
        $run = $this->service->run(Store::query()->findOrFail($data['store_id']), $data['target_date'], DemandForecastRule::query()->where('version', $data['rule_version'])->firstOrFail(), $data['fallbacks'] ?? [], $request->user());

        return response()->json(['data' => $run]);
    }

    public function show(Request $request, DemandForecastRun $forecast)
    {
        abort_unless($request->user()->hasAnyRole(['ADMIN', 'OWNER', 'BUYER', 'REVIEWER']), 403);

        return response()->json(['data' => $forecast->load('items')]);
    }
}
