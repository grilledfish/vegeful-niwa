<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_recommendations', function (Blueprint $table): void {
            $table->foreignId('forecast_run_id')->nullable()->constrained('demand_forecast_runs')->restrictOnDelete();
            $table->string('forecast_rule_version', 40)->nullable();
            $table->string('forecast_source', 30)->default('MANUAL');
            $table->string('forecast_fallback_reason', 500)->nullable();
            $table->json('forecast_conversion_snapshot_json')->nullable();
        });
        Schema::table('order_recommendation_items', function (Blueprint $table): void {
            $table->json('forecast_source_snapshot_json')->nullable();
        });
        Schema::create('phase03_daily_jobs', function (Blueprint $table): void {
            $table->id();
            $table->string('job_type', 40);
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->date('target_date');
            $table->string('status', 20);
            $table->timestampTz('started_at');
            $table->timestampTz('finished_at')->nullable();
            $table->unsignedInteger('processed_count')->default(0);
            $table->unsignedInteger('success_count')->default(0);
            $table->unsignedInteger('failure_count')->default(0);
            $table->string('error_summary', 1000)->nullable();
            $table->json('result_json')->nullable();
            $table->foreignId('executed_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->unique(['job_type', 'store_id', 'target_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('phase03_daily_jobs');
        Schema::table('order_recommendation_items', fn (Blueprint $table) => $table->dropColumn('forecast_source_snapshot_json'));
        Schema::table('order_recommendations', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('forecast_run_id');
            $table->dropColumn(['forecast_rule_version', 'forecast_source', 'forecast_fallback_reason', 'forecast_conversion_snapshot_json']);
        });
    }
};
