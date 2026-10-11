<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recipe_market_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
            $table->string('display_name', 100);
            $table->text('bio')->nullable();
            $table->string('icon_identifier', 255)->nullable();
            $table->string('status', 20)->default('ACTIVE');
            $table->timestampTz('status_changed_at')->nullable();
            $table->foreignId('status_changed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('status_reason')->nullable();
            $table->timestampsTz();
            $table->index(['status', 'user_id']);
        });

        Schema::create('recipe_market_consents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recipe_market_listing_id')->constrained()->restrictOnDelete();
            $table->foreignId('recipe_version_id')->constrained()->restrictOnDelete();
            $table->foreignId('consented_by')->constrained('users')->restrictOnDelete();
            $table->string('consent_version', 50);
            $table->json('items');
            $table->timestampTz('consented_at');
            $table->timestampTz('withdrawn_at')->nullable();
            $table->foreignId('withdrawn_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('withdrawal_reason')->nullable();
            $table->timestampsTz();
            $table->index(['recipe_market_listing_id', 'recipe_version_id', 'withdrawn_at']);
        });

        Schema::create('recipe_market_reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recipe_market_listing_id')->constrained()->restrictOnDelete();
            $table->foreignId('reporter_user_id')->constrained('users')->restrictOnDelete();
            $table->string('category', 40);
            $table->text('description');
            $table->text('claimed_rights_holder')->nullable();
            $table->string('status', 30)->default('OPEN');
            $table->string('priority', 20)->default('NORMAL');
            $table->foreignId('assigned_to')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('investigation_result')->nullable();
            $table->text('action')->nullable();
            $table->timestampTz('resolved_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->index(['recipe_market_listing_id', 'status']);
            $table->index(['reporter_user_id', 'recipe_market_listing_id', 'category', 'status']);
        });

        Schema::create('recipe_market_report_actions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recipe_market_report_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_user_id')->constrained('users')->restrictOnDelete();
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->text('note')->nullable();
            $table->timestampTz('created_at');
            $table->index(['recipe_market_report_id', 'created_at']);
        });

        Schema::create('recipe_market_appeals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recipe_market_listing_id')->constrained()->restrictOnDelete();
            $table->foreignId('recipe_market_review_id')->nullable()->constrained('recipe_market_reviews')->restrictOnDelete();
            $table->foreignId('appellant_user_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 30)->default('SUBMITTED');
            $table->text('claim');
            $table->json('materials')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->text('decision_reason')->nullable();
            $table->timestampsTz();
            $table->index(['recipe_market_listing_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recipe_market_appeals');
        Schema::dropIfExists('recipe_market_report_actions');
        Schema::dropIfExists('recipe_market_reports');
        Schema::dropIfExists('recipe_market_consents');
        Schema::dropIfExists('recipe_market_profiles');
    }
};
