<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Enums\PurchaseStatus;
use App\Enums\ReceiptStatus;
use App\Enums\StockMovementType;
use App\Exceptions\ReceiptStateException;
use App\Exceptions\ReceiptValidationException;
use App\Models\Ingredient;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Receipt;
use App\Models\ReceiptItem;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ReceiptService
{
    public function create(array $data, User $user): Receipt
    {
        return DB::transaction(function () use ($data, $user): Receipt {
            $receipt = Receipt::query()->create([...Arr::only($data, ['purchase_id', 'received_at', 'business_date', 'remarks']), 'receipt_no' => $this->nextNumber(), 'status' => ReceiptStatus::Draft, 'received_by' => $user->id]);
            $this->replaceItems($receipt, $data['items']);
            app(AuditLogService::class)->record(AuditAction::Create, 'RECEIPT', $receipt->id, [], $this->auditValues($receipt), [], $user);

            return $receipt->load($this->relations());
        });
    }

    public function update(Receipt $receipt, array $data): Receipt
    {
        return DB::transaction(function () use ($receipt, $data): Receipt {
            $locked = Receipt::query()->lockForUpdate()->findOrFail($receipt->id);
            $before = $this->auditValues($locked);
            if ($locked->status !== ReceiptStatus::Draft) {
                throw new ReceiptStateException('下書き状態の入荷のみ更新できます。');
            }
            $locked->update(Arr::only($data, ['purchase_id', 'received_at', 'business_date', 'remarks']));
            $locked->items()->delete();
            $this->replaceItems($locked, $data['items']);
            app(AuditLogService::class)->record(AuditAction::Update, 'RECEIPT', $locked->id, $before, $this->auditValues($locked));

            return $locked->load($this->relations());
        });
    }

    public function confirm(Receipt $receipt, User $user): Receipt
    {
        return DB::transaction(function () use ($receipt, $user): Receipt {
            $lockedReceipt = Receipt::query()->lockForUpdate()->findOrFail($receipt->id);
            $before = $this->auditValues($lockedReceipt);
            if ($lockedReceipt->status !== ReceiptStatus::Draft) {
                throw new ReceiptStateException('下書き状態の入荷のみ確定できます。');
            }
            $purchase = Purchase::query()->lockForUpdate()->findOrFail($lockedReceipt->purchase_id);
            if (! in_array($purchase->status, [PurchaseStatus::Ordered, PurchaseStatus::Partial], true)) {
                throw new ReceiptStateException('発注済みまたは一部入荷状態の発注のみ入荷できます。');
            }

            /** @var Collection<int, PurchaseItem> $purchaseItems */
            $purchaseItems = PurchaseItem::query()->where('purchase_id', $purchase->id)->with(['receiptItems' => fn ($query) => $query->whereHas('receipt', fn ($receipt) => $receipt->where('status', ReceiptStatus::Confirmed))])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $receiptItems = $lockedReceipt->items()->orderBy('id')->get();
            if ($receiptItems->isEmpty()) {
                throw new ReceiptValidationException('入荷確定には1件以上の明細が必要です。');
            }
            foreach ($receiptItems as $item) {
                $purchaseItem = $purchaseItems->get($item->purchase_item_id);
                if (! $purchaseItem || $purchaseItem->ingredient_id !== $item->ingredient_id) {
                    throw new ReceiptValidationException('入荷明細と発注明細の対応が不正です。');
                }
                $accounted = bcadd($purchaseItem->received_quantity, $this->lossQuantity($purchaseItem->receiptItems), 3);
                $remaining = bcsub($purchaseItem->ordered_quantity, $accounted, 3);
                $currentAccounted = bcadd($item->quantity, $item->inspection_loss_quantity, 3);
                if (bccomp($currentAccounted, $remaining, 3) === 1) {
                    throw new ReceiptValidationException('今回入荷数量が発注残数量を超えています。');
                }
            }

            $ingredientIds = $receiptItems->pluck('ingredient_id')->unique()->sort()->values();
            $ingredients = Ingredient::query()->whereIn('id', $ingredientIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $stockQuantities = $this->stockQuantities($ingredientIds);
            if ($ingredients->count() !== $ingredientIds->count()) {
                throw new ReceiptValidationException('入荷対象の原材料が存在しません。');
            }

            $costUpdates = [];
            foreach ($ingredientIds as $ingredientId) {
                $ingredient = $ingredients->get($ingredientId);
                $oldStock = $stockQuantities->get((int) $ingredientId, '0.000');
                $group = $receiptItems->where('ingredient_id', $ingredientId);
                $incomingQuantity = $group->reduce(fn (string $sum, $item): string => bcadd($sum, $item->quantity, 3), '0.000');
                if (bccomp($incomingQuantity, '0.000', 3) === 1) {
                    $incomingValue = $group->reduce(fn (string $sum, $item): string => bcadd($sum, bcmul($item->quantity, $item->unit_cost, 7), 7), '0.0000000');
                    $costUpdates[$ingredientId] = $this->movingAverage($oldStock, $ingredient->moving_avg_cost, $incomingQuantity, $incomingValue);
                }
            }

            $lockedReceipt->update(['status' => ReceiptStatus::Confirmed, 'confirmed_by' => $user->id, 'confirmed_at' => now()]);
            foreach ($receiptItems as $item) {
                if (bccomp($item->quantity, '0.000', 3) === 1) {
                    StockMovement::query()->create(['ingredient_id' => $item->ingredient_id, 'movement_type' => StockMovementType::Purchase, 'quantity' => $item->quantity, 'unit_cost' => $item->unit_cost, 'previous_unit_cost' => $ingredients->get($item->ingredient_id)->moving_avg_cost, 'resulting_unit_cost' => $costUpdates[$item->ingredient_id] ?? $ingredients->get($item->ingredient_id)->moving_avg_cost, 'reference_type' => 'RECEIPT_ITEM', 'reference_id' => $item->id, 'occurred_at' => $lockedReceipt->received_at, 'business_date' => $lockedReceipt->business_date, 'reason' => null, 'created_by' => $user->id, 'created_at' => now()]);
                }
                $purchaseItem = $purchaseItems->get($item->purchase_item_id);
                if (bccomp($item->quantity, '0.000', 3) === 1) {
                    $purchaseItem->update(['received_quantity' => bcadd($purchaseItem->received_quantity, $item->quantity, 3)]);
                }
            }
            foreach ($costUpdates as $ingredientId => $movingAverageCost) {
                $ingredients->get($ingredientId)->update(['moving_avg_cost' => $movingAverageCost]);
            }

            $purchaseItems->each->refresh();
            $allReceived = $purchaseItems->every(fn (PurchaseItem $item): bool => bccomp(bcadd($item->received_quantity, $this->lossQuantity($item->receiptItems), 3), $item->ordered_quantity, 3) >= 0);
            $anyReceived = $purchaseItems->contains(fn (PurchaseItem $item): bool => bccomp(bcadd($item->received_quantity, $this->lossQuantity($item->receiptItems), 3), '0.000', 3) === 1);
            $purchase->update(['status' => $allReceived ? PurchaseStatus::Received : ($anyReceived ? PurchaseStatus::Partial : PurchaseStatus::Ordered)]);
            app(AuditLogService::class)->record(AuditAction::Confirm, 'RECEIPT', $lockedReceipt->id, $before, $this->auditValues($lockedReceipt), [], $user);

            return $lockedReceipt->load($this->relations());
        });
    }

    public function cancel(Receipt $receipt, User $user, ?string $reason): Receipt
    {
        return DB::transaction(function () use ($receipt, $user, $reason): Receipt {
            $locked = Receipt::query()->lockForUpdate()->findOrFail($receipt->id);
            $before = $this->auditValues($locked);
            if ($locked->status !== ReceiptStatus::Draft) {
                throw new ReceiptStateException('確定済み入荷の取消は未実装です。下書きのみ取消できます。');
            }
            $locked->update(['status' => ReceiptStatus::Cancelled, 'cancelled_by' => $user->id, 'cancelled_at' => now(), 'cancellation_reason' => $reason]);
            app(AuditLogService::class)->record(AuditAction::Cancel, 'RECEIPT', $locked->id, $before, $this->auditValues($locked), ['reason' => $reason], $user);

            return $locked->load($this->relations());
        });
    }

    public function reverse(Receipt $receipt, User $user, string $reason): Receipt
    {
        return DB::transaction(function () use ($receipt, $user, $reason): Receipt {
            $locked = Receipt::query()->lockForUpdate()->findOrFail($receipt->id);
            if ($locked->status !== ReceiptStatus::Confirmed) {
                throw new ReceiptStateException('確定済み入荷のみ取消できます。');
            }
            $purchase = Purchase::query()->lockForUpdate()->findOrFail($locked->purchase_id);
            $items = $locked->items()->orderBy('id')->lockForUpdate()->get();
            $purchaseItems = PurchaseItem::query()->where('purchase_id', $purchase->id)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $movements = StockMovement::query()->where('movement_type', StockMovementType::Purchase)->where('reference_type', 'RECEIPT_ITEM')->whereIn('reference_id', $items->pluck('id'))->orderBy('id')->lockForUpdate()->get()->keyBy('reference_id');
            $ingredientIds = $items->pluck('ingredient_id')->unique()->sort()->values();
            $ingredients = Ingredient::query()->whereIn('id', $ingredientIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $stockQuantities = $this->stockQuantities($ingredientIds);
            foreach ($items as $item) {
                if (bccomp($item->quantity, '0.000', 3) === 1 && ! $movements->has($item->id)) {
                    throw new ReceiptStateException('入荷元の在庫移動を確認できないため取消できません。');
                }
            }
            $originalIds = $movements->keys()->map(fn ($id) => (int) $id)->all();
            foreach ($ingredientIds as $ingredientId) {
                $original = $movements->filter(fn ($movement) => (int) $movement->ingredient_id === (int) $ingredientId);
                $latest = $original->sortBy(fn ($movement) => ($movement->occurred_at?->timestamp ?? 0).'-'.$movement->id)->last();
                if ($latest && StockMovement::query()->where('ingredient_id', $ingredientId)->whereNotIn('id', $originalIds)->where(function ($query) use ($latest): void {
                    $query->where('occurred_at', '>', $latest->occurred_at)->orWhere(function ($query) use ($latest): void {
                        $query->where('occurred_at', $latest->occurred_at)->where('id', '>', $latest->id);
                    });
                })->exists()) {
                    throw new ReceiptStateException('後続の在庫移動が存在するため入荷を取消できません。');
                }
                $stock = $stockQuantities->get((int) $ingredientId, '0.000');
                $quantity = $original->reduce(fn (string $sum, $movement): string => bcadd($sum, $movement->quantity, 3), '0.000');
                if (bccomp($stock, $quantity, 3) < 0) {
                    throw new ReceiptStateException('取消すると在庫が不足するため処理できません。');
                }
                foreach ($original as $movement) {
                    if ($movement->previous_unit_cost === null) {
                        throw new ReceiptStateException('入荷前原価を復元できないため取消できません。');
                    }
                }
            }
            $reversalIds = [];
            foreach ($movements as $movement) {
                $reversal = StockMovement::query()->create(['ingredient_id' => $movement->ingredient_id, 'movement_type' => StockMovementType::PurchaseReversal, 'quantity' => bcsub('0.000', $movement->quantity, 3), 'unit_cost' => $movement->unit_cost, 'reference_type' => 'RECEIPT_REVERSAL', 'reference_id' => $locked->id, 'reversal_of_stock_movement_id' => $movement->id, 'occurred_at' => now(), 'business_date' => $locked->business_date, 'reason' => $reason, 'created_by' => $user->id, 'created_at' => now()]);
                $reversalIds[] = $reversal->id;
                $item = $items->firstWhere('id', $movement->reference_id);
                $purchaseItem = $purchaseItems->get($item->purchase_item_id);
                $purchaseItem->update(['received_quantity' => bcsub($purchaseItem->received_quantity, $item->quantity, 3)]);
            }
            foreach ($ingredientIds as $ingredientId) {
                $previous = $movements->filter(fn ($movement) => (int) $movement->ingredient_id === (int) $ingredientId)->sortBy('id')->first();
                if ($previous) {
                    $ingredients->get($ingredientId)->update(['moving_avg_cost' => $previous->previous_unit_cost]);
                }
            }
            $before = $this->auditValues($locked);
            $locked->update(['status' => ReceiptStatus::Cancelled, 'cancelled_by' => $user->id, 'cancelled_at' => now(), 'cancellation_reason' => $reason]);
            $purchaseItems->each->refresh();
            $confirmedLosses = ReceiptItem::query()->whereIn('purchase_item_id', $purchaseItems->keys())->whereHas('receipt', fn ($query) => $query->where('status', ReceiptStatus::Confirmed))->get()->groupBy('purchase_item_id');
            $accounted = fn (PurchaseItem $item): string => bcadd($item->received_quantity, $this->lossQuantity($confirmedLosses->get($item->id, collect())), 3);
            $all = $purchaseItems->every(fn (PurchaseItem $item): bool => bccomp($accounted($item), $item->ordered_quantity, 3) >= 0);
            $any = $purchaseItems->contains(fn (PurchaseItem $item): bool => bccomp($accounted($item), '0.000', 3) > 0);
            $purchase->update(['status' => $all ? PurchaseStatus::Received : ($any ? PurchaseStatus::Partial : PurchaseStatus::Ordered)]);
            app(AuditLogService::class)->record(AuditAction::Reverse, 'RECEIPT', $locked->id, $before, $this->auditValues($locked), ['reason' => $reason, 'original_stock_movement_ids' => $originalIds, 'reversal_stock_movement_ids' => $reversalIds], $user);

            return $locked->load($this->relations());
        });
    }

    private function replaceItems(Receipt $receipt, array $items): void
    {
        $purchaseItems = PurchaseItem::query()->where('purchase_id', $receipt->purchase_id)->with('ingredient')->get()->keyBy('id');
        foreach ($items as $item) {
            $purchaseItem = $purchaseItems->get($item['purchase_item_id']);
            if (! $purchaseItem) {
                throw new ReceiptValidationException('入荷明細と発注明細の対応が不正です。');
            }
            $receipt->items()->create(['purchase_item_id' => $purchaseItem->id, 'ingredient_id' => $purchaseItem->ingredient_id, 'quantity' => $item['quantity'], 'unit' => $purchaseItem->ingredient->base_unit, 'unit_cost' => $item['unit_price'], 'inspection_loss_quantity' => $item['inspection_loss_quantity'] ?? '0.000', 'inspection_loss_reason' => $item['inspection_loss_reason'] ?? null, 'inspection_loss_note' => $item['inspection_loss_note'] ?? null]);
        }
    }

    private function lossQuantity(Collection $items): string
    {
        return $items->reduce(fn (string $sum, $item): string => bcadd($sum, $item->inspection_loss_quantity, 3), '0.000');
    }

    private function movingAverage(string $oldStock, string $oldCost, string $incomingQuantity, string $incomingValue): string
    {
        if (bccomp($oldStock, '0.000', 3) === 1) {
            $newStock = bcadd($oldStock, $incomingQuantity, 3);
            if (bccomp($newStock, '0.000', 3) === 1) {
                return $this->round4(bcdiv(bcadd(bcmul($oldStock, $oldCost, 7), $incomingValue, 7), $newStock, 5));
            }
        }

        return $this->round4(bcdiv($incomingValue, $incomingQuantity, 5));
    }

    private function round4(string $value): string
    {
        return bcadd($value, '0.00005', 4);
    }

    private function stockQuantities(Collection $ingredientIds): Collection
    {
        if ($ingredientIds->isEmpty()) {
            return collect();
        }

        return StockMovement::query()
            ->whereIn('ingredient_id', $ingredientIds)
            ->select('ingredient_id')
            ->selectRaw('COALESCE(SUM(quantity), 0) AS total_quantity')
            ->groupBy('ingredient_id')
            ->pluck('total_quantity', 'ingredient_id')
            ->map(fn (mixed $quantity): string => bcadd((string) $quantity, '0.000', 3));
    }

    private function nextNumber(): string
    {
        return 'RC-'.now()->format('Ymd').'-'.strtoupper(bin2hex(random_bytes(4)));
    }

    private function relations(): array
    {
        return ['purchase.supplier', 'items.purchaseItem', 'items.ingredient', 'receivedBy', 'confirmedBy', 'cancelledBy'];
    }

    private function auditValues(Receipt $receipt): array
    {
        return ['purchase_id' => $receipt->purchase_id, 'status' => $receipt->status?->value, 'business_date' => $receipt->business_date?->format('Y-m-d'), 'items' => $receipt->items()->get(['purchase_item_id', 'ingredient_id', 'quantity', 'unit_cost', 'inspection_loss_quantity', 'inspection_loss_reason', 'inspection_loss_note'])->map(fn ($item) => $item->only(['purchase_item_id', 'ingredient_id', 'quantity', 'unit_cost', 'inspection_loss_quantity', 'inspection_loss_reason', 'inspection_loss_note']))->all()];
    }
}
