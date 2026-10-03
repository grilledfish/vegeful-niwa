<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $table): void {
            $table->string('fax_number', 30)->nullable()->after('telephone');
        });
        Schema::create('purchase_fax_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('purchase_id')->unique()->constrained()->restrictOnDelete();
            $table->string('status', 20)->default('GENERATED');
            $table->string('fax_number', 30);
            $table->json('document_snapshot');
            $table->unsignedInteger('output_count')->default(0);
            $table->foreignId('last_output_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('last_output_at')->nullable();
            $table->foreignId('sent_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('sent_at')->nullable();
            $table->text('sent_note')->nullable();
            $table->timestampsTz();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE purchase_fax_documents ADD CONSTRAINT purchase_fax_status_valid CHECK (status IN ('GENERATED','SENT'))");
            DB::statement('ALTER TABLE purchase_fax_documents ADD CONSTRAINT purchase_fax_output_count_valid CHECK (output_count >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_fax_documents');
        Schema::table('suppliers', fn (Blueprint $table) => $table->dropColumn('fax_number'));
    }
};
