<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Enums\PurchaseSourceType;
use App\Models\Purchase;
use App\Models\Receipt;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class DirectPurchaseService
{
    public function __construct(private readonly PurchaseService $purchases, private readonly ReceiptService $receipts) {}

    /** @return array{purchase: Purchase, receipt: Receipt} */
    public function record(array $data, User $user): array
    {
        return DB::transaction(function () use ($data, $user): array {
            $purchase = $this->purchases->create([
                'supplier_id' => $data['supplier_id'], 'purchase_date' => $data['business_date'],
                'expected_date' => $data['business_date'], 'remarks' => $data['remarks'] ?? null,
                'items' => $data['items'],
            ], $user);
            $purchase->update([
                'source_type' => PurchaseSourceType::DirectPurchase,
                'purchased_at' => $data['purchased_at'], 'direct_purchase_reason' => $data['reason'],
            ]);
            $purchase = $this->purchases->orderPurchase($purchase, $user);
            $receipt = $this->receipts->create([
                'purchase_id' => $purchase->id, 'received_at' => $data['purchased_at'],
                'business_date' => $data['business_date'], 'remarks' => '直接買付と同時入荷',
                'items' => $purchase->items->map(fn ($item): array => [
                    'purchase_item_id' => $item->id, 'quantity' => $item->ordered_quantity,
                    'unit_price' => $item->unit_price, 'inspection_loss_quantity' => '0.000',
                ])->all(),
            ], $user);
            $receipt = $this->receipts->confirm($receipt, $user);
            app(AuditLogService::class)->record(AuditAction::Confirm, 'DIRECT_PURCHASE', $purchase->id, [], ['purchase_id' => $purchase->id, 'receipt_id' => $receipt->id, 'reason' => $data['reason']], [], $user);

            return ['purchase' => $purchase->refresh()->load(['supplier', 'items.ingredient']), 'receipt' => $receipt];
        });
    }
}
