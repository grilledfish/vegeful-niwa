<?php

namespace App\Services;

use App\Contracts\PaymentGateway;
use App\Enums\AuditAction;
use App\Enums\CustomerOrderStatus;
use App\Models\CustomerOrder;
use App\Models\Payment;
use App\Models\PaymentWebhookEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PaymentService
{
    public function __construct(private readonly PaymentGateway $gateway) {}

    public function createSession(CustomerOrder $order, User $user): array
    {
        return DB::transaction(function () use ($order, $user): array {
            $locked = CustomerOrder::query()->lockForUpdate()->findOrFail($order->id);
            if ($locked->status !== CustomerOrderStatus::PaymentPending || $locked->payment_expires_at->isPast()) {
                throw ValidationException::withMessages(['customer_order' => '決済可能な注文ではありません。']);
            }
            if (Payment::query()->where('customer_order_id', $locked->id)->exists()) {
                throw ValidationException::withMessages(['customer_order' => 'この注文の決済セッションは作成済みです。']);
            }
            $session = $this->gateway->createSession($locked);
            $payment = Payment::query()->create([
                'customer_order_id' => $locked->id,
                'provider' => $session['provider'],
                'provider_payment_id' => $session['provider_payment_id'],
                'status' => 'PENDING',
                'currency' => 'JPY',
                'amount' => $locked->total_amount,
            ]);
            app(AuditLogService::class)->record(AuditAction::Create, 'PAYMENT', $payment->id, [], $payment->only(['customer_order_id', 'provider', 'status', 'currency', 'amount']), [], $user);

            return ['payment' => $payment, 'session_token' => $session['session_token']];
        });
    }

    public function handleWebhook(string $rawPayload, string $signature, array $payload): PaymentWebhookEvent
    {
        abort_unless($this->gateway->verifySignature($rawPayload, $signature), 401, '決済Webhook署名が不正です。');
        $hash = hash('sha256', $rawPayload);

        return DB::transaction(function () use ($payload, $hash): PaymentWebhookEvent {
            $existing = PaymentWebhookEvent::query()->where('provider', 'MOCK')->where('provider_event_id', $payload['event_id'])->lockForUpdate()->first();
            if ($existing) {
                abort_if($existing->payload_hash !== $hash, 409, '同じevent IDで異なるpayloadが送信されました。');

                return $existing;
            }

            $payment = Payment::query()->where('provider', 'MOCK')->where('provider_payment_id', $payload['provider_payment_id'])->lockForUpdate()->firstOrFail();
            $order = CustomerOrder::query()->lockForUpdate()->findOrFail($payment->customer_order_id);
            if ($payload['event_type'] !== 'payment.captured') {
                throw ValidationException::withMessages(['event_type' => '未対応の決済イベントです。']);
            }
            if ($payload['currency'] !== $payment->currency || bccomp((string) $payload['amount'], $payment->amount, 2) !== 0) {
                throw ValidationException::withMessages(['amount' => '決済金額または通貨が注文と一致しません。']);
            }
            if ($order->status !== CustomerOrderStatus::PaymentPending || $order->payment_expires_at->isPast()) {
                throw ValidationException::withMessages(['customer_order' => '決済期限切れ、または決済済みの注文です。']);
            }

            $event = PaymentWebhookEvent::query()->create(['provider' => 'MOCK', 'provider_event_id' => $payload['event_id'], 'event_type' => $payload['event_type'], 'payload_hash' => $hash, 'payment_id' => $payment->id, 'processed_at' => now()]);
            $payment->update(['status' => 'CAPTURED', 'captured_at' => now()]);
            $order->update(['status' => CustomerOrderStatus::Paid, 'version' => $order->version + 1]);
            app(AuditLogService::class)->record(AuditAction::Confirm, 'PAYMENT', $payment->id, ['status' => 'PENDING'], ['status' => 'CAPTURED', 'customer_order_status' => CustomerOrderStatus::Paid->value], ['provider_event_id' => $event->provider_event_id]);

            return $event;
        });
    }
}
