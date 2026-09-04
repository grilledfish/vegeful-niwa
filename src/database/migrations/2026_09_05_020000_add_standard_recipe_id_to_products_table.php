<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('ALTER TABLE products ADD COLUMN standard_recipe_id INTEGER NULL REFERENCES recipes(id) ON DELETE SET NULL');
            DB::statement('CREATE INDEX products_standard_recipe_id_index ON products (standard_recipe_id)');

            return;
        }

        Schema::table('products', function (Blueprint $table): void {
            $table->foreignId('standard_recipe_id')->nullable()->after('category_code')->constrained('recipes')->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('DROP INDEX IF EXISTS products_standard_recipe_id_index');
            DB::statement('ALTER TABLE products DROP COLUMN standard_recipe_id');

            return;
        }

        Schema::table('products', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('standard_recipe_id');
        });
    }
};
