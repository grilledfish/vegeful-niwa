<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\OrderRecommendationResource;
use App\Models\DemandForecastRule;
use App\Models\DemandForecastRun;
use App\Models\Phase03DailyJob;
use App\Models\Store;
use App\Services\ForecastOrderRecommendationService;
use App\Services\Phase03DailyJobService;
use Illuminate\Http\Request;

class ForecastOperationsController extends Controller
{
    public function recommendation(Request $request, DemandForecastRun $forecast, ForecastOrderRecommendationService $service)
    {
        abort_unless($request->user()->hasAnyRole(['ADMIN', 'OWNER', 'BUYER']), 403);
        $data = $request->validate([
            'business_date' => ['required', 'date_format:Y-m-d'], 'observed_at' => ['required', 'date'], 'weather_code' => ['required', 'string', 'max:30'], 'weather_note' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'], 'items.*.order_setting_id' => ['required', 'integer', 'distinct', 'exists:supplier_ingredient_order_settings,id'],
            'items.*.observed_stock_quantity' => ['required', 'numeric', 'min:0'], 'items.*.manual_daily_forecast_quantity' => ['sometimes', 'numeric', 'min:0'],
            'items.*.coverage_days' => ['sometimes', 'numeric', 'gt:0', 'max:30'], 'items.*.estimated_unit_price' => ['sometimes', 'numeric', 'min:0'],
        ]);

        return new OrderRecommendationResource($service->create($forecast, $data, $request->user()));
    }

    public function runDaily(Request $request, Phase03DailyJobService $service)
    {
        abort_unless($request->user()->hasAnyRole(['ADMIN', 'OWNER']), 403);
        $data = $request->validate(['store_id' => ['required', 'integer', 'exists:stores,id'], 'target_date' => ['required', 'date_format:Y-m-d'], 'rule_version' => ['required', 'exists:demand_forecast_rules,version']]);
        $job = $service->run(Store::query()->findOrFail($data['store_id']), $data['target_date'], DemandForecastRule::query()->where('version', $data['rule_version'])->firstOrFail(), $request->user());

        return response()->json(['data' => $job]);
    }

    public function jobs(Request $request)
    {
        abort_unless($request->user()->hasAnyRole(['ADMIN', 'OWNER', 'BUYER', 'REVIEWER']), 403);

        return response()->json(['data' => Phase03DailyJob::query()->latest('started_at')->limit(50)->get()]);
    }
}
