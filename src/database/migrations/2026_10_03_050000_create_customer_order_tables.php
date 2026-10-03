<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stores', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 120);
            $table->boolean('active')->default(true);
            $table->timestampsTz();
        });

        Schema::create('pickup_slots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->unsignedInteger('capacity');
            $table->unsignedInteger('reserved_count')->default(0);
            $table->boolean('active')->default(true);
            $table->timestampsTz();
            $table->unique(['store_id', 'starts_at']);
            $table->index(['store_id', 'active', 'starts_at']);
        });

        Schema::create('customer_orders', function (Blueprint $table): void {
            $table->id();
            $table->string('order_no', 40)->unique();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->foreignId('pickup_slot_id')->constrained()->restrictOnDelete();
            $table->string('status', 30);
            $table->timestampTz('pickup_at');
            $table->timestampTz('payment_expires_at');
            $table->decimal('subtotal', 14, 2);
            $table->decimal('tax_amount', 14, 2);
            $table->decimal('total_amount', 14, 2);
            $table->unsignedInteger('version')->default(1);
            $table->timestampsTz();
            $table->index(['user_id', 'created_at']);
            $table->index(['store_id', 'status', 'pickup_at']);
        });

        Schema::create('customer_order_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('recipe_version_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 14, 3);
            $table->decimal('unit_price', 14, 2);
            $table->decimal('amount', 14, 2);
            $table->decimal('cost_amount', 14, 2);
            $table->decimal('gross_profit', 14, 2);
            $table->decimal('tax_rate', 7, 4);
            $table->json('product_snapshot_json');
            $table->json('recipe_snapshot_json');
            $table->json('material_snapshot_json');
            $table->json('allergen_snapshot_json');
            $table->timestampsTz();
        });

        $this->addChecks();
    }

    private function addChecks(): void
    {
        $statuses = "'PAYMENT_PENDING','PAID','ACCEPTED','PREPARING','READY','COMPLETED','CANCELLED','EXPIRED','REFUNDED'";
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE pickup_slots ADD CONSTRAINT pickup_slots_values_valid CHECK (ends_at > starts_at AND capacity > 0 AND reserved_count <= capacity)');
            DB::statement("ALTER TABLE customer_orders ADD CONSTRAINT customer_orders_status_valid CHECK (status IN ($statuses))");
            DB::statement('ALTER TABLE customer_orders ADD CONSTRAINT customer_orders_amounts_valid CHECK (subtotal >= 0 AND tax_amount >= 0 AND total_amount = subtotal + tax_amount AND version > 0)');
            DB::statement('ALTER TABLE customer_order_items ADD CONSTRAINT customer_order_items_values_valid CHECK (quantity > 0 AND unit_price >= 0 AND amount >= 0 AND cost_amount >= 0 AND tax_rate >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_order_items');
        Schema::dropIfExists('customer_orders');
        Schema::dropIfExists('pickup_slots');
        Schema::dropIfExists('stores');
    }
};
