<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE payments DROP CONSTRAINT payments_status_valid');
            DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_status_valid CHECK (status IN ('PENDING','CAPTURED','FAILED','REFUNDED'))");
        }
        Schema::create('refunds', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_id')->unique()->constrained()->restrictOnDelete();
            $table->string('provider_refund_id', 100)->unique();
            $table->string('status', 20);
            $table->decimal('amount', 14, 2);
            $table->text('reason');
            $table->timestampTz('refunded_at');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
        });
        Schema::table('customer_orders', function (Blueprint $table): void {
            $table->timestampTz('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('cancellation_reason')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('customer_orders', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('cancelled_by');
            $table->dropColumn(['cancelled_at', 'cancellation_reason']);
        });
        Schema::dropIfExists('refunds');
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE payments DROP CONSTRAINT payments_status_valid');
            DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_status_valid CHECK (status IN ('PENDING','CAPTURED','FAILED'))");
        }
    }
};
