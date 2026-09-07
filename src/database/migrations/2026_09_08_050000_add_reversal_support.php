<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_movements', function (Blueprint $table): void {
            $table->unsignedBigInteger('reversal_of_stock_movement_id')->nullable()->after('reference_id');
            $table->decimal('previous_unit_cost', 14, 4)->nullable()->after('unit_cost');
            $table->decimal('resulting_unit_cost', 14, 4)->nullable()->after('previous_unit_cost');
            $table->foreign('reversal_of_stock_movement_id')->references('id')->on('stock_movements')->nullOnDelete();
            $table->unique('reversal_of_stock_movement_id');
        });
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE stock_movements DROP CONSTRAINT stock_movements_type_valid');
            DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_type_valid CHECK (movement_type IN ('PURCHASE','SALE','SALE_CANCEL','WASTE','WASTE_CANCEL','ADJUSTMENT','STOCKTAKE','OTHER_IN','OTHER_OUT','PURCHASE_REVERSAL','SALE_REVERSAL','WASTE_REVERSAL','STOCKTAKE_REVERSAL','ADJUSTMENT_REVERSAL'))");
        } else {
            $this->rebuildSqliteMovements();
        }

        Schema::table('sales', function (Blueprint $table): void {
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('cancelled_at')->nullable();
            $table->text('cancellation_reason')->nullable();
        });
        Schema::table('inventory_adjustments', function (Blueprint $table): void {
            $table->string('status', 20)->default('CONFIRMED')->after('adjustment_no');
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('cancelled_at')->nullable();
            $table->text('cancellation_reason')->nullable();
        });
        Schema::table('wastes', function (Blueprint $table): void {
            $table->text('cancellation_reason')->nullable();
        });
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE sales DROP CONSTRAINT sales_status_valid');
            DB::statement("ALTER TABLE sales ADD CONSTRAINT sales_status_valid CHECK (status IN ('DRAFT','CONFIRMED','CANCELLED'))");
            DB::statement("ALTER TABLE inventory_adjustments ADD CONSTRAINT inventory_adjustments_status_valid CHECK (status IN ('CONFIRMED','CANCELLED'))");
        } else {
            DB::statement('DROP TRIGGER IF EXISTS sales_status_check_insert');
            DB::statement('DROP TRIGGER IF EXISTS sales_status_check_update');
            DB::statement("CREATE TRIGGER sales_status_check_insert BEFORE INSERT ON sales WHEN NEW.status NOT IN ('DRAFT','CONFIRMED','CANCELLED') BEGIN SELECT RAISE(ABORT, 'invalid sale status'); END");
            DB::statement("CREATE TRIGGER sales_status_check_update BEFORE UPDATE OF status ON sales WHEN NEW.status NOT IN ('DRAFT','CONFIRMED','CANCELLED') BEGIN SELECT RAISE(ABORT, 'invalid sale status'); END");
            DB::statement("CREATE TRIGGER inventory_adjustments_status_check BEFORE INSERT ON inventory_adjustments WHEN NEW.status NOT IN ('CONFIRMED','CANCELLED') BEGIN SELECT RAISE(ABORT, 'invalid adjustment status'); END");
            DB::statement("CREATE TRIGGER inventory_adjustments_status_check_update BEFORE UPDATE OF status ON inventory_adjustments WHEN NEW.status NOT IN ('CONFIRMED','CANCELLED') BEGIN SELECT RAISE(ABORT, 'invalid adjustment status'); END");
        }
    }

    private function rebuildSqliteMovements(): void
    {
        foreach (['stock_movements_receipt_purchase_unique', 'stock_movements_sale_item_ingredient_unique', 'stock_movements_inventory_count_stocktake_unique', 'stock_movements_waste_unique', 'stock_movements_adjustment_unique', 'stock_movements_ingredient_occurred_index'] as $index) {
            DB::statement("DROP INDEX IF EXISTS {$index}");
        }
        Schema::rename('stock_movements', 'stock_movements_legacy');
        DB::statement("CREATE TABLE stock_movements (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, ingredient_id INTEGER NOT NULL REFERENCES ingredients(id) ON DELETE RESTRICT, movement_type VARCHAR(30) NOT NULL CHECK (movement_type IN ('PURCHASE','SALE','SALE_CANCEL','WASTE','WASTE_CANCEL','ADJUSTMENT','STOCKTAKE','OTHER_IN','OTHER_OUT','PURCHASE_REVERSAL','SALE_REVERSAL','WASTE_REVERSAL','STOCKTAKE_REVERSAL','ADJUSTMENT_REVERSAL')), quantity NUMERIC(14,3) NOT NULL CHECK (quantity <> 0), unit_cost NUMERIC(14,4) NOT NULL CHECK (unit_cost >= 0), previous_unit_cost NUMERIC(14,4), resulting_unit_cost NUMERIC(14,4), reference_type VARCHAR(30) NOT NULL, reference_id INTEGER NOT NULL, reversal_of_stock_movement_id INTEGER UNIQUE REFERENCES stock_movements(id) ON DELETE SET NULL, occurred_at DATETIME NOT NULL, business_date DATE NOT NULL, reason TEXT, created_by INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT, created_at DATETIME)");
        $rows = DB::table('stock_movements_legacy')->get();
        foreach ($rows as $row) {
            DB::table('stock_movements')->insert((array) $row);
        }
        DB::statement('CREATE INDEX stock_movements_ingredient_occurred_index ON stock_movements (ingredient_id, occurred_at)');
        DB::statement("CREATE UNIQUE INDEX stock_movements_receipt_purchase_unique ON stock_movements (reference_type, reference_id) WHERE movement_type = 'PURCHASE' AND reference_type = 'RECEIPT_ITEM'");
        DB::statement("CREATE UNIQUE INDEX stock_movements_sale_item_ingredient_unique ON stock_movements (reference_type, reference_id, ingredient_id) WHERE movement_type = 'SALE' AND reference_type = 'SALE_ITEM'");
        DB::statement("CREATE UNIQUE INDEX stock_movements_inventory_count_stocktake_unique ON stock_movements (reference_type, reference_id) WHERE movement_type = 'STOCKTAKE' AND reference_type = 'INVENTORY_COUNT_ITEM'");
        DB::statement("CREATE UNIQUE INDEX stock_movements_waste_unique ON stock_movements (reference_type, reference_id) WHERE movement_type = 'WASTE' AND reference_type = 'WASTE'");
        DB::statement("CREATE UNIQUE INDEX stock_movements_adjustment_unique ON stock_movements (reference_type, reference_id) WHERE movement_type = 'ADJUSTMENT' AND reference_type = 'INVENTORY_ADJUSTMENT'");
        Schema::drop('stock_movements_legacy');
    }

    public function down(): void
    {
        Schema::table('wastes', fn (Blueprint $table) => $table->dropColumn('cancellation_reason'));
        Schema::table('inventory_adjustments', function (Blueprint $table): void {
            $table->dropForeign(['cancelled_by']);
            $table->dropColumn(['status', 'cancelled_by', 'cancelled_at', 'cancellation_reason']);
        });
        Schema::table('sales', function (Blueprint $table): void {
            $table->dropForeign(['cancelled_by']);
            $table->dropColumn(['cancelled_by', 'cancelled_at', 'cancellation_reason']);
        });
        Schema::table('stock_movements', function (Blueprint $table): void {
            $table->dropUnique(['reversal_of_stock_movement_id']);
            $table->dropForeign(['reversal_of_stock_movement_id']);
            $table->dropColumn(['reversal_of_stock_movement_id', 'previous_unit_cost', 'resulting_unit_cost']);
        });
    }
};
