<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CustomerOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentReconciliationController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasAnyRole(['ADMIN', 'OWNER']), 403);
        $orders = CustomerOrder::query()->with('payment')->latest('id')->limit(500)->get();
        $issues = $orders->flatMap(function (CustomerOrder $order): array {
            $payment = $order->payment;
            $reason = match (true) {
                $order->status->value === 'PAYMENT_PENDING' && $order->payment_expires_at->isPast() => 'PAYMENT_EXPIRED',
                in_array($order->status->value, ['PAID', 'ACCEPTED', 'PREPARING', 'READY', 'COMPLETED'], true) && $payment?->status !== 'CAPTURED' => 'ORDER_PAYMENT_MISMATCH',
                $order->status->value === 'REFUNDED' && $payment?->status !== 'REFUNDED' => 'REFUND_MISMATCH',
                $order->status->value === 'ACCEPTED' && $order->sale_id === null => 'SALE_MISSING',
                default => null,
            };

            return $reason ? [['customer_order_id' => $order->id, 'order_no' => $order->order_no, 'order_status' => $order->status->value, 'payment_status' => $payment?->status, 'sale_id' => $order->sale_id, 'reason' => $reason]] : [];
        })->values();

        return response()->json(['data' => ['issue_count' => $issues->count(), 'issues' => $issues]]);
    }
}
