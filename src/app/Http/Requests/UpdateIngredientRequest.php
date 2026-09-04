<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\MasterRequestRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateIngredientRequest extends FormRequest
{
    use MasterRequestRules;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return $this->updateRules([
            'ingredient_code' => ['string', 'max:30', Rule::unique('ingredients', 'ingredient_code')->ignore($this->route('ingredient'))], 'name' => ['string', 'max:120'],
            'base_unit' => ['string', 'max:10'], 'standard_cost' => ['decimal:0,4', 'min:0'], 'moving_avg_cost' => ['decimal:0,4', 'min:0'],
            'minimum_stock' => ['decimal:0,3', 'min:0'], 'safety_stock' => ['decimal:0,3', 'min:0'], 'active' => ['boolean'],
        ]);
    }
}
