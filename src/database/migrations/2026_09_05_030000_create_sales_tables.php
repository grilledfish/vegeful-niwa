<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales', function (Blueprint $table): void {
            $table->id();
            $table->timestampTz('sold_at');
            $table->string('status', 20)->default('DRAFT');
            $table->text('note')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('confirmed_at')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->index(['status', 'sold_at']);
        });

        Schema::create('sale_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('recipe_version_id')->nullable()->constrained()->restrictOnDelete();
            $table->decimal('quantity', 14, 3);
            $table->decimal('unit_price', 14, 2);
            $table->decimal('amount', 14, 2);
            $table->unsignedInteger('sort_order')->nullable();
            $table->timestampsTz();
            $table->index(['sale_id', 'sort_order']);
        });

        $this->addChecks();
    }

    private function addChecks(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement("ALTER TABLE sales ADD CONSTRAINT sales_status_valid CHECK (status IN ('DRAFT','CONFIRMED'))");
            DB::statement('ALTER TABLE sale_items ADD CONSTRAINT sale_items_quantity_positive CHECK (quantity > 0)');
            DB::statement('ALTER TABLE sale_items ADD CONSTRAINT sale_items_unit_price_nonnegative CHECK (unit_price >= 0)');
            DB::statement('ALTER TABLE sale_items ADD CONSTRAINT sale_items_amount_nonnegative CHECK (amount >= 0)');

            return;
        }

        DB::statement("CREATE TRIGGER sales_status_check_insert BEFORE INSERT ON sales WHEN NEW.status NOT IN ('DRAFT','CONFIRMED') BEGIN SELECT RAISE(ABORT, 'invalid sale status'); END");
        DB::statement("CREATE TRIGGER sales_status_check_update BEFORE UPDATE OF status ON sales WHEN NEW.status NOT IN ('DRAFT','CONFIRMED') BEGIN SELECT RAISE(ABORT, 'invalid sale status'); END");
        DB::statement("CREATE TRIGGER sale_items_values_check_insert BEFORE INSERT ON sale_items WHEN NEW.quantity <= 0 OR NEW.unit_price < 0 OR NEW.amount < 0 BEGIN SELECT RAISE(ABORT, 'invalid sale item values'); END");
        DB::statement("CREATE TRIGGER sale_items_values_check_update BEFORE UPDATE ON sale_items WHEN NEW.quantity <= 0 OR NEW.unit_price < 0 OR NEW.amount < 0 BEGIN SELECT RAISE(ABORT, 'invalid sale item values'); END");
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_items');
        Schema::dropIfExists('sales');
    }
};
