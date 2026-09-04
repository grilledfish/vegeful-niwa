<?php

namespace App\Services;

use App\Enums\SaleStatus;
use App\Exceptions\SaleStateException;
use App\Models\Product;
use App\Models\RecipeVersion;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class SaleService
{
    public function __construct(private readonly SaleInventoryService $inventoryService) {}

    public function createSale(array $data, User $user): Sale
    {
        return DB::transaction(fn (): Sale => $this->load(Sale::query()->create([...Arr::only($data, ['sold_at', 'note']), 'status' => SaleStatus::Draft, 'created_by' => $user->id])));
    }

    public function updateSale(Sale $sale, array $data): Sale
    {
        return DB::transaction(function () use ($sale, $data): Sale {
            $locked = $this->lockedDraft($sale);
            $locked->update(Arr::only($data, ['sold_at', 'note']));

            return $this->load($locked->refresh());
        });
    }

    public function addItem(Sale $sale, array $data): SaleItem
    {
        return DB::transaction(function () use ($sale, $data): SaleItem {
            $locked = $this->lockedDraft($sale);
            $product = Product::query()->with('standardRecipe.activeVersion')->findOrFail($data['product_id']);
            $version = $this->resolveRecipeVersion($product);

            return $locked->items()->create([
                ...Arr::only($data, ['product_id', 'quantity', 'sort_order']),
                'recipe_version_id' => $version?->id,
                'unit_price' => $product->selling_price,
                'amount' => $this->calculateAmount($data['quantity'], $product->selling_price),
            ])->load($this->itemRelations());
        });
    }

    public function updateItem(SaleItem $item, array $data): SaleItem
    {
        return DB::transaction(function () use ($item, $data): SaleItem {
            $saleId = SaleItem::query()->whereKey($item->id)->value('sale_id');
            $this->lockedDraft(Sale::query()->findOrFail($saleId));
            $locked = SaleItem::query()->lockForUpdate()->findOrFail($item->id);
            $productId = $data['product_id'] ?? $locked->product_id;
            $quantity = $data['quantity'] ?? $locked->quantity;
            $updates = Arr::only($data, ['quantity', 'sort_order']);
            if ((int) $productId !== $locked->product_id) {
                $product = Product::query()->with('standardRecipe.activeVersion')->findOrFail($productId);
                $updates += ['product_id' => $product->id, 'recipe_version_id' => $this->resolveRecipeVersion($product)?->id, 'unit_price' => $product->selling_price];
            }
            $unitPrice = $updates['unit_price'] ?? $locked->unit_price;
            $updates['amount'] = $this->calculateAmount((string) $quantity, (string) $unitPrice);
            $locked->update($updates);

            return $locked->refresh()->load($this->itemRelations());
        });
    }

    public function deleteItem(SaleItem $item): void
    {
        DB::transaction(function () use ($item): void {
            $saleId = SaleItem::query()->whereKey($item->id)->value('sale_id');
            $this->lockedDraft(Sale::query()->findOrFail($saleId));
            $locked = SaleItem::query()->lockForUpdate()->findOrFail($item->id);
            $locked->delete();
        });
    }

    public function confirmSale(Sale $sale, User $user): Sale
    {
        return DB::transaction(function () use ($sale, $user): Sale {
            $locked = Sale::query()->lockForUpdate()->findOrFail($sale->id);
            $this->ensureDraft($locked);
            $items = $locked->items()->lockForUpdate()->get();
            if ($items->isEmpty()) {
                throw new SaleStateException('販売確定には1件以上の明細が必要です。');
            }
            $this->inventoryService->fulfill($locked, $items, $user);
            $locked->update(['status' => SaleStatus::Confirmed, 'confirmed_at' => now(), 'confirmed_by' => $user->id]);

            return $this->load($locked->refresh());
        });
    }

    public function deleteDraftSale(Sale $sale): void
    {
        DB::transaction(function () use ($sale): void {
            $locked = Sale::query()->lockForUpdate()->findOrFail($sale->id);
            $this->ensureDraft($locked);
            $locked->delete();
        });
    }

    public function resolveRecipeVersion(Product $product): ?RecipeVersion
    {
        if ($product->standard_recipe_id === null) {
            return null;
        }
        $version = $product->standardRecipe?->activeVersion;
        if (! $version) {
            throw new SaleStateException('商品の標準レシピにACTIVEバージョンがありません。');
        }

        return $version;
    }

    public function calculateAmount(string $quantity, string $unitPrice): string
    {
        return bcadd(bcmul($quantity, $unitPrice, 5), '0.005', 2);
    }

    private function lockedDraft(Sale $sale): Sale
    {
        $locked = Sale::query()->lockForUpdate()->findOrFail($sale->id);
        $this->ensureDraft($locked);

        return $locked;
    }

    private function ensureDraft(Sale $sale): void
    {
        if ($sale->status !== SaleStatus::Draft) {
            throw new SaleStateException('DRAFT販売のみ変更できます。');
        }
    }

    private function load(Sale $sale): Sale
    {
        return $sale->load($this->relations());
    }

    private function relations(): array
    {
        return ['items.sale', 'items.product', 'items.recipeVersion.recipe', 'items.costs.ingredient', 'createdBy', 'confirmedBy'];
    }

    private function itemRelations(): array
    {
        return ['sale', 'product', 'recipeVersion.recipe', 'costs.ingredient'];
    }
}
