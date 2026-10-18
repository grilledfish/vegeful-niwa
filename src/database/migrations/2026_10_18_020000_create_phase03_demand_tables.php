<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('demand_factors', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->date('business_date');
            $table->string('data_type', 10);
            $table->unsignedTinyInteger('weekday');
            $table->string('weather_code', 30)->nullable();
            $table->decimal('min_temperature', 5, 2)->nullable();
            $table->decimal('max_temperature', 5, 2)->nullable();
            $table->string('season_code', 20)->nullable();
            $table->string('event_code', 40)->nullable();
            $table->text('event_note')->nullable();
            $table->boolean('promotion')->default(false);
            $table->string('source', 30)->default('MANUAL');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->unique(['store_id', 'business_date', 'data_type']);
        });
        Schema::create('daily_product_demands', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->date('business_date');
            $table->decimal('sold_quantity', 14, 3)->nullable();
            $table->string('day_status', 20)->default('OBSERVED');
            $table->json('factor_snapshot')->nullable();
            $table->timestampTz('aggregated_at');
            $table->timestampsTz();
            $table->unique(['store_id', 'product_id', 'business_date']);
            $table->index(['business_date', 'product_id']);
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE demand_factors ADD CONSTRAINT demand_factor_type_valid CHECK (data_type IN ('FORECAST','ACTUAL'))");
            DB::statement('ALTER TABLE demand_factors ADD CONSTRAINT demand_factor_weekday_valid CHECK (weekday BETWEEN 1 AND 7)');
            DB::statement("ALTER TABLE daily_product_demands ADD CONSTRAINT daily_demand_status_valid CHECK (day_status IN ('OBSERVED','ZERO','CLOSED','MISSING'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_product_demands');
        Schema::dropIfExists('demand_factors');
    }
};
