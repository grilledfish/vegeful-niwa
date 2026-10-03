<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchases', function (Blueprint $table): void {
            $table->string('source_type', 30)->default('FAX_ORDER')->after('status');
            $table->timestampTz('purchased_at')->nullable()->after('ordered_at');
            $table->text('direct_purchase_reason')->nullable()->after('remarks');
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE purchases ADD CONSTRAINT purchases_source_type_valid CHECK (source_type IN ('FAX_ORDER','DIRECT_PURCHASE'))");
            DB::statement("ALTER TABLE purchases ADD CONSTRAINT purchases_direct_fields_valid CHECK ((source_type = 'FAX_ORDER') OR (purchased_at IS NOT NULL AND direct_purchase_reason IS NOT NULL AND length(trim(direct_purchase_reason)) > 0))");
        }
    }

    public function down(): void
    {
        Schema::table('purchases', function (Blueprint $table): void {
            $table->dropColumn(['source_type', 'purchased_at', 'direct_purchase_reason']);
        });
    }
};
