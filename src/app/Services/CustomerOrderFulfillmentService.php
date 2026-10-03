<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Enums\CustomerOrderStatus;
use App\Enums\SaleStatus;
use App\Models\CustomerOrder;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CustomerOrderFulfillmentService
{
    public function __construct(private readonly SaleService $saleService) {}

    public function accept(CustomerOrder $order, User $user): CustomerOrder
    {
        return DB::transaction(function () use ($order, $user): CustomerOrder {
            $locked = CustomerOrder::query()->with('items')->lockForUpdate()->findOrFail($order->id);
            if ($locked->status !== CustomerOrderStatus::Paid || $locked->sale_id !== null) {
                throw ValidationException::withMessages(['customer_order' => 'PAIDの未受付注文のみ受付できます。']);
            }

            $sale = Sale::query()->create([
                'sold_at' => now(),
                'status' => SaleStatus::Draft,
                'note' => "スマホ注文 {$locked->order_no}",
                'customer_user_id' => $locked->user_id,
                'created_by' => $user->id,
            ]);
            foreach ($locked->items as $index => $orderItem) {
                $sale->items()->create([
                    'product_id' => $orderItem->product_id,
                    'recipe_version_id' => $orderItem->recipe_version_id,
                    'quantity' => $orderItem->quantity,
                    'unit_price' => $orderItem->unit_price,
                    'amount' => $orderItem->amount,
                    'sort_order' => $index + 1,
                ]);
            }
            $this->saleService->confirmSale($sale, $user);
            $locked->update(['sale_id' => $sale->id, 'status' => CustomerOrderStatus::Accepted, 'accepted_at' => now(), 'version' => $locked->version + 1]);
            app(AuditLogService::class)->record(AuditAction::Confirm, 'CUSTOMER_ORDER', $locked->id, ['status' => CustomerOrderStatus::Paid->value], ['status' => CustomerOrderStatus::Accepted->value, 'sale_id' => $sale->id, 'version' => $locked->version], [], $user);

            return $locked->refresh()->load(['store', 'pickupSlot', 'items']);
        });
    }

    public function transition(CustomerOrder $order, CustomerOrderStatus $target, int $expectedVersion, User $user): CustomerOrder
    {
        return DB::transaction(function () use ($order, $target, $expectedVersion, $user): CustomerOrder {
            $locked = CustomerOrder::query()->lockForUpdate()->findOrFail($order->id);
            if ($locked->version !== $expectedVersion) {
                abort(409, '注文が他の操作で更新されています。');
            }
            $next = [
                CustomerOrderStatus::Accepted->value => CustomerOrderStatus::Preparing,
                CustomerOrderStatus::Preparing->value => CustomerOrderStatus::Ready,
                CustomerOrderStatus::Ready->value => CustomerOrderStatus::Completed,
            ][$locked->status->value] ?? null;
            if ($next !== $target) {
                throw ValidationException::withMessages(['status' => '注文状態は決められた順序でのみ更新できます。']);
            }
            $timestamp = match ($target) {
                CustomerOrderStatus::Preparing => 'preparing_at',
                CustomerOrderStatus::Ready => 'ready_at',
                CustomerOrderStatus::Completed => 'completed_at',
                default => throw ValidationException::withMessages(['status' => '更新できない状態です。']),
            };
            $before = $locked->status;
            $locked->update(['status' => $target, $timestamp => now(), 'version' => $locked->version + 1]);
            app(AuditLogService::class)->record(AuditAction::Update, 'CUSTOMER_ORDER', $locked->id, ['status' => $before->value, 'version' => $expectedVersion], ['status' => $target->value, 'version' => $locked->version], [], $user);

            return $locked->refresh()->load(['store', 'pickupSlot', 'items']);
        });
    }
}
