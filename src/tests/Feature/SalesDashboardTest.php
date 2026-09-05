<?php

namespace Tests\Feature;

use App\Enums\SaleStatus;
use App\Models\Ingredient;
use App\Models\Product;
use App\Models\RecipeVersionItem;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleItemCost;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesDashboardTest extends TestCase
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
        $user->roles()->attach(Role::query()->where('code', $role)->firstOrFail());

        return $user;
    }

    private function recordSale(User $user, string $jstSoldAt, array $lines, SaleStatus $status = SaleStatus::Confirmed): Sale
    {
        $sale = Sale::factory()->create([
            'sold_at' => CarbonImmutable::parse($jstSoldAt, 'Asia/Tokyo')->utc(),
            'status' => $status,
            'created_by' => $user->id,
            'confirmed_by' => $status === SaleStatus::Confirmed ? $user->id : null,
            'confirmed_at' => $status === SaleStatus::Confirmed ? now() : null,
        ]);
        foreach ($lines as $line) {
            $item = SaleItem::factory()->create([
                'sale_id' => $sale->id,
                'product_id' => $line['product']->id,
                'quantity' => $line['quantity'],
                'unit_price' => $line['unit_price'] ?? '100.00',
                'amount' => $line['amount'],
            ]);
            if (isset($line['cost'])) {
                SaleItemCost::factory()->create([
                    'sale_item_id' => $item->id,
                    'ingredient_id' => ($line['ingredient'] ?? Ingredient::factory()->create())->id,
                    'quantity' => '1.000',
                    'unit_cost' => $line['cost'],
                    'cost' => $line['cost'],
                ]);
            }
        }

        return $sale;
    }

    private function dashboardGet(User $user, string $endpoint, string $from = '2026-09-01', string $to = '2026-09-30')
    {
        return $this->actingAs($user)->getJson("/api/dashboard/{$endpoint}?from={$from}&to={$to}");
    }

    public function test_summary_aggregates_confirmed_sales_and_excludes_drafts(): void
    {
        $user = $this->user();
        $product = Product::factory()->create();
        $ingredient = Ingredient::factory()->create();
        $this->recordSale($user, '2026-09-05 12:00:00', [['product' => $product, 'quantity' => '2.500', 'amount' => '1000.00', 'cost' => '400.00', 'ingredient' => $ingredient]]);
        $this->recordSale($user, '2026-09-05 13:00:00', [['product' => $product, 'quantity' => '9.000', 'amount' => '9000.00', 'cost' => '100.00']], SaleStatus::Draft);

        $this->dashboardGet($user, 'sales-summary')->assertOk()
            ->assertJsonPath('data.current.sales_amount', '1000.00')
            ->assertJsonPath('data.current.total_cost', '400.00')
            ->assertJsonPath('data.current.gross_profit', '600.00')
            ->assertJsonPath('data.current.gross_margin_percent', '60.00')
            ->assertJsonPath('data.current.quantity', '2.500')
            ->assertJsonPath('data.current.sale_count', 1);
    }

    public function test_cost_uses_snapshots_without_duplicate_sales_when_item_has_multiple_costs(): void
    {
        $user = $this->user();
        $product = Product::factory()->create();
        $sale = $this->recordSale($user, '2026-09-10 10:00:00', [['product' => $product, 'quantity' => '1.000', 'amount' => '500.00', 'cost' => '100.00']]);
        SaleItemCost::factory()->create(['sale_item_id' => $sale->items()->first()->id, 'ingredient_id' => Ingredient::factory()->create()->id, 'cost' => '50.00']);

        $this->dashboardGet($user, 'sales-summary')->assertOk()
            ->assertJsonPath('data.current.sales_amount', '500.00')
            ->assertJsonPath('data.current.total_cost', '150.00')
            ->assertJsonPath('data.current.gross_profit', '350.00');
    }

    public function test_daily_and_monthly_breakdowns_are_correct(): void
    {
        $user = $this->user();
        $product = Product::factory()->create();
        $this->recordSale($user, '2026-08-31 18:00:00', [['product' => $product, 'quantity' => '1.000', 'amount' => '100.00', 'cost' => '40.00']]);
        $this->recordSale($user, '2026-09-01 10:00:00', [['product' => $product, 'quantity' => '2.000', 'amount' => '300.00', 'cost' => '120.00']]);
        $this->recordSale($user, '2026-09-01 18:00:00', [['product' => $product, 'quantity' => '1.500', 'amount' => '200.00', 'cost' => '50.00']]);

        $this->dashboardGet($user, 'sales-daily', '2026-08-01', '2026-09-30')->assertOk()
            ->assertJsonPath('data.0.date', '2026-08-31')->assertJsonPath('data.0.sales_amount', '100.00')
            ->assertJsonPath('data.1.date', '2026-09-01')->assertJsonPath('data.1.sales_amount', '500.00')
            ->assertJsonPath('data.1.cost', '170.00')->assertJsonPath('data.1.total_cost', '170.00')->assertJsonPath('data.1.quantity', '3.500')
            ->assertJsonPath('data.1.sale_count', 2);
        $this->dashboardGet($user, 'sales-monthly', '2026-08-01', '2026-09-30')->assertOk()
            ->assertJsonPath('data.0.month', '2026-08')->assertJsonPath('data.0.sales_amount', '100.00')
            ->assertJsonPath('data.1.month', '2026-09')->assertJsonPath('data.1.sales_amount', '500.00');
    }

    public function test_product_breakdown_is_sorted_by_sales_and_counts_distinct_sales(): void
    {
        $user = $this->user();
        $first = Product::factory()->create(['name' => '商品A']);
        $second = Product::factory()->create(['name' => '商品B']);
        $this->recordSale($user, '2026-09-05 10:00:00', [
            ['product' => $first, 'quantity' => '2.000', 'amount' => '200.00', 'cost' => '80.00'],
            ['product' => $second, 'quantity' => '3.000', 'amount' => '600.00', 'cost' => '250.00'],
        ]);
        $this->recordSale($user, '2026-09-06 10:00:00', [['product' => $second, 'quantity' => '1.000', 'amount' => '200.00', 'cost' => '50.00']]);

        $this->dashboardGet($user, 'products')->assertOk()
            ->assertJsonCount(2, 'data')->assertJsonPath('data.0.product_id', $second->id)
            ->assertJsonPath('data.0.quantity', '4.000')->assertJsonPath('data.0.sales_amount', '800.00')
            ->assertJsonPath('data.0.total_cost', '300.00')->assertJsonPath('data.0.gross_profit', '500.00')
            ->assertJsonPath('data.0.sale_count', 2)->assertJsonPath('data.1.product_id', $first->id);
    }

    public function test_top_products_obeys_validated_limit(): void
    {
        $user = $this->user();
        foreach (['100.00', '300.00', '200.00'] as $amount) {
            $this->recordSale($user, '2026-09-05 10:00:00', [['product' => Product::factory()->create(), 'quantity' => '1.000', 'amount' => $amount, 'cost' => '10.00']]);
        }
        $this->actingAs($user)->getJson('/api/dashboard/top-products?from=2026-09-01&to=2026-09-30&limit=2')->assertOk()
            ->assertJsonCount(2, 'data.by_sales')->assertJsonCount(2, 'data.by_gross_profit')
            ->assertJsonPath('data.by_sales.0.sales_amount', '300.00');
        $this->actingAs($user)->getJson('/api/dashboard/top-products?from=2026-09-01&to=2026-09-30&limit=101')->assertUnprocessable()->assertJsonValidationErrors('limit');
    }

    public function test_previous_period_and_changes_are_calculated_safely(): void
    {
        $user = $this->user();
        $product = Product::factory()->create();
        $this->recordSale($user, '2026-08-25 10:00:00', [['product' => $product, 'quantity' => '2.000', 'amount' => '500.00', 'cost' => '200.00']]);
        $this->recordSale($user, '2026-09-01 10:00:00', [['product' => $product, 'quantity' => '3.000', 'amount' => '1000.00', 'cost' => '400.00']]);

        $this->dashboardGet($user, 'sales-summary', '2026-09-01', '2026-09-07')->assertOk()
            ->assertJsonPath('data.previous_period.from', '2026-08-25')->assertJsonPath('data.previous_period.to', '2026-08-31')
            ->assertJsonPath('data.changes.sales_amount_percent', '100.00')
            ->assertJsonPath('data.changes.total_cost_percent', '100.00')
            ->assertJsonPath('data.changes.gross_profit_percent', '100.00')
            ->assertJsonPath('data.changes.quantity_percent', '50.00')
            ->assertJsonPath('data.changes.sale_count_percent', '0.00')
            ->assertJsonPath('data.changes.gross_margin_points', '0.00');
        $this->dashboardGet($user, 'sales-summary', '2026-10-01', '2026-10-07')->assertOk()
            ->assertJsonPath('data.changes.sales_amount_percent', null);
    }

    public function test_zero_data_and_zero_sales_return_safe_values(): void
    {
        $user = $this->user();
        $this->dashboardGet($user, 'sales-summary')->assertOk()
            ->assertJsonPath('data.current.sales_amount', '0.00')->assertJsonPath('data.current.total_cost', '0.00')
            ->assertJsonPath('data.current.gross_profit', '0.00')->assertJsonPath('data.current.gross_margin_percent', null)
            ->assertJsonPath('data.current.quantity', '0.000')->assertJsonPath('data.current.sale_count', 0);
        $this->dashboardGet($user, 'products')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_snapshot_cost_does_not_change_after_ingredient_or_recipe_changes(): void
    {
        $user = $this->user();
        $ingredient = Ingredient::factory()->create(['moving_avg_cost' => '100.0000']);
        $recipeItem = RecipeVersionItem::factory()->create(['ingredient_id' => $ingredient->id, 'quantity' => '1.000']);
        $product = Product::factory()->create();
        $sale = $this->recordSale($user, '2026-09-05 10:00:00', [['product' => $product, 'quantity' => '1.000', 'amount' => '500.00']]);
        SaleItemCost::factory()->create(['sale_item_id' => $sale->items()->first()->id, 'ingredient_id' => $ingredient->id, 'recipe_version_item_id' => $recipeItem->id, 'unit_cost' => '100.0000', 'cost' => '100.00']);
        $ingredient->update(['moving_avg_cost' => '999.0000']);
        $recipeItem->update(['quantity' => '9.000']);

        $this->dashboardGet($user, 'sales-summary')->assertOk()
            ->assertJsonPath('data.current.total_cost', '100.00')->assertJsonPath('data.current.gross_profit', '400.00');
    }

    public function test_jst_date_boundary_is_used_for_filter_and_grouping(): void
    {
        $user = $this->user();
        $product = Product::factory()->create();
        $this->recordSale($user, '2026-09-05 00:30:00', [['product' => $product, 'quantity' => '1.000', 'amount' => '250.00', 'cost' => '100.00']]);
        $this->recordSale($user, '2026-09-04 23:59:59', [['product' => $product, 'quantity' => '1.000', 'amount' => '50.00', 'cost' => '20.00']]);

        $this->dashboardGet($user, 'sales-daily', '2026-09-05', '2026-09-05')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.date', '2026-09-05')
            ->assertJsonPath('data.0.sales_amount', '250.00');
    }

    public function test_period_validation_rejects_invalid_and_oversized_ranges(): void
    {
        $user = $this->user();
        $this->dashboardGet($user, 'sales-summary', '2026-09-02', '2026-09-01')->assertUnprocessable()->assertJsonValidationErrors('to');
        $this->dashboardGet($user, 'sales-summary', '2025-01-01', '2026-01-02')->assertUnprocessable()->assertJsonValidationErrors('to');
        $this->actingAs($user)->getJson('/api/dashboard/sales-summary')->assertUnprocessable()->assertJsonValidationErrors(['from', 'to']);
    }

    public function test_dashboard_authorization_is_restricted_to_management_roles(): void
    {
        $url = '/api/dashboard/sales-summary?from=2026-09-01&to=2026-09-30';
        $this->getJson($url)->assertUnauthorized();
        foreach (['ADMIN', 'OWNER', 'REVIEWER'] as $role) {
            $this->actingAs($this->user($role))->getJson($url)->assertOk();
        }
        foreach (['INPUT', 'BUYER', 'USER'] as $role) {
            $this->actingAs($this->user($role))->getJson($url)->assertForbidden();
        }
    }
}
