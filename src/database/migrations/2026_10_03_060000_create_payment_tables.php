<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_order_id')->unique()->constrained()->restrictOnDelete();
            $table->string('provider', 30);
            $table->string('provider_payment_id', 100)->unique();
            $table->string('status', 20);
            $table->string('currency', 3)->default('JPY');
            $table->decimal('amount', 14, 2);
            $table->timestampTz('captured_at')->nullable();
            $table->timestampsTz();
        });

        Schema::create('payment_webhook_events', function (Blueprint $table): void {
            $table->id();
            $table->string('provider', 30);
            $table->string('provider_event_id', 120);
            $table->string('event_type', 50);
            $table->string('payload_hash', 64);
            $table->foreignId('payment_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestampTz('processed_at')->nullable();
            $table->timestampsTz();
            $table->unique(['provider', 'provider_event_id']);
        });

        if (DB::getDriverName() !== 'sqlite') {
            DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_status_valid CHECK (status IN ('PENDING','CAPTURED','FAILED'))");
            DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_amount_nonnegative CHECK (amount >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_webhook_events');
        Schema::dropIfExists('payments');
    }
};
