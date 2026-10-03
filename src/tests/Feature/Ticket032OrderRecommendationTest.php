<?php

namespace Tests\Feature;

use App\Enums\OrderRecommendationStatus;
use App\Models\Ingredient;
use App\Models\OrderRecommendation;
use App\Models\Purchase;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierIngredientOrderSetting;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Ticket032OrderRecommendationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    private function user(string $role = 'BUYER'): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('code', $role)->firstOrFail());

        return $user;
    }

    private function setting(array $attributes = []): SupplierIngredientOrderSetting
    {
        $supplier = Supplier::factory()->create();
        $ingredient = Ingredient::factory()->create(['safety_stock' => '5.000', 'moving_avg_cost' => '2.5000']);

        return SupplierIngredientOrderSetting::query()->create(array_merge([
            'supplier_id' => $supplier->id, 'ingredient_id' => $ingredient->id,
            'order_unit_type' => 'CASE', 'units_per_case' => '12.000',
            'minimum_order_quantity' => '1.000', 'order_quantity_increment' => '1.000',
            'default_coverage_days' => '1.500', 'active' => true,
        ], $attributes));
    }

    private function payload(SupplierIngredientOrderSetting $setting): array
    {
        return [
            'business_date' => '2026-10-04', 'observed_at' => '2026-10-03T18:00:00+09:00',
            'weather_code' => 'RAIN', 'weather_note' => '雨のため来客数に注意',
            'items' => [[
                'order_setting_id' => $setting->id, 'observed_stock_quantity' => '2.000',
                'daily_forecast_quantity' => '10.000', 'estimated_unit_price' => '2.5000',
            ]],
        ];
    }

    public function test_case_recommendation_uses_one_and_half_days_and_rounds_up(): void
    {
        $response = $this->actingAs($this->user())->postJson('/api/order-recommendations', $this->payload($this->setting()));

        $response->assertCreated()->assertJsonPath('data.weather_code', 'RAIN')
            ->assertJsonPath('data.items.0.forecast_demand_quantity', '15.000')
            ->assertJsonPath('data.items.0.raw_recommended_quantity', '18.000')
            ->assertJsonPath('data.items.0.recommended_order_quantity', '24.000')
            ->assertJsonPath('data.items.0.recommended_order_units', '2.000');
    }

    public function test_changing_recommendation_requires_difference_reason(): void
    {
        $setting = $this->setting();
        $id = $this->actingAs($this->user())->postJson('/api/order-recommendations', $this->payload($setting))->json('data.id');
        $itemId = OrderRecommendation::query()->findOrFail($id)->items()->value('id');

        $this->actingAs($this->user())->patchJson("/api/order-recommendations/{$id}", ['items' => [['id' => $itemId, 'actual_order_quantity' => '12.000']]])->assertUnprocessable();
        $this->actingAs($this->user())->patchJson("/api/order-recommendations/{$id}", ['items' => [['id' => $itemId, 'actual_order_quantity' => '12.000', 'difference_reason' => '雨天のため減量']]])
            ->assertOk()->assertJsonPath('data.items.0.difference_reason', '雨天のため減量');
    }

    public function test_case_actual_quantity_must_be_multiple_of_case_size(): void
    {
        $id = $this->actingAs($this->user())->postJson('/api/order-recommendations', $this->payload($this->setting()))->json('data.id');
        $itemId = OrderRecommendation::query()->findOrFail($id)->items()->value('id');

        $this->actingAs($this->user())->patchJson("/api/order-recommendations/{$id}", ['items' => [[
            'id' => $itemId, 'actual_order_quantity' => '13.000', 'difference_reason' => '数量調整',
        ]]])->assertUnprocessable();
    }

    public function test_approval_creates_one_draft_purchase_and_is_idempotent(): void
    {
        $user = $this->user();
        $id = $this->actingAs($user)->postJson('/api/order-recommendations', $this->payload($this->setting()))->json('data.id');
        $headers = ['Idempotency-Key' => 'recommendation-approve-1'];

        $this->actingAs($user)->postJson("/api/order-recommendations/{$id}/approve", [], $headers)->assertOk()->assertJsonPath('data.status', 'APPROVED');
        $this->actingAs($user)->postJson("/api/order-recommendations/{$id}/approve", [], $headers)->assertOk();
        $this->assertDatabaseCount('purchases', 1);
        $this->assertDatabaseCount('order_recommendation_purchases', 1);
        $this->assertSame(OrderRecommendationStatus::Approved, OrderRecommendation::query()->findOrFail($id)->status);
        $this->assertSame('24.000', Purchase::query()->firstOrFail()->items()->value('ordered_quantity'));
    }

    public function test_reviewer_cannot_approve(): void
    {
        $id = $this->actingAs($this->user())->postJson('/api/order-recommendations', $this->payload($this->setting()))->json('data.id');
        $this->actingAs($this->user('REVIEWER'))->postJson("/api/order-recommendations/{$id}/approve", [], ['Idempotency-Key' => 'forbidden'])->assertForbidden();
    }
}
