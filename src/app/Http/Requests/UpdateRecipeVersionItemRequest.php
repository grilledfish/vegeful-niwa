<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRecipeVersionItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $item = $this->route('item');

        return [
            'ingredient_id' => ['sometimes', 'required', 'integer', Rule::exists('ingredients', 'id'), Rule::unique('recipe_version_items', 'ingredient_id')->where('recipe_version_id', $item?->recipe_version_id)->ignore($item?->id)],
            'quantity' => ['sometimes', 'required', 'decimal:0,3', 'gt:0'],
            'sort_order' => ['sometimes', 'nullable', 'integer', 'min:0'],
        ];
    }
}
