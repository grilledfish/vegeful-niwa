<?php

namespace App\Services;

use App\Contracts\PaymentGateway;
use App\Models\CustomerOrder;
use Illuminate\Support\Str;

class MockPaymentGateway implements PaymentGateway
{
    public function createSession(CustomerOrder $order): array
    {
        return ['provider' => 'MOCK', 'provider_payment_id' => 'mock_'.Str::uuid(), 'session_token' => Str::random(48)];
    }

    public function verifySignature(string $payload, string $signature): bool
    {
        $expected = hash_hmac('sha256', $payload, (string) config('services.mock_payment.webhook_secret'));

        return $signature !== '' && hash_equals($expected, $signature);
    }
}
