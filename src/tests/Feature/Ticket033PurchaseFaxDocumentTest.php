<?php

namespace Tests\Feature;

use App\Enums\PurchaseStatus;
use App\Models\Ingredient;
use App\Models\Purchase;
use App\Models\PurchaseFaxDocument;
use App\Models\PurchaseItem;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierIngredientOrderSetting;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Ticket033PurchaseFaxDocumentTest extends TestCase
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

    private function purchase(PurchaseStatus $status = PurchaseStatus::Ordered, ?string $fax = '04-1234-5678'): Purchase
    {
        $supplier = Supplier::factory()->create(['fax_number' => $fax]);
        $ingredient = Ingredient::factory()->create(['ingredient_code' => 'VEG-001', 'name' => 'トマト', 'base_unit' => '個']);
        SupplierIngredientOrderSetting::query()->create([
            'supplier_id' => $supplier->id, 'ingredient_id' => $ingredient->id,
            'order_unit_type' => 'CASE', 'units_per_case' => '12.000',
            'minimum_order_quantity' => '1.000', 'order_quantity_increment' => '1.000',
            'default_coverage_days' => '1.500', 'active' => true,
        ]);
        $purchase = Purchase::factory()->create(['supplier_id' => $supplier->id, 'status' => $status, 'total_amount' => '6000.00']);
        PurchaseItem::factory()->create(['purchase_id' => $purchase->id, 'ingredient_id' => $ingredient->id, 'ordered_quantity' => '24.000', 'unit_price' => '250.0000', 'amount' => '6000.00']);

        return $purchase;
    }

    public function test_ordered_purchase_outputs_case_aware_fax_snapshot(): void
    {
        $purchase = $this->purchase();
        $response = $this->actingAs($this->user())->postJson("/api/purchases/{$purchase->id}/fax-document");

        $response->assertCreated()->assertJsonPath('data.status', 'GENERATED')
            ->assertJsonPath('data.fax_number', '0412345678')
            ->assertJsonPath('data.document.items.0.order_unit_type', 'CASE')
            ->assertJsonPath('data.document.items.0.order_units', '2.000')
            ->assertJsonPath('data.document.items.0.base_quantity', '24.000')
            ->assertJsonPath('data.output_count', 1);
    }

    public function test_reoutput_reuses_snapshot_and_only_increments_output_count(): void
    {
        $purchase = $this->purchase();
        $user = $this->user();
        $first = $this->actingAs($user)->postJson("/api/purchases/{$purchase->id}/fax-document")->assertCreated();
        $second = $this->actingAs($user)->postJson("/api/purchases/{$purchase->id}/fax-document")->assertOk();

        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $second->assertJsonPath('data.output_count', 2);
        $this->assertDatabaseCount('purchase_fax_documents', 1);
        $this->assertDatabaseCount('purchases', 1);
    }

    public function test_draft_or_missing_fax_number_cannot_be_output(): void
    {
        $this->actingAs($this->user())->postJson('/api/purchases/'.$this->purchase(PurchaseStatus::Draft)->id.'/fax-document')->assertUnprocessable();
        $this->actingAs($this->user())->postJson('/api/purchases/'.$this->purchase(PurchaseStatus::Ordered, null)->id.'/fax-document')->assertUnprocessable()->assertJsonValidationErrors('fax_number');
    }

    public function test_mark_sent_is_idempotent_and_print_page_uses_snapshot(): void
    {
        $purchase = $this->purchase();
        $user = $this->user();
        $id = $this->actingAs($user)->postJson("/api/purchases/{$purchase->id}/fax-document")->json('data.id');
        $headers = ['Idempotency-Key' => 'fax-sent-1'];

        $this->actingAs($user)->postJson("/api/purchase-fax-documents/{$id}/mark-sent", ['note' => '送信確認済み'], $headers)->assertOk()->assertJsonPath('data.status', 'SENT');
        $this->actingAs($user)->postJson("/api/purchase-fax-documents/{$id}/mark-sent", ['note' => '送信確認済み'], $headers)->assertOk();
        $this->assertSame(1, PurchaseFaxDocument::query()->whereNotNull('sent_at')->count());
        $this->actingAs($user)->get("/api/purchase-fax-documents/{$id}/print")->assertOk()->assertSee('トマト')->assertSee('FAX発注書');
    }

    public function test_reviewer_can_view_but_cannot_output_or_mark_sent(): void
    {
        $purchase = $this->purchase();
        $buyer = $this->user();
        $id = $this->actingAs($buyer)->postJson("/api/purchases/{$purchase->id}/fax-document")->json('data.id');
        $reviewer = $this->user('REVIEWER');

        $this->actingAs($reviewer)->getJson("/api/purchase-fax-documents/{$id}")->assertOk();
        $this->actingAs($reviewer)->postJson("/api/purchases/{$purchase->id}/fax-document")->assertForbidden();
        $this->actingAs($reviewer)->postJson("/api/purchase-fax-documents/{$id}/mark-sent", [], ['Idempotency-Key' => 'reviewer-forbidden'])->assertForbidden();
    }
}
