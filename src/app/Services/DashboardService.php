<?php

namespace App\Services;

use App\Enums\SaleStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class DashboardService
{
    public function getSummary(string $from, string $to): array
    {
        $current = $this->summaryFor($from, $to);
        [$previousFrom, $previousTo] = $this->getPreviousPeriod($from, $to);
        $previous = $this->summaryFor($previousFrom, $previousTo);

        return [
            'period' => ['from' => $from, 'to' => $to],
            'previous_period' => ['from' => $previousFrom, 'to' => $previousTo],
            'current' => $current,
            'previous' => $previous,
            'changes' => [
                'sales_amount_percent' => $this->calculateChangePercent($current['sales_amount'], $previous['sales_amount'], 2),
                'total_cost_percent' => $this->calculateChangePercent($current['total_cost'], $previous['total_cost'], 2),
                'gross_profit_percent' => $this->calculateChangePercent($current['gross_profit'], $previous['gross_profit'], 2),
                'quantity_percent' => $this->calculateChangePercent($current['quantity'], $previous['quantity'], 3),
                'sale_count_percent' => $this->calculateChangePercent((string) $current['sale_count'], (string) $previous['sale_count'], 0),
                'gross_margin_points' => $current['gross_margin_percent'] === null || $previous['gross_margin_percent'] === null
                    ? null
                    : bcsub($current['gross_margin_percent'], $previous['gross_margin_percent'], 2),
            ],
        ];
    }

    public function getDailyBreakdown(string $from, string $to): array
    {
        return $this->timeBreakdown($from, $to, 'day');
    }

    public function getMonthlyBreakdown(string $from, string $to): array
    {
        return $this->timeBreakdown($from, $to, 'month');
    }

    public function getProductBreakdown(string $from, string $to, string $sort = 'sales_amount', string $direction = 'desc', ?int $limit = null): array
    {
        $expressions = $this->aggregateExpressions();
        $sortExpression = match ($sort) {
            'total_cost' => $expressions['cost'],
            'gross_profit' => "({$expressions['sales']} - {$expressions['cost']})",
            'quantity' => $expressions['quantity'],
            'sale_count' => 'COUNT(DISTINCT sales.id)',
            default => $expressions['sales'],
        };
        $query = $this->baseQuery($from, $to)
            ->join('products', 'products.id', '=', 'sale_items.product_id')
            ->selectRaw("products.id AS product_id, products.name AS product_name, {$expressions['sales']} AS sales_amount, {$expressions['cost']} AS total_cost, {$expressions['quantity']} AS quantity, COUNT(DISTINCT sales.id) AS sale_count")
            ->groupBy('products.id', 'products.name')
            ->orderByRaw("{$sortExpression} {$direction}")
            ->orderBy('products.id');
        if ($limit !== null) {
            $query->limit($limit);
        }

        return $query->get()->map(fn ($row): array => $this->formatAggregate($row, ['product_id' => (int) $row->product_id, 'product_name' => $row->product_name]))->all();
    }

    public function getTopProducts(string $from, string $to, int $limit = 5): array
    {
        return [
            'by_sales' => $this->getProductBreakdown($from, $to, 'sales_amount', 'desc', $limit),
            'by_gross_profit' => $this->getProductBreakdown($from, $to, 'gross_profit', 'desc', $limit),
        ];
    }

    public function getPreviousPeriod(string $from, string $to): array
    {
        $start = CarbonImmutable::createFromFormat('Y-m-d', $from, 'Asia/Tokyo')->startOfDay();
        $end = CarbonImmutable::createFromFormat('Y-m-d', $to, 'Asia/Tokyo')->startOfDay();
        $days = $start->diffInDays($end) + 1;
        $previousTo = $start->subDay();

        return [$previousTo->subDays($days - 1)->toDateString(), $previousTo->toDateString()];
    }

    public function calculateChangePercent(string $current, string $previous, int $scale): ?string
    {
        if (bccomp($previous, '0', $scale) === 0) {
            return null;
        }
        $percent = bcdiv(bcmul(bcsub($current, $previous, $scale), '100', 4), $previous, 4);

        return $this->roundPercent($percent);
    }

    private function summaryFor(string $from, string $to): array
    {
        $expressions = $this->aggregateExpressions();
        $row = $this->baseQuery($from, $to)
            ->selectRaw("{$expressions['sales']} AS sales_amount, {$expressions['cost']} AS total_cost, {$expressions['quantity']} AS quantity, COUNT(DISTINCT sales.id) AS sale_count")
            ->first();

        return $this->formatAggregate($row);
    }

    private function timeBreakdown(string $from, string $to, string $group): array
    {
        $bucket = $this->dateBucketExpression($group);
        $label = $group === 'day' ? 'date' : 'month';
        $expressions = $this->aggregateExpressions();

        return $this->baseQuery($from, $to)
            ->selectRaw("{$bucket} AS period_key, {$expressions['sales']} AS sales_amount, {$expressions['cost']} AS total_cost, {$expressions['quantity']} AS quantity, COUNT(DISTINCT sales.id) AS sale_count")
            ->groupByRaw($bucket)
            ->orderByRaw($bucket)
            ->get()
            ->map(fn ($row): array => $this->formatAggregate($row, [$label => $row->period_key]))
            ->all();
    }

    private function baseQuery(string $from, string $to): Builder
    {
        [$start, $end] = $this->utcBounds($from, $to);
        $costs = DB::table('sale_item_costs')->selectRaw('sale_item_id, SUM(cost) AS total_cost')->groupBy('sale_item_id');

        return DB::table('sales')
            ->join('sale_items', 'sale_items.sale_id', '=', 'sales.id')
            ->leftJoinSub($costs, 'item_costs', fn ($join) => $join->on('item_costs.sale_item_id', '=', 'sale_items.id'))
            ->where('sales.status', SaleStatus::Confirmed->value)
            ->where('sales.sold_at', '>=', $start)
            ->where('sales.sold_at', '<', $end);
    }

    private function utcBounds(string $from, string $to): array
    {
        return [
            CarbonImmutable::createFromFormat('Y-m-d', $from, 'Asia/Tokyo')->startOfDay()->utc(),
            CarbonImmutable::createFromFormat('Y-m-d', $to, 'Asia/Tokyo')->addDay()->startOfDay()->utc(),
        ];
    }

    private function dateBucketExpression(string $group): string
    {
        if (DB::getDriverName() === 'sqlite') {
            return $group === 'day'
                ? "strftime('%Y-%m-%d', sales.sold_at, '+9 hours')"
                : "strftime('%Y-%m', sales.sold_at, '+9 hours')";
        }

        return $group === 'day'
            ? "to_char(timezone('Asia/Tokyo', sales.sold_at), 'YYYY-MM-DD')"
            : "to_char(timezone('Asia/Tokyo', sales.sold_at), 'YYYY-MM')";
    }

    private function aggregateExpressions(): array
    {
        return [
            'sales' => 'COALESCE(SUM(sale_items.amount), 0)',
            'cost' => 'COALESCE(SUM(COALESCE(item_costs.total_cost, 0)), 0)',
            'quantity' => 'COALESCE(SUM(sale_items.quantity), 0)',
        ];
    }

    private function formatAggregate(object $row, array $extra = []): array
    {
        $sales = bcadd((string) ($row->sales_amount ?? '0'), '0', 2);
        $cost = bcadd((string) ($row->total_cost ?? '0'), '0', 2);
        $grossProfit = bcsub($sales, $cost, 2);

        return [...$extra,
            'sales_amount' => $sales,
            'cost' => $cost,
            'total_cost' => $cost,
            'gross_profit' => $grossProfit,
            'gross_margin_percent' => $this->grossMargin($grossProfit, $sales),
            'quantity' => bcadd((string) ($row->quantity ?? '0'), '0', 3),
            'sale_count' => (int) ($row->sale_count ?? 0),
        ];
    }

    private function grossMargin(string $grossProfit, string $sales): ?string
    {
        if (bccomp($sales, '0.00', 2) === 0) {
            return null;
        }

        return $this->roundPercent(bcdiv(bcmul($grossProfit, '100', 4), $sales, 4));
    }

    private function roundPercent(string $percent): string
    {
        return bccomp($percent, '0', 4) < 0
            ? bcsub($percent, '0.005', 2)
            : bcadd($percent, '0.005', 2);
    }
}
