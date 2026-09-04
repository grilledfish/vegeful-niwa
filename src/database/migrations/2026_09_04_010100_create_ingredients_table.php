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
            DB::statement('CREATE TABLE ingredients (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, ingredient_code VARCHAR(30) NOT NULL UNIQUE, name VARCHAR(120) NOT NULL, base_unit VARCHAR(10) NOT NULL, standard_cost NUMERIC(14,4) NOT NULL CHECK (standard_cost >= 0), moving_avg_cost NUMERIC(14,4) NOT NULL CHECK (moving_avg_cost >= 0), minimum_stock NUMERIC(14,3) NOT NULL CHECK (minimum_stock >= 0), safety_stock NUMERIC(14,3) NOT NULL CHECK (safety_stock >= 0), active BOOLEAN NOT NULL DEFAULT 1, created_at DATETIME, updated_at DATETIME)');

            return;
        }

        Schema::create('ingredients', function (Blueprint $table): void {
            $table->id();
            $table->string('ingredient_code', 30)->unique();
            $table->string('name', 120);
            $table->string('base_unit', 10);
            $table->decimal('standard_cost', 14, 4);
            $table->decimal('moving_avg_cost', 14, 4);
            $table->decimal('minimum_stock', 14, 3);
            $table->decimal('safety_stock', 14, 3);
            $table->boolean('active')->default(true);
            $table->timestampsTz();
        });

        foreach (['standard_cost', 'moving_avg_cost', 'minimum_stock', 'safety_stock'] as $column) {
            DB::statement("ALTER TABLE ingredients ADD CONSTRAINT ingredients_{$column}_nonnegative CHECK ({$column} >= 0)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ingredients');
    }
};
