<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE recipe_market_interactions DROP CONSTRAINT IF EXISTS phase03_interaction_status_valid');
            DB::statement("ALTER TABLE recipe_market_interactions ADD CONSTRAINT phase03_interaction_status_valid CHECK (status IN ('VISIBLE','HIDDEN','CANCELLED'))");
        }
        Schema::create('point_balance_baselines', function (Blueprint $table): void {
            $table->foreignId('user_id')->primary()->constrained()->restrictOnDelete();
            $table->integer('points');
            $table->timestampTz('cutover_at');
            $table->timestampsTz();
        });

        $cutover = now();
        DB::table('users')->orderBy('id')->eachById(function ($user) use ($cutover): void {
            DB::table('point_balance_baselines')->insert([
                'user_id' => $user->id,
                'points' => (int) DB::table('point_transactions')->where('user_id', $user->id)->sum('points'),
                'cutover_at' => $cutover,
                'created_at' => $cutover,
                'updated_at' => $cutover,
            ]);
        });

        Schema::create('recipe_rating_point_states', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recipe_market_listing_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->boolean('consumed')->default(false);
            $table->boolean('consumption_exempt')->default(false);
            $table->boolean('author_awarded')->default(false);
            $table->foreignId('spend_point_transaction_id')->nullable()->constrained('point_transactions')->restrictOnDelete();
            $table->foreignId('author_point_transaction_id')->nullable()->constrained('point_transactions')->restrictOnDelete();
            $table->string('rule_version', 20)->default('1');
            $table->timestampsTz();
            $table->unique(['recipe_market_listing_id', 'user_id'], 'rating_point_state_listing_user_unique');
        });
        Schema::create('recipe_rating_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recipe_market_listing_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('operation', 20);
            $table->unsignedTinyInteger('previous_rating')->nullable();
            $table->unsignedTinyInteger('rating')->nullable();
            $table->string('previous_status', 20)->nullable();
            $table->string('status', 20);
            $table->string('operation_id', 128)->unique();
            $table->timestampTz('occurred_at');
            $table->index(['recipe_market_listing_id', 'occurred_at']);
            $table->index(['user_id', 'occurred_at']);
        });
        Schema::create('recipe_recommendation_models', function (Blueprint $table): void {
            $table->id();
            $table->string('model_version', 80)->unique();
            $table->string('status', 20);
            $table->timestampTz('generated_at');
            $table->timestampsTz();
        });
        Schema::create('recipe_item_similarities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recipe_market_listing_id')->constrained()->restrictOnDelete();
            $table->foreignId('similar_recipe_market_listing_id')->constrained('recipe_market_listings')->restrictOnDelete();
            $table->decimal('similarity', 12, 8);
            $table->unsignedInteger('common_raters');
            $table->string('model_version', 80);
            $table->timestampTz('generated_at');
            $table->unique(['recipe_market_listing_id', 'similar_recipe_market_listing_id', 'model_version'], 'recipe_similarity_pair_version_unique');
            $table->index(['model_version', 'recipe_market_listing_id', 'similarity']);
        });

        DB::table('recipe_market_interactions')->whereNotNull('rating')->orderBy('id')->eachById(function ($row) use ($cutover): void {
            DB::table('recipe_rating_point_states')->insertOrIgnore([
                'recipe_market_listing_id' => $row->recipe_market_listing_id,
                'user_id' => $row->user_id,
                'consumed' => false,
                'consumption_exempt' => true,
                'author_awarded' => false,
                'rule_version' => '1',
                'created_at' => $cutover,
                'updated_at' => $cutover,
            ]);
        });

        $legacyIds = DB::table('recipe_votes')->pluck('id');
        DB::table('audit_logs')->where('auditable_type', 'RECIPE_VOTE')->delete();
        DB::table('recipe_votes')->update(['voter_point_transaction_id' => null, 'author_point_transaction_id' => null]);
        DB::table('point_transactions')->whereNotNull('recipe_vote_id')->update(['recipe_vote_id' => null]);
        DB::table('point_transactions')->whereIn('rule_code', ['RECIPE_VOTE', 'RECIPE_VOTE_AUTHOR', 'MANUAL_VOTE_SPEND', 'MANUAL_VOTE_AUTHOR_EARN'])->delete();
        if ($legacyIds->isNotEmpty()) {
            DB::table('point_transactions')->where('reference_type', 'RecipeVote')->whereIn('reference_id', $legacyIds)->delete();
        }
        DB::table('recipe_votes')->delete();
        Schema::table('point_transactions', function (Blueprint $table): void {
            $table->dropUnique('point_transactions_vote_unique');
            $table->dropConstrainedForeignId('recipe_vote_id');
        });
        Schema::drop('recipe_votes');
    }

    public function down(): void
    {
        Schema::dropIfExists('recipe_item_similarities');
        Schema::dropIfExists('recipe_recommendation_models');
        Schema::dropIfExists('recipe_rating_events');
        Schema::dropIfExists('recipe_rating_point_states');
        Schema::dropIfExists('point_balance_baselines');
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE recipe_market_interactions DROP CONSTRAINT IF EXISTS phase03_interaction_status_valid');
            DB::statement("ALTER TABLE recipe_market_interactions ADD CONSTRAINT phase03_interaction_status_valid CHECK (status IN ('VISIBLE','HIDDEN'))");
        }
    }
};
