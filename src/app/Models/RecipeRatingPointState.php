<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['recipe_market_listing_id', 'user_id', 'consumed', 'consumption_exempt', 'author_awarded', 'spend_point_transaction_id', 'author_point_transaction_id', 'rule_version'])]
class RecipeRatingPointState extends Model
{
    protected function casts(): array
    {
        return ['consumed' => 'boolean', 'consumption_exempt' => 'boolean', 'author_awarded' => 'boolean'];
    }
}
