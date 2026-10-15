<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Models\CustomerOrder;
use App\Models\RecipeMarketListing;
use Illuminate\Support\Facades\DB;

class PurchaseCompletionService
{
    public function __construct(private readonly AuditLogService $audit) {}

    public function complete(CustomerOrder $order): void
    {
        $order->loadMissing('items');
        if (DB::table('purchase_completions')->where('customer_order_id', $order->id)->exists()) {
            return;
        }
        DB::table('purchase_completions')->insert([
            'customer_order_id' => $order->id,
            'user_id' => $order->user_id,
            'completed_at' => $order->completed_at ?? now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ($order->items->pluck('recipe_market_listing_id')->filter()->unique()->sort()->values() as $listingId) {
            DB::table('user_recipe_purchase_series')->insertOrIgnore([
                'user_id' => $order->user_id,
                'recipe_market_listing_id' => $listingId,
                'completed_order_count' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $series = DB::table('user_recipe_purchase_series')
                ->where('user_id', $order->user_id)
                ->where('recipe_market_listing_id', $listingId)
                ->lockForUpdate()
                ->first();
            $listing = RecipeMarketListing::query()->findOrFail($listingId);
            $previousCount = (int) $series->completed_order_count;
            DB::table('user_recipe_purchase_series')->where('id', $series->id)->update([
                'completed_order_count' => $previousCount + 1,
                'updated_at' => now(),
            ]);
            if ($previousCount < 1 || $listing->owner_user_id === $order->user_id) {
                continue;
            }

            $eventId = DB::table('recipe_vote_events')->insertGetId([
                'recipe_market_listing_id' => $listingId,
                'user_id' => $order->user_id,
                'customer_order_id' => $order->id,
                'type' => 'REPEAT_PURCHASE',
                'value' => 1,
                'occurred_at' => $order->completed_at ?? now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('repeat_purchase_votes')->insert([
                'user_id' => $order->user_id,
                'customer_order_id' => $order->id,
                'recipe_market_listing_id' => $listingId,
                'recipe_vote_event_id' => $eventId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->audit->record(AuditAction::MarketRepeatPurchaseVote, 'RECIPE_VOTE_EVENT', $eventId, [], ['listing_id' => $listingId, 'order_id' => $order->id], [], $order->user);
        }
    }
}
