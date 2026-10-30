<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Enums\SaleStatus;
use App\Enums\StockMovementType;
use App\Exceptions\SaleStateException;
use App\Models\CustomerOrder;
use App\Models\Ingredient;
use App\Models\Product;
use App\Models\RecipeAcquisition;
use App\Models\RecipeMarketListing;
use App\Models\RecipeVersion;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaleService
{
    public function __construct(private readonly SaleInventoryService $inventoryService, private readonly PointService $pointService, private readonly RecipeMarketService $recipeMarketService) {}

    public function createSale(array $data, User $user): Sale
    {
        return DB::transaction(function () use ($data, $user): Sale {
            $sale = Sale::query()->create([...Arr::only($data, ['sold_at', 'note', 'negative_stock_reason', 'customer_user_id']), 'status' => SaleStatus::Draft, 'created_by' => $user->id]);
            app(AuditLogService::class)->record(AuditAction::Create, 'SALE', $sale->id, [], $sale->only(['status', 'sold_at', 'note']), [], $user);

            return $this->load($sale);
        });
    }

    public function updateSale(Sale $sale, array $data): Sale
    {
        return DB::transaction(function () use ($sale, $data): Sale {
            $locked = $this->lockedDraft($sale);
            $before = $locked->only(['status', 'sold_at', 'note', 'negative_stock_reason']);
            $locked->update(Arr::only($data, ['sold_at', 'note', 'negative_stock_reason']));
            app(AuditLogService::class)->record(AuditAction::Update, 'SALE', $locked->id, $before, $locked->refresh()->only(array_keys($before)));

            return $this->load($locked->refresh());
        });
    }

    public function addItem(Sale $sale, array $data): SaleItem
    {
        return DB::transaction(function () use ($sale, $data): SaleItem {
            $locked = $this->lockedDraft($sale);
            $product = Product::query()->with('standardRecipe.activeVersion')->findOrFail($data['product_id']);
            if (! $product->active) {
                throw ValidationException::withMessages(['product_id' => '無効な商品は新規販売に使用できません。']);
            }
            $marketListing = isset($data['recipe_market_listing_id']) ? $this->resolveMarketListingForSale($locked, (int) $data['recipe_market_listing_id']) : null;
            $version = $marketListing?->recipeVersion ?? $this->resolveRecipeVersion($product);

            $item = $locked->items()->create([
                ...Arr::only($data, ['product_id', 'quantity', 'sort_order']),
                'recipe_version_id' => $version?->id,
                'recipe_market_listing_id' => $marketListing?->id,
                'unit_price' => $product->selling_price,
                'amount' => $this->calculateAmount($data['quantity'], $product->selling_price),
            ]);
            app(AuditLogService::class)->record(AuditAction::Create, 'SALE_ITEM', $item->id, [], $item->only(['sale_id', 'product_id', 'recipe_version_id', 'quantity', 'unit_price', 'amount', 'sort_order']));

            return $item->load($this->itemRelations());
        });
    }

    public function updateItem(SaleItem $item, array $data): SaleItem
    {
        return DB::transaction(function () use ($item, $data): SaleItem {
            $saleId = SaleItem::query()->whereKey($item->id)->value('sale_id');
            $sale = $this->lockedDraft(Sale::query()->findOrFail($saleId));
            $locked = SaleItem::query()->lockForUpdate()->findOrFail($item->id);
            $before = $locked->only(['sale_id', 'product_id', 'recipe_version_id', 'quantity', 'unit_price', 'amount', 'sort_order']);
            $productId = $data['product_id'] ?? $locked->product_id;
            $quantity = $data['quantity'] ?? $locked->quantity;
            $updates = Arr::only($data, ['quantity', 'sort_order']);
            $marketListingId = array_key_exists('recipe_market_listing_id', $data) ? $data['recipe_market_listing_id'] : $locked->recipe_market_listing_id;
            if ((int) $productId !== $locked->product_id) {
                $product = Product::query()->with('standardRecipe.activeVersion')->findOrFail($productId);
                if (! $product->active) {
                    throw ValidationException::withMessages(['product_id' => '無効な商品は新規販売に使用できません。']);
                }
                $updates += ['product_id' => $product->id, 'recipe_version_id' => $this->resolveRecipeVersion($product)?->id, 'unit_price' => $product->selling_price];
            }
            if ($marketListingId !== null) {
                $marketListing = $this->resolveMarketListingForSale($sale, (int) $marketListingId);
                $updates += ['recipe_market_listing_id' => $marketListing->id, 'recipe_version_id' => $marketListing->recipe_version_id];
            } else {
                $updates['recipe_market_listing_id'] = null;
            }
            $unitPrice = $updates['unit_price'] ?? $locked->unit_price;
            $updates['amount'] = $this->calculateAmount((string) $quantity, (string) $unitPrice);
            $locked->update($updates);
            app(AuditLogService::class)->record(AuditAction::Update, 'SALE_ITEM', $locked->id, $before, $locked->refresh()->only(array_keys($before)));

            return $locked->refresh()->load($this->itemRelations());
        });
    }

    public function deleteItem(SaleItem $item): void
    {
        DB::transaction(function () use ($item): void {
            $saleId = SaleItem::query()->whereKey($item->id)->value('sale_id');
            $this->lockedDraft(Sale::query()->findOrFail($saleId));
            $locked = SaleItem::query()->lockForUpdate()->findOrFail($item->id);
            $before = $locked->only(['sale_id', 'product_id', 'recipe_version_id', 'quantity', 'unit_price', 'amount', 'sort_order']);
            $locked->delete();
            app(AuditLogService::class)->record(AuditAction::Delete, 'SALE_ITEM', $locked->id, $before, []);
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
            foreach ($items as $item) {
                if ($item->recipe_market_listing_id) {
                    $market = $this->resolveMarketListingForSale($locked, $item->recipe_market_listing_id);
                    if ($market->recipe_version_id !== $item->recipe_version_id) {
                        throw new SaleStateException('販売明細のRecipeVersionがマーケットListingと一致しません。');
                    }
                    $item->update(['market_snapshot' => $this->recipeMarketService->snapshotForListing($market, $user)]);
                }
            }
            $negativeStockEvents = $this->inventoryService->fulfill($locked, $items, $user);
            $locked->update(['status' => SaleStatus::Confirmed, 'confirmed_at' => now(), 'confirmed_by' => $user->id]);
            if (! CustomerOrder::query()->where('sale_id', $locked->id)->exists()) {
                $this->pointService->awardForSale($locked->load('customer'), $items->load('product'));
            }
            app(AuditLogService::class)->record(AuditAction::Confirm, 'SALE', $locked->id, ['status' => SaleStatus::Draft->value], ['status' => SaleStatus::Confirmed->value, 'items' => $items->map(fn ($item) => $item->only(['product_id', 'quantity', 'unit_price', 'amount']))->all()], ['negative_stock' => $negativeStockEvents], $user);

            return $this->load($locked->refresh());
        });
    }

    public function reverseSale(Sale $sale, User $user, string $reason): Sale
    {
        return DB::transaction(function () use ($sale, $user, $reason): Sale {
            $locked = Sale::query()->lockForUpdate()->findOrFail($sale->id);
            if ($locked->status !== SaleStatus::Confirmed) {
                throw new SaleStateException('確定済み販売のみ取消できます。');
            }
            $this->pointService->reverseSaleEarning($locked->load('customer'), $user);
            $items = $locked->items()->lockForUpdate()->get();
            $movements = StockMovement::query()->where('movement_type', StockMovementType::Sale)->where('reference_type', 'SALE_ITEM')->whereIn('reference_id', $items->pluck('id'))->lockForUpdate()->get();
            Ingredient::query()->whereIn('id', $movements->pluck('ingredient_id')->unique())->orderBy('id')->lockForUpdate()->get();
            $reverseIds = [];
            foreach ($movements as $movement) {
                $reverse = StockMovement::query()->create(['ingredient_id' => $movement->ingredient_id, 'movement_type' => StockMovementType::SaleReversal, 'quantity' => bcsub('0.000', $movement->quantity, 3), 'unit_cost' => $movement->unit_cost, 'reference_type' => 'SALE_REVERSAL', 'reference_id' => $locked->id, 'reversal_of_stock_movement_id' => $movement->id, 'occurred_at' => now(), 'business_date' => $locked->sold_at?->toDateString() ?? now()->toDateString(), 'reason' => $reason, 'created_by' => $user->id, 'created_at' => now()]);
                $reverseIds[] = $reverse->id;
            }
            $before = ['status' => $locked->status->value];
            $locked->update(['status' => SaleStatus::Cancelled, 'cancelled_by' => $user->id, 'cancelled_at' => now(), 'cancellation_reason' => $reason]);
            app(AuditLogService::class)->record(AuditAction::Reverse, 'SALE', $locked->id, $before, ['status' => SaleStatus::Cancelled->value], ['reason' => $reason, 'reversal_stock_movement_ids' => $reverseIds], $user);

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
        return ['items.sale', 'items.product', 'items.recipeVersion.recipe', 'items.marketListing', 'items.costs.ingredient', 'createdBy', 'confirmedBy', 'cancelledBy'];
    }

    private function itemRelations(): array
    {
        return ['sale', 'product', 'recipeVersion.recipe', 'marketListing', 'costs.ingredient'];
    }

    private function resolveMarketListingForSale(Sale $sale, int $listingId): RecipeMarketListing
    {
        if (! $sale->customer_user_id) {
            throw new SaleStateException('マーケットレシピ利用には顧客の取得記録が必要です。');
        }
        $listing = RecipeMarketListing::query()->with(['recipe', 'recipeVersion.items.ingredient', 'owner.marketProfile', 'images'])->findOrFail($listingId);
        if (! $this->recipeMarketService->publicQuery()->whereKey($listing->id)->exists()) {
            throw new SaleStateException('現在公開されていないマーケットレシピは利用できません。');
        }
        if (! RecipeAcquisition::query()->where('user_id', $sale->customer_user_id)->where('recipe_market_listing_id', $listing->id)->exists()) {
            throw new SaleStateException('顧客がマーケットレシピを取得していません。');
        }

        return $listing;
    }
}
