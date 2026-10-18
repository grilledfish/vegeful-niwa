<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recipe_market_listings', function (Blueprint $table): void {
            $table->json('tags')->nullable();
            $table->uuid('public_identifier')->nullable()->unique();
        });
        DB::table('recipe_market_listings')->whereNull('public_identifier')->orderBy('id')->eachById(fn ($row) => DB::table('recipe_market_listings')->where('id', $row->id)->update(['public_identifier' => (string) Str::uuid()]));
        Schema::create('recipe_market_interactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recipe_market_listing_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->boolean('favorite')->default(false);
            $table->unsignedTinyInteger('rating')->nullable();
            $table->string('status', 20)->default('VISIBLE');
            $table->text('moderation_reason')->nullable();
            $table->foreignId('moderated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('moderated_at')->nullable();
            $table->timestampsTz();
            $table->unique(['recipe_market_listing_id', 'user_id']);
            $table->index(['user_id', 'favorite']);
        });
        Schema::create('recipe_market_comments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recipe_market_listing_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->text('body');
            $table->string('status', 20)->default('VISIBLE');
            $table->text('hidden_reason')->nullable();
            $table->foreignId('hidden_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('hidden_at')->nullable();
            $table->timestampsTz();
            $table->index(['recipe_market_listing_id', 'status', 'created_at']);
        });
        Schema::create('recipe_market_comment_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recipe_market_comment_id')->constrained()->restrictOnDelete();
            $table->text('body');
            $table->foreignId('edited_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('created_at');
        });
        Schema::create('recipe_market_comment_reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recipe_market_comment_id')->constrained()->restrictOnDelete();
            $table->foreignId('reporter_user_id')->constrained('users')->restrictOnDelete();
            $table->string('category', 40);
            $table->text('description');
            $table->string('status', 20)->default('OPEN');
            $table->text('resolution_reason')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampsTz();
            $table->unique(['recipe_market_comment_id', 'reporter_user_id', 'status']);
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE recipe_market_interactions ADD CONSTRAINT phase03_rating_valid CHECK (rating IS NULL OR (rating BETWEEN 1 AND 5))');
            DB::statement("ALTER TABLE recipe_market_interactions ADD CONSTRAINT phase03_interaction_status_valid CHECK (status IN ('VISIBLE','HIDDEN'))");
            DB::statement("ALTER TABLE recipe_market_comments ADD CONSTRAINT phase03_comment_status_valid CHECK (status IN ('VISIBLE','HIDDEN','USER_HIDDEN'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('recipe_market_comment_reports');
        Schema::dropIfExists('recipe_market_comment_revisions');
        Schema::dropIfExists('recipe_market_comments');
        Schema::dropIfExists('recipe_market_interactions');
        Schema::table('recipe_market_listings', function (Blueprint $table): void {
            $table->dropUnique(['public_identifier']);
            $table->dropColumn(['tags', 'public_identifier']);
        });
    }
};
