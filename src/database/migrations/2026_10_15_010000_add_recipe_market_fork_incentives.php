<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recipe_market_listings', function (Blueprint $table): void {
            $table->timestampTz('free_at')->nullable()->after('published_at');
        });
        Schema::table('point_transactions', function (Blueprint $table): void {
            $table->uuid('operation_id')->nullable()->after('rule_version');
            $table->string('ledger_role', 40)->nullable()->after('operation_id');
            $table->unique(['operation_id', 'ledger_role'], 'point_transactions_operation_role_unique');
        });
        Schema::table('customer_order_items', function (Blueprint $table): void {
            $table->foreignId('recipe_market_listing_id')->nullable()->after('recipe_version_id')->constrained('recipe_market_listings')->restrictOnDelete();
            $table->index(['customer_order_id', 'recipe_market_listing_id']);
        });

        Schema::create('recipe_forks', function (Blueprint $table): void {
            $table->id();
            $table->uuid('operation_id')->unique();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('source_listing_id')->constrained('recipe_market_listings')->restrictOnDelete();
            $table->foreignId('source_recipe_id')->constrained('recipes')->restrictOnDelete();
            $table->foreignId('source_recipe_version_id')->constrained('recipe_versions')->restrictOnDelete();
            $table->foreignId('new_recipe_id')->unique()->constrained('recipes')->restrictOnDelete();
            $table->foreignId('beneficiary_author_id')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('points_spent')->default(0);
            $table->unsignedInteger('author_points_awarded')->default(0);
            $table->timestampsTz();
        });
        Schema::create('manual_votes', function (Blueprint $table): void {
            $table->id();
            $table->uuid('operation_id')->unique();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('recipe_market_listing_id')->constrained()->restrictOnDelete();
            $table->foreignId('spend_transaction_id')->constrained('point_transactions')->restrictOnDelete();
            $table->foreignId('author_transaction_id')->nullable()->constrained('point_transactions')->restrictOnDelete();
            $table->timestampsTz();
            $table->unique(['user_id', 'recipe_market_listing_id']);
        });
        Schema::create('recipe_vote_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recipe_market_listing_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_order_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('type', 30);
            $table->smallInteger('value');
            $table->foreignId('reversal_of_id')->nullable()->unique()->constrained('recipe_vote_events')->restrictOnDelete();
            $table->timestampTz('occurred_at');
            $table->timestampsTz();
            $table->index(['recipe_market_listing_id', 'occurred_at']);
        });
        Schema::create('purchase_completions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_order_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->timestampTz('completed_at');
            $table->timestampsTz();
        });
        Schema::create('user_recipe_purchase_series', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('recipe_market_listing_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('completed_order_count')->default(0);
            $table->timestampsTz();
            $table->unique(['user_id', 'recipe_market_listing_id'], 'purchase_series_user_listing_unique');
        });
        Schema::create('repeat_purchase_votes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_order_id')->constrained()->restrictOnDelete();
            $table->foreignId('recipe_market_listing_id')->constrained()->restrictOnDelete();
            $table->foreignId('recipe_vote_event_id')->unique()->constrained()->restrictOnDelete();
            $table->timestampsTz();
            $table->unique(['user_id', 'customer_order_id', 'recipe_market_listing_id'], 'repeat_votes_user_order_listing_unique');
        });

        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE recipe_vote_events ADD CONSTRAINT recipe_vote_events_value_valid CHECK (value IN (-1, 1))');
            DB::statement("ALTER TABLE recipe_vote_events ADD CONSTRAINT recipe_vote_events_type_valid CHECK (type IN ('MANUAL','REPEAT_PURCHASE','REVERSAL'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('repeat_purchase_votes');
        Schema::dropIfExists('user_recipe_purchase_series');
        Schema::dropIfExists('purchase_completions');
        Schema::dropIfExists('recipe_vote_events');
        Schema::dropIfExists('manual_votes');
        Schema::dropIfExists('recipe_forks');
        Schema::table('customer_order_items', function (Blueprint $table): void {
            $table->dropIndex(['customer_order_id', 'recipe_market_listing_id']);
            $table->dropConstrainedForeignId('recipe_market_listing_id');
        });
        Schema::table('point_transactions', function (Blueprint $table): void {
            $table->dropUnique('point_transactions_operation_role_unique');
            $table->dropColumn(['operation_id', 'ledger_role']);
        });
        Schema::table('recipe_market_listings', fn (Blueprint $table) => $table->dropColumn('free_at'));
    }
};
