<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreIngredientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'ingredient_code' => ['required', 'string', 'max:30', 'unique:ingredients,ingredient_code'], 'name' => ['required', 'string', 'max:120'],
            'base_unit' => ['required', 'string', 'max:10'], 'standard_cost' => ['required', 'decimal:0,4', 'min:0'],
            'moving_avg_cost' => ['required', 'decimal:0,4', 'min:0'], 'minimum_stock' => ['required', 'decimal:0,3', 'min:0'],
            'safety_stock' => ['required', 'decimal:0,3', 'min:0'], 'active' => ['sometimes', 'boolean'],
        ];
    }
}
