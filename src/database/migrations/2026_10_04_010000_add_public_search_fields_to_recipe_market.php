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
            $table->uuid('public_identifier')->nullable()->unique();
        });

        DB::table('recipe_market_listings')->select('id')->orderBy('id')->each(function (object $listing): void {
            DB::table('recipe_market_listings')->where('id', $listing->id)->update(['public_identifier' => (string) Str::uuid()]);
        });

        Schema::create('recipe_market_listing_tags', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recipe_market_listing_id')->constrained()->cascadeOnDelete();
            $table->string('tag', 50);
            $table->timestampsTz();
            $table->unique(['recipe_market_listing_id', 'tag']);
            $table->index('tag');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recipe_market_listing_tags');
        Schema::table('recipe_market_listings', fn (Blueprint $table) => $table->dropColumn('public_identifier'));
    }
};
