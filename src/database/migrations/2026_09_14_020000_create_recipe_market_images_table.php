<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recipe_market_images', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recipe_market_listing_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('image_role', 20);
            $table->string('storage_key', 255);
            $table->string('thumbnail_storage_key', 255);
            $table->string('public_identifier', 80)->unique();
            $table->string('status', 20)->default('PENDING');
            $table->string('original_mime', 100);
            $table->string('mime', 100);
            $table->unsignedBigInteger('original_size');
            $table->unsignedBigInteger('size');
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->string('sha256', 64);
            $table->text('rejection_reason')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_primary')->default(false);
            $table->timestampTz('uploaded_at');
            $table->timestampTz('processed_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();
            $table->index(['recipe_market_listing_id', 'status', 'sort_order']);
            $table->index(['user_id', 'image_role', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recipe_market_images');
    }
};
