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
            DB::statement("CREATE TABLE purchases (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, purchase_no VARCHAR(30) NOT NULL UNIQUE, supplier_id INTEGER NOT NULL REFERENCES suppliers(id) ON DELETE RESTRICT, purchase_date DATE NOT NULL, expected_date DATE, status VARCHAR(20) NOT NULL DEFAULT 'DRAFT' CHECK (status IN ('DRAFT', 'ORDERED', 'PARTIAL', 'RECEIVED', 'CANCELLED')), total_amount NUMERIC(14,2) NOT NULL DEFAULT 0 CHECK (total_amount >= 0), remarks TEXT, created_by INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT, confirmed_by INTEGER REFERENCES users(id) ON DELETE RESTRICT, confirmed_at DATETIME, cancelled_by INTEGER REFERENCES users(id) ON DELETE RESTRICT, cancelled_at DATETIME, cancellation_reason TEXT, created_at DATETIME, updated_at DATETIME)");
            DB::statement('CREATE TABLE purchase_items (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, purchase_id INTEGER NOT NULL REFERENCES purchases(id) ON DELETE RESTRICT, ingredient_id INTEGER NOT NULL REFERENCES ingredients(id) ON DELETE RESTRICT, ordered_quantity NUMERIC(14,3) NOT NULL CHECK (ordered_quantity > 0), unit_price NUMERIC(14,4) NOT NULL CHECK (unit_price >= 0), amount NUMERIC(14,2) NOT NULL CHECK (amount >= 0), received_quantity NUMERIC(14,3) NOT NULL DEFAULT 0 CHECK (received_quantity >= 0), created_at DATETIME, updated_at DATETIME)');

            return;
        }

        Schema::create('purchases', function (Blueprint $table): void {
            $table->id();
            $table->string('purchase_no', 30)->unique();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->date('purchase_date');
            $table->date('expected_date')->nullable();
            $table->string('status', 20)->default('DRAFT');
            $table->decimal('total_amount', 14, 2)->default(0);
            $table->text('remarks')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('confirmed_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('cancelled_at')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->timestampsTz();
        });

        DB::statement("ALTER TABLE purchases ADD CONSTRAINT purchases_status_valid CHECK (status IN ('DRAFT', 'ORDERED', 'PARTIAL', 'RECEIVED', 'CANCELLED'))");
        DB::statement('ALTER TABLE purchases ADD CONSTRAINT purchases_total_amount_nonnegative CHECK (total_amount >= 0)');

        Schema::create('purchase_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('purchase_id')->constrained()->restrictOnDelete();
            $table->foreignId('ingredient_id')->constrained()->restrictOnDelete();
            $table->decimal('ordered_quantity', 14, 3);
            $table->decimal('unit_price', 14, 4);
            $table->decimal('amount', 14, 2);
            $table->decimal('received_quantity', 14, 3)->default(0);
            $table->timestampsTz();
        });

        DB::statement('ALTER TABLE purchase_items ADD CONSTRAINT purchase_items_ordered_quantity_positive CHECK (ordered_quantity > 0)');
        DB::statement('ALTER TABLE purchase_items ADD CONSTRAINT purchase_items_unit_price_nonnegative CHECK (unit_price >= 0)');
        DB::statement('ALTER TABLE purchase_items ADD CONSTRAINT purchase_items_amount_nonnegative CHECK (amount >= 0)');
        DB::statement('ALTER TABLE purchase_items ADD CONSTRAINT purchase_items_received_quantity_nonnegative CHECK (received_quantity >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_items');
        Schema::dropIfExists('purchases');
    }
};
