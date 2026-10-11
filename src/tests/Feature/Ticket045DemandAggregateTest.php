<?php

namespace Tests\Feature;

use App\Enums\SaleStatus;
use App\Models\DemandFactorCalendarEntry;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Ticket045DemandAggregateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    public function test_rebuild_uses_confirmed_sales_jst_boundary_and_distinguishes_zero_missing(): void
    {
        $user = $this->user();
        $store = $this->store();
        $product = Product::factory()->create();
        $this->factor($store, $user, '2026-10-02', ['weather_code' => 'RAIN', 'season_code' => 'AUTUMN', 'maximum_temperature_c' => '18.00', 'event_code' => 'SALE', 'promotion_flag' => true]);
        $this->factor($store, $user, '2026-10-03');
        $this->sale($product, '2026-10-01T15:00:00Z', SaleStatus::Confirmed, '2.500');
        $this->sale($product, '2026-10-02T10:00:00Z', SaleStatus::Draft, '9.000');
        $this->sale($product, '2026-10-02T11:00:00Z', SaleStatus::Cancelled, '8.000');

        $payload = ['store_id' => $store->id, 'from' => '2026-10-01', 'to' => '2026-10-04'];
        $this->actingAs($user)->postJson('/api/demand-aggregates/rebuild', $payload)->assertOk()->assertJsonPath('data.rows', 4);
        $this->actingAs($user)->postJson('/api/demand-aggregates/rebuild', $payload)->assertOk();
        $this->assertDatabaseCount('daily_product_demand_aggregates', 4);
        $this->assertDatabaseHas('daily_product_demand_aggregates', ['business_date' => '2026-10-02', 'sold_quantity' => 2.5, 'data_status' => 'OBSERVED', 'weather_code' => 'RAIN', 'temperature_band' => 'MILD']);
        $this->assertDatabaseHas('daily_product_demand_aggregates', ['business_date' => '2026-10-03', 'sold_quantity' => 0, 'data_status' => 'ZERO']);
        $this->assertDatabaseHas('daily_product_demand_aggregates', ['business_date' => '2026-10-04', 'sold_quantity' => null, 'data_status' => 'MISSING']);
    }

    public function test_axes_counts_missing_and_csv_preserves_status(): void
    {
        $user = $this->user('REVIEWER');
        $store = $this->store();
        $product = Product::factory()->create();
        $admin = $this->user();
        $this->factor($store, $admin, '2026-10-05', ['weather_code' => 'SUNNY']);
        $this->actingAs($admin)->postJson('/api/demand-aggregates/rebuild', ['store_id' => $store->id, 'from' => '2026-10-05', 'to' => '2026-10-06'])->assertOk();

        $query = ['store_id' => $store->id, 'product_id' => $product->id, 'from' => '2026-10-05', 'to' => '2026-10-06'];
        $this->actingAs($user)->getJson('/api/demand-aggregates?'.http_build_query($query))->assertOk()
            ->assertJsonPath('meta.sample_count', 1)->assertJsonPath('meta.missing_count', 1);
        $this->actingAs($user)->getJson('/api/demand-aggregates?'.http_build_query($query + ['group_by' => 'weather_code']))->assertOk()
            ->assertJsonFragment(['sample_count' => 1, 'missing_count' => 0, 'total_quantity' => '0.000']);
        $this->actingAs($user)->get('/api/demand-aggregates.csv?'.http_build_query($query))->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')->assertSee('ZERO')->assertSee('MISSING');
    }

    private function sale(Product $product, string $soldAt, SaleStatus $status, string $quantity): void
    {
        $sale = Sale::factory()->create(['sold_at' => $soldAt, 'status' => $status]);
        SaleItem::factory()->create(['sale_id' => $sale->id, 'product_id' => $product->id, 'quantity' => $quantity]);
    }

    /** @param array<string, mixed> $extra */
    private function factor(Store $store, User $user, string $date, array $extra = []): void
    {
        DemandFactorCalendarEntry::query()->create(array_merge(['store_id' => $store->id, 'business_date' => $date, 'weekday' => 1, 'record_type' => 'ACTUAL', 'source' => 'TEST', 'created_by' => $user->id, 'updated_by' => $user->id], $extra));
    }

    private function user(string $role = 'ADMIN'): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('code', $role)->firstOrFail());

        return $user;
    }

    private function store(): Store
    {
        return Store::query()->create(['code' => 'MAIN', 'name' => '本店', 'active' => true]);
    }
}
