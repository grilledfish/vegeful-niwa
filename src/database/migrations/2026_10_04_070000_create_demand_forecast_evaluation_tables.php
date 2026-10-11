<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('demand_forecast_decisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('forecast_item_id')->constrained('demand_forecast_items')->cascadeOnDelete();
            $table->unsignedInteger('revision');
            $table->decimal('adopted_quantity', 14, 3);
            $table->string('reason', 500)->nullable();
            $table->foreignId('decided_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('decided_at');
            $table->timestampsTz();
            $table->unique(['forecast_item_id', 'revision']);
        });

        Schema::create('demand_forecast_evaluations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('forecast_item_id')->constrained('demand_forecast_items')->cascadeOnDelete();
            $table->foreignId('decision_id')->nullable()->constrained('demand_forecast_decisions')->restrictOnDelete();
            $table->unsignedInteger('revision');
            $table->string('input_hash', 64);
            $table->boolean('current')->default(true);
            $table->decimal('system_forecast_quantity', 14, 3);
            $table->decimal('adopted_quantity', 14, 3);
            $table->decimal('actual_quantity', 14, 3);
            $table->decimal('signed_error', 14, 3);
            $table->decimal('absolute_error', 14, 3);
            $table->decimal('error_rate', 14, 6)->nullable();
            $table->decimal('system_signed_error', 14, 3);
            $table->decimal('system_absolute_error', 14, 3);
            $table->decimal('system_error_rate', 14, 6)->nullable();
            $table->json('context_snapshot_json');
            $table->timestampTz('evaluated_at');
            $table->timestampsTz();
            $table->unique(['forecast_item_id', 'input_hash']);
            $table->unique(['forecast_item_id', 'revision']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demand_forecast_evaluations');
        Schema::dropIfExists('demand_forecast_decisions');
    }
};
