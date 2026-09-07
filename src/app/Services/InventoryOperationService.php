<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Enums\InventoryDocumentStatus;
use App\Enums\StockMovementType;
use App\Exceptions\InventoryOperationException;
use App\Models\Ingredient;
use App\Models\InventoryAdjustment;
use App\Models\InventoryCount;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Waste;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class InventoryOperationService
{
    public function createCount(array $data, User $user): InventoryCount
    {
        return DB::transaction(function () use ($data, $user): InventoryCount {
            $count = InventoryCount::query()->create([...Arr::only($data, ['business_date', 'counted_at', 'remarks']), 'count_batch_no' => $this->number('IC'), 'status' => InventoryDocumentStatus::Draft, 'counted_by' => $user->id]);
            $this->replaceCountItems($count, $data['items']);
            app(AuditLogService::class)->record(AuditAction::Create, 'INVENTORY_COUNT', $count->id, [], $this->countAuditValues($count), [], $user);

            return $count->load($this->countRelations());
        });
    }

    public function updateCount(InventoryCount $count, array $data): InventoryCount
    {
        return DB::transaction(function () use ($count, $data): InventoryCount {
            $locked = InventoryCount::query()->lockForUpdate()->findOrFail($count->id);
            $before = $this->countAuditValues($locked);
            $this->requireDraft($locked->status, '棚卸');
            $locked->update(Arr::only($data, ['business_date', 'counted_at', 'remarks']));
            $locked->items()->delete();
            $this->replaceCountItems($locked, $data['items']);
            app(AuditLogService::class)->record(AuditAction::Update, 'INVENTORY_COUNT', $locked->id, $before, $this->countAuditValues($locked));

            return $locked->load($this->countRelations());
        });
    }

    public function confirmCount(InventoryCount $count, User $user): InventoryCount
    {
        return DB::transaction(function () use ($count, $user): InventoryCount {
            $locked = InventoryCount::query()->lockForUpdate()->findOrFail($count->id);
            $before = $this->countAuditValues($locked);
            $this->requireDraft($locked->status, '棚卸');
            $items = $locked->items()->orderBy('ingredient_id')->get();
            if ($items->isEmpty()) {
                throw new InventoryOperationException('棚卸確定には1件以上の明細が必要です。');
            }
            $ingredients = Ingredient::query()->whereIn('id', $items->pluck('ingredient_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            foreach ($items as $item) {
                $ingredient = $ingredients->get($item->ingredient_id);
                if (! $ingredient) {
                    throw new InventoryOperationException('棚卸対象の原材料が存在しません。');
                }
                $theoretical = $this->stockQuantity($ingredient->id);
                $difference = bcsub($item->actual_quantity, $theoretical, 3);
                $item->update(['theoretical_quantity' => $theoretical, 'difference_quantity' => $difference, 'unit' => $ingredient->base_unit]);
                if (bccomp($difference, '0.000', 3) !== 0) {
                    $this->movement($ingredient, StockMovementType::Stocktake, $difference, 'INVENTORY_COUNT_ITEM', $item->id, $locked->counted_at, $locked->business_date, '棚卸差異', $user);
                }
            }
            $locked->update(['status' => InventoryDocumentStatus::Confirmed, 'confirmed_by' => $user->id, 'confirmed_at' => now()]);
            app(AuditLogService::class)->record(AuditAction::Confirm, 'INVENTORY_COUNT', $locked->id, $before, $this->countAuditValues($locked), [], $user);

            return $locked->load($this->countRelations());
        });
    }

    public function cancelCount(InventoryCount $count, User $user, ?string $reason): InventoryCount
    {
        return DB::transaction(function () use ($count, $user, $reason): InventoryCount {
            $locked = InventoryCount::query()->lockForUpdate()->findOrFail($count->id);
            $before = $this->countAuditValues($locked);
            $this->requireDraft($locked->status, '棚卸');
            $locked->update(['status' => InventoryDocumentStatus::Cancelled, 'cancelled_by' => $user->id, 'cancelled_at' => now(), 'cancellation_reason' => $reason]);
            app(AuditLogService::class)->record(AuditAction::Cancel, 'INVENTORY_COUNT', $locked->id, $before, $this->countAuditValues($locked), ['reason' => $reason], $user);

            return $locked->load($this->countRelations());
        });
    }

    public function createWaste(array $data, User $user): Waste
    {
        $ingredient = Ingredient::query()->findOrFail($data['ingredient_id']);

        return DB::transaction(function () use ($data, $user, $ingredient): Waste {
            $waste = Waste::query()->create([...Arr::only($data, ['ingredient_id', 'quantity', 'reason_code', 'reason_text', 'business_date', 'wasted_at', 'remarks']), 'waste_no' => $this->number('WA'), 'unit' => $ingredient->base_unit, 'unit_cost' => $ingredient->moving_avg_cost, 'cost' => $this->round2(bcmul($data['quantity'], $ingredient->moving_avg_cost, 6)), 'status' => InventoryDocumentStatus::Draft, 'created_by' => $user->id]);
            app(AuditLogService::class)->record(AuditAction::Create, 'WASTE', $waste->id, [], $this->wasteAuditValues($waste), [], $user);

            return $waste->load($this->wasteRelations());
        });
    }

    public function updateWaste(Waste $waste, array $data): Waste
    {
        return DB::transaction(function () use ($waste, $data): Waste {
            $locked = Waste::query()->lockForUpdate()->findOrFail($waste->id);
            $before = $this->wasteAuditValues($locked);
            $this->requireDraft($locked->status, '廃棄');
            $ingredient = Ingredient::query()->findOrFail($data['ingredient_id']);
            $locked->update([...Arr::only($data, ['ingredient_id', 'quantity', 'reason_code', 'reason_text', 'business_date', 'wasted_at', 'remarks']), 'unit' => $ingredient->base_unit, 'unit_cost' => $ingredient->moving_avg_cost, 'cost' => $this->round2(bcmul($data['quantity'], $ingredient->moving_avg_cost, 6))]);
            app(AuditLogService::class)->record(AuditAction::Update, 'WASTE', $locked->id, $before, $this->wasteAuditValues($locked));

            return $locked->load($this->wasteRelations());
        });
    }

    public function confirmWaste(Waste $waste, User $user): Waste
    {
        return DB::transaction(function () use ($waste, $user): Waste {
            $locked = Waste::query()->lockForUpdate()->findOrFail($waste->id);
            $before = $this->wasteAuditValues($locked);
            $this->requireDraft($locked->status, '廃棄');
            $ingredient = Ingredient::query()->whereKey($locked->ingredient_id)->lockForUpdate()->firstOrFail();
            $confirmedUnitCost = $ingredient->moving_avg_cost;
            $confirmedCost = $this->round2(bcmul($locked->quantity, $confirmedUnitCost, 6));
            $locked->update(['unit_cost' => $confirmedUnitCost, 'cost' => $confirmedCost]);
            $this->movement($ingredient, StockMovementType::Waste, bcsub('0.000', $locked->quantity, 3), 'WASTE', $locked->id, $locked->wasted_at, $locked->business_date, $locked->reason_code.($locked->reason_text ? ': '.$locked->reason_text : ''), $user);
            $locked->update(['status' => InventoryDocumentStatus::Confirmed, 'confirmed_by' => $user->id, 'confirmed_at' => now()]);
            app(AuditLogService::class)->record(AuditAction::Confirm, 'WASTE', $locked->id, $before, $this->wasteAuditValues($locked), [], $user);

            return $locked->load($this->wasteRelations());
        });
    }

    public function cancelWaste(Waste $waste, User $user): Waste
    {
        return DB::transaction(function () use ($waste, $user): Waste {
            $locked = Waste::query()->lockForUpdate()->findOrFail($waste->id);
            $before = $this->wasteAuditValues($locked);
            $this->requireDraft($locked->status, '廃棄');
            $locked->update(['status' => InventoryDocumentStatus::Cancelled, 'cancelled_by' => $user->id, 'cancelled_at' => now()]);
            app(AuditLogService::class)->record(AuditAction::Cancel, 'WASTE', $locked->id, $before, $this->wasteAuditValues($locked), [], $user);

            return $locked->load($this->wasteRelations());
        });
    }

    public function createAdjustment(array $data, User $user): InventoryAdjustment
    {
        return DB::transaction(function () use ($data, $user): InventoryAdjustment {
            $ingredient = Ingredient::query()->whereKey($data['ingredient_id'])->lockForUpdate()->firstOrFail();
            $adjustment = InventoryAdjustment::query()->create([...Arr::only($data, ['ingredient_id', 'quantity', 'business_date', 'occurred_at', 'reason', 'remarks']), 'adjustment_no' => $this->number('AD'), 'created_by' => $user->id, 'confirmed_by' => $user->id, 'confirmed_at' => now()]);
            $this->movement($ingredient, StockMovementType::Adjustment, $adjustment->quantity, 'INVENTORY_ADJUSTMENT', $adjustment->id, $adjustment->occurred_at, $adjustment->business_date, $adjustment->reason, $user);
            app(AuditLogService::class)->record(AuditAction::Adjust, 'INVENTORY_ADJUSTMENT', $adjustment->id, [], ['ingredient_id' => $adjustment->ingredient_id, 'quantity' => (string) $adjustment->quantity, 'reason' => $adjustment->reason, 'business_date' => $adjustment->business_date?->format('Y-m-d')], [], $user);

            return $adjustment->load(['ingredient', 'createdBy', 'confirmedBy']);
        });
    }

    private function replaceCountItems(InventoryCount $count, array $items): void
    {
        $ingredients = Ingredient::query()->whereIn('id', collect($items)->pluck('ingredient_id'))->get()->keyBy('id');
        foreach ($items as $input) {
            $ingredient = $ingredients->get($input['ingredient_id']);
            if (! $ingredient) {
                throw new InventoryOperationException('棚卸対象の原材料が存在しません。');
            }
            $theoretical = $this->stockQuantity($ingredient->id);
            $count->items()->create(['ingredient_id' => $ingredient->id, 'theoretical_quantity' => $theoretical, 'actual_quantity' => $input['actual_quantity'], 'difference_quantity' => bcsub($input['actual_quantity'], $theoretical, 3), 'unit' => $ingredient->base_unit]);
        }
    }

    private function movement(Ingredient $ingredient, StockMovementType $type, string $quantity, string $referenceType, int $referenceId, $occurredAt, $businessDate, string $reason, User $user): void
    {
        StockMovement::query()->create(['ingredient_id' => $ingredient->id, 'movement_type' => $type, 'quantity' => $quantity, 'unit_cost' => $ingredient->moving_avg_cost, 'reference_type' => $referenceType, 'reference_id' => $referenceId, 'occurred_at' => $occurredAt, 'business_date' => $businessDate, 'reason' => $reason, 'created_by' => $user->id, 'created_at' => now()]);
    }

    private function stockQuantity(int $ingredientId): string
    {
        return StockMovement::query()->where('ingredient_id', $ingredientId)->get(['quantity'])->reduce(fn (string $sum, StockMovement $movement): string => bcadd($sum, $movement->quantity, 3), '0.000');
    }

    private function requireDraft(InventoryDocumentStatus $status, string $label): void
    {
        if ($status !== InventoryDocumentStatus::Draft) {
            throw new InventoryOperationException("下書き状態の{$label}のみ操作できます。");
        }
    }

    private function round2(string $value): string
    {
        return bcadd($value, '0.005', 2);
    }

    private function number(string $prefix): string
    {
        return $prefix.'-'.now()->format('Ymd').'-'.strtoupper(bin2hex(random_bytes(4)));
    }

    private function countRelations(): array
    {
        return ['items.ingredient', 'countedBy', 'confirmedBy', 'cancelledBy'];
    }

    private function wasteRelations(): array
    {
        return ['ingredient', 'createdBy', 'confirmedBy', 'cancelledBy'];
    }

    private function countAuditValues(InventoryCount $count): array
    {
        return ['status' => $count->status?->value, 'business_date' => $count->business_date?->format('Y-m-d'), 'remarks' => $count->remarks];
    }

    private function wasteAuditValues(Waste $waste): array
    {
        return ['status' => $waste->status?->value, 'ingredient_id' => $waste->ingredient_id, 'quantity' => (string) $waste->quantity, 'unit_cost' => (string) $waste->unit_cost, 'cost' => (string) $waste->cost, 'reason_code' => $waste->reason_code];
    }
}
