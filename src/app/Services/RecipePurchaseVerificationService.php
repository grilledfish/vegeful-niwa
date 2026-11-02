<?php

namespace App\Services;

use App\Models\RecipeMarketListing;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class RecipePurchaseVerificationService
{
    public function hasCompletedPaidPurchase(RecipeMarketListing $listing, User|int|null $actor): bool
    {
        $userId = $actor instanceof User ? $actor->id : $actor;
        if (! $userId) {
            return false;
        }

        return DB::table('purchase_completions as completion')
            ->join('customer_orders as orders', 'orders.id', '=', 'completion.customer_order_id')
            ->join('customer_order_items as items', 'items.customer_order_id', '=', 'orders.id')
            ->join('payments', 'payments.customer_order_id', '=', 'orders.id')
            ->where('completion.user_id', $userId)
            ->where('orders.user_id', $userId)
            ->where('orders.status', 'COMPLETED')
            ->where('items.recipe_market_listing_id', $listing->id)
            ->where('payments.status', 'CAPTURED')
            ->whereNotNull('payments.captured_at')
            ->exists();
    }
}
