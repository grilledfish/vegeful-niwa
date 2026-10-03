<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CustomerOrder;
use App\Models\Payment;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class PaymentController extends Controller
{
    public function __construct(private readonly PaymentService $service) {}

    public function createSession(Request $request, CustomerOrder $customerOrder): JsonResponse
    {
        Gate::authorize('view', $customerOrder);
        $result = $this->service->createSession($customerOrder, $request->user());

        return response()->json(['data' => ['payment' => $this->paymentData($result['payment']), 'session_token' => $result['session_token']]], 201);
    }

    public function show(CustomerOrder $customerOrder): JsonResponse
    {
        Gate::authorize('view', $customerOrder);

        return response()->json(['data' => $this->paymentData($customerOrder->payment()->firstOrFail())]);
    }

    public function webhook(Request $request): JsonResponse
    {
        $payload = $request->validate([
            'event_id' => ['required', 'string', 'max:120'],
            'event_type' => ['required', 'string', 'max:50'],
            'provider_payment_id' => ['required', 'string', 'max:100'],
            'currency' => ['required', 'string', 'size:3'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gte:0'],
        ]);
        $event = $this->service->handleWebhook($request->getContent(), (string) $request->header('X-Payment-Signature'), $payload);

        return response()->json(['data' => ['event_id' => $event->provider_event_id, 'processed_at' => $event->processed_at?->toIso8601String()]]);
    }

    private function paymentData(Payment $payment): array
    {
        return ['id' => $payment->id, 'customer_order_id' => $payment->customer_order_id, 'provider' => $payment->provider, 'status' => $payment->status, 'currency' => $payment->currency, 'amount' => $payment->amount, 'captured_at' => $payment->captured_at?->toIso8601String()];
    }
}
