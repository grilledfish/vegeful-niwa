<?php

namespace Tests\Feature;

use App\Enums\RecipeType;
use App\Enums\RecipeVersionStatus;
use App\Models\AuditLog;
use App\Models\Ingredient;
use App\Models\Product;
use App\Models\Recipe;
use App\Models\RecipeVersion;
use App\Models\RecipeVersionItem;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItemCost;
use App\Models\StockMovement;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OperationalHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('code', $role)->firstOrFail());

        return $user;
    }

    public function test_moving_average_cost_requires_admin_dedicated_action_and_audit(): void
    {
        $ingredient = Ingredient::factory()->create(['moving_avg_cost' => '12.3456']);
        $owner = $this->user('OWNER');
        $this->actingAs($owner)->patchJson("/api/ingredients/{$ingredient->id}", ['moving_avg_cost' => '99.9999'])->assertOk();
        $this->assertSame('12.3456', $ingredient->fresh()->moving_avg_cost);
        $this->actingAs($owner)->postJson("/api/ingredients/{$ingredient->id}/adjust-moving-average-cost", ['new_cost' => '99.9999', 'reason' => '棚卸差異'])->assertForbidden();

        $admin = $this->user('ADMIN');
        $this->actingAs($admin)->postJson("/api/ingredients/{$ingredient->id}/adjust-moving-average-cost", ['new_cost' => '99.9999', 'reason' => '棚卸差異'])->assertOk()->assertJsonPath('data.moving_avg_cost', '99.9999');
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertDatabaseHas('audit_logs', ['auditable_type' => 'INGREDIENT', 'auditable_id' => $ingredient->id, 'action' => 'ADJUST']);
    }

    public function test_inventory_adjustment_is_admin_only(): void
    {
        $ingredient = Ingredient::factory()->create();
        $payload = ['ingredient_id' => $ingredient->id, 'quantity' => '1.000', 'business_date' => '2026-09-08', 'occurred_at' => '2026-09-08T10:00:00+09:00', 'reason' => '実棚差異'];
        foreach (['OWNER', 'BUYER', 'INPUT', 'REVIEWER', 'USER'] as $role) {
            $this->actingAs($this->user($role))->postJson('/api/inventory-adjustments', $payload, ['Idempotency-Key' => 'adjust-'.$role])->assertForbidden();
        }
        $this->actingAs($this->user('ADMIN'))->postJson('/api/inventory-adjustments', $payload, ['Idempotency-Key' => 'adjust-admin'])->assertCreated();
    }

    public function test_negative_sale_requires_reason_and_is_audited_without_duplicate_on_retry(): void
    {
        $admin = $this->user('ADMIN');
        $ingredient = Ingredient::factory()->create(['moving_avg_cost' => '10.0000']);
        $recipe = Recipe::factory()->create(['type' => RecipeType::Standard, 'created_by' => $admin->id]);
        $version = RecipeVersion::factory()->create(['recipe_id' => $recipe->id, 'version_no' => 1, 'status' => RecipeVersionStatus::Active, 'published_at' => now(), 'created_by' => $admin->id]);
        RecipeVersionItem::factory()->create(['recipe_version_id' => $version->id, 'ingredient_id' => $ingredient->id, 'quantity' => '2.000']);
        $product = Product::factory()->create(['standard_recipe_id' => $recipe->id]);
        $saleId = $this->actingAs($admin)->postJson('/api/sales', ['sold_at' => '2026-09-08T10:00:00+09:00'])->json('data.id');
        $this->actingAs($admin)->postJson("/api/sales/{$saleId}/items", ['product_id' => $product->id, 'quantity' => '1.000'])->assertCreated();
        $this->actingAs($admin)->postJson("/api/sales/{$saleId}/confirm", [], ['Idempotency-Key' => 'negative-sale-1'])->assertUnprocessable();
        $this->assertSame(0, StockMovement::query()->count());

        $this->actingAs($admin)->patchJson("/api/sales/{$saleId}", ['negative_stock_reason' => '入荷前の緊急販売'])->assertOk();
        $this->actingAs($admin)->postJson("/api/sales/{$saleId}/confirm", [], ['Idempotency-Key' => 'negative-sale-1'])->assertOk();
        $saleItemId = Sale::findOrFail($saleId)->items()->firstOrFail()->id;
        $this->assertDatabaseHas('stock_movements', ['quantity' => '-2.000', 'reason' => '販売 #'.$saleId.' 明細 #'.$saleItemId.' / 負在庫: 入荷前の緊急販売']);
        $auditCount = AuditLog::query()->where('auditable_type', 'SALE')->where('auditable_id', $saleId)->count();
        $this->actingAs($admin)->postJson("/api/sales/{$saleId}/confirm", [], ['Idempotency-Key' => 'negative-sale-1'])->assertOk();
        $this->assertSame($auditCount, AuditLog::query()->where('auditable_type', 'SALE')->where('auditable_id', $saleId)->count());
    }

    public function test_moving_average_adjustment_does_not_change_sale_snapshot(): void
    {
        $admin = $this->user('ADMIN');
        $ingredient = Ingredient::factory()->create(['moving_avg_cost' => '10.0000']);
        StockMovement::query()->create(['ingredient_id' => $ingredient->id, 'movement_type' => 'ADJUSTMENT', 'quantity' => '5.000', 'unit_cost' => '10.0000', 'reference_type' => 'TEST', 'reference_id' => 991, 'occurred_at' => now(), 'business_date' => '2026-09-08', 'reason' => '初期在庫', 'created_by' => $admin->id]);
        $recipe = Recipe::factory()->create(['type' => RecipeType::Standard, 'created_by' => $admin->id]);
        $version = RecipeVersion::factory()->create(['recipe_id' => $recipe->id, 'version_no' => 1, 'status' => RecipeVersionStatus::Active, 'published_at' => now(), 'created_by' => $admin->id]);
        RecipeVersionItem::factory()->create(['recipe_version_id' => $version->id, 'ingredient_id' => $ingredient->id, 'quantity' => '1.000']);
        $product = Product::factory()->create(['standard_recipe_id' => $recipe->id]);
        $saleId = $this->actingAs($admin)->postJson('/api/sales', ['sold_at' => '2026-09-08T10:00:00+09:00'])->json('data.id');
        $this->actingAs($admin)->postJson("/api/sales/{$saleId}/items", ['product_id' => $product->id, 'quantity' => '1.000'])->assertCreated();
        $this->actingAs($admin)->postJson("/api/sales/{$saleId}/confirm", [], ['Idempotency-Key' => 'snapshot-1'])->assertOk();
        $snapshot = SaleItemCost::query()->sole()->cost;
        $this->actingAs($admin)->postJson("/api/ingredients/{$ingredient->id}/adjust-moving-average-cost", ['new_cost' => '99.9999', 'reason' => '原価訂正'])->assertOk();
        $this->assertSame($snapshot, SaleItemCost::query()->sole()->fresh()->cost);
        $this->assertSame('10.00', $snapshot === null ? '' : $snapshot);
    }
}
