<?php

namespace Tests\Feature;

use App\Models\DailyProductDemandAggregate;
use App\Models\DemandFactorCalendarEntry;
use App\Models\DemandForecastRun;
use App\Models\Product;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Ticket046DemandForecastTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    public function test_median_decimal_correction_resend_and_snapshot_are_stable(): void
    {
        $admin = $this->user();
        $store = $this->store();
        $product = Product::factory()->create();
        foreach (['2026-10-05' => '0.000', '2026-10-12' => '2.000', '2026-10-19' => '4.000'] as $date => $quantity) {
            $this->aggregate($store, $product, $date, $quantity);
        }
        $factor = $this->factor($store, $admin, '2026-10-26');
        $this->rule($admin, 'v1', ['default' => '1.000000', 'weather' => ['RAIN' => '1.100000']]);
        $payload = ['store_id' => $store->id, 'target_date' => '2026-10-26', 'rule_version' => 'v1'];

        $response = $this->actingAs($admin)->postJson('/api/demand-forecasts', $payload)->assertOk()
            ->assertJsonPath('data.items.0.base_quantity', '2.000')->assertJsonPath('data.items.0.correction_factor', '1.100000')
            ->assertJsonPath('data.items.0.forecast_quantity', '2.200')->assertJsonPath('data.items.0.status', 'READY');
        $id = $response->json('data.id');
        $this->actingAs($admin)->postJson('/api/demand-forecasts', $payload)->assertOk()->assertJsonPath('data.id', $id);
        $this->assertDatabaseCount('demand_forecast_runs', 1);

        $factor->update(['weather_code' => 'SUNNY']);
        $run = DemandForecastRun::query()->findOrFail($id);
        $this->assertSame('RAIN', $run->factor_snapshot_json['weather_code']);
        $this->assertSame('2.200', $run->items()->value('forecast_quantity'));
    }

    public function test_insufficient_history_is_unavailable_or_explicit_fallback(): void
    {
        $admin = $this->user();
        $store = $this->store();
        $product = Product::factory()->create();
        $this->rule($admin, 'v2', ['default' => '1.000000'], 2);
        $payload = ['store_id' => $store->id, 'target_date' => '2026-11-02', 'rule_version' => 'v2'];

        $this->actingAs($admin)->postJson('/api/demand-forecasts', $payload)->assertOk()
            ->assertJsonPath('data.items.0.status', 'UNAVAILABLE')->assertJsonPath('data.items.0.forecast_quantity', null);
        $this->rule($admin, 'v3', ['default' => '1.000000'], 2);
        $this->actingAs($admin)->postJson('/api/demand-forecasts', array_merge($payload, ['rule_version' => 'v3', 'fallbacks' => [['product_id' => $product->id, 'quantity' => '1.555', 'reason' => '新商品の手入力予測']]]))
            ->assertOk()->assertJsonPath('data.items.0.status', 'FALLBACK')->assertJsonPath('data.items.0.forecast_quantity', '1.555');
    }

    private function aggregate(Store $store, Product $product, string $date, string $quantity): void
    {
        DailyProductDemandAggregate::query()->create(['store_id' => $store->id, 'product_id' => $product->id, 'business_date' => $date, 'weekday' => 1, 'month' => 10, 'sold_quantity' => $quantity, 'data_status' => $quantity === '0.000' ? 'ZERO' : 'OBSERVED', 'aggregated_at' => now(), 'range_start' => $date, 'range_end' => $date]);
    }

    private function factor(Store $store, User $user, string $date): DemandFactorCalendarEntry
    {
        return DemandFactorCalendarEntry::query()->create(['store_id' => $store->id, 'business_date' => $date, 'weekday' => 1, 'record_type' => 'FORECAST', 'weather_code' => 'RAIN', 'promotion_flag' => false, 'source' => 'MANUAL', 'created_by' => $user->id, 'updated_by' => $user->id]);
    }

    /** @param array<string, mixed> $coefficients */
    private function rule(User $user, string $version, array $coefficients, int $minimum = 3): void
    {
        $this->actingAs($user)->postJson('/api/forecast-rules', ['version' => $version, 'name' => '同曜日中央値', 'lookback_days' => 60, 'recent_sample_count' => 4, 'minimum_sample_count' => $minimum, 'coefficients_json' => $coefficients, 'status' => 'APPROVED'])->assertCreated();
    }

    private function user(): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('code', 'ADMIN')->firstOrFail());

        return $user;
    }

    private function store(): Store
    {
        return Store::query()->create(['code' => 'MAIN', 'name' => '本店', 'active' => true]);
    }
}
