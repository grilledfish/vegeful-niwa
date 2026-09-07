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
            DB::statement("CREATE TABLE receipt_items_new (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, receipt_id INTEGER NOT NULL REFERENCES receipts(id) ON DELETE RESTRICT, purchase_item_id INTEGER NOT NULL REFERENCES purchase_items(id) ON DELETE RESTRICT, ingredient_id INTEGER NOT NULL REFERENCES ingredients(id) ON DELETE RESTRICT, quantity NUMERIC(14,3) NOT NULL CHECK (quantity >= 0), unit VARCHAR(10) NOT NULL, unit_cost NUMERIC(14,4) NOT NULL CHECK (unit_cost >= 0), inspection_loss_quantity NUMERIC(14,3) NOT NULL DEFAULT 0 CHECK (inspection_loss_quantity >= 0), inspection_loss_reason VARCHAR(30) CHECK (inspection_loss_reason IS NULL OR inspection_loss_reason IN ('DAMAGE','SPOILAGE','WEIGHT_DIFFERENCE','QUANTITY_DIFFERENCE','OTHER')), inspection_loss_note TEXT, created_at DATETIME, updated_at DATETIME, UNIQUE(receipt_id, purchase_item_id))");
            DB::statement('INSERT INTO receipt_items_new (id, receipt_id, purchase_item_id, ingredient_id, quantity, unit, unit_cost, inspection_loss_quantity, created_at, updated_at) SELECT id, receipt_id, purchase_item_id, ingredient_id, quantity, unit, unit_cost, 0, created_at, updated_at FROM receipt_items');
            DB::statement('DROP TABLE receipt_items');
            DB::statement('ALTER TABLE receipt_items_new RENAME TO receipt_items');

            return;
        }

        Schema::table('receipt_items', function (Blueprint $table): void {
            $table->decimal('inspection_loss_quantity', 14, 3)->default(0);
            $table->string('inspection_loss_reason', 30)->nullable();
            $table->text('inspection_loss_note')->nullable();
        });
        DB::statement('ALTER TABLE receipt_items DROP CONSTRAINT receipt_items_quantity_positive');
        DB::statement('ALTER TABLE receipt_items ADD CONSTRAINT receipt_items_quantity_nonnegative CHECK (quantity >= 0)');
        DB::statement('ALTER TABLE receipt_items ADD CONSTRAINT receipt_items_inspection_loss_quantity_nonnegative CHECK (inspection_loss_quantity >= 0)');
        DB::statement("ALTER TABLE receipt_items ADD CONSTRAINT receipt_items_inspection_loss_reason_valid CHECK (inspection_loss_reason IS NULL OR inspection_loss_reason IN ('DAMAGE','SPOILAGE','WEIGHT_DIFFERENCE','QUANTITY_DIFFERENCE','OTHER'))");
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('CREATE TABLE receipt_items_old (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, receipt_id INTEGER NOT NULL REFERENCES receipts(id) ON DELETE RESTRICT, purchase_item_id INTEGER NOT NULL REFERENCES purchase_items(id) ON DELETE RESTRICT, ingredient_id INTEGER NOT NULL REFERENCES ingredients(id) ON DELETE RESTRICT, quantity NUMERIC(14,3) NOT NULL CHECK (quantity > 0), unit VARCHAR(10) NOT NULL, unit_cost NUMERIC(14,4) NOT NULL CHECK (unit_cost >= 0), created_at DATETIME, updated_at DATETIME, UNIQUE(receipt_id, purchase_item_id))');
            DB::statement('INSERT INTO receipt_items_old (id, receipt_id, purchase_item_id, ingredient_id, quantity, unit, unit_cost, created_at, updated_at) SELECT id, receipt_id, purchase_item_id, ingredient_id, quantity, unit, unit_cost, created_at, updated_at FROM receipt_items WHERE quantity > 0');
            DB::statement('DROP TABLE receipt_items');
            DB::statement('ALTER TABLE receipt_items_old RENAME TO receipt_items');

            return;
        }

        DB::statement('ALTER TABLE receipt_items DROP CONSTRAINT receipt_items_quantity_nonnegative');
        DB::statement('ALTER TABLE receipt_items ADD CONSTRAINT receipt_items_quantity_positive CHECK (quantity > 0)');
        DB::statement('ALTER TABLE receipt_items DROP CONSTRAINT receipt_items_inspection_loss_quantity_nonnegative');
        DB::statement('ALTER TABLE receipt_items DROP CONSTRAINT receipt_items_inspection_loss_reason_valid');
        Schema::table('receipt_items', function (Blueprint $table): void {
            $table->dropColumn(['inspection_loss_quantity', 'inspection_loss_reason', 'inspection_loss_note']);
        });
    }
};
