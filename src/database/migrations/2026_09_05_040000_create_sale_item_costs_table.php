<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sale_item_costs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sale_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ingredient_id')->constrained()->restrictOnDelete();
            $table->foreignId('recipe_version_item_id')->nullable()->constrained()->restrictOnDelete();
            $table->decimal('quantity', 14, 3);
            $table->decimal('unit_cost', 14, 4);
            $table->decimal('cost', 14, 2);
            $table->timestampsTz();
            $table->unique(['sale_item_id', 'ingredient_id']);
        });

        if (DB::getDriverName() === 'sqlite') {
            DB::statement("CREATE TRIGGER sale_item_costs_values_check_insert BEFORE INSERT ON sale_item_costs WHEN NEW.quantity <= 0 OR NEW.unit_cost < 0 OR NEW.cost < 0 BEGIN SELECT RAISE(ABORT, 'invalid sale item cost values'); END");
            DB::statement("CREATE TRIGGER sale_item_costs_values_check_update BEFORE UPDATE ON sale_item_costs WHEN NEW.quantity <= 0 OR NEW.unit_cost < 0 OR NEW.cost < 0 BEGIN SELECT RAISE(ABORT, 'invalid sale item cost values'); END");
        } else {
            DB::statement('ALTER TABLE sale_item_costs ADD CONSTRAINT sale_item_costs_quantity_positive CHECK (quantity > 0)');
            DB::statement('ALTER TABLE sale_item_costs ADD CONSTRAINT sale_item_costs_unit_cost_nonnegative CHECK (unit_cost >= 0)');
            DB::statement('ALTER TABLE sale_item_costs ADD CONSTRAINT sale_item_costs_cost_nonnegative CHECK (cost >= 0)');
        }

        DB::statement("CREATE UNIQUE INDEX stock_movements_sale_item_ingredient_unique ON stock_movements (reference_type, reference_id, ingredient_id) WHERE movement_type = 'SALE' AND reference_type = 'SALE_ITEM'");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS stock_movements_sale_item_ingredient_unique');
        Schema::dropIfExists('sale_item_costs');
    }
};
