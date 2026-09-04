<?php

namespace Tests\Feature;

use App\Models\Ingredient;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class IngredientMasterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    private function user(string $role = 'ADMIN'): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::where('code', $role)->firstOrFail());

        return $user;
    }

    private function payload(array $overrides = []): array
    {
        return array_merge(['ingredient_code' => 'ING-001', 'name' => '小松菜', 'base_unit' => 'g', 'standard_cost' => '0.1200', 'moving_avg_cost' => '0.1250', 'minimum_stock' => '1000.000', 'safety_stock' => '500.000', 'active' => true], $overrides);
    }

    public function test_list_returns_active_ingredients(): void
    {
        Ingredient::factory()->create(['ingredient_code' => 'I-A']);
        Ingredient::factory()->create(['active' => false]);
        $this->actingAs($this->user())->getJson('/api/ingredients')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.ingredient_code', 'I-A');
    }

    public function test_detail_is_returned(): void
    {
        $item = Ingredient::factory()->create();
        $this->actingAs($this->user())->getJson("/api/ingredients/{$item->id}")->assertOk()->assertJsonPath('data.id', $item->id);
    }

    public function test_ingredient_can_be_created_with_exact_decimal_strings(): void
    {
        $this->actingAs($this->user())->postJson('/api/ingredients', $this->payload())->assertCreated()->assertJsonPath('data.standard_cost', '0.1200')->assertJsonPath('data.minimum_stock', '1000.000');
    }

    public function test_ingredient_can_be_updated(): void
    {
        $item = Ingredient::factory()->create(['ingredient_code' => 'ING-001']);
        $this->actingAs($this->user())->putJson("/api/ingredients/{$item->id}", $this->payload(['name' => '更新材料']))->assertOk()->assertJsonPath('data.name', '更新材料');
    }

    public function test_duplicate_code_is_rejected(): void
    {
        Ingredient::factory()->create(['ingredient_code' => 'ING-001']);
        $this->actingAs($this->user())->postJson('/api/ingredients', $this->payload())->assertUnprocessable()->assertJsonValidationErrors('ingredient_code');
    }

    #[DataProvider('negativeFields')]
    public function test_negative_values_are_rejected(string $field): void
    {
        $this->actingAs($this->user())->postJson('/api/ingredients', $this->payload([$field => '-0.001']))->assertUnprocessable()->assertJsonValidationErrors($field);
    }

    public static function negativeFields(): array
    {
        return [['standard_cost'], ['moving_avg_cost'], ['minimum_stock'], ['safety_stock']];
    }

    public function test_ingredient_can_be_deactivated(): void
    {
        $item = Ingredient::factory()->create();
        $this->actingAs($this->user())->patchJson("/api/ingredients/{$item->id}", ['active' => false])->assertOk();
        $this->assertFalse($item->fresh()->active);
    }

    public function test_unauthenticated_access_is_rejected(): void
    {
        $this->getJson('/api/ingredients')->assertUnauthorized();
    }

    public function test_user_role_is_forbidden(): void
    {
        $this->actingAs($this->user('USER'))->getJson('/api/ingredients')->assertForbidden();
    }

    public function test_buyer_can_manage_ingredients(): void
    {
        $user = $this->user('BUYER');
        $created = $this->actingAs($user)->postJson('/api/ingredients', $this->payload())->assertCreated()->json('data.id');
        $this->actingAs($user)->patchJson("/api/ingredients/{$created}", ['active' => false])->assertOk();
    }

    public function test_database_rejects_negative_values(): void
    {
        $this->expectException(QueryException::class);
        DB::table('ingredients')->insert(array_merge($this->payload(['moving_avg_cost' => '-1']), ['created_at' => now(), 'updated_at' => now()]));
    }
}
