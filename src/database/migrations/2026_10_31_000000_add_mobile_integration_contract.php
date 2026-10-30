<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_recipe_offerings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('recipe_market_listing_id')->constrained()->restrictOnDelete();
            $table->foreignId('recipe_version_id')->constrained()->restrictOnDelete();
            $table->boolean('active')->default(false);
            $table->timestampsTz();
            $table->unique(['store_id', 'product_id', 'recipe_market_listing_id', 'recipe_version_id'], 'product_recipe_offerings_combination_unique');
            $table->index(['store_id', 'active']);
        });

        Schema::table('customer_order_items', function (Blueprint $table): void {
            $table->foreignId('product_recipe_offering_id')->nullable()->after('customer_order_id')->constrained()->restrictOnDelete();
            $table->foreignId('recipe_market_listing_id')->nullable()->after('recipe_version_id')->constrained()->restrictOnDelete();
            $table->json('market_snapshot_json')->nullable()->after('recipe_snapshot_json');
        });

        Schema::create('recipe_votes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vote_subject_id')->constrained('recipes')->restrictOnDelete();
            $table->foreignId('recipe_market_listing_id')->constrained()->restrictOnDelete();
            $table->foreignId('voter_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('author_user_id')->constrained('users')->restrictOnDelete();
            $table->string('recipe_kind', 30);
            $table->string('status', 20)->default('VALID');
            $table->timestampTz('voted_at');
            $table->foreignId('voter_point_transaction_id')->nullable()->constrained('point_transactions')->restrictOnDelete();
            $table->foreignId('author_point_transaction_id')->nullable()->constrained('point_transactions')->restrictOnDelete();
            $table->timestampsTz();
            $table->unique(['vote_subject_id', 'voter_user_id']);
            $table->index(['status', 'voted_at']);
        });

        Schema::table('point_transactions', function (Blueprint $table): void {
            $table->foreignId('sale_id')->nullable()->after('reference_id')->constrained()->restrictOnDelete();
            $table->foreignId('recipe_vote_id')->nullable()->after('sale_id')->constrained('recipe_votes')->restrictOnDelete();
            $table->unique(['user_id', 'rule_code', 'sale_id'], 'point_transactions_purchase_unique');
            $table->unique(['user_id', 'type', 'recipe_vote_id'], 'point_transactions_vote_unique');
            $table->unique('reversal_of_point_transaction_id');
        });

        if (DB::getDriverName() !== 'sqlite') {
            DB::statement("ALTER TABLE recipe_votes ADD CONSTRAINT recipe_votes_status_valid CHECK (status IN ('VALID','INVALIDATED'))");
        }
    }

    public function down(): void
    {
        Schema::table('point_transactions', function (Blueprint $table): void {
            $table->dropUnique('point_transactions_purchase_unique');
            $table->dropUnique('point_transactions_vote_unique');
            $table->dropUnique(['reversal_of_point_transaction_id']);
            $table->dropConstrainedForeignId('recipe_vote_id');
            $table->dropConstrainedForeignId('sale_id');
        });
        Schema::dropIfExists('recipe_votes');
        Schema::table('customer_order_items', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('product_recipe_offering_id');
            $table->dropConstrainedForeignId('recipe_market_listing_id');
            $table->dropColumn('market_snapshot_json');
        });
        Schema::dropIfExists('product_recipe_offerings');
    }
};
