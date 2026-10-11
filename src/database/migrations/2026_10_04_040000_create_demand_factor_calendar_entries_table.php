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
            DB::statement("CREATE TABLE demand_factor_calendar_entries (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, store_id INTEGER NOT NULL REFERENCES stores(id) ON DELETE RESTRICT, business_date DATE NOT NULL, weekday INTEGER NOT NULL CHECK (weekday BETWEEN 0 AND 6), record_type VARCHAR(10) NOT NULL CHECK (record_type IN ('FORECAST','ACTUAL')), weather_code VARCHAR(30), minimum_temperature_c NUMERIC(5,2), maximum_temperature_c NUMERIC(5,2), season_code VARCHAR(30), event_code VARCHAR(50), event_note VARCHAR(500), promotion_flag BOOLEAN NOT NULL DEFAULT 0, source VARCHAR(30) NOT NULL, created_by INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT, updated_by INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT, created_at DATETIME, updated_at DATETIME, CONSTRAINT demand_factor_store_date_type_unique UNIQUE (store_id, business_date, record_type), CHECK (minimum_temperature_c IS NULL OR maximum_temperature_c IS NULL OR minimum_temperature_c <= maximum_temperature_c))");

            return;
        }

        Schema::create('demand_factor_calendar_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->date('business_date');
            $table->unsignedTinyInteger('weekday');
            $table->string('record_type', 10);
            $table->string('weather_code', 30)->nullable();
            $table->decimal('minimum_temperature_c', 5, 2)->nullable();
            $table->decimal('maximum_temperature_c', 5, 2)->nullable();
            $table->string('season_code', 30)->nullable();
            $table->string('event_code', 50)->nullable();
            $table->string('event_note', 500)->nullable();
            $table->boolean('promotion_flag')->default(false);
            $table->string('source', 30);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->unique(['store_id', 'business_date', 'record_type'], 'demand_factor_store_date_type_unique');
        });

        DB::statement("ALTER TABLE demand_factor_calendar_entries ADD CONSTRAINT demand_factor_type_valid CHECK (record_type IN ('FORECAST','ACTUAL'))");
        DB::statement('ALTER TABLE demand_factor_calendar_entries ADD CONSTRAINT demand_factor_weekday_valid CHECK (weekday BETWEEN 0 AND 6)');
        DB::statement('ALTER TABLE demand_factor_calendar_entries ADD CONSTRAINT demand_factor_temperature_valid CHECK (minimum_temperature_c IS NULL OR maximum_temperature_c IS NULL OR minimum_temperature_c <= maximum_temperature_c)');
    }

    public function down(): void
    {
        Schema::dropIfExists('demand_factor_calendar_entries');
    }
};
