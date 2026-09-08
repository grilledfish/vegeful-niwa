<?php

namespace App\Services;

use App\Enums\InventoryDocumentStatus;
use App\Enums\PurchaseStatus;
use App\Enums\ReceiptStatus;
use App\Enums\SaleStatus;
use App\Models\InventoryCount;
use App\Models\Purchase;
use App\Models\Receipt;
use App\Models\Sale;
use App\Models\Waste;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

class DailyOperationsService
{
    public function __construct(
        private readonly DashboardService $dashboard,
        private readonly InventoryDashboardService $inventoryDashboard,
    ) {}

    public function summarize(string $businessDate): array
    {
        $sales = $this->dashboard->getSummary($businessDate, $businessDate)['current'];
        $inventory = $this->inventoryDashboard->getSummary();

        $unprocessed = [
            'purchase_count' => $this->draftCount(Purchase::query(), $businessDate, 'purchase_date'),
            'receipt_count' => $this->draftCount(Receipt::query(), $businessDate, 'business_date'),
            'sale_count' => $this->draftSaleCount($businessDate),
            'waste_count' => $this->draftCount(Waste::query(), $businessDate, 'business_date'),
            'inventory_count' => $this->draftCount(InventoryCount::query(), $businessDate, 'business_date'),
        ];
        $unprocessed['total_count'] = array_sum($unprocessed);

        return [
            'business_date' => $businessDate,
            'sales' => [
                'amount' => $sales['sales_amount'],
                'cost' => $sales['total_cost'],
                'gross_profit' => $sales['gross_profit'],
                'gross_margin_percent' => $sales['gross_margin_percent'],
                'sale_count' => $sales['sale_count'],
            ],
            'purchases' => [
                'ordered_amount' => $this->orderedAmount($businessDate),
                'received_amount' => $this->receivedAmount($businessDate),
                'receipt_count' => $this->confirmedReceiptCount($businessDate),
            ],
            'waste' => [
                'cost' => $this->wasteCost($businessDate),
            ],
            'inventory' => [
                'negative_count' => $inventory['negative_count'],
                'zero_count' => $inventory['out_of_stock_count'],
                'below_safety_stock_count' => $inventory['low_stock_count'],
            ],
            'unprocessed' => $unprocessed,
        ];
    }

    private function orderedAmount(string $businessDate): string
    {
        $amount = Purchase::query()
            ->whereDate('purchase_date', $businessDate)
            ->whereIn('status', [PurchaseStatus::Ordered->value, PurchaseStatus::Partial->value, PurchaseStatus::Received->value])
            ->sum('total_amount');

        return bcadd((string) $amount, '0', 2);
    }

    private function receivedAmount(string $businessDate): string
    {
        $amount = Receipt::query()
            ->where('status', ReceiptStatus::Confirmed->value)
            ->whereDate('business_date', $businessDate)
            ->join('receipt_items', 'receipt_items.receipt_id', '=', 'receipts.id')
            ->selectRaw('COALESCE(SUM(receipt_items.quantity * receipt_items.unit_cost), 0) AS amount')
            ->value('amount');

        return bcadd((string) $amount, '0', 2);
    }

    private function confirmedReceiptCount(string $businessDate): int
    {
        return Receipt::query()
            ->where('status', ReceiptStatus::Confirmed->value)
            ->whereDate('business_date', $businessDate)
            ->count();
    }

    private function wasteCost(string $businessDate): string
    {
        $cost = Waste::query()
            ->where('status', InventoryDocumentStatus::Confirmed->value)
            ->whereDate('business_date', $businessDate)
            ->sum('cost');

        return bcadd((string) $cost, '0', 2);
    }

    private function draftCount(Builder $query, string $businessDate, string $dateColumn): int
    {
        return $query
            ->where('status', $this->draftStatus($query->getModel()::class))
            ->whereDate($dateColumn, $businessDate)
            ->count();
    }

    private function draftSaleCount(string $businessDate): int
    {
        [$start, $end] = $this->utcBounds($businessDate);

        return Sale::query()
            ->where('status', SaleStatus::Draft->value)
            ->where('sold_at', '>=', $start)
            ->where('sold_at', '<', $end)
            ->count();
    }

    private function draftStatus(string $model): string
    {
        return match ($model) {
            Purchase::class => PurchaseStatus::Draft->value,
            default => InventoryDocumentStatus::Draft->value,
        };
    }

    private function utcBounds(string $businessDate): array
    {
        $start = CarbonImmutable::createFromFormat('Y-m-d', $businessDate, 'Asia/Tokyo')->startOfDay();

        return [$start->utc(), $start->addDay()->utc()];
    }
}
