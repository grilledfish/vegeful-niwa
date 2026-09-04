<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRecipeVersionItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'ingredient_id' => ['required', 'integer', Rule::exists('ingredients', 'id'), Rule::unique('recipe_version_items', 'ingredient_id')->where('recipe_version_id', $this->route('recipeVersion')?->id)],
            'quantity' => ['required', 'decimal:0,3', 'gt:0'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
