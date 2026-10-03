<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Enums\PurchaseStatus;
use App\Enums\PurchaseSourceType;
use App\Exceptions\PurchaseStateException;
use App\Models\Purchase;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class PurchaseService
{
    public function create(array $data, User $user): Purchase
    {
        return DB::transaction(function () use ($data, $user): Purchase {
            $purchase = Purchase::query()->create([
                ...Arr::only($data, ['supplier_id', 'purchase_date', 'expected_date', 'remarks']),
                'purchase_no' => $this->nextNumber(), 'status' => PurchaseStatus::Draft, 'source_type' => PurchaseSourceType::FaxOrder,
                'total_amount' => $this->total($data['items']), 'created_by' => $user->id,
            ]);
            $this->replaceItems($purchase, $data['items']);
            app(AuditLogService::class)->record(AuditAction::Create, 'PURCHASE', $purchase->id, [], $this->auditValues($purchase));

            return $purchase->load($this->relations());
        });
    }

    public function update(Purchase $purchase, array $data): Purchase
    {
        return DB::transaction(function () use ($purchase, $data): Purchase {
            $locked = Purchase::query()->lockForUpdate()->findOrFail($purchase->id);
            $before = $this->auditValues($locked);
            if ($locked->status !== PurchaseStatus::Draft) {
                throw new PurchaseStateException('下書き状態の発注のみ更新できます。');
            }
            $locked->update([...Arr::only($data, ['supplier_id', 'purchase_date', 'expected_date', 'remarks']), 'total_amount' => $this->total($data['items'])]);
            $locked->items()->delete();
            $this->replaceItems($locked, $data['items']);
            app(AuditLogService::class)->record(AuditAction::Update, 'PURCHASE', $locked->id, $before, $this->auditValues($locked));

            return $locked->load($this->relations());
        });
    }

    public function orderPurchase(Purchase $purchase, User $user): Purchase
    {
        return DB::transaction(function () use ($purchase, $user): Purchase {
            $locked = Purchase::query()->lockForUpdate()->findOrFail($purchase->id);
            $before = $this->auditValues($locked);
            if ($locked->status !== PurchaseStatus::Draft) {
                throw new PurchaseStateException('下書き状態の発注のみ確定できます。');
            }
            $items = $locked->items()->lockForUpdate()->get();
            if (! $locked->supplier()->exists()) {
                throw new PurchaseStateException('仕入先が存在しないため発注できません。');
            }
            if ($items->isEmpty()) {
                throw new PurchaseStateException('発注確定には1件以上の明細が必要です。');
            }
            if ($items->contains(fn ($item): bool => bccomp($item->ordered_quantity, '0.000', 3) <= 0 || bccomp($item->unit_price, '0.0000', 4) < 0)) {
                throw new PurchaseStateException('発注明細の数量・単価が不正です。');
            }
            $orderedAt = now();
            $locked->update(['status' => PurchaseStatus::Ordered, 'ordered_at' => $orderedAt, 'confirmed_by' => $user->id, 'confirmed_at' => $orderedAt]);
            app(AuditLogService::class)->record(AuditAction::Confirm, 'PURCHASE', $locked->id, $before, $this->auditValues($locked), [], $user);

            return $locked->load($this->relations());
        });
    }

    public function confirm(Purchase $purchase, User $user): Purchase
    {
        return $this->orderPurchase($purchase, $user);
    }

    public function cancel(Purchase $purchase, User $user, ?string $reason): Purchase
    {
        return DB::transaction(function () use ($purchase, $user, $reason): Purchase {
            $locked = Purchase::query()->lockForUpdate()->findOrFail($purchase->id);
            $before = $this->auditValues($locked);
            if (! in_array($locked->status, [PurchaseStatus::Draft, PurchaseStatus::Ordered], true)) {
                throw new PurchaseStateException('この発注は取消できません。');
            }
            $locked->update(['status' => PurchaseStatus::Cancelled, 'cancelled_by' => $user->id, 'cancelled_at' => now(), 'cancellation_reason' => $reason]);
            app(AuditLogService::class)->record(AuditAction::Cancel, 'PURCHASE', $locked->id, $before, $this->auditValues($locked), [], $user);

            return $locked->load($this->relations());
        });
    }

    private function replaceItems(Purchase $purchase, array $items): void
    {
        foreach ($items as $item) {
            $purchase->items()->create(['ingredient_id' => $item['ingredient_id'], 'ordered_quantity' => $item['quantity'], 'unit_price' => $item['unit_price'], 'amount' => $this->amount($item['quantity'], $item['unit_price']), 'received_quantity' => '0.000']);
        }
    }

    private function amount(string $quantity, string $unitPrice): string
    {
        return bcadd(bcmul($quantity, $unitPrice, 7), '0.005', 2);
    }

    private function total(array $items): string
    {
        return array_reduce($items, fn (string $sum, array $item): string => bcadd($sum, $this->amount($item['quantity'], $item['unit_price']), 2), '0.00');
    }

    private function nextNumber(): string
    {
        return 'PO-'.now()->format('Ymd').'-'.strtoupper(bin2hex(random_bytes(4)));
    }

    private function relations(): array
    {
        return ['supplier', 'items.ingredient', 'createdBy', 'confirmedBy', 'cancelledBy'];
    }

    private function auditValues(Purchase $purchase): array
    {
        return ['status' => $purchase->status?->value, 'source_type' => $purchase->source_type?->value, 'supplier_id' => $purchase->supplier_id, 'purchase_date' => $purchase->purchase_date?->format('Y-m-d'), 'total_amount' => (string) $purchase->total_amount, 'items' => $purchase->items()->get(['ingredient_id', 'ordered_quantity', 'unit_price', 'amount'])->map(fn ($item) => $item->only(['ingredient_id', 'ordered_quantity', 'unit_price', 'amount']))->all()];
    }
}
