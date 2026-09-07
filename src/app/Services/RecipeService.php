<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Enums\RecipeType;
use App\Enums\RecipeVersionStatus;
use App\Exceptions\RecipeStateException;
use App\Models\Recipe;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class RecipeService
{
    public function createRecipe(array $data, User $user): Recipe
    {
        return DB::transaction(function () use ($data, $user): Recipe {
            $type = RecipeType::from($data['type']);
            $recipe = Recipe::query()->create([
                ...Arr::only($data, ['name', 'description']),
                'type' => $type,
                'owner_user_id' => $type === RecipeType::My ? $user->id : null,
                'created_by' => $user->id,
            ]);
            $recipe->versions()->create(['version_no' => 1, 'status' => RecipeVersionStatus::Draft, 'note' => $data['note'] ?? null, 'created_by' => $user->id]);
            app(AuditLogService::class)->record(AuditAction::Create, 'RECIPE', $recipe->id, [], $recipe->only(['name', 'description', 'type', 'owner_user_id']), [], $user);

            return $this->load($recipe);
        });
    }

    public function updateRecipe(Recipe $recipe, array $data): Recipe
    {
        return DB::transaction(function () use ($recipe, $data): Recipe {
            $locked = Recipe::query()->lockForUpdate()->findOrFail($recipe->id);
            $before = $locked->only(['name', 'description', 'type', 'owner_user_id']);
            $locked->update(Arr::only($data, ['name', 'description']));
            app(AuditLogService::class)->record(AuditAction::Update, 'RECIPE', $locked->id, $before, $locked->refresh()->only(array_keys($before)));

            return $this->load($locked);
        });
    }

    public function duplicateRecipe(Recipe $source, array $data, User $user): Recipe
    {
        return DB::transaction(function () use ($source, $data, $user): Recipe {
            $source = Recipe::query()->with(['activeVersion.items', 'versions.items'])->findOrFail($source->id);
            $sourceVersion = $source->activeVersion ?? $source->versions->sortByDesc('version_no')->first();
            $recipe = Recipe::query()->create([
                'name' => $data['name'], 'description' => $data['description'] ?? $source->description,
                'type' => RecipeType::My, 'owner_user_id' => $user->id, 'created_by' => $user->id,
            ]);
            $version = $recipe->versions()->create(['version_no' => 1, 'status' => RecipeVersionStatus::Draft, 'note' => $data['note'] ?? null, 'created_by' => $user->id]);
            foreach ($sourceVersion?->items ?? [] as $item) {
                $version->items()->create($item->only(['ingredient_id', 'quantity', 'sort_order']));
            }
            app(AuditLogService::class)->record(AuditAction::Create, 'RECIPE', $recipe->id, [], $recipe->only(['name', 'description', 'type', 'owner_user_id']), [], $user);

            return $this->load($recipe);
        });
    }

    public function deleteRecipe(Recipe $recipe): void
    {
        DB::transaction(function () use ($recipe): void {
            $locked = Recipe::query()->lockForUpdate()->findOrFail($recipe->id);
            $locked->versions()->lockForUpdate()->get();
            if ($locked->versions()->whereIn('status', [RecipeVersionStatus::Active, RecipeVersionStatus::Archived])->exists()) {
                throw new RecipeStateException('公開履歴があるレシピは削除できません。');
            }
            $locked->delete();
        });
    }

    private function load(Recipe $recipe): Recipe
    {
        return $recipe->load(['owner', 'createdBy', 'activeVersion.items.ingredient', 'versions.items.ingredient']);
    }
}
