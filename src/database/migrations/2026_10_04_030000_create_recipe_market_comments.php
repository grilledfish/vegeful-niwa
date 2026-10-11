<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recipe_market_comments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recipe_market_listing_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->text('body');
            $table->string('status', 30)->default('VISIBLE');
            $table->text('hidden_reason')->nullable();
            $table->foreignId('hidden_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('hidden_at')->nullable();
            $table->timestampsTz();
            $table->index(['recipe_market_listing_id', 'status', 'created_at']);
        });
        Schema::create('recipe_market_comment_edits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recipe_market_comment_id')->constrained()->restrictOnDelete();
            $table->foreignId('edited_by')->constrained('users')->restrictOnDelete();
            $table->text('previous_body');
            $table->timestampTz('edited_at');
        });
        Schema::create('recipe_market_comment_reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recipe_market_comment_id')->constrained()->restrictOnDelete();
            $table->foreignId('reporter_user_id')->constrained('users')->restrictOnDelete();
            $table->string('category', 40);
            $table->text('description');
            $table->string('status', 30)->default('OPEN');
            $table->foreignId('resolved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('resolved_at')->nullable();
            $table->text('resolution_reason')->nullable();
            $table->timestampsTz();
            $table->index(['recipe_market_comment_id', 'status']);
        });
        Schema::create('recipe_market_comment_report_actions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recipe_market_comment_report_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_user_id')->constrained('users')->restrictOnDelete();
            $table->string('from_status', 30);
            $table->string('to_status', 30);
            $table->text('reason');
            $table->timestampTz('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recipe_market_comment_report_actions');
        Schema::dropIfExists('recipe_market_comment_reports');
        Schema::dropIfExists('recipe_market_comment_edits');
        Schema::dropIfExists('recipe_market_comments');
    }
};
