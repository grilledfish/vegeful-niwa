<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\MasterRequestRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProductRequest extends FormRequest
{
    use MasterRequestRules;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return $this->updateRules([
            'product_code' => ['string', 'max:30', Rule::unique('products', 'product_code')->ignore($this->route('product'))],
            'name' => ['string', 'max:120'], 'category_code' => ['string', 'max:30'],
            'standard_recipe_id' => ['nullable', 'integer', 'exists:recipes,id'],
            'selling_price' => ['decimal:0,2', 'min:0'], 'tax_rate' => ['decimal:0,4', 'min:0'], 'active' => ['boolean'], 'point_eligible' => ['boolean'],
        ]);
    }
}
