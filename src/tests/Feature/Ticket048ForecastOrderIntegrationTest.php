<?php

namespace Tests\Feature;

use App\Enums\RecipeVersionStatus;
use App\Models\DemandForecastItem;
use App\Models\DemandForecastRule;
use App\Models\DemandForecastRun;
use App\Models\Ingredient;
use App\Models\OrderRecommendation;
use App\Models\Product;
use App\Models\Recipe;
use App\Models\RecipeVersion;
use App\Models\RecipeVersionItem;
use App\Models\Role;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\SupplierIngredientOrderSetting;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Ticket048ForecastOrderIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    public function test_product_forecast_converts_to_ingredient_and_preserves_existing_rounding(): void
    {
        [$user, $store, $run, $setting] = $this->scenario();
        $payload = $this->payload($setting);
        $response = $this->actingAs($user)->postJson("/api/demand-forecasts/{$run->id}/order-recommendation", $payload)->assertOk()
            ->assertJsonPath('data.forecast_run_id', $run->id)->assertJsonPath('data.forecast_rule_version', 'v1')
            ->assertJsonPath('data.items.0.forecast_demand_quantity', '7.500')->assertJsonPath('data.items.0.recommended_order_quantity', '12.000')
            ->assertJsonPath('data.items.0.forecast_source_snapshot.source', 'FORECAST');
        $snapshot = $response->json('data.forecast_conversion_snapshot.items.0.conversions.0');
        $this->assertSame('10.000', $snapshot['forecast_quantity']);
        $this->assertSame('0.500', $snapshot['ingredient_quantity_per_product']);
        $this->assertSame('5.000', $snapshot['converted_quantity']);
    }

    public function test_disabled_forecast_uses_manual_fallback_without_breaking_approval(): void
    {
        config(['demand_forecast.order_recommendation_enabled' => false]);
        [$user, , $run, $setting] = $this->scenario();
        $payload = $this->payload($setting);
        $payload['items'][0]['manual_daily_forecast_quantity'] = '4.000';
        $response = $this->actingAs($user)->postJson("/api/demand-forecasts/{$run->id}/order-recommendation", $payload)->assertOk()
            ->assertJsonPath('data.forecast_source', 'MIXED_OR_FALLBACK')->assertJsonPath('data.items.0.recommended_order_quantity', '12.000');
        $id = $response->json('data.id');
        $this->actingAs($user)->postJson("/api/order-recommendations/{$id}/approve", [], ['Idempotency-Key' => 'ticket048-approve'])->assertOk()
            ->assertJsonPath('data.status', 'APPROVED');
        $this->assertDatabaseCount('purchases', 1);
    }

    public function test_daily_job_is_idempotent_and_records_counts(): void
    {
        [$user, $store, , , $rule] = $this->scenario();
        $payload = ['store_id' => $store->id, 'target_date' => '2026-11-09', 'rule_version' => $rule->version];
        $this->actingAs($user)->postJson('/api/phase03-daily-jobs/run', $payload)->assertOk()->assertJsonPath('data.status', 'SUCCEEDED');
        $this->actingAs($user)->postJson('/api/phase03-daily-jobs/run', $payload)->assertOk()->assertJsonPath('data.status', 'SUCCEEDED');
        $this->assertDatabaseCount('phase03_daily_jobs', 1);
        $this->assertDatabaseCount('demand_forecast_runs', 2);
    }

    /** @return array{User, Store, DemandForecastRun, SupplierIngredientOrderSetting, DemandForecastRule} */
    private function scenario(): array
    {
        $user = $this->user();
        $store = Store::query()->create(['code' => 'MAIN', 'name' => '本店', 'active' => true]);
        $ingredient = Ingredient::factory()->create(['safety_stock' => '5.000']);
        $supplier = Supplier::factory()->create();
        $setting = SupplierIngredientOrderSetting::query()->create(['supplier_id' => $supplier->id, 'ingredient_id' => $ingredient->id, 'order_unit_type' => 'CASE', 'units_per_case' => '12.000', 'minimum_order_quantity' => '1.000', 'order_quantity_increment' => '1.000', 'default_coverage_days' => '1.500', 'active' => true]);
        $recipe = Recipe::factory()->create(['created_by' => $user->id]);
        $version = RecipeVersion::factory()->create(['recipe_id' => $recipe->id, 'status' => RecipeVersionStatus::Active, 'created_by' => $user->id]);
        RecipeVersionItem::query()->create(['recipe_version_id' => $version->id, 'ingredient_id' => $ingredient->id, 'quantity' => '0.500', 'sort_order' => 1]);
        $product = Product::factory()->create(['standard_recipe_id' => $recipe->id]);
        $rule = DemandForecastRule::query()->create(['version' => 'v1', 'name' => 'テスト', 'lookback_days' => 30, 'recent_sample_count' => 4, 'minimum_sample_count' => 1, 'coefficients_json' => ['default' => '1'], 'status' => 'APPROVED', 'approved_by' => $user->id, 'approved_at' => now()]);
        $run = DemandForecastRun::query()->create(['store_id' => $store->id, 'target_date' => '2026-11-02', 'rule_id' => $rule->id, 'rule_version' => $rule->version, 'reference_from' => '2026-10-02', 'reference_to' => '2026-11-01', 'frozen_at' => now(), 'executed_by' => $user->id, 'factor_snapshot_json' => ['weather_code' => 'SUNNY']]);
        DemandForecastItem::query()->create(['run_id' => $run->id, 'product_id' => $product->id, 'status' => 'READY', 'sample_count' => 4, 'base_quantity' => '10.000', 'correction_factor' => '1.000000', 'corrected_quantity' => '10.000', 'forecast_quantity' => '10.000', 'reason' => '中央値', 'evidence_snapshot_json' => []]);

        return [$user, $store, $run, $setting, $rule];
    }

    /** @return array<string, mixed> */
    private function payload(SupplierIngredientOrderSetting $setting): array
    {
        return ['business_date' => '2026-11-02', 'observed_at' => '2026-11-01T18:00:00+09:00', 'weather_code' => 'SUNNY', 'items' => [['order_setting_id' => $setting->id, 'observed_stock_quantity' => '2.000']]];
    }

    private function user(): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('code', 'ADMIN')->firstOrFail());

        return $user;
    }
}
