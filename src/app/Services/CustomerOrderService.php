<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Enums\CustomerOrderStatus;
use App\Enums\RecipeVersionStatus;
use App\Models\CustomerOrder;
use App\Models\Ingredient;
use App\Models\PickupSlot;
use App\Models\Product;
use App\Models\ProductRecipeOffering;
use App\Models\RecipeVersion;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CustomerOrderService
{
    public function create(array $data, User $user): CustomerOrder
    {
        return DB::transaction(function () use ($data, $user): CustomerOrder {
            $store = Store::query()->lockForUpdate()->findOrFail($data['store_id']);
            $slot = PickupSlot::query()->lockForUpdate()->findOrFail($data['pickup_slot_id']);
            $this->validateStoreAndSlot($store, $slot);

            $prepared = [];
            $subtotal = '0.00';
            $total = '0.00';
            $requiredByIngredient = [];
            foreach ($data['items'] as $index => $input) {
                $item = $this->prepareItem($input, $user, $index);
                $prepared[] = $item;
                $subtotal = bcadd($subtotal, $item['subtotal'], 2);
                $total = bcadd($total, $item['amount'], 2);
                foreach ($item['required'] as $ingredientId => $quantity) {
                    $requiredByIngredient[$ingredientId] = bcadd($requiredByIngredient[$ingredientId] ?? '0.000', $quantity, 3);
                }
            }
            $order = CustomerOrder::query()->create([
                'order_no' => 'CO-'.now()->format('Ymd').'-'.Str::upper(Str::random(12)),
                'user_id' => $user->id,
                'store_id' => $store->id,
                'pickup_slot_id' => $slot->id,
                'status' => CustomerOrderStatus::PaymentPending,
                'pickup_at' => $slot->starts_at,
                'payment_expires_at' => now()->addMinutes(15),
                'subtotal' => $subtotal,
                'tax_amount' => bcsub($total, $subtotal, 2),
                'total_amount' => $total,
                'version' => 1,
            ]);
            foreach ($prepared as $item) {
                unset($item['subtotal'], $item['required']);
                $order->items()->create($item);
            }
            $slot->increment('reserved_count');
            app(AuditLogService::class)->record(AuditAction::Create, 'CUSTOMER_ORDER', $order->id, [], $order->only(['order_no', 'user_id', 'store_id', 'pickup_slot_id', 'status', 'subtotal', 'tax_amount', 'total_amount']), [], $user);

            return $this->load($order);
        });
    }

    public function load(CustomerOrder $order): CustomerOrder
    {
        return $order->load(['store', 'pickupSlot', 'items']);
    }

    private function validateStoreAndSlot(Store $store, PickupSlot $slot): void
    {
        if (! $store->active || ! $slot->active || $slot->store_id !== $store->id) {
            throw ValidationException::withMessages(['pickup_slot_id' => '指定された店舗・受取枠は利用できません。']);
        }
        if ($slot->starts_at->isPast()) {
            throw ValidationException::withMessages(['pickup_slot_id' => '過去の受取枠は利用できません。']);
        }
        if ($slot->reserved_count >= $slot->capacity) {
            throw ValidationException::withMessages(['pickup_slot_id' => '受取枠の上限に達しています。']);
        }
    }

    private function prepareItem(array $input, User $user, int $index): array
    {
        $offering = null;
        $listing = null;
        if (isset($input['offering_id'])) {
            $offering = ProductRecipeOffering::query()->with(['product', 'listing', 'recipeVersion.recipe', 'recipeVersion.items.ingredient'])->findOrFail($input['offering_id']);
            if (! $offering->active || $offering->store_id !== (int) request()->input('store_id') || ! app(RecipeMarketService::class)->publicQuery()->whereKey($offering->recipe_market_listing_id)->exists()) {
                throw ValidationException::withMessages(["items.$index.offering_id" => '指定された提供レシピは現在注文できません。']);
            }
            $product = $offering->product;
            $version = $offering->recipeVersion;
            $listing = $offering->listing;
        } else {
            $product = Product::query()->findOrFail($input['product_id']);
            $version = RecipeVersion::query()->with(['recipe', 'items.ingredient'])->findOrFail($input['recipe_version_id']);
        }
        $key = "items.$index.recipe_version_id";
        if (! $product->active) {
            throw ValidationException::withMessages(["items.$index.product_id" => '無効な商品は注文できません。']);
        }
        if ($version->status !== RecipeVersionStatus::Active || ($offering === null && $product->standard_recipe_id !== $version->recipe_id)) {
            throw ValidationException::withMessages([$key => '商品に対応するACTIVEなレシピ版を指定してください。']);
        }
        if ($version->items->isEmpty() || $version->items->contains(fn ($item) => ! $item->ingredient->active)) {
            throw ValidationException::withMessages([$key => 'レシピに無効または未登録の材料があります。']);
        }

        $quantity = (string) $input['quantity'];
        $amount = $this->round2(bcmul($quantity, $product->selling_price, 5));
        $divisor = bcadd('1', $product->tax_rate, 4);
        $subtotal = $this->round2(bcdiv($amount, $divisor, 6));
        $cost = '0.0000';
        $materials = [];
        $required = [];
        foreach ($version->items as $recipeItem) {
            $needed = bcmul($quantity, $recipeItem->quantity, 3);
            $lineCost = bcmul($needed, $recipeItem->ingredient->moving_avg_cost, 4);
            $cost = bcadd($cost, $lineCost, 4);
            $required[$recipeItem->ingredient_id] = $needed;
            $materials[] = ['ingredient_id' => $recipeItem->ingredient_id, 'code' => $recipeItem->ingredient->ingredient_code, 'name' => $recipeItem->ingredient->name, 'base_unit' => $recipeItem->ingredient->base_unit, 'quantity' => $needed, 'moving_avg_cost' => $recipeItem->ingredient->moving_avg_cost, 'cost_amount' => $this->round2($lineCost)];
        }
        $cost = $this->round2($cost);

        return [
            'product_recipe_offering_id' => $offering?->id, 'product_id' => $product->id, 'recipe_version_id' => $version->id, 'recipe_market_listing_id' => $listing?->id, 'quantity' => $quantity,
            'unit_price' => $product->selling_price, 'amount' => $amount, 'cost_amount' => $cost,
            'gross_profit' => bcsub($amount, $cost, 2), 'tax_rate' => $product->tax_rate,
            'product_snapshot_json' => ['id' => $product->id, 'code' => $product->product_code, 'name' => $product->name, 'selling_price' => $product->selling_price, 'tax_rate' => $product->tax_rate],
            'recipe_snapshot_json' => ['id' => $version->recipe_id, 'name' => $version->recipe->name, 'version_id' => $version->id, 'version_no' => $version->version_no],
            'market_snapshot_json' => $listing ? app(RecipeMarketService::class)->snapshotForListing($listing, $user) : null,
            'material_snapshot_json' => $materials, 'allergen_snapshot_json' => [],
            'subtotal' => $subtotal, 'required' => $required,
        ];
    }

    private function validateStock(array $required): void
    {
        Ingredient::query()->whereIn('id', array_keys($required))->orderBy('id')->lockForUpdate()->get();
        $available = StockMovement::query()->whereIn('ingredient_id', array_keys($required))->selectRaw('ingredient_id, COALESCE(SUM(quantity), 0) AS quantity')->groupBy('ingredient_id')->pluck('quantity', 'ingredient_id');
        foreach ($required as $ingredientId => $quantity) {
            if (bccomp((string) ($available[$ingredientId] ?? '0.000'), $quantity, 3) < 0) {
                throw ValidationException::withMessages(['items' => '在庫が不足している材料があります。']);
            }
        }
    }

    public function validateOrderStock(CustomerOrder $order): void
    {
        $required = [];
        foreach ($order->items as $item) {
            foreach ($item->material_snapshot_json as $material) {
                $required[$material['ingredient_id']] = bcadd($required[$material['ingredient_id']] ?? '0.000', (string) $material['quantity'], 3);
            }
        }
        $this->validateStock($required);
    }

    private function round2(string $value): string
    {
        return bcadd($value, '0.005', 2);
    }
}
