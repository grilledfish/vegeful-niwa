<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recipe_acquisitions', function (Blueprint $table): void {
            $table->string('snapshot_version', 30)->nullable();
            $table->json('market_snapshot')->nullable();
        });
        Schema::table('sale_items', function (Blueprint $table): void {
            $table->foreignId('recipe_market_listing_id')->nullable()->after('recipe_version_id')->constrained('recipe_market_listings')->restrictOnDelete();
            $table->json('market_snapshot')->nullable()->after('amount');
            $table->index(['recipe_market_listing_id', 'sale_id']);
        });
        if (DB::getDriverName() === 'sqlite') {
            DB::statement("CREATE TRIGGER sale_items_values_check_insert BEFORE INSERT ON sale_items WHEN NEW.quantity <= 0 OR NEW.unit_price < 0 OR NEW.amount < 0 BEGIN SELECT RAISE(ABORT, 'invalid sale item values'); END");
            DB::statement("CREATE TRIGGER sale_items_values_check_update BEFORE UPDATE ON sale_items WHEN NEW.quantity <= 0 OR NEW.unit_price < 0 OR NEW.amount < 0 BEGIN SELECT RAISE(ABORT, 'invalid sale item values'); END");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('DROP TRIGGER IF EXISTS sale_items_values_check_insert');
            DB::statement('DROP TRIGGER IF EXISTS sale_items_values_check_update');
        }
        Schema::table('sale_items', function (Blueprint $table): void {
            $table->dropIndex(['recipe_market_listing_id', 'sale_id']);
            $table->dropConstrainedForeignId('recipe_market_listing_id');
            $table->dropColumn('market_snapshot');
        });
        Schema::table('recipe_acquisitions', function (Blueprint $table): void {
            $table->dropColumn(['snapshot_version', 'market_snapshot']);
        });
    }
};
