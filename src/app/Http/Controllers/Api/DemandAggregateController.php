<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DailyProductDemandAggregate;
use App\Models\Store;
use App\Services\DemandAggregateService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DemandAggregateController extends Controller
{
    public function __construct(private readonly DemandAggregateService $service) {}

    public function rebuild(Request $request)
    {
        $this->authorizeUser($request);
        $data = $request->validate(['store_id' => ['required', 'integer', 'exists:stores,id'], 'from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from']]);

        return response()->json(['data' => $this->service->rebuild(Store::query()->findOrFail($data['store_id']), $data['from'], $data['to'])]);
    }

    public function index(Request $request)
    {
        $this->authorizeUser($request);
        $data = $request->validate([
            'store_id' => ['required', 'integer', 'exists:stores,id'], 'product_id' => ['sometimes', 'integer', 'exists:products,id'],
            'from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'group_by' => ['sometimes', Rule::in(['weekday', 'month', 'season_code', 'weather_code', 'temperature_band', 'event_code', 'promotion_flag'])],
        ]);
        $query = DailyProductDemandAggregate::query()->with('product:id,product_code,name')->where('store_id', $data['store_id'])->whereBetween('business_date', [$data['from'], $data['to']]);
        $query->when(isset($data['product_id']), fn ($builder) => $builder->where('product_id', $data['product_id']));
        $rows = $query->orderBy('business_date')->orderBy('product_id')->get();

        if (isset($data['group_by'])) {
            $groups = $rows->groupBy(fn ($row) => (string) ($row->{$data['group_by']} ?? 'UNSPECIFIED'))->map(function ($items, $key): array {
                $observed = $items->where('data_status', '!=', 'MISSING');
                $sum = $observed->reduce(fn (string $carry, $item): string => bcadd($carry, (string) $item->sold_quantity, 3), '0.000');

                return ['key' => $key, 'sample_count' => $observed->count(), 'missing_count' => $items->where('data_status', 'MISSING')->count(), 'total_quantity' => $sum, 'average_quantity' => $observed->count() ? bcdiv($sum, (string) $observed->count(), 3) : null];
            })->values();

            return response()->json(['data' => $groups, 'meta' => ['group_by' => $data['group_by'], 'row_count' => $rows->count()]]);
        }

        return response()->json(['data' => $rows, 'meta' => ['sample_count' => $rows->where('data_status', '!=', 'MISSING')->count(), 'missing_count' => $rows->where('data_status', 'MISSING')->count()]]);
    }

    public function csv(Request $request)
    {
        $response = $this->index($request);
        if (! method_exists($response, 'getData')) {
            return $response;
        }
        $payload = $response->getData(true);
        $lines = ['business_date,product_id,product_code,product_name,sold_quantity,data_status,weekday,month,season_code,weather_code,temperature_band,event_code,promotion_flag'];
        foreach ($payload['data'] as $row) {
            $values = [$row['business_date'], $row['product_id'], $row['product']['product_code'], $row['product']['name'], $row['sold_quantity'], $row['data_status'], $row['weekday'], $row['month'], $row['season_code'], $row['weather_code'], $row['temperature_band'], $row['event_code'], is_null($row['promotion_flag']) ? '' : (int) $row['promotion_flag']];
            $lines[] = implode(',', array_map(fn ($value): string => '"'.str_replace('"', '""', (string) $value).'"', $values));
        }

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="demand-aggregates.csv"']);
    }

    private function authorizeUser(Request $request): void
    {
        abort_unless($request->user()->hasAnyRole(['ADMIN', 'OWNER', 'BUYER', 'REVIEWER']), 403);
    }
}
