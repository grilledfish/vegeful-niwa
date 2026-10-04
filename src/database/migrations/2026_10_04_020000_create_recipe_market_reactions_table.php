<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recipe_market_reactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recipe_market_listing_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->boolean('favorite')->default(false);
            $table->unsignedTinyInteger('rating')->nullable();
            $table->string('rating_status', 20)->default('NONE');
            $table->timestampTz('favorited_at')->nullable();
            $table->timestampTz('rated_at')->nullable();
            $table->timestampTz('rating_cancelled_at')->nullable();
            $table->text('moderation_reason')->nullable();
            $table->foreignId('moderated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('moderated_at')->nullable();
            $table->timestampsTz();
            $table->unique(['recipe_market_listing_id', 'user_id']);
            $table->index(['user_id', 'favorite']);
            $table->index(['recipe_market_listing_id', 'rating_status', 'rating']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE recipe_market_reactions ADD CONSTRAINT recipe_market_reactions_rating_valid CHECK (rating IS NULL OR rating BETWEEN 1 AND 5)');
            DB::statement('ALTER TABLE recipe_market_reactions ADD CONSTRAINT recipe_market_reactions_status_valid CHECK (rating_status IN (\'NONE\',\'ACTIVE\',\'CANCELLED\',\'HIDDEN\'))');
        } else {
            DB::statement('CREATE TRIGGER recipe_market_reactions_check_insert BEFORE INSERT ON recipe_market_reactions WHEN (NEW.rating IS NOT NULL AND (NEW.rating < 1 OR NEW.rating > 5)) OR NEW.rating_status NOT IN (\'NONE\',\'ACTIVE\',\'CANCELLED\',\'HIDDEN\') BEGIN SELECT RAISE(ABORT, \'invalid recipe market reaction\'); END');
            DB::statement('CREATE TRIGGER recipe_market_reactions_check_update BEFORE UPDATE ON recipe_market_reactions WHEN (NEW.rating IS NOT NULL AND (NEW.rating < 1 OR NEW.rating > 5)) OR NEW.rating_status NOT IN (\'NONE\',\'ACTIVE\',\'CANCELLED\',\'HIDDEN\') BEGIN SELECT RAISE(ABORT, \'invalid recipe market reaction\'); END');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('DROP TRIGGER IF EXISTS recipe_market_reactions_check_insert');
            DB::statement('DROP TRIGGER IF EXISTS recipe_market_reactions_check_update');
        }
        Schema::dropIfExists('recipe_market_reactions');
    }
};
