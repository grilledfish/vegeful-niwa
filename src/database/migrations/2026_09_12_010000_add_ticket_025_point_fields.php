<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->boolean('point_eligible')->default(false)->after('active');
        });
        Schema::table('sales', function (Blueprint $table): void {
            $table->foreignId('customer_user_id')->nullable()->after('created_by')->constrained('users')->restrictOnDelete();
        });

        Schema::create('point_rules', function (Blueprint $table): void {
            $table->id();
            $table->string('rule_code', 50)->unique();
            $table->string('name', 120);
            $table->integer('points');
            $table->string('status', 20)->default('ACTIVE');
            $table->timestampTz('valid_from')->nullable();
            $table->timestampTz('valid_until')->nullable();
            $table->timestampsTz();
        });
        Schema::create('point_transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('type', 20);
            $table->integer('points');
            $table->string('reference_type', 80)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('description', 255);
            $table->string('rule_code', 50)->nullable();
            $table->string('rule_version', 50)->nullable();
            $table->json('metadata')->nullable();
            $table->foreignId('reversal_of_point_transaction_id')->nullable()->constrained('point_transactions')->restrictOnDelete();
            $table->timestampsTz();
            $table->unique(['user_id', 'type', 'rule_code', 'reference_type', 'reference_id'], 'point_transactions_idempotency');
            $table->index(['user_id', 'created_at']);
        });
        Schema::create('rewards', function (Blueprint $table): void {
            $table->id();
            $table->string('reward_code', 50)->unique();
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->unsignedInteger('required_points');
            $table->string('reward_type', 50);
            $table->string('status', 20)->default('ACTIVE');
            $table->timestampTz('valid_from')->nullable();
            $table->timestampTz('valid_until')->nullable();
            $table->timestampsTz();
        });
        Schema::create('reward_redemptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('reward_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('required_points_snapshot');
            $table->string('status', 20)->default('ISSUED');
            $table->timestampTz('redeemed_at');
            $table->timestampTz('used_at')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->timestampTz('expires_at')->nullable();
            $table->timestampsTz();
            $table->index(['user_id', 'status']);
        });
        Schema::create('recipe_market_listings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recipe_id')->constrained()->restrictOnDelete();
            $table->foreignId('recipe_version_id')->constrained()->restrictOnDelete();
            $table->foreignId('owner_user_id')->constrained('users')->restrictOnDelete();
            $table->string('title', 160);
            $table->text('description')->nullable();
            $table->string('status', 20)->default('DRAFT');
            $table->timestampTz('published_at')->nullable();
            $table->timestampTz('unpublished_at')->nullable();
            $table->timestampsTz();
            $table->index(['status', 'published_at']);
        });
        Schema::create('recipe_acquisitions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('recipe_market_listing_id')->constrained()->restrictOnDelete();
            $table->foreignId('recipe_id')->constrained()->restrictOnDelete();
            $table->foreignId('recipe_version_id')->constrained()->restrictOnDelete();
            $table->timestampTz('acquired_at');
            $table->timestampsTz();
            $table->unique(['user_id', 'recipe_market_listing_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recipe_acquisitions');
        Schema::dropIfExists('recipe_market_listings');
        Schema::dropIfExists('reward_redemptions');
        Schema::dropIfExists('rewards');
        Schema::dropIfExists('point_transactions');
        Schema::dropIfExists('point_rules');
        Schema::table('sales', fn (Blueprint $table) => $table->dropConstrainedForeignId('customer_user_id'));
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('point_eligible'));
    }
};
