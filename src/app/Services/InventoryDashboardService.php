<?php

namespace App\Services;

use App\Enums\StockMovementType;
use App\Models\Ingredient;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class InventoryDashboardService
{
    private const STATUS_ORDER = [
        'NEGATIVE' => 0,
        'OUT_OF_STOCK' => 1,
        'LOW_STOCK' => 2,
        'OK' => 3,
    ];

    public function getSummary(): array
    {
        $rows = $this->stockRows()->map(fn (Ingredient $ingredient): array => $this->formatIngredient($ingredient));

        return [
            'ingredient_count' => $rows->count(),
            'total_inventory_value' => $this->sum($rows, 'inventory_value', 2),
            'negative_inventory_value' => $this->sum($rows->where('stock_status', 'NEGATIVE'), 'inventory_value', 2),
            'negative_count' => $rows->where('stock_status', 'NEGATIVE')->count(),
            'out_of_stock_count' => $rows->where('stock_status', 'OUT_OF_STOCK')->count(),
            'low_stock_count' => $rows->where('stock_status', 'LOW_STOCK')->count(),
            'ok_count' => $rows->where('stock_status', 'OK')->count(),
            'usage_7_days' => $this->sum($rows, 'usage_7_days', 3),
            'usage_30_days' => $this->sum($rows, 'usage_30_days', 3),
        ];
    }

    public function getIngredientStocks(array $filters = []): array
    {
        $rows = $this->stockRows($filters['search'] ?? null)
            ->map(fn (Ingredient $ingredient): array => $this->formatIngredient($ingredient));

        if (isset($filters['status'])) {
            $rows = $rows->where('stock_status', $filters['status']);
        }

        return $this->sort($rows, $filters['sort'] ?? 'status', $filters['direction'] ?? 'asc')
            ->take($filters['limit'] ?? 100)
            ->values()
            ->all();
    }

    public function getLowStockIngredients(array $filters = []): array
    {
        $rows = $this->stockRows($filters['search'] ?? null)
            ->map(fn (Ingredient $ingredient): array => $this->formatIngredient($ingredient))
            ->whereIn('stock_status', ['NEGATIVE', 'OUT_OF_STOCK', 'LOW_STOCK']);

        return $this->sort($rows, $filters['sort'] ?? 'status', $filters['direction'] ?? 'asc')
            ->take($filters['limit'] ?? 100)
            ->values()
            ->all();
    }

    public function calculateStockStatus(string $currentStock, string $safetyStock): string
    {
        if (bccomp($currentStock, '0.000', 3) < 0) {
            return 'NEGATIVE';
        }
        if (bccomp($currentStock, '0.000', 3) === 0) {
            return 'OUT_OF_STOCK';
        }

        return bccomp($currentStock, $safetyStock, 3) < 0 ? 'LOW_STOCK' : 'OK';
    }

    public function calculateInventoryValue(string $currentStock, string $movingAverageCost): string
    {
        $value = bcmul($currentStock, $movingAverageCost, 7);

        return bccomp($value, '0', 7) < 0
            ? bcsub($value, '0.005', 2)
            : bcadd($value, '0.005', 2);
    }

    private function stockRows(?string $search = null): Collection
    {
        $today = CarbonImmutable::today('Asia/Tokyo');
        $sevenDaysAgo = $today->subDays(6)->toDateString();
        $thirtyDaysAgo = $today->subDays(29)->toDateString();
        $tomorrow = $today->addDay()->toDateString();

        return Ingredient::query()
            ->when($search, fn (Builder $query, string $search) => $query->whereLike('name', '%'.$search.'%')->orWhereLike('ingredient_code', '%'.$search.'%'))
            ->withSum('stockMovements as current_stock', 'quantity')
            ->withSum(['stockMovements as usage_7_days_total' => fn (Builder $query) => $query
                ->where('movement_type', StockMovementType::Sale)
                ->where('business_date', '>=', $sevenDaysAgo)
                ->where('business_date', '<', $tomorrow)], 'quantity')
            ->withSum(['stockMovements as usage_30_days_total' => fn (Builder $query) => $query
                ->where('movement_type', StockMovementType::Sale)
                ->where('business_date', '>=', $thirtyDaysAgo)
                ->where('business_date', '<', $tomorrow)], 'quantity')
            ->withSum(['stockMovements as waste_30_days_total' => fn (Builder $query) => $query
                ->where('movement_type', StockMovementType::Waste)
                ->where('business_date', '>=', $thirtyDaysAgo)
                ->where('business_date', '<', $tomorrow)], 'quantity')
            ->get();
    }

    private function formatIngredient(Ingredient $ingredient): array
    {
        $currentStock = bcadd((string) ($ingredient->current_stock ?? '0'), '0', 3);
        $safetyStock = bcadd($ingredient->safety_stock, '0', 3);

        return [
            'ingredient_id' => $ingredient->id,
            'ingredient_code' => $ingredient->ingredient_code,
            'ingredient_name' => $ingredient->name,
            'unit' => $ingredient->base_unit,
            'current_stock' => $currentStock,
            'safety_stock' => $safetyStock,
            'moving_avg_cost' => bcadd($ingredient->moving_avg_cost, '0', 4),
            'inventory_value' => $this->calculateInventoryValue($currentStock, $ingredient->moving_avg_cost),
            'stock_status' => $this->calculateStockStatus($currentStock, $safetyStock),
            'usage_7_days' => $this->positiveUsage($ingredient->usage_7_days_total),
            'usage_30_days' => $this->positiveUsage($ingredient->usage_30_days_total),
            'waste_30_days' => $this->positiveUsage($ingredient->waste_30_days_total),
            'active' => $ingredient->active,
        ];
    }

    private function positiveUsage(mixed $sum): string
    {
        return bcsub('0.000', (string) ($sum ?? '0'), 3);
    }

    private function sum(Collection $rows, string $key, int $scale): string
    {
        return $rows->reduce(fn (string $total, array $row): string => bcadd($total, $row[$key], $scale), '0.'.str_repeat('0', $scale));
    }

    private function sort(Collection $rows, string $sort, string $direction): Collection
    {
        $sorted = $rows->sort(function (array $left, array $right) use ($sort): int {
            return match ($sort) {
                'name' => strcmp($left['ingredient_name'], $right['ingredient_name']),
                'current_stock', 'inventory_value', 'usage_7_days', 'usage_30_days' => bccomp($left[$sort], $right[$sort], $sort === 'inventory_value' ? 2 : 3),
                default => self::STATUS_ORDER[$left['stock_status']] <=> self::STATUS_ORDER[$right['stock_status']],
            };
        });

        return $direction === 'desc' ? $sorted->reverse() : $sorted;
    }
}
