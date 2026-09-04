<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recipes', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->string('type', 20);
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->index(['type', 'owner_user_id']);
        });

        Schema::create('recipe_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recipe_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version_no');
            $table->string('status', 20)->default('DRAFT');
            $table->text('note')->nullable();
            $table->timestampTz('published_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->unique(['recipe_id', 'version_no']);
            $table->index(['recipe_id', 'status']);
        });

        Schema::create('recipe_version_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recipe_version_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ingredient_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 14, 3);
            $table->unsignedInteger('sort_order')->nullable();
            $table->timestampsTz();
            $table->unique(['recipe_version_id', 'ingredient_id']);
        });

        $this->addChecks();
        DB::statement("CREATE UNIQUE INDEX recipe_versions_one_active_per_recipe ON recipe_versions (recipe_id) WHERE status = 'ACTIVE'");
    }

    private function addChecks(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement("ALTER TABLE recipes ADD CONSTRAINT recipes_type_owner_valid CHECK ((type = 'STANDARD' AND owner_user_id IS NULL) OR (type = 'MY' AND owner_user_id IS NOT NULL))");
            DB::statement("ALTER TABLE recipe_versions ADD CONSTRAINT recipe_versions_status_valid CHECK (status IN ('DRAFT','ACTIVE','ARCHIVED'))");
            DB::statement('ALTER TABLE recipe_versions ADD CONSTRAINT recipe_versions_number_positive CHECK (version_no > 0)');
            DB::statement('ALTER TABLE recipe_version_items ADD CONSTRAINT recipe_version_items_quantity_positive CHECK (quantity > 0)');

            return;
        }

        DB::statement("CREATE TRIGGER recipes_type_owner_check_insert BEFORE INSERT ON recipes WHEN NOT ((NEW.type = 'STANDARD' AND NEW.owner_user_id IS NULL) OR (NEW.type = 'MY' AND NEW.owner_user_id IS NOT NULL)) BEGIN SELECT RAISE(ABORT, 'invalid recipe owner'); END");
        DB::statement("CREATE TRIGGER recipes_type_owner_check_update BEFORE UPDATE ON recipes WHEN NOT ((NEW.type = 'STANDARD' AND NEW.owner_user_id IS NULL) OR (NEW.type = 'MY' AND NEW.owner_user_id IS NOT NULL)) BEGIN SELECT RAISE(ABORT, 'invalid recipe owner'); END");
        DB::statement("CREATE TRIGGER recipe_versions_values_check_insert BEFORE INSERT ON recipe_versions WHEN NEW.status NOT IN ('DRAFT','ACTIVE','ARCHIVED') OR NEW.version_no <= 0 BEGIN SELECT RAISE(ABORT, 'invalid recipe version'); END");
        DB::statement("CREATE TRIGGER recipe_versions_values_check_update BEFORE UPDATE ON recipe_versions WHEN NEW.status NOT IN ('DRAFT','ACTIVE','ARCHIVED') OR NEW.version_no <= 0 BEGIN SELECT RAISE(ABORT, 'invalid recipe version'); END");
        DB::statement("CREATE TRIGGER recipe_version_items_quantity_check_insert BEFORE INSERT ON recipe_version_items WHEN NEW.quantity <= 0 BEGIN SELECT RAISE(ABORT, 'quantity must be positive'); END");
        DB::statement("CREATE TRIGGER recipe_version_items_quantity_check_update BEFORE UPDATE ON recipe_version_items WHEN NEW.quantity <= 0 BEGIN SELECT RAISE(ABORT, 'quantity must be positive'); END");
    }

    public function down(): void
    {
        Schema::dropIfExists('recipe_version_items');
        Schema::dropIfExists('recipe_versions');
        Schema::dropIfExists('recipes');
    }
};
