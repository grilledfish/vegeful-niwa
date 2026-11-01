<?php

namespace App\Services;

use App\Models\RecipeMarketListing;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class RecipePurchaseVerificationService
{
    public function hasConfirmedCreditDebit(RecipeMarketListing $listing, User|int|null $actor): bool
    {
        $userId = $actor instanceof User ? $actor->id : $actor;
        if (! $userId) {
            return false;
        }

        return DB::table('recipe_forks as forks')
            ->join('point_transactions as spend', function ($join): void {
                $join->on('spend.reference_id', '=', 'forks.id')
                    ->where('spend.reference_type', '=', 'RecipeFork')
                    ->where('spend.rule_code', '=', 'FORK_SPEND')
                    ->where('spend.ledger_role', '=', 'FORK_SPEND');
            })
            ->where('forks.user_id', $userId)
            ->where('forks.source_listing_id', $listing->id)
            ->where('forks.points_spent', '>', 0)
            ->where('spend.user_id', $userId)
            ->where('spend.points', '<', 0)
            ->whereColumn('spend.operation_id', 'forks.operation_id')
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('point_transactions as reversal')
                    ->whereColumn('reversal.reversal_of_point_transaction_id', 'spend.id');
            })
            ->exists();
    }
}
