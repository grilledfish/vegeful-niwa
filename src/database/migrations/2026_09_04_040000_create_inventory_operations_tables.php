<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_counts', function (Blueprint $table): void {
            $table->id();
            $table->string('count_batch_no', 30)->unique();
            $table->string('status', 20)->default('DRAFT');
            $table->date('business_date');
            $table->timestampTz('counted_at');
            $table->text('remarks')->nullable();
            $table->foreignId('counted_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('confirmed_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('cancelled_at')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->timestampsTz();
        });

        Schema::create('inventory_count_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('inventory_count_id')->constrained()->restrictOnDelete();
            $table->foreignId('ingredient_id')->constrained()->restrictOnDelete();
            $table->decimal('theoretical_quantity', 14, 3);
            $table->decimal('actual_quantity', 14, 3);
            $table->decimal('difference_quantity', 14, 3);
            $table->string('unit', 10);
            $table->timestampsTz();
            $table->unique(['inventory_count_id', 'ingredient_id']);
        });

        Schema::create('wastes', function (Blueprint $table): void {
            $table->id();
            $table->string('waste_no', 30)->unique();
            $table->foreignId('ingredient_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 14, 3);
            $table->string('unit', 10);
            $table->decimal('unit_cost', 14, 4);
            $table->decimal('cost', 14, 2);
            $table->string('reason_code', 30);
            $table->text('reason_text')->nullable();
            $table->date('business_date');
            $table->timestampTz('wasted_at');
            $table->text('remarks')->nullable();
            $table->string('status', 20)->default('DRAFT');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('confirmed_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('cancelled_at')->nullable();
            $table->timestampsTz();
        });

        Schema::create('inventory_adjustments', function (Blueprint $table): void {
            $table->id();
            $table->string('adjustment_no', 30)->unique();
            $table->foreignId('ingredient_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 14, 3);
            $table->date('business_date');
            $table->timestampTz('occurred_at');
            $table->text('reason');
            $table->text('remarks')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('confirmed_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('confirmed_at');
            $table->timestampsTz();
        });

        $this->addChecksAndMovementIndexes();
    }

    private function addChecksAndMovementIndexes(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement("ALTER TABLE inventory_counts ADD CONSTRAINT inventory_counts_status_valid CHECK (status IN ('DRAFT','CONFIRMED','CANCELLED'))");
            DB::statement('ALTER TABLE inventory_count_items ADD CONSTRAINT inventory_count_items_actual_nonnegative CHECK (actual_quantity >= 0)');
            DB::statement("ALTER TABLE wastes ADD CONSTRAINT wastes_status_valid CHECK (status IN ('DRAFT','CONFIRMED','CANCELLED'))");
            DB::statement('ALTER TABLE wastes ADD CONSTRAINT wastes_quantity_positive CHECK (quantity > 0)');
            DB::statement('ALTER TABLE wastes ADD CONSTRAINT wastes_unit_cost_nonnegative CHECK (unit_cost >= 0)');
            DB::statement('ALTER TABLE wastes ADD CONSTRAINT wastes_cost_nonnegative CHECK (cost >= 0)');
            DB::statement('ALTER TABLE inventory_adjustments ADD CONSTRAINT inventory_adjustments_quantity_nonzero CHECK (quantity <> 0)');
        } else {
            DB::statement("CREATE TRIGGER inventory_counts_status_check_insert BEFORE INSERT ON inventory_counts WHEN NEW.status NOT IN ('DRAFT','CONFIRMED','CANCELLED') BEGIN SELECT RAISE(ABORT, 'invalid inventory count status'); END");
            DB::statement("CREATE TRIGGER inventory_counts_status_check_update BEFORE UPDATE OF status ON inventory_counts WHEN NEW.status NOT IN ('DRAFT','CONFIRMED','CANCELLED') BEGIN SELECT RAISE(ABORT, 'invalid inventory count status'); END");
            DB::statement("CREATE TRIGGER inventory_count_items_actual_check BEFORE INSERT ON inventory_count_items WHEN NEW.actual_quantity < 0 BEGIN SELECT RAISE(ABORT, 'actual quantity must be nonnegative'); END");
            DB::statement("CREATE TRIGGER wastes_values_check BEFORE INSERT ON wastes WHEN NEW.quantity <= 0 OR NEW.unit_cost < 0 OR NEW.cost < 0 OR NEW.status NOT IN ('DRAFT','CONFIRMED','CANCELLED') BEGIN SELECT RAISE(ABORT, 'invalid waste values'); END");
            DB::statement("CREATE TRIGGER wastes_values_check_update BEFORE UPDATE ON wastes WHEN NEW.quantity <= 0 OR NEW.unit_cost < 0 OR NEW.cost < 0 OR NEW.status NOT IN ('DRAFT','CONFIRMED','CANCELLED') BEGIN SELECT RAISE(ABORT, 'invalid waste values'); END");
            DB::statement("CREATE TRIGGER inventory_adjustments_quantity_check BEFORE INSERT ON inventory_adjustments WHEN NEW.quantity = 0 BEGIN SELECT RAISE(ABORT, 'adjustment quantity must be nonzero'); END");
        }

        DB::statement("CREATE UNIQUE INDEX stock_movements_inventory_count_stocktake_unique ON stock_movements (reference_type, reference_id) WHERE movement_type = 'STOCKTAKE' AND reference_type = 'INVENTORY_COUNT_ITEM'");
        DB::statement("CREATE UNIQUE INDEX stock_movements_waste_unique ON stock_movements (reference_type, reference_id) WHERE movement_type = 'WASTE' AND reference_type = 'WASTE'");
        DB::statement("CREATE UNIQUE INDEX stock_movements_adjustment_unique ON stock_movements (reference_type, reference_id) WHERE movement_type = 'ADJUSTMENT' AND reference_type = 'INVENTORY_ADJUSTMENT'");
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_adjustments');
        Schema::dropIfExists('wastes');
        Schema::dropIfExists('inventory_count_items');
        Schema::dropIfExists('inventory_counts');
    }
};
