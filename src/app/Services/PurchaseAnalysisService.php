<?php

namespace App\Services;

use App\Enums\ReceiptStatus;
use App\Models\PurchaseItem;
use App\Models\Receipt;
use App\Models\ReceiptItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class PurchaseAnalysisService
{
    private const MONEY_SCALE = 2;

    private const QUANTITY_SCALE = 3;

    private const RATE_SCALE = 2;

    public function analyze(string $from, string $to): array
    {
        $ingredientRows = $this->ingredientRows($from, $to);
        $purchaseQuantities = $this->purchaseQuantities($from, $to);
        $ingredients = $ingredientRows->map(function (object $row) use ($purchaseQuantities): array {
            $key = (string) $row->ingredient_id;
            $purchaseQuantity = $purchaseQuantities->get($key, '0.000');
            $received = $this->decimal($row->received_quantity, self::QUANTITY_SCALE);
            $loss = $this->decimal($row->inspection_loss_quantity, self::QUANTITY_SCALE);

            return [
                'ingredient_id' => (int) $row->ingredient_id,
                'ingredient_code' => $row->ingredient_code,
                'ingredient_name' => $row->ingredient_name,
                'unit' => $row->unit,
                'purchase_quantity' => $this->decimal($purchaseQuantity, self::QUANTITY_SCALE),
                'received_quantity' => $received,
                'inspection_loss_quantity' => $loss,
                'inspection_loss_rate' => $this->percentage($loss, bcadd($received, $loss, self::QUANTITY_SCALE)),
                'receipt_count' => (int) $row->receipt_count,
                'purchase_amount' => $this->decimal($row->purchase_amount, self::MONEY_SCALE),
                'inspection_loss_estimated_amount' => $this->decimal($row->inspection_loss_estimated_amount, self::MONEY_SCALE),
            ];
        })->sort(fn (array $a, array $b): int => $this->compareMoney($b['inspection_loss_estimated_amount'], $a['inspection_loss_estimated_amount']) ?: ($a['ingredient_id'] <=> $b['ingredient_id']))->values();

        $summary = $this->summary($from, $to);
        $supplierRows = $this->supplierRows($from, $to)->map(fn (object $row): array => [
            'supplier_id' => (int) $row->supplier_id,
            'supplier_code' => $row->supplier_code,
            'supplier_name' => $row->supplier_name,
            'receipt_count' => (int) $row->receipt_count,
            'purchase_amount' => $this->decimal($row->purchase_amount, self::MONEY_SCALE),
            'inspection_loss_estimated_amount' => $this->decimal($row->inspection_loss_estimated_amount, self::MONEY_SCALE),
            'inspection_loss_amount_rate' => $this->percentage((string) $row->inspection_loss_estimated_amount, bcadd((string) $row->purchase_amount, (string) $row->inspection_loss_estimated_amount, 2)),
        ])->sort(fn (array $a, array $b): int => $this->compareMoney($b['inspection_loss_estimated_amount'], $a['inspection_loss_estimated_amount']) ?: ($a['supplier_id'] <=> $b['supplier_id']))->values();

        $reasons = $this->reasonRows($from, $to);
        $totalLoss = $summary['inspection_loss_estimated_amount'];
        $lossReasons = $reasons->map(fn (object $row): array => [
            'reason' => $row->reason,
            'reason_label' => $this->reasonLabel($row->reason),
            'count' => (int) $row->loss_count,
            'inspection_loss_estimated_amount' => $this->decimal($row->inspection_loss_estimated_amount, self::MONEY_SCALE),
            'composition_rate' => $this->percentage((string) $row->inspection_loss_estimated_amount, $totalLoss),
        ])->values()->all();

        return [
            'period' => ['from' => $from, 'to' => $to],
            'summary' => [
                'receipt_count' => $summary['receipt_count'],
                'purchase_amount' => $summary['purchase_amount'],
                'inspection_loss_estimated_amount' => $summary['inspection_loss_estimated_amount'],
                'inspection_loss_amount_rate' => $this->percentage($summary['inspection_loss_estimated_amount'], bcadd($summary['purchase_amount'], $summary['inspection_loss_estimated_amount'], 2)),
            ],
            'ingredients' => $ingredients->all(),
            'suppliers' => $supplierRows->all(),
            'loss_reasons' => $lossReasons,
            'top_ingredients' => $ingredients->take(10)->values()->all(),
            'top_suppliers' => $supplierRows->take(10)->values()->all(),
        ];
    }

    private function baseReceiptItemQuery(): Builder
    {
        return ReceiptItem::query()
            ->join('receipts', 'receipts.id', '=', 'receipt_items.receipt_id')
            ->where('receipts.status', ReceiptStatus::Confirmed->value);
    }

    private function dateFilter(Builder $query, string $from, string $to): Builder
    {
        return $query->whereDate('receipts.business_date', '>=', $from)->whereDate('receipts.business_date', '<=', $to);
    }

    private function summary(string $from, string $to): array
    {
        $row = $this->dateFilter($this->baseReceiptItemQuery(), $from, $to)
            ->selectRaw('SUM(receipt_items.quantity * receipt_items.unit_cost) AS purchase_amount')
            ->selectRaw('SUM(receipt_items.inspection_loss_quantity * receipt_items.unit_cost) AS inspection_loss_estimated_amount')
            ->first();

        return [
            'receipt_count' => (int) Receipt::query()->where('status', ReceiptStatus::Confirmed->value)->whereDate('business_date', '>=', $from)->whereDate('business_date', '<=', $to)->count(),
            'purchase_amount' => $this->decimal($row?->purchase_amount, self::MONEY_SCALE),
            'inspection_loss_estimated_amount' => $this->decimal($row?->inspection_loss_estimated_amount, self::MONEY_SCALE),
        ];
    }

    private function ingredientRows(string $from, string $to): Collection
    {
        return $this->dateFilter($this->baseReceiptItemQuery(), $from, $to)
            ->join('ingredients', 'ingredients.id', '=', 'receipt_items.ingredient_id')
            ->select('receipt_items.ingredient_id', 'ingredients.ingredient_code', 'ingredients.name AS ingredient_name', 'ingredients.base_unit AS unit')
            ->selectRaw('SUM(receipt_items.quantity) AS received_quantity')
            ->selectRaw('SUM(receipt_items.inspection_loss_quantity) AS inspection_loss_quantity')
            ->selectRaw('COUNT(DISTINCT receipt_items.receipt_id) AS receipt_count')
            ->selectRaw('SUM(receipt_items.quantity * receipt_items.unit_cost) AS purchase_amount')
            ->selectRaw('SUM(receipt_items.inspection_loss_quantity * receipt_items.unit_cost) AS inspection_loss_estimated_amount')
            ->groupBy('receipt_items.ingredient_id', 'ingredients.ingredient_code', 'ingredients.name', 'ingredients.base_unit')
            ->get();
    }

    private function purchaseQuantities(string $from, string $to): Collection
    {
        return PurchaseItem::query()
            ->join('ingredients', 'ingredients.id', '=', 'purchase_items.ingredient_id')
            ->whereHas('receiptItems.receipt', fn (Builder $query) => $query->where('status', ReceiptStatus::Confirmed->value)->whereDate('business_date', '>=', $from)->whereDate('business_date', '<=', $to))
            ->select('purchase_items.ingredient_id')
            ->selectRaw('SUM(purchase_items.ordered_quantity) AS purchase_quantity')
            ->groupBy('purchase_items.ingredient_id')
            ->pluck('purchase_quantity', 'purchase_items.ingredient_id');
    }

    private function supplierRows(string $from, string $to): Collection
    {
        return $this->dateFilter($this->baseReceiptItemQuery(), $from, $to)
            ->join('purchase_items', 'purchase_items.id', '=', 'receipt_items.purchase_item_id')
            ->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->join('suppliers', 'suppliers.id', '=', 'purchases.supplier_id')
            ->select('purchases.supplier_id', 'suppliers.supplier_code', 'suppliers.name AS supplier_name')
            ->selectRaw('COUNT(DISTINCT receipts.id) AS receipt_count')
            ->selectRaw('SUM(receipt_items.quantity * receipt_items.unit_cost) AS purchase_amount')
            ->selectRaw('SUM(receipt_items.inspection_loss_quantity * receipt_items.unit_cost) AS inspection_loss_estimated_amount')
            ->groupBy('purchases.supplier_id', 'suppliers.supplier_code', 'suppliers.name')
            ->get();
    }

    private function reasonRows(string $from, string $to): Collection
    {
        return $this->dateFilter($this->baseReceiptItemQuery(), $from, $to)
            ->whereNotNull('receipt_items.inspection_loss_reason')
            ->where('receipt_items.inspection_loss_quantity', '>', 0)
            ->select('receipt_items.inspection_loss_reason AS reason')
            ->selectRaw('COUNT(*) AS loss_count')
            ->selectRaw('SUM(receipt_items.inspection_loss_quantity * receipt_items.unit_cost) AS inspection_loss_estimated_amount')
            ->groupBy('receipt_items.inspection_loss_reason')
            ->get();
    }

    private function decimal(mixed $value, int $scale): string
    {
        return bcadd((string) ($value ?? '0'), '0', $scale);
    }

    private function percentage(string $numerator, string $denominator): string
    {
        if (bccomp($denominator, '0', 6) === 0) {
            return '0.00';
        }

        return bcadd(bcmul(bcdiv($numerator, $denominator, 8), '100', 8), '0.005', self::RATE_SCALE);
    }

    private function compareMoney(string $left, string $right): int
    {
        return bccomp($left, $right, self::MONEY_SCALE);
    }

    private function reasonLabel(?string $reason): string
    {
        return match ($reason) {
            'DAMAGE' => '破損', 'SPOILAGE' => '傷み', 'WEIGHT_DIFFERENCE' => '重量差',
            'QUANTITY_DIFFERENCE' => '数量差', 'OTHER' => 'その他', default => '不明',
        };
    }
}
