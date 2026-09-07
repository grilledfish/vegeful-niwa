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
            if ($ingredients->count() !== $ingredientIds->count()) {
                throw new ReceiptValidationException('入荷対象の原材料が存在しません。');
            }

            $costUpdates = [];
            foreach ($ingredientIds as $ingredientId) {
                $ingredient = $ingredients->get($ingredientId);
                $oldStock = $this->stockQuantity((int) $ingredientId);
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
                    StockMovement::query()->create(['ingredient_id' => $item->ingredient_id, 'movement_type' => StockMovementType::Purchase, 'quantity' => $item->quantity, 'unit_cost' => $item->unit_cost, 'reference_type' => 'RECEIPT_ITEM', 'reference_id' => $item->id, 'occurred_at' => $lockedReceipt->received_at, 'business_date' => $lockedReceipt->business_date, 'reason' => null, 'created_by' => $user->id, 'created_at' => now()]);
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

    private function stockQuantity(int $ingredientId): string
    {
        return StockMovement::query()->where('ingredient_id', $ingredientId)->get(['quantity'])->reduce(fn (string $sum, StockMovement $movement): string => bcadd($sum, $movement->quantity, 3), '0.000');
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
