<?php

namespace App\Services;

use App\Enums\PurchaseStatus;
use App\Enums\ReceiptStatus;
use App\Enums\StockMovementType;
use App\Models\PurchaseItem;
use App\Models\StockMovement;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ReorderSuggestionService
{
    public const DEFAULT_BUY_CYCLE_DAYS = 1;

    public const MIN_WEEKDAY_SAMPLE_COUNT = 3;

    /** @deprecated Ticket 015R replaces the fixed replenishment horizon with buy cycles. */
    public const DEFAULT_REPLENISHMENT_DAYS = 7;

    private const PRIORITY_ORDER = [
        'CRITICAL' => 0,
        'HIGH' => 1,
        'MEDIUM' => 2,
        'NONE' => 3,
    ];

    public function __construct(private readonly InventoryDashboardService $inventoryDashboard) {}

    public function getSummary(array $filters = []): array
    {
        $rows = collect($this->getSuggestions(array_merge($filters, ['limit' => 100000])));
        $ordered = $rows->where('needs_order', true);

        return [
            'ingredient_count' => $rows->count(),
            'needs_order_count' => $ordered->count(),
            'critical_count' => $rows->where('priority', 'CRITICAL')->count(),
            'high_count' => $rows->where('priority', 'HIGH')->count(),
            'medium_count' => $rows->where('priority', 'MEDIUM')->count(),
            'estimated_total_order_amount' => $this->sumKnownAmounts($ordered),
        ];
    }

    public function getSuggestions(array $filters = []): array
    {
        $stockRows = collect($this->inventoryDashboard->getIngredientStocks([
            'limit' => 100000,
            'sort' => 'name',
            'direction' => 'asc',
            'search' => $filters['search'] ?? null,
        ]))->where('active', true)->keyBy('ingredient_id');

        if ($stockRows->isEmpty()) {
            return [];
        }

        $ingredientIds = $stockRows->keys()->all();
        $purchaseItems = $this->purchaseItems($ingredientIds);
        $openByIngredient = $purchaseItems->groupBy('ingredient_id');
        $buyCycleDays = (int) ($filters['buy_cycle_days'] ?? self::DEFAULT_BUY_CYCLE_DAYS);
        $weekdayUsage = $this->weekdayUsage($ingredientIds, $buyCycleDays);

        $rows = $stockRows->map(function (array $stock) use ($openByIngredient, $weekdayUsage, $buyCycleDays): array {
            $items = $openByIngredient->get($stock['ingredient_id'], collect());
            $openQuantity = $this->calculateOpenPurchaseQuantity($items);
            $availableStock = $this->roundQuantity(bcadd($stock['current_stock'], $openQuantity, 6));
            $weekday = $weekdayUsage[$stock['ingredient_id']] ?? ['quantity' => '0.000', 'sample_count' => 0];
            $weekdayAverage = $this->calculateWeekdayAverageUsage($weekday['quantity'], $weekday['sample_count']);
            $averageDailyUsage = $this->calculateAverageDailyUsage($stock['usage_30_days']);
            $expectedDailyUsage = $this->calculateExpectedDailyUsage($weekdayAverage, $weekday['sample_count'], $averageDailyUsage);
            $expectedUsageUntilNextBuy = $this->calculateExpectedUsageUntilNextBuy($expectedDailyUsage, $buyCycleDays);
            $targetStock = $this->calculateTargetStock($stock['safety_stock'], $expectedUsageUntilNextBuy);
            $shortage = bcsub($targetStock, $availableStock, 6);
            $recommended = $this->calculateRecommendedQuantity($shortage);
            $priority = $this->calculatePriority($stock['current_stock'], $availableStock, $stock['safety_stock'], $targetStock);
            $latest = $items->sortByDesc(fn (PurchaseItem $item): array => [$item->purchase?->purchase_date?->toDateString() ?? '', $item->id])->first();
            $unitCost = $latest?->unit_price ?? $stock['moving_avg_cost'];

            return [
                'ingredient_id' => $stock['ingredient_id'],
                'ingredient_code' => $stock['ingredient_code'],
                'ingredient_name' => $stock['ingredient_name'],
                'unit' => $stock['unit'],
                'supplier' => $latest?->purchase?->supplier ? [
                    'id' => $latest->purchase->supplier->id,
                    'code' => $latest->purchase->supplier->supplier_code,
                    'name' => $latest->purchase->supplier->name,
                ] : null,
                'current_stock' => $stock['current_stock'],
                'safety_stock' => $stock['safety_stock'],
                'open_purchase_quantity' => $openQuantity,
                'available_stock' => $availableStock,
                'usage_7_days' => $stock['usage_7_days'],
                'usage_30_days' => $stock['usage_30_days'],
                'average_daily_usage' => $averageDailyUsage,
                'average_daily_usage_7' => $this->roundQuantity(bcdiv($stock['usage_7_days'], '7', 6)),
                'expected_daily_usage' => $expectedDailyUsage,
                'weekday_average_usage' => $weekdayAverage,
                'weekday_sample_count' => $weekday['sample_count'],
                'expected_usage_until_next_buy' => $expectedUsageUntilNextBuy,
                'buy_cycle_days' => $buyCycleDays,
                'expected_usage_basis' => $weekdayAverage !== null && $weekday['sample_count'] >= self::MIN_WEEKDAY_SAMPLE_COUNT ? 'WEEKDAY' : '30_DAY_AVERAGE',
                'target_stock' => $targetStock,
                'shortage_quantity' => $this->calculateRecommendedQuantity($shortage),
                'recommended_order_quantity' => $recommended,
                'estimated_unit_cost' => $unitCost,
                'estimated_order_amount' => $this->calculateEstimatedAmount($recommended, $unitCost),
                'priority' => $priority,
                'needs_order' => bccomp($recommended, '0.000', 3) === 1,
            ];
        });

        if (isset($filters['needs_order'])) {
            $rows = $rows->where('needs_order', filter_var($filters['needs_order'], FILTER_VALIDATE_BOOLEAN));
        }
        if (isset($filters['priority'])) {
            $rows = $rows->where('priority', $filters['priority']);
        }
        if (isset($filters['supplier_id'])) {
            $rows = $rows->filter(fn (array $row): bool => (int) ($row['supplier']['id'] ?? 0) === (int) $filters['supplier_id']);
        }

        $sort = $filters['sort'] ?? 'priority';
        $direction = $filters['direction'] ?? 'asc';
        $rows = $this->sort($rows, $sort, $direction);

        return $rows->take($filters['limit'] ?? 100)->values()->all();
    }

    public function calculateOpenPurchaseQuantity(Collection $items): string
    {
        $quantity = $items->reduce(fn (string $total, PurchaseItem $item): string => bcadd($total, bcsub(bcsub($item->ordered_quantity, $item->received_quantity, 3), (string) ($item->confirmed_inspection_loss_quantity ?? '0.000'), 3), 3), '0.000');

        return bccomp($quantity, '0.000', 3) < 0 ? '0.000' : $quantity;
    }

    public function calculateAverageDailyUsage(string $usage30Days): string
    {
        return $this->roundQuantity(bcdiv($usage30Days, '30', 6));
    }

    public function calculateWeekdayAverageUsage(string $usage, int $sampleCount): ?string
    {
        return $sampleCount >= self::MIN_WEEKDAY_SAMPLE_COUNT
            ? $this->roundQuantity(bcdiv($usage, (string) $sampleCount, 6))
            : null;
    }

    public function calculateExpectedDailyUsage(?string $weekdayAverage, int $sampleCount, string $fallback): string
    {
        return $weekdayAverage !== null && $sampleCount >= self::MIN_WEEKDAY_SAMPLE_COUNT ? $weekdayAverage : $fallback;
    }

    public function calculateExpectedUsageUntilNextBuy(string $expectedDailyUsage, ?int $buyCycleDays = null): string
    {
        return $this->roundQuantity(bcmul($expectedDailyUsage, (string) ($buyCycleDays ?? self::DEFAULT_BUY_CYCLE_DAYS), 6));
    }

    public function calculateTargetStock(string $safetyStock, string $expectedUsageUntilNextBuy): string
    {
        return $this->roundQuantity(bcadd($safetyStock, $expectedUsageUntilNextBuy, 6));
    }

    public function calculateRecommendedQuantity(string $shortage): string
    {
        return bccomp($shortage, '0.000', 3) > 0 ? $this->roundQuantity($shortage) : '0.000';
    }

    public function calculatePriority(string $currentStock, string $availableStock, string $safetyStock, string $targetStock): string
    {
        if (bccomp($currentStock, '0.000', 3) <= 0) {
            return 'CRITICAL';
        }
        if (bccomp($availableStock, $safetyStock, 3) < 0) {
            return 'HIGH';
        }
        if (bccomp($availableStock, $targetStock, 3) < 0) {
            return 'MEDIUM';
        }

        return 'NONE';
    }

    public function calculateEstimatedAmount(string $quantity, ?string $unitCost): ?string
    {
        return $unitCost === null ? null : bcadd(bcmul($quantity, $unitCost, 7), '0.005', 2);
    }

    private function purchaseItems(array $ingredientIds): Collection
    {
        return PurchaseItem::query()
            ->with('purchase.supplier')
            ->withSum(['receiptItems as confirmed_inspection_loss_quantity' => fn (Builder $query) => $query->whereHas('receipt', fn (Builder $receipt) => $receipt->where('status', ReceiptStatus::Confirmed))], 'inspection_loss_quantity')
            ->whereIn('ingredient_id', $ingredientIds)
            ->whereHas('purchase', fn (Builder $query) => $query->whereIn('status', [PurchaseStatus::Ordered, PurchaseStatus::Partial]))
            ->get();
    }

    private function weekdayUsage(array $ingredientIds, int $buyCycleDays): array
    {
        $today = CarbonImmutable::today('Asia/Tokyo');
        $dates = StockMovement::query()
            ->whereIn('ingredient_id', $ingredientIds)
            ->where('movement_type', StockMovementType::Sale)
            ->whereBetween('business_date', [$today->subDays(29)->toDateString(), $today->toDateString()])
            ->get(['ingredient_id', 'business_date', 'quantity']);
        $targetWeekday = $today->addDays($buyCycleDays)->dayOfWeekIso;

        return $dates->groupBy('ingredient_id')->map(function (Collection $rows) use ($targetWeekday): array {
            $sampleDates = [];
            $quantity = '0.000';
            foreach ($rows as $row) {
                if ($row->business_date->dayOfWeekIso !== $targetWeekday) {
                    continue;
                }
                $sampleDates[$row->business_date->toDateString()] = true;
                $quantity = bcadd($quantity, bcsub('0.000', $row->quantity, 3), 3);
            }

            return ['quantity' => $quantity, 'sample_count' => count($sampleDates)];
        })->all();
    }

    private function sumKnownAmounts(Collection $rows): string
    {
        return $rows->reduce(fn (string $total, array $row): string => $row['estimated_order_amount'] === null
            ? $total
            : bcadd($total, $row['estimated_order_amount'], 2), '0.00');
    }

    private function roundQuantity(string $value): string
    {
        return bcadd($value, '0.0005', 3);
    }

    private function sort(Collection $rows, string $sort, string $direction): Collection
    {
        $sorted = $rows->sort(function (array $left, array $right) use ($sort): int {
            if ($sort === 'name') {
                return strcmp($left['ingredient_name'], $right['ingredient_name']);
            }
            if ($sort === 'supplier') {
                return strcmp($left['supplier']['name'] ?? '', $right['supplier']['name'] ?? '');
            }
            if (in_array($sort, ['recommended_order_quantity', 'estimated_order_amount', 'available_stock'], true)) {
                return bccomp((string) ($left[$sort] ?? '0'), (string) ($right[$sort] ?? '0'), $sort === 'estimated_order_amount' ? 2 : 3);
            }

            return self::PRIORITY_ORDER[$left['priority']] <=> self::PRIORITY_ORDER[$right['priority']];
        });

        return $direction === 'desc' ? $sorted->reverse() : $sorted;
    }
}
