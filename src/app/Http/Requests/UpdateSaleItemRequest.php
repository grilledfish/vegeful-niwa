<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateSaleItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['product_id' => ['sometimes', 'required', 'integer', 'exists:products,id'], 'quantity' => ['sometimes', 'required', 'decimal:0,3', 'gt:0'], 'sort_order' => ['sometimes', 'nullable', 'integer', 'min:0'], 'recipe_market_listing_id' => ['sometimes', 'nullable', 'integer', 'exists:recipe_market_listings,id'], 'unit_price' => ['prohibited'], 'amount' => ['prohibited'], 'recipe_version_id' => ['prohibited'], 'market_snapshot' => ['prohibited']];
    }
}
