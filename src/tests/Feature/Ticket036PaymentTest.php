<?php

namespace Tests\Feature;

use App\Enums\CustomerOrderStatus;
use App\Models\CustomerOrder;
use App\Models\Payment;
use App\Models\PickupSlot;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Ticket036PaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        config(['services.mock_payment.webhook_secret' => 'test-webhook-secret']);
    }

    public function test_signed_capture_webhook_is_payment_truth_and_is_idempotent(): void
    {
        [$user, $order] = $this->order();
        $session = $this->actingAs($user)->postJson("/api/customer-orders/{$order->id}/payment-session")->assertCreated();
        $paymentId = $session->json('data.payment.id');
        $providerPaymentId = Payment::query()->findOrFail($paymentId)->provider_payment_id;
        $payload = ['event_id' => 'evt-001', 'event_type' => 'payment.captured', 'provider_payment_id' => $providerPaymentId, 'currency' => 'JPY', 'amount' => '648.00'];

        $this->webhook($payload)->assertOk();
        $this->webhook($payload)->assertOk();

        $this->assertSame('CAPTURED', Payment::query()->findOrFail($paymentId)->status);
        $this->assertSame(CustomerOrderStatus::Paid, $order->fresh()->status);
        $this->assertDatabaseCount('payment_webhook_events', 1);
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_invalid_signature_amount_duplicate_session_and_expiry_are_rejected(): void
    {
        [$user, $order] = $this->order();
        $this->actingAs($user)->postJson("/api/customer-orders/{$order->id}/payment-session")->assertCreated();
        $this->actingAs($user)->postJson("/api/customer-orders/{$order->id}/payment-session")->assertUnprocessable();
        $payment = Payment::query()->firstOrFail();
        $payload = ['event_id' => 'evt-bad', 'event_type' => 'payment.captured', 'provider_payment_id' => $payment->provider_payment_id, 'currency' => 'JPY', 'amount' => '1.00'];
        $this->postJson('/api/payments/webhook/mock', $payload, ['X-Payment-Signature' => 'invalid'])->assertUnauthorized();
        $this->webhook($payload)->assertUnprocessable();
        $this->assertSame('PENDING', $payment->fresh()->status);

        [, $expired] = $this->order(now()->subMinute());
        $this->actingAs($user)->postJson("/api/customer-orders/{$expired->id}/payment-session")->assertForbidden();
        $this->actingAs($expired->user)->postJson("/api/customer-orders/{$expired->id}/payment-session")->assertUnprocessable();
    }

    private function webhook(array $payload)
    {
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $signature = hash_hmac('sha256', $json, 'test-webhook-secret');

        return $this->call('POST', '/api/payments/webhook/mock', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_PAYMENT_SIGNATURE' => $signature], $json);
    }

    private function order($expiresAt = null): array
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('code', 'USER')->firstOrFail());
        $store = Store::query()->create(['code' => fake()->unique()->bothify('S-###'), 'name' => '本店', 'active' => true]);
        $slot = PickupSlot::query()->create(['store_id' => $store->id, 'starts_at' => now()->addHour(), 'ends_at' => now()->addHours(2), 'capacity' => 5, 'reserved_count' => 1, 'active' => true]);
        $order = CustomerOrder::query()->create(['order_no' => fake()->unique()->bothify('CO-########'), 'user_id' => $user->id, 'store_id' => $store->id, 'pickup_slot_id' => $slot->id, 'status' => CustomerOrderStatus::PaymentPending, 'pickup_at' => $slot->starts_at, 'payment_expires_at' => $expiresAt ?? now()->addMinutes(15), 'subtotal' => '600.00', 'tax_amount' => '48.00', 'total_amount' => '648.00', 'version' => 1]);

        return [$user, $order];
    }
}
