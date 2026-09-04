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
            DB::statement('CREATE TABLE products (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, product_code VARCHAR(30) NOT NULL UNIQUE, name VARCHAR(120) NOT NULL, category_code VARCHAR(30) NOT NULL, selling_price NUMERIC(14,2) NOT NULL CHECK (selling_price >= 0), tax_rate NUMERIC(5,4) NOT NULL CHECK (tax_rate >= 0), active BOOLEAN NOT NULL DEFAULT 1, created_at DATETIME, updated_at DATETIME)');

            return;
        }

        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->string('product_code', 30)->unique();
            $table->string('name', 120);
            $table->string('category_code', 30);
            $table->decimal('selling_price', 14, 2);
            $table->decimal('tax_rate', 5, 4);
            $table->boolean('active')->default(true);
            $table->timestampsTz();
        });

        DB::statement('ALTER TABLE products ADD CONSTRAINT products_selling_price_nonnegative CHECK (selling_price >= 0)');
        DB::statement('ALTER TABLE products ADD CONSTRAINT products_tax_rate_nonnegative CHECK (tax_rate >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
