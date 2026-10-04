<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('demand_forecast_rules', function (Blueprint $table): void {
            $table->id();
            $table->string('version', 40)->unique();
            $table->string('name', 120);
            $table->unsignedSmallInteger('lookback_days');
            $table->unsignedSmallInteger('recent_sample_count');
            $table->unsignedSmallInteger('minimum_sample_count');
            $table->json('coefficients_json');
            $table->string('status', 20);
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('approved_at')->nullable();
            $table->timestampsTz();
        });

        Schema::create('demand_forecast_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->date('target_date');
            $table->foreignId('rule_id')->constrained('demand_forecast_rules')->restrictOnDelete();
            $table->string('rule_version', 40);
            $table->date('reference_from');
            $table->date('reference_to');
            $table->timestampTz('frozen_at');
            $table->foreignId('executed_by')->constrained('users')->restrictOnDelete();
            $table->json('factor_snapshot_json');
            $table->timestampsTz();
            $table->unique(['store_id', 'target_date', 'rule_id'], 'forecast_run_store_date_rule_unique');
        });

        Schema::create('demand_forecast_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('run_id')->constrained('demand_forecast_runs')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('status', 20);
            $table->unsignedSmallInteger('sample_count')->default(0);
            $table->decimal('base_quantity', 14, 3)->nullable();
            $table->decimal('correction_factor', 10, 6)->nullable();
            $table->decimal('corrected_quantity', 14, 3)->nullable();
            $table->decimal('forecast_quantity', 14, 3)->nullable();
            $table->string('reason', 500)->nullable();
            $table->json('evidence_snapshot_json');
            $table->timestampsTz();
            $table->unique(['run_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demand_forecast_items');
        Schema::dropIfExists('demand_forecast_runs');
        Schema::dropIfExists('demand_forecast_rules');
    }
};
