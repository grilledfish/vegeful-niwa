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
            DB::statement("CREATE TABLE supplier_ingredient_order_settings (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, supplier_id INTEGER NOT NULL REFERENCES suppliers(id) ON DELETE RESTRICT, ingredient_id INTEGER NOT NULL REFERENCES ingredients(id) ON DELETE RESTRICT, order_unit_type VARCHAR(10) NOT NULL CHECK (order_unit_type IN ('CASE','EACH')), units_per_case NUMERIC(14,3), minimum_order_quantity NUMERIC(14,3) NOT NULL DEFAULT 1 CHECK (minimum_order_quantity > 0), order_quantity_increment NUMERIC(14,3) NOT NULL DEFAULT 1 CHECK (order_quantity_increment > 0), default_coverage_days NUMERIC(6,3) NOT NULL DEFAULT 1.5 CHECK (default_coverage_days > 0), active BOOLEAN NOT NULL DEFAULT 1, created_at DATETIME, updated_at DATETIME, CONSTRAINT order_settings_supplier_ingredient_unique UNIQUE (supplier_id, ingredient_id), CHECK ((order_unit_type = 'CASE' AND units_per_case IS NOT NULL AND units_per_case > 0) OR (order_unit_type = 'EACH' AND units_per_case IS NULL)))");

            return;
        }

        Schema::create('supplier_ingredient_order_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('ingredient_id')->constrained()->restrictOnDelete();
            $table->string('order_unit_type', 10);
            $table->decimal('units_per_case', 14, 3)->nullable();
            $table->decimal('minimum_order_quantity', 14, 3)->default(1);
            $table->decimal('order_quantity_increment', 14, 3)->default(1);
            $table->decimal('default_coverage_days', 6, 3)->default(1.5);
            $table->boolean('active')->default(true);
            $table->timestampsTz();
            $table->unique(['supplier_id', 'ingredient_id']);
        });

        DB::statement("ALTER TABLE supplier_ingredient_order_settings ADD CONSTRAINT order_settings_unit_type_valid CHECK (order_unit_type IN ('CASE','EACH'))");
        DB::statement("ALTER TABLE supplier_ingredient_order_settings ADD CONSTRAINT order_settings_case_units_valid CHECK ((order_unit_type = 'CASE' AND units_per_case IS NOT NULL AND units_per_case > 0) OR (order_unit_type = 'EACH' AND units_per_case IS NULL))");
        DB::statement('ALTER TABLE supplier_ingredient_order_settings ADD CONSTRAINT order_settings_quantities_positive CHECK (minimum_order_quantity > 0 AND order_quantity_increment > 0 AND default_coverage_days > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_ingredient_order_settings');
    }
};
