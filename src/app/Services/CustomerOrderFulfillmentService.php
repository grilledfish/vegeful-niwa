<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Enums\CustomerOrderStatus;
use App\Enums\SaleStatus;
use App\Models\CustomerOrder;
use App\Models\Payment;
use App\Models\PickupSlot;
use App\Models\Refund;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CustomerOrderFulfillmentService
{
    public function __construct(private readonly SaleService $saleService, private readonly CustomerOrderService $orderService, private readonly PointService $pointService) {}

    public function accept(CustomerOrder $order, User $user): CustomerOrder
    {
        return DB::transaction(function () use ($order, $user): CustomerOrder {
            $locked = CustomerOrder::query()->with('items')->lockForUpdate()->findOrFail($order->id);
            if ($locked->status !== CustomerOrderStatus::Paid || $locked->sale_id !== null) {
                throw ValidationException::withMessages(['customer_order' => 'PAIDの未受付注文のみ受付できます。']);
            }
            $this->orderService->validateOrderStock($locked);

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
                    'recipe_market_listing_id' => $orderItem->recipe_market_listing_id,
                    'quantity' => $orderItem->quantity,
                    'unit_price' => $orderItem->unit_price,
                    'amount' => $orderItem->amount,
                    'market_snapshot' => $orderItem->market_snapshot_json,
                    'sort_order' => $index + 1,
                ]);
            }
            $locked->update(['sale_id' => $sale->id]);
            $this->saleService->confirmSale($sale, $user);
            $locked->update(['status' => CustomerOrderStatus::Accepted, 'accepted_at' => now(), 'version' => $locked->version + 1]);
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
            if ($target === CustomerOrderStatus::Completed && $locked->sale_id) {
                $this->pointService->awardForCompletedOrder($locked, $user);
            }
            app(AuditLogService::class)->record(AuditAction::Update, 'CUSTOMER_ORDER', $locked->id, ['status' => $before->value, 'version' => $expectedVersion], ['status' => $target->value, 'version' => $locked->version], [], $user);

            return $locked->refresh()->load(['store', 'pickupSlot', 'items']);
        });
    }

    public function cancel(CustomerOrder $order, string $reason, int $expectedVersion, User $user): CustomerOrder
    {
        return DB::transaction(function () use ($order, $reason, $expectedVersion, $user): CustomerOrder {
            $locked = CustomerOrder::query()->lockForUpdate()->findOrFail($order->id);
            if ($locked->version !== $expectedVersion) {
                abort(409, '注文が他の操作で更新されています。');
            }
            if (! in_array($locked->status, [CustomerOrderStatus::PaymentPending, CustomerOrderStatus::Paid, CustomerOrderStatus::Accepted], true)) {
                throw ValidationException::withMessages(['customer_order' => '調理開始後または終了済みの注文は取消できません。']);
            }
            $before = $locked->status;
            if ($locked->sale_id) {
                $this->saleService->reverseSale(Sale::query()->findOrFail($locked->sale_id), $user, $reason);
            }
            $payment = Payment::query()->where('customer_order_id', $locked->id)->lockForUpdate()->first();
            $target = CustomerOrderStatus::Cancelled;
            if ($payment?->status === 'CAPTURED') {
                Refund::query()->create(['payment_id' => $payment->id, 'provider_refund_id' => 'mock_refund_'.Str::uuid(), 'status' => 'SUCCEEDED', 'amount' => $payment->amount, 'reason' => $reason, 'refunded_at' => now(), 'created_by' => $user->id]);
                $payment->update(['status' => 'REFUNDED']);
                $target = CustomerOrderStatus::Refunded;
            } elseif ($payment?->status === 'PENDING') {
                $payment->update(['status' => 'FAILED']);
            }
            $slot = PickupSlot::query()->lockForUpdate()->findOrFail($locked->pickup_slot_id);
            if ($slot->reserved_count > 0) {
                $slot->decrement('reserved_count');
            }
            $locked->update(['status' => $target, 'cancelled_at' => now(), 'cancelled_by' => $user->id, 'cancellation_reason' => $reason, 'version' => $locked->version + 1]);
            app(AuditLogService::class)->record(AuditAction::Cancel, 'CUSTOMER_ORDER', $locked->id, ['status' => $before->value], ['status' => $target->value], ['reason' => $reason], $user);

            return $locked->refresh()->load(['store', 'pickupSlot', 'items']);
        });
    }
}
