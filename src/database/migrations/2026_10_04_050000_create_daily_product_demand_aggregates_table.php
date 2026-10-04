<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_product_demand_aggregates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->date('business_date');
            $table->unsignedTinyInteger('weekday');
            $table->unsignedTinyInteger('month');
            $table->decimal('sold_quantity', 14, 3)->nullable();
            $table->string('data_status', 20);
            $table->string('season_code', 30)->nullable();
            $table->string('weather_code', 30)->nullable();
            $table->string('temperature_band', 20)->nullable();
            $table->string('event_code', 50)->nullable();
            $table->boolean('promotion_flag')->nullable();
            $table->timestampTz('aggregated_at');
            $table->date('range_start');
            $table->date('range_end');
            $table->timestampsTz();
            $table->unique(['store_id', 'product_id', 'business_date'], 'daily_product_demand_unique');
        });

        if (DB::getDriverName() !== 'sqlite') {
            DB::statement("ALTER TABLE daily_product_demand_aggregates ADD CONSTRAINT daily_demand_status_valid CHECK (data_status IN ('OBSERVED','ZERO','MISSING'))");
            DB::statement('ALTER TABLE daily_product_demand_aggregates ADD CONSTRAINT daily_demand_quantity_valid CHECK ((data_status = \'MISSING\' AND sold_quantity IS NULL) OR (data_status <> \'MISSING\' AND sold_quantity >= 0))');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_product_demand_aggregates');
    }
};
