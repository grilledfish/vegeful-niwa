<?php

namespace Tests\Feature;

use App\Models\DemandFactorCalendarEntry;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Ticket044DemandFactorCalendarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    public function test_forecast_and_actual_are_separate_and_weekday_uses_business_date(): void
    {
        $user = $this->user('BUYER');
        $store = $this->store();
        $payload = $this->payload($store);

        $this->actingAs($user)->postJson('/api/demand-factors', $payload)->assertCreated()
            ->assertJsonPath('data.business_date', '2026-10-05')->assertJsonPath('data.weekday', 1);
        $this->actingAs($user)->postJson('/api/demand-factors', array_merge($payload, ['record_type' => 'ACTUAL', 'source' => 'MANUAL_ACTUAL']))->assertCreated();

        $this->assertDatabaseCount('demand_factor_calendar_entries', 2);
        $this->assertSame(['ACTUAL', 'FORECAST'], DemandFactorCalendarEntry::query()->orderBy('record_type')->pluck('record_type')->all());
    }

    public function test_unique_checks_foreign_key_and_permissions(): void
    {
        $buyer = $this->user('BUYER');
        $payload = $this->payload($this->store());
        $this->actingAs($buyer)->postJson('/api/demand-factors', $payload)->assertCreated();
        $this->actingAs($buyer)->postJson('/api/demand-factors', $payload)->assertUnprocessable();
        $this->actingAs($this->user('REVIEWER'))->postJson('/api/demand-factors', $payload + ['business_date' => '2026-10-06'])->assertForbidden();
        $this->actingAs($buyer)->postJson('/api/demand-factors', $payload + ['store_id' => 999999])->assertUnprocessable();
        $this->actingAs($buyer)->postJson('/api/demand-factors', $payload + ['record_type' => 'OTHER'])->assertUnprocessable();

        $this->expectException(QueryException::class);
        DB::table('demand_factor_calendar_entries')->insert(array_merge($payload, ['business_date' => '2026-10-09', 'weekday' => 8, 'created_by' => $buyer->id, 'updated_by' => $buyer->id, 'created_at' => now(), 'updated_at' => now()]));
    }

    public function test_csv_success_partial_failure_resend_and_audit(): void
    {
        $user = $this->user('ADMIN');
        $store = $this->store();
        $header = 'store_id,business_date,record_type,weather_code,minimum_temperature_c,maximum_temperature_c,season_code,event_code,event_note,promotion_flag,source';
        $valid = "{$store->id},2026-10-07,FORECAST,RAIN,12.5,18.0,AUTUMN,SALE,雨天セール,true,CSV";

        $this->actingAs($user)->post('/api/demand-factors/import', ['csv' => UploadedFile::fake()->createWithContent('factors.csv', "{$header}\n{$valid}\n")])
            ->assertOk()->assertJsonPath('data.succeeded', 1)->assertJsonPath('data.rows.0.status', 'CREATED');
        $this->actingAs($user)->post('/api/demand-factors/import', ['csv' => UploadedFile::fake()->createWithContent('factors.csv', "{$header}\n{$valid}\n")])
            ->assertOk()->assertJsonPath('data.rows.0.status', 'UPDATED');

        $invalid = '999999,2026-10-08,ACTUAL,SUNNY,20,10,AUTUMN,,,,CSV';
        $this->actingAs($user)->post('/api/demand-factors/import', ['csv' => UploadedFile::fake()->createWithContent('partial.csv', "{$header}\n{$valid}\n{$invalid}\n")])
            ->assertStatus(207)->assertJsonPath('data.succeeded', 1)->assertJsonPath('data.failed', 1)->assertJsonPath('data.rows.1.status', 'FAILED');

        $this->assertDatabaseCount('demand_factor_calendar_entries', 1);
        $this->assertDatabaseCount('audit_logs', 3);
    }

    /** @return array<string, mixed> */
    private function payload(Store $store): array
    {
        return ['store_id' => $store->id, 'business_date' => '2026-10-05', 'record_type' => 'FORECAST', 'weather_code' => 'SUNNY', 'minimum_temperature_c' => '10.00', 'maximum_temperature_c' => '20.00', 'season_code' => 'AUTUMN', 'event_code' => 'HOLIDAY', 'event_note' => '秋祭り', 'promotion_flag' => true, 'source' => 'MANUAL'];
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('code', $role)->firstOrFail());

        return $user;
    }

    private function store(): Store
    {
        return Store::query()->create(['code' => fake()->unique()->lexify('STORE-????'), 'name' => '本店', 'active' => true]);
    }
}
