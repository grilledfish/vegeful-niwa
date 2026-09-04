<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProductMasterTest extends TestCase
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
        return array_merge(['product_code' => 'PRD-001', 'name' => '青果スムージー', 'category_code' => 'SMOOTHIE', 'selling_price' => '650.00', 'tax_rate' => '0.0800', 'active' => true], $overrides);
    }

    public function test_list_returns_active_products_with_pagination_and_decimal_strings(): void
    {
        Product::factory()->create(['product_code' => 'B', 'active' => false]);
        Product::factory()->create(['product_code' => 'A', 'selling_price' => '123.40']);
        $this->actingAs($this->user())->getJson('/api/products')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.product_code', 'A')->assertJsonPath('data.0.selling_price', '123.40')->assertJsonPath('meta.total', 1);
    }

    public function test_list_supports_inactive_search_and_sort(): void
    {
        Product::factory()->create(['product_code' => 'ZZ-2', 'name' => '対象商品', 'active' => false]);
        Product::factory()->create(['product_code' => 'AA-1', 'name' => '別商品']);
        $this->actingAs($this->user())->getJson('/api/products?active=all&code=ZZ&name=対象&sort=name&direction=desc')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.product_code', 'ZZ-2');
    }

    public function test_detail_is_returned(): void
    {
        $item = Product::factory()->create();
        $this->actingAs($this->user())->getJson("/api/products/{$item->id}")->assertOk()->assertJsonPath('data.id', $item->id);
    }

    public function test_product_can_be_created(): void
    {
        $this->actingAs($this->user())->postJson('/api/products', $this->payload())->assertCreated()->assertJsonPath('data.tax_rate', '0.0800');
        $this->assertDatabaseHas('products', ['product_code' => 'PRD-001']);
    }

    public function test_product_can_be_updated_without_false_duplicate(): void
    {
        $item = Product::factory()->create(['product_code' => 'PRD-001']);
        $this->actingAs($this->user())->putJson("/api/products/{$item->id}", $this->payload(['name' => '更新商品']))->assertOk()->assertJsonPath('data.name', '更新商品');
    }

    public function test_duplicate_product_code_is_rejected(): void
    {
        Product::factory()->create(['product_code' => 'PRD-001']);
        $this->actingAs($this->user())->postJson('/api/products', $this->payload())->assertUnprocessable()->assertJsonValidationErrors('product_code');
    }

    public function test_negative_selling_price_is_rejected(): void
    {
        $this->actingAs($this->user())->postJson('/api/products', $this->payload(['selling_price' => '-0.01']))->assertUnprocessable()->assertJsonValidationErrors('selling_price');
    }

    public function test_product_can_be_deactivated(): void
    {
        $item = Product::factory()->create();
        $this->actingAs($this->user())->patchJson("/api/products/{$item->id}", ['active' => false])->assertOk()->assertJsonPath('data.active', false);
        $this->assertFalse($item->fresh()->active);
    }

    public function test_delete_route_does_not_exist(): void
    {
        $item = Product::factory()->create();
        $this->actingAs($this->user())->deleteJson("/api/products/{$item->id}")->assertMethodNotAllowed();
        $this->assertModelExists($item);
    }

    public function test_unauthenticated_access_is_rejected(): void
    {
        $this->getJson('/api/products')->assertUnauthorized();
    }

    public function test_user_role_is_forbidden(): void
    {
        $this->actingAs($this->user('USER'))->getJson('/api/products')->assertForbidden();
    }

    public function test_input_can_update_but_cannot_create(): void
    {
        $user = $this->user('INPUT');
        $item = Product::factory()->create();
        $this->actingAs($user)->patchJson("/api/products/{$item->id}", ['name' => '入力更新'])->assertOk();
        $this->actingAs($user)->postJson('/api/products', $this->payload())->assertForbidden();
    }

    public function test_database_rejects_negative_price(): void
    {
        $this->expectException(QueryException::class);
        DB::table('products')->insert($this->payload(['selling_price' => '-1.00', 'created_at' => now(), 'updated_at' => now()]));
    }

    public function test_database_rejects_null_required_value(): void
    {
        $this->expectException(QueryException::class);
        DB::table('products')->insert(['product_code' => 'NULL-1', 'name' => null, 'category_code' => 'X', 'selling_price' => 0, 'tax_rate' => 0, 'active' => true]);
    }
}
