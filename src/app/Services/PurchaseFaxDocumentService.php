<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Enums\PurchaseStatus;
use App\Models\Purchase;
use App\Models\PurchaseFaxDocument;
use App\Models\SupplierIngredientOrderSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PurchaseFaxDocumentService
{
    public function output(Purchase $purchase, User $user): PurchaseFaxDocument
    {
        return DB::transaction(function () use ($purchase, $user): PurchaseFaxDocument {
            $locked = Purchase::query()->with(['supplier', 'items.ingredient'])->lockForUpdate()->findOrFail($purchase->id);
            if (! in_array($locked->status, [PurchaseStatus::Ordered, PurchaseStatus::Partial, PurchaseStatus::Received], true)) {
                throw ValidationException::withMessages(['purchase' => '発注確定後のデータだけFAX帳票を出力できます。']);
            }
            $fax = preg_replace('/[ ()-]/', '', (string) $locked->supplier->fax_number);
            if ($fax === '') {
                throw ValidationException::withMessages(['fax_number' => '仕入先のFAX番号を登録してください。']);
            }
            $document = PurchaseFaxDocument::query()->where('purchase_id', $locked->id)->lockForUpdate()->first();
            if (! $document) {
                $document = PurchaseFaxDocument::query()->create([
                    'purchase_id' => $locked->id, 'status' => 'GENERATED', 'fax_number' => $fax,
                    'document_snapshot' => $this->snapshot($locked), 'output_count' => 0,
                ]);
            }
            $document->update(['output_count' => $document->output_count + 1, 'last_output_by' => $user->id, 'last_output_at' => now()]);
            app(AuditLogService::class)->record(AuditAction::Create, 'PURCHASE_FAX_DOCUMENT', $document->id, [], ['purchase_id' => $locked->id, 'output_count' => $document->output_count], [], $user);

            return $document->refresh();
        });
    }

    public function markSent(PurchaseFaxDocument $document, User $user, ?string $note): PurchaseFaxDocument
    {
        return DB::transaction(function () use ($document, $user, $note): PurchaseFaxDocument {
            $locked = PurchaseFaxDocument::query()->lockForUpdate()->findOrFail($document->id);
            if ($locked->status === 'SENT') {
                return $locked;
            }
            $locked->update(['status' => 'SENT', 'sent_by' => $user->id, 'sent_at' => now(), 'sent_note' => $note]);
            app(AuditLogService::class)->record(AuditAction::Confirm, 'PURCHASE_FAX_DOCUMENT', $locked->id, ['status' => 'GENERATED'], ['status' => 'SENT'], ['note' => $note], $user);

            return $locked->refresh();
        });
    }

    private function snapshot(Purchase $purchase): array
    {
        return [
            'purchase_no' => $purchase->purchase_no, 'purchase_date' => $purchase->purchase_date->format('Y-m-d'),
            'expected_date' => $purchase->expected_date?->format('Y-m-d'),
            'supplier' => ['code' => $purchase->supplier->supplier_code, 'name' => $purchase->supplier->name, 'fax_number' => preg_replace('/[ ()-]/', '', (string) $purchase->supplier->fax_number)],
            'remarks' => $purchase->remarks,
            'items' => $purchase->items->map(function ($item) use ($purchase): array {
                $setting = SupplierIngredientOrderSetting::query()->where('supplier_id', $purchase->supplier_id)->where('ingredient_id', $item->ingredient_id)->first();
                $units = $setting?->order_unit_type === 'CASE' ? bcdiv($item->ordered_quantity, $setting->units_per_case, 3) : $item->ordered_quantity;

                return ['ingredient_code' => $item->ingredient->ingredient_code, 'ingredient_name' => $item->ingredient->name, 'order_unit_type' => $setting?->order_unit_type ?? 'EACH', 'order_units' => $units, 'units_per_case' => $setting?->units_per_case, 'base_quantity' => $item->ordered_quantity, 'base_unit' => $item->ingredient->base_unit, 'unit_price' => $item->unit_price, 'amount' => $item->amount];
            })->values()->all(),
            'total_amount' => $purchase->total_amount,
        ];
    }
}
