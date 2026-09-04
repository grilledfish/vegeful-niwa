<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::statement("CREATE TABLE receipts (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, receipt_no VARCHAR(30) NOT NULL UNIQUE, purchase_id INTEGER NOT NULL REFERENCES purchases(id) ON DELETE RESTRICT, status VARCHAR(20) NOT NULL DEFAULT 'DRAFT' CHECK (status IN ('DRAFT','CONFIRMED','CANCELLED')), received_at DATETIME NOT NULL, business_date DATE NOT NULL, remarks TEXT, received_by INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT, confirmed_by INTEGER REFERENCES users(id) ON DELETE RESTRICT, confirmed_at DATETIME, cancelled_by INTEGER REFERENCES users(id) ON DELETE RESTRICT, cancelled_at DATETIME, cancellation_reason TEXT, created_at DATETIME, updated_at DATETIME)");
            DB::statement('CREATE TABLE receipt_items (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, receipt_id INTEGER NOT NULL REFERENCES receipts(id) ON DELETE RESTRICT, purchase_item_id INTEGER NOT NULL REFERENCES purchase_items(id) ON DELETE RESTRICT, ingredient_id INTEGER NOT NULL REFERENCES ingredients(id) ON DELETE RESTRICT, quantity NUMERIC(14,3) NOT NULL CHECK (quantity > 0), unit VARCHAR(10) NOT NULL, unit_cost NUMERIC(14,4) NOT NULL CHECK (unit_cost >= 0), created_at DATETIME, updated_at DATETIME, UNIQUE(receipt_id, purchase_item_id))');
            DB::statement("CREATE TABLE stock_movements (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, ingredient_id INTEGER NOT NULL REFERENCES ingredients(id) ON DELETE RESTRICT, movement_type VARCHAR(20) NOT NULL CHECK (movement_type IN ('PURCHASE','SALE','SALE_CANCEL','WASTE','WASTE_CANCEL','ADJUSTMENT','STOCKTAKE','OTHER_IN','OTHER_OUT')), quantity NUMERIC(14,3) NOT NULL CHECK (quantity <> 0), unit_cost NUMERIC(14,4) NOT NULL CHECK (unit_cost >= 0), reference_type VARCHAR(30) NOT NULL, reference_id INTEGER NOT NULL, occurred_at DATETIME NOT NULL, business_date DATE NOT NULL, reason TEXT, created_by INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT, created_at DATETIME)");
            DB::statement("CREATE UNIQUE INDEX stock_movements_receipt_purchase_unique ON stock_movements (reference_type, reference_id) WHERE movement_type = 'PURCHASE' AND reference_type = 'RECEIPT_ITEM'");

            return;
        }

        Schema::create('receipts', function (Blueprint $table): void {
            $table->id();
            $table->string('receipt_no', 30)->unique();
            $table->foreignId('purchase_id')->constrained()->restrictOnDelete();
            $table->string('status', 20)->default('DRAFT');
            $table->timestampTz('received_at');
            $table->date('business_date');
            $table->text('remarks')->nullable();
            $table->foreignId('received_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('confirmed_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('cancelled_at')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE receipts ADD CONSTRAINT receipts_status_valid CHECK (status IN ('DRAFT','CONFIRMED','CANCELLED'))");

        Schema::create('receipt_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('receipt_id')->constrained()->restrictOnDelete();
            $table->foreignId('purchase_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('ingredient_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 14, 3);
            $table->string('unit', 10);
            $table->decimal('unit_cost', 14, 4);
            $table->timestampsTz();
            $table->unique(['receipt_id', 'purchase_item_id']);
        });
        DB::statement('ALTER TABLE receipt_items ADD CONSTRAINT receipt_items_quantity_positive CHECK (quantity > 0)');
        DB::statement('ALTER TABLE receipt_items ADD CONSTRAINT receipt_items_unit_cost_nonnegative CHECK (unit_cost >= 0)');

        Schema::create('stock_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ingredient_id')->constrained()->restrictOnDelete();
            $table->string('movement_type', 20);
            $table->decimal('quantity', 14, 3);
            $table->decimal('unit_cost', 14, 4);
            $table->string('reference_type', 30);
            $table->unsignedBigInteger('reference_id');
            $table->timestampTz('occurred_at');
            $table->date('business_date');
            $table->text('reason')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['ingredient_id', 'occurred_at']);
        });
        DB::statement("CREATE UNIQUE INDEX stock_movements_receipt_purchase_unique ON stock_movements (reference_type, reference_id) WHERE movement_type = 'PURCHASE' AND reference_type = 'RECEIPT_ITEM'");
        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_type_valid CHECK (movement_type IN ('PURCHASE','SALE','SALE_CANCEL','WASTE','WASTE_CANCEL','ADJUSTMENT','STOCKTAKE','OTHER_IN','OTHER_OUT'))");
        DB::statement('ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_quantity_nonzero CHECK (quantity <> 0)');
        DB::statement('ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_unit_cost_nonnegative CHECK (unit_cost >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('receipt_items');
        Schema::dropIfExists('receipts');
    }
};
