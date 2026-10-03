<?php

namespace App\Contracts;

use App\Models\CustomerOrder;

interface PaymentGateway
{
    /** @return array{provider: string, provider_payment_id: string, session_token: string} */
    public function createSession(CustomerOrder $order): array;

    public function verifySignature(string $payload, string $signature): bool;
}
