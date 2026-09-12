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
            $table->boolean('legacy_public')->default(false);
            $table->string('link_token_hash', 64)->nullable()->unique();
            $table->timestampTz('link_token_issued_at')->nullable();
            $table->timestampTz('link_token_revoked_at')->nullable();
            $table->text('status_reason')->nullable();
            $table->index(['status', 'legacy_public', 'published_at']);
        });

        Schema::create('recipe_market_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recipe_market_listing_id')->constrained()->restrictOnDelete();
            $table->foreignId('recipe_version_id')->constrained()->restrictOnDelete();
            $table->foreignId('applicant_user_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 20);
            $table->unsignedInteger('submission_no');
            $table->timestampTz('submitted_at');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->text('reason')->nullable();
            $table->json('checklist')->nullable();
            $table->timestampsTz();
            $table->unique(['recipe_market_listing_id', 'submission_no']);
            $table->index(['recipe_market_listing_id', 'status']);
        });

        DB::table('recipe_market_listings')->where('status', 'PUBLISHED')->update(['status' => 'PUBLIC', 'legacy_public' => true]);

        if (DB::getDriverName() !== 'sqlite') {
            DB::statement("ALTER TABLE recipe_market_listings ADD CONSTRAINT recipe_market_listings_status_valid CHECK (status IN ('DRAFT','PRIVATE','LINK','PUBLIC','SUSPENDED','ARCHIVED','PUBLISHED'))");
            DB::statement("ALTER TABLE recipe_market_reviews ADD CONSTRAINT recipe_market_reviews_status_valid CHECK (status IN ('SUBMITTED','RETURNED','APPROVED','REJECTED','WITHDRAWN'))");
        } else {
            DB::statement("CREATE TRIGGER recipe_market_listings_status_check_insert BEFORE INSERT ON recipe_market_listings WHEN NEW.status NOT IN ('DRAFT','PRIVATE','LINK','PUBLIC','SUSPENDED','ARCHIVED','PUBLISHED') BEGIN SELECT RAISE(ABORT, 'invalid listing status'); END");
            DB::statement("CREATE TRIGGER recipe_market_listings_status_check_update BEFORE UPDATE OF status ON recipe_market_listings WHEN NEW.status NOT IN ('DRAFT','PRIVATE','LINK','PUBLIC','SUSPENDED','ARCHIVED','PUBLISHED') BEGIN SELECT RAISE(ABORT, 'invalid listing status'); END");
            DB::statement("CREATE TRIGGER recipe_market_reviews_status_check_insert BEFORE INSERT ON recipe_market_reviews WHEN NEW.status NOT IN ('SUBMITTED','RETURNED','APPROVED','REJECTED','WITHDRAWN') BEGIN SELECT RAISE(ABORT, 'invalid review status'); END");
            DB::statement("CREATE TRIGGER recipe_market_reviews_status_check_update BEFORE UPDATE OF status ON recipe_market_reviews WHEN NEW.status NOT IN ('SUBMITTED','RETURNED','APPROVED','REJECTED','WITHDRAWN') BEGIN SELECT RAISE(ABORT, 'invalid review status'); END");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('DROP TRIGGER IF EXISTS recipe_market_listings_status_check_insert');
            DB::statement('DROP TRIGGER IF EXISTS recipe_market_listings_status_check_update');
            DB::statement('DROP TRIGGER IF EXISTS recipe_market_reviews_status_check_insert');
            DB::statement('DROP TRIGGER IF EXISTS recipe_market_reviews_status_check_update');
        }

        Schema::dropIfExists('recipe_market_reviews');
        Schema::table('recipe_market_listings', function (Blueprint $table): void {
            $table->dropIndex(['status', 'legacy_public', 'published_at']);
            $table->dropUnique(['link_token_hash']);
            $table->dropColumn(['legacy_public', 'link_token_hash', 'link_token_issued_at', 'link_token_revoked_at', 'status_reason']);
        });
    }
};
