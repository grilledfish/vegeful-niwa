<?php

namespace App\Services;

use App\Enums\SaleStatus;
use App\Models\CustomerOrder;
use App\Models\DailyProductDemandAggregate;
use App\Models\DemandFactorCalendarEntry;
use App\Models\Product;
use App\Models\SaleItem;
use App\Models\Store;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DemandAggregateService
{
    /** @return array<string, int|string> */
    public function rebuild(Store $store, string $from, string $to): array
    {
        $start = CarbonImmutable::parse($from, 'Asia/Tokyo')->startOfDay();
        $end = CarbonImmutable::parse($to, 'Asia/Tokyo')->endOfDay();
        if ($start->diffInDays($end) > 366) {
            throw ValidationException::withMessages(['to' => '対象期間は367日以内で指定してください。']);
        }

        $factors = DemandFactorCalendarEntry::query()->where('store_id', $store->id)->where('record_type', 'ACTUAL')
            ->whereBetween('business_date', [$from, $to])->get()->keyBy(fn ($factor) => $factor->business_date->format('Y-m-d'));
        $products = Product::query()->where('active', true)->get(['id']);
        $quantities = $this->quantities($store, $start, $end);
        $now = now();
        $rows = [];
        foreach (CarbonPeriod::create($start, $end) as $date) {
            $businessDate = $date->format('Y-m-d');
            $factor = $factors->get($businessDate);
            foreach ($products as $product) {
                $quantity = $quantities[$businessDate][$product->id] ?? null;
                $known = $factor !== null || $quantity !== null;
                $rows[] = [
                    'store_id' => $store->id, 'product_id' => $product->id, 'business_date' => $businessDate,
                    'weekday' => $date->dayOfWeek, 'month' => $date->month,
                    'sold_quantity' => $quantity ?? ($known ? '0.000' : null),
                    'data_status' => $quantity !== null ? 'OBSERVED' : ($known ? 'ZERO' : 'MISSING'),
                    'season_code' => $factor?->season_code, 'weather_code' => $factor?->weather_code,
                    'temperature_band' => $this->temperatureBand($factor?->maximum_temperature_c),
                    'event_code' => $factor?->event_code, 'promotion_flag' => $factor?->promotion_flag,
                    'aggregated_at' => $now, 'range_start' => $from, 'range_end' => $to, 'created_at' => $now, 'updated_at' => $now,
                ];
            }
        }

        DB::transaction(function () use ($rows): void {
            foreach (array_chunk($rows, 500) as $chunk) {
                DailyProductDemandAggregate::query()->upsert($chunk, ['store_id', 'product_id', 'business_date'], ['weekday', 'month', 'sold_quantity', 'data_status', 'season_code', 'weather_code', 'temperature_band', 'event_code', 'promotion_flag', 'aggregated_at', 'range_start', 'range_end', 'updated_at']);
            }
        });

        return ['store_id' => $store->id, 'range_start' => $from, 'range_end' => $to, 'rows' => count($rows)];
    }

    /** @return array<string, array<int, string>> */
    private function quantities(Store $store, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $singleStore = Store::query()->where('active', true)->count() === 1;
        $orderSaleIds = CustomerOrder::query()->where('store_id', $store->id)->whereNotNull('sale_id')->pluck('sale_id');
        $items = SaleItem::query()->select(['sale_items.product_id', 'sale_items.quantity', 'sales.sold_at', 'sales.id as sale_id'])
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')->where('sales.status', SaleStatus::Confirmed->value)
            ->where('sales.sold_at', '>=', $start->utc())->where('sales.sold_at', '<', $end->addSecond()->utc())
            ->when(! $singleStore, fn ($query) => $query->whereIn('sales.id', $orderSaleIds))->get();
        $result = [];
        foreach ($items as $item) {
            $date = CarbonImmutable::parse($item->sold_at)->setTimezone('Asia/Tokyo')->format('Y-m-d');
            $current = $result[$date][$item->product_id] ?? '0.000';
            $result[$date][$item->product_id] = bcadd($current, (string) $item->quantity, 3);
        }

        return $result;
    }

    private function temperatureBand(mixed $maximum): ?string
    {
        if ($maximum === null) {
            return null;
        }
        $value = (float) $maximum;

        return $value < 10 ? 'COLD' : ($value < 25 ? 'MILD' : 'HOT');
    }
}
