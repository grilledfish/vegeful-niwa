<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_recommendations', function (Blueprint $table): void {
            $table->id();
            $table->date('business_date');
            $table->timestampTz('observed_at');
            $table->string('weather_code', 30);
            $table->text('weather_note')->nullable();
            $table->string('status', 20)->default('PROPOSED');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('approved_at')->nullable();
            $table->foreignId('rejected_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('rejected_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestampsTz();
        });

        Schema::create('order_recommendation_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_recommendation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_setting_id')->constrained('supplier_ingredient_order_settings')->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('ingredient_id')->constrained()->restrictOnDelete();
            $table->decimal('observed_stock_quantity', 14, 3);
            $table->decimal('forecast_demand_quantity', 14, 3);
            $table->decimal('safety_stock_quantity', 14, 3);
            $table->decimal('unreceived_quantity', 14, 3)->default(0);
            $table->decimal('coverage_days', 6, 3);
            $table->string('order_unit_type', 10);
            $table->decimal('units_per_case', 14, 3)->nullable();
            $table->decimal('raw_recommended_quantity', 14, 3);
            $table->decimal('recommended_order_quantity', 14, 3);
            $table->decimal('recommended_order_units', 14, 3);
            $table->decimal('actual_order_quantity', 14, 3);
            $table->decimal('estimated_unit_price', 14, 4)->default(0);
            $table->text('difference_reason')->nullable();
            $table->timestampsTz();
            $table->unique(['order_recommendation_id', 'ingredient_id']);
        });

        Schema::create('order_recommendation_purchases', function (Blueprint $table): void {
            $table->foreignId('order_recommendation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_id')->constrained()->restrictOnDelete();
            $table->primary(['order_recommendation_id', 'purchase_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE order_recommendations ADD CONSTRAINT order_recommendations_status_valid CHECK (status IN ('PROPOSED','APPROVED','REJECTED'))");
            DB::statement("ALTER TABLE order_recommendation_items ADD CONSTRAINT order_recommendation_item_unit_valid CHECK (order_unit_type IN ('CASE','EACH'))");
            DB::statement('ALTER TABLE order_recommendation_items ADD CONSTRAINT order_recommendation_item_quantities_valid CHECK (observed_stock_quantity >= 0 AND forecast_demand_quantity >= 0 AND safety_stock_quantity >= 0 AND unreceived_quantity >= 0 AND coverage_days > 0 AND raw_recommended_quantity >= 0 AND recommended_order_quantity >= 0 AND recommended_order_units >= 0 AND actual_order_quantity >= 0 AND estimated_unit_price >= 0)');
            DB::statement("ALTER TABLE order_recommendation_items ADD CONSTRAINT order_recommendation_item_case_valid CHECK ((order_unit_type = 'CASE' AND units_per_case > 0) OR (order_unit_type = 'EACH' AND units_per_case IS NULL))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('order_recommendation_purchases');
        Schema::dropIfExists('order_recommendation_items');
        Schema::dropIfExists('order_recommendations');
    }
};
