<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DemandFactor;
use App\Models\DemandForecastItem;
use App\Models\DemandForecastRule;
use App\Models\DemandForecastRun;
use App\Services\PhaseThreeDemandService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PhaseThreeDemandController extends Controller
{
    private const MANAGERS = ['ADMIN', 'OWNER', 'BUYER'];

    public function __construct(private readonly PhaseThreeDemandService $service) {}

    public function factors(Request $request): JsonResponse
    {
        $this->viewable($request);

        return response()->json(['data' => DemandFactor::query()->when($request->store_id, fn ($q, $v) => $q->where('store_id', $v))->orderByDesc('business_date')->paginate(50)]);
    }

    public function saveFactor(Request $request): JsonResponse
    {
        $this->manageable($request);

        return response()->json($this->service->saveFactor($this->factorData($request), $request->user()), 201);
    }

    public function importFactors(Request $request): JsonResponse
    {
        $this->manageable($request);
        $request->validate(['rows' => ['required', 'array', 'min:1', 'max:500']]);
        $rows = collect($request->input('rows'))->map(fn ($row) => validator($row, $this->factorRules())->validate())->all();

        return response()->json($this->service->importFactors($rows, $request->user()));
    }

    public function aggregate(Request $request): JsonResponse
    {
        $this->manageable($request);
        $data = $request->validate(['from' => ['required', 'date'], 'to' => ['required', 'date', 'after_or_equal:from'], 'store_id' => ['nullable', 'integer', 'exists:stores,id']]);

        return response()->json($this->service->aggregate($data['from'], $data['to'], $data['store_id'] ?? null, $request->user()));
    }

    public function summary(Request $request): JsonResponse|StreamedResponse
    {
        $this->viewable($request);
        $filters = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'product_id' => ['nullable', 'integer', 'exists:products,id'], 'format' => ['nullable', 'in:json,csv']]);
        $rows = $this->service->demandSummary($filters);
        if (($filters['format'] ?? 'json') === 'csv') {
            return response()->streamDownload(function () use ($rows): void {
                $out = fopen('php://output', 'w');
                fputcsv($out, ['business_date', 'weekday', 'product_id', 'product_name', 'quantity', 'status']);
                foreach ($rows as $row) {
                    fputcsv($out, array_values(array_diff_key($row, ['factors' => true])));
                } fclose($out);
            }, 'daily-product-demand.csv', ['Content-Type' => 'text/csv']);
        }

        return response()->json(['data' => $rows]);
    }

    public function rules(Request $request): JsonResponse
    {
        $this->viewable($request);

        return response()->json(['data' => DemandForecastRule::query()->latest()->get()]);
    }

    public function saveRule(Request $request): JsonResponse
    {
        $this->manageable($request);
        $data = $request->validate(['version' => ['required', 'string', 'max:50', 'unique:demand_forecast_rules,version'], 'reference_weeks' => ['required', 'integer', 'between:1,52'], 'minimum_samples' => ['required', 'integer', 'between:1,52'], 'coefficients' => ['required', 'array'], 'coefficients.*' => ['numeric', 'between:0,10'], 'active' => ['required', 'boolean']]);

        return response()->json($this->service->saveRule($data, $request->user()), 201);
    }

    public function runs(Request $request): JsonResponse
    {
        $this->viewable($request);

        return response()->json(['data' => DemandForecastRun::query()->with('items.product')->latest()->paginate(30)]);
    }

    public function run(Request $request): JsonResponse
    {
        $this->manageable($request);
        $data = $request->validate(['store_id' => ['required', 'integer', 'exists:stores,id'], 'target_date' => ['required', 'date'], 'rule_id' => ['required', 'integer', 'exists:demand_forecast_rules,id'], 'fallbacks' => ['nullable', 'array'], 'fallbacks.*' => ['decimal:0,3', 'min:0']]);

        return response()->json($this->service->runForecast($data, $request->user()), 201);
    }

    public function showRun(Request $request, DemandForecastRun $run): JsonResponse
    {
        $this->viewable($request);

        return response()->json($run->load('items.product'));
    }

    public function ingredients(Request $request, DemandForecastRun $run): JsonResponse
    {
        $this->viewable($request);

        return response()->json(['data' => $this->service->ingredientDemand($run)]);
    }

    public function adjust(Request $request, DemandForecastItem $item): JsonResponse
    {
        $this->manageable($request);
        $data = $request->validate(['quantity' => ['required', 'decimal:0,3', 'min:0'], 'reason' => ['required', 'string', 'max:1000']]);

        return response()->json($this->service->adjust($item, $data['quantity'], $data['reason'], $request->user()));
    }

    public function evaluate(Request $request, DemandForecastRun $run): JsonResponse
    {
        $this->manageable($request);

        return response()->json(['data' => $this->service->evaluate($run, $request->user())], 201);
    }

    public function accuracy(Request $request): JsonResponse
    {
        $this->viewable($request);

        return response()->json($this->service->accuracy());
    }

    private function manageable(Request $request): void
    {
        abort_unless($request->user()->hasAnyRole(self::MANAGERS), 403);
    }

    private function viewable(Request $request): void
    {
        abort_unless($request->user()->hasAnyRole([...self::MANAGERS, 'INPUT', 'REVIEWER']), 403);
    }

    private function factorData(Request $request): array
    {
        return $request->validate($this->factorRules());
    }

    private function factorRules(): array
    {
        return ['store_id' => ['required', 'integer', 'exists:stores,id'], 'business_date' => ['required', 'date'], 'data_type' => ['required', 'in:FORECAST,ACTUAL'], 'weather_code' => ['nullable', 'string', 'max:30'], 'max_temperature' => ['nullable', 'decimal:0,2'], 'min_temperature' => ['nullable', 'decimal:0,2'], 'season_code' => ['nullable', 'string', 'max:20'], 'event_code' => ['nullable', 'string', 'max:40'], 'event_note' => ['nullable', 'string', 'max:1000'], 'promotion' => ['required', 'boolean'], 'source' => ['nullable', 'string', 'max:30']];
    }
}
