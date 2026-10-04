<?php

namespace Tests\Feature;

use App\Models\DailyProductDemandAggregate;
use App\Models\DemandForecastEvaluation;
use App\Models\DemandForecastItem;
use App\Models\DemandForecastRule;
use App\Models\DemandForecastRun;
use App\Models\Product;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Ticket047ForecastEvaluationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    public function test_decision_and_evaluation_keep_three_values_and_history(): void
    {
        [$user, $run, $item, $actual] = $this->scenario('8.000');
        $this->actingAs($user)->postJson("/api/demand-forecast-items/{$item->id}/decision", ['quantity' => '9.000'])->assertUnprocessable();
        $this->actingAs($user)->postJson("/api/demand-forecast-items/{$item->id}/decision", ['quantity' => '9.000', 'reason' => '店頭イベント'])->assertCreated();

        $this->actingAs($user)->postJson("/api/demand-forecasts/{$run->id}/evaluate")->assertOk()->assertJsonPath('data.created', 1);
        $evaluation = DemandForecastEvaluation::query()->firstOrFail();
        $this->assertSame('10.000', $evaluation->system_forecast_quantity);
        $this->assertSame('9.000', $evaluation->adopted_quantity);
        $this->assertSame('8.000', $evaluation->actual_quantity);
        $this->assertSame('-1.000', $evaluation->signed_error);
        $this->assertSame('1.000', $evaluation->absolute_error);
        $this->assertSame('0.125000', $evaluation->error_rate);
        $this->actingAs($user)->postJson("/api/demand-forecasts/{$run->id}/evaluate")->assertJsonPath('data.replayed', 1);

        $actual->update(['sold_quantity' => '7.000']);
        $this->actingAs($user)->postJson("/api/demand-forecasts/{$run->id}/evaluate")->assertJsonPath('data.created', 1);
        $this->assertDatabaseCount('demand_forecast_evaluations', 2);
        $this->assertSame(1, DemandForecastEvaluation::query()->where('current', true)->count());
    }

    public function test_actual_zero_rate_group_warning_permission_and_csv(): void
    {
        [$admin, $run] = $this->scenario('0.000');
        $this->actingAs($admin)->postJson("/api/demand-forecasts/{$run->id}/evaluate")->assertOk();
        $this->assertNull(DemandForecastEvaluation::query()->firstOrFail()->error_rate);
        $reviewer = $this->user('REVIEWER');
        $this->actingAs($reviewer)->getJson('/api/demand-forecast-evaluations?group_by=weekday')->assertOk()
            ->assertJsonPath('data.0.sample_count', 1)->assertJsonPath('data.0.small_sample_warning', true);
        $this->actingAs($reviewer)->get('/api/demand-forecast-evaluations.csv')->assertOk()->assertSee('system_forecast');
        $this->actingAs($this->user('USER'))->getJson('/api/demand-forecast-evaluations')->assertForbidden();
    }

    /** @return array{User, DemandForecastRun, DemandForecastItem, DailyProductDemandAggregate} */
    private function scenario(string $actualQuantity): array
    {
        $user = $this->user();
        $store = Store::query()->create(['code' => 'MAIN', 'name' => '本店', 'active' => true]);
        $product = Product::factory()->create();
        $rule = DemandForecastRule::query()->create(['version' => fake()->unique()->word(), 'name' => 'テスト', 'lookback_days' => 30, 'recent_sample_count' => 4, 'minimum_sample_count' => 1, 'coefficients_json' => ['default' => '1'], 'status' => 'APPROVED', 'approved_by' => $user->id, 'approved_at' => now()]);
        $run = DemandForecastRun::query()->create(['store_id' => $store->id, 'target_date' => '2026-09-28', 'rule_id' => $rule->id, 'rule_version' => $rule->version, 'reference_from' => '2026-08-28', 'reference_to' => '2026-09-27', 'frozen_at' => now(), 'executed_by' => $user->id, 'factor_snapshot_json' => ['weather_code' => 'RAIN']]);
        $item = DemandForecastItem::query()->create(['run_id' => $run->id, 'product_id' => $product->id, 'status' => 'READY', 'sample_count' => 4, 'base_quantity' => '10.000', 'correction_factor' => '1.000000', 'corrected_quantity' => '10.000', 'forecast_quantity' => '10.000', 'reason' => '中央値', 'evidence_snapshot_json' => []]);
        $actual = DailyProductDemandAggregate::query()->create(['store_id' => $store->id, 'product_id' => $product->id, 'business_date' => '2026-09-28', 'weekday' => 1, 'month' => 9, 'sold_quantity' => $actualQuantity, 'data_status' => $actualQuantity === '0.000' ? 'ZERO' : 'OBSERVED', 'aggregated_at' => now(), 'range_start' => '2026-09-28', 'range_end' => '2026-09-28']);

        return [$user, $run, $item, $actual];
    }

    private function user(string $role = 'ADMIN'): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('code', $role)->firstOrFail());

        return $user;
    }
}
