<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Enums\RecipeVersionStatus;
use App\Exceptions\RecipeStateException;
use App\Models\Recipe;
use App\Models\RecipeVersion;
use App\Models\RecipeVersionItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class RecipeVersionService
{
    public function createDraftVersion(Recipe $recipe, array $data, User $user): RecipeVersion
    {
        return DB::transaction(function () use ($recipe, $data, $user): RecipeVersion {
            $lockedRecipe = Recipe::query()->lockForUpdate()->findOrFail($recipe->id);
            $versions = $lockedRecipe->versions()->lockForUpdate()->orderBy('version_no')->get();
            $source = $versions->firstWhere('status', RecipeVersionStatus::Active);
            $version = $lockedRecipe->versions()->create([
                'version_no' => ($versions->max('version_no') ?? 0) + 1,
                'status' => RecipeVersionStatus::Draft,
                'note' => $data['note'] ?? null,
                'created_by' => $user->id,
            ]);
            if ($source) {
                foreach ($source->items()->get() as $item) {
                    $version->items()->create($item->only(['ingredient_id', 'quantity', 'sort_order']));
                }
            }
            app(AuditLogService::class)->record(AuditAction::Create, 'RECIPE_VERSION', $version->id, [], ['recipe_id' => $version->recipe_id, 'version_no' => $version->version_no, 'status' => $version->status->value], [], $user);

            return $this->load($version);
        });
    }

    public function updateVersion(RecipeVersion $version, array $data): RecipeVersion
    {
        return DB::transaction(function () use ($version, $data): RecipeVersion {
            $locked = RecipeVersion::query()->lockForUpdate()->findOrFail($version->id);
            $before = ['status' => $locked->status->value, 'note' => $locked->note];
            $this->ensureDraft($locked);
            if (array_key_exists('note', $data)) {
                $locked->update(['note' => $data['note']]);
            }
            app(AuditLogService::class)->record(AuditAction::Update, 'RECIPE_VERSION', $locked->id, $before, ['status' => $locked->status->value, 'note' => $locked->note]);

            return $this->load($locked);
        });
    }

    public function publishVersion(RecipeVersion $version): RecipeVersion
    {
        return DB::transaction(function () use ($version): RecipeVersion {
            $recipeId = RecipeVersion::query()->whereKey($version->id)->value('recipe_id');
            Recipe::query()->lockForUpdate()->findOrFail($recipeId);
            $versions = RecipeVersion::query()->where('recipe_id', $recipeId)->lockForUpdate()->get();
            $target = $versions->firstWhere('id', $version->id);
            if (! $target) {
                abort(404);
            }
            $this->ensureDraft($target, 'DRAFTバージョンのみ公開できます。');
            RecipeVersion::query()->where('recipe_id', $recipeId)->where('status', RecipeVersionStatus::Active)->update(['status' => RecipeVersionStatus::Archived]);
            $target->update(['status' => RecipeVersionStatus::Active, 'published_at' => now()]);
            app(AuditLogService::class)->record(AuditAction::Activate, 'RECIPE_VERSION', $target->id, ['status' => RecipeVersionStatus::Draft->value], ['status' => RecipeVersionStatus::Active->value]);

            return $this->load($target->refresh());
        });
    }

    public function addItem(RecipeVersion $version, array $data): RecipeVersionItem
    {
        return DB::transaction(function () use ($version, $data): RecipeVersionItem {
            $locked = RecipeVersion::query()->lockForUpdate()->findOrFail($version->id);
            $this->ensureDraft($locked);

            $created = $locked->items()->create($data);
            app(AuditLogService::class)->record(AuditAction::Create, 'RECIPE_VERSION_ITEM', $created->id, [], $created->only(['recipe_version_id', 'ingredient_id', 'quantity', 'sort_order']));

            return $created->load('ingredient');
        });
    }

    public function updateItem(RecipeVersionItem $item, array $data): RecipeVersionItem
    {
        return DB::transaction(function () use ($item, $data): RecipeVersionItem {
            $locked = RecipeVersionItem::query()->lockForUpdate()->findOrFail($item->id);
            $version = RecipeVersion::query()->lockForUpdate()->findOrFail($locked->recipe_version_id);
            $this->ensureDraft($version);
            $before = $locked->only(['recipe_version_id', 'ingredient_id', 'quantity', 'sort_order']);
            $locked->update($data);
            app(AuditLogService::class)->record(AuditAction::Update, 'RECIPE_VERSION_ITEM', $locked->id, $before, $locked->refresh()->only(['recipe_version_id', 'ingredient_id', 'quantity', 'sort_order']));

            return $locked->refresh()->load('ingredient');
        });
    }

    public function deleteItem(RecipeVersionItem $item): void
    {
        DB::transaction(function () use ($item): void {
            $locked = RecipeVersionItem::query()->lockForUpdate()->findOrFail($item->id);
            $version = RecipeVersion::query()->lockForUpdate()->findOrFail($locked->recipe_version_id);
            $this->ensureDraft($version);
            $before = $locked->only(['recipe_version_id', 'ingredient_id', 'quantity', 'sort_order']);
            $locked->delete();
            app(AuditLogService::class)->record(AuditAction::Delete, 'RECIPE_VERSION_ITEM', $locked->id, $before, []);
        });
    }

    private function ensureDraft(RecipeVersion $version, string $message = 'DRAFTバージョンのみ変更できます。'): void
    {
        if ($version->status !== RecipeVersionStatus::Draft) {
            throw new RecipeStateException($message);
        }
    }

    private function load(RecipeVersion $version): RecipeVersion
    {
        return $version->load(['recipe.owner', 'items.ingredient', 'createdBy']);
    }
}
