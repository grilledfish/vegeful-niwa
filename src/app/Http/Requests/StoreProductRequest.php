<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'product_code' => ['required', 'string', 'max:30', 'unique:products,product_code'],
            'name' => ['required', 'string', 'max:120'], 'category_code' => ['required', 'string', 'max:30'],
            'standard_recipe_id' => ['nullable', 'integer', 'exists:recipes,id'],
            'selling_price' => ['required', 'decimal:0,2', 'min:0'], 'tax_rate' => ['required', 'decimal:0,4', 'min:0'],
            'active' => ['sometimes', 'boolean'], 'point_eligible' => ['sometimes', 'boolean'],
        ];
    }
}
