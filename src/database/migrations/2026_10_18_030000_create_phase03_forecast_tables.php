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
            $table->unsignedInteger('reference_weeks')->default(8);
            $table->unsignedInteger('minimum_samples')->default(3);
            $table->json('coefficients');
            $table->boolean('active')->default(true);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
        });
        Schema::create('demand_forecast_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->nullable()->constrained()->restrictOnDelete();
            $table->date('target_date');
            $table->foreignId('rule_id')->constrained('demand_forecast_rules')->restrictOnDelete();
            $table->string('status', 20);
            $table->timestampTz('started_at');
            $table->timestampTz('completed_at')->nullable();
            $table->foreignId('executed_by')->constrained('users')->restrictOnDelete();
            $table->json('factor_snapshot')->nullable();
            $table->text('message')->nullable();
            $table->timestampsTz();
            $table->unique(['store_id', 'target_date', 'rule_id']);
        });
        Schema::create('demand_forecast_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('run_id')->constrained('demand_forecast_runs')->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->decimal('base_quantity', 14, 3)->nullable();
            $table->decimal('factor_multiplier', 10, 4)->nullable();
            $table->decimal('forecast_quantity', 14, 3)->nullable();
            $table->decimal('adopted_quantity', 14, 3)->nullable();
            $table->text('adjustment_reason')->nullable();
            $table->string('result_status', 20);
            $table->text('result_reason')->nullable();
            $table->json('input_snapshot');
            $table->timestampsTz();
            $table->unique(['run_id', 'product_id']);
        });
        Schema::create('demand_forecast_evaluations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('forecast_item_id')->constrained('demand_forecast_items')->restrictOnDelete();
            $table->unsignedInteger('revision_no');
            $table->decimal('actual_quantity', 14, 3);
            $table->decimal('signed_error', 14, 3);
            $table->decimal('absolute_error', 14, 3);
            $table->decimal('error_rate', 9, 4)->nullable();
            $table->json('factor_snapshot')->nullable();
            $table->timestampTz('evaluated_at');
            $table->foreignId('evaluated_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->unique(['forecast_item_id', 'revision_no']);
        });
        Schema::create('phase03_job_runs', function (Blueprint $table): void {
            $table->id();
            $table->string('job_key', 80);
            $table->date('target_date');
            $table->string('status', 20);
            $table->unsignedInteger('processed_count')->default(0);
            $table->unsignedInteger('error_count')->default(0);
            $table->text('error_summary')->nullable();
            $table->timestampTz('started_at');
            $table->timestampTz('finished_at')->nullable();
            $table->timestampsTz();
            $table->unique(['job_key', 'target_date']);
        });
        Schema::table('order_recommendation_items', function (Blueprint $table): void {
            $table->foreignId('forecast_run_id')->nullable()->constrained('demand_forecast_runs')->restrictOnDelete();
            $table->string('forecast_rule_version', 40)->nullable();
            $table->json('forecast_conversion_snapshot')->nullable();
            $table->string('forecast_source', 20)->default('LEGACY');
            $table->text('forecast_fallback_reason')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('order_recommendation_items', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('forecast_run_id');
            $table->dropColumn(['forecast_rule_version', 'forecast_conversion_snapshot', 'forecast_source', 'forecast_fallback_reason']);
        });
        Schema::dropIfExists('phase03_job_runs');
        Schema::dropIfExists('demand_forecast_evaluations');
        Schema::dropIfExists('demand_forecast_items');
        Schema::dropIfExists('demand_forecast_runs');
        Schema::dropIfExists('demand_forecast_rules');
    }
};
