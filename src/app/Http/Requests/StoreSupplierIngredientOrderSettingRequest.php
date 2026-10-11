<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSupplierIngredientOrderSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'ingredient_id' => ['required', 'integer', 'exists:ingredients,id', Rule::unique('supplier_ingredient_order_settings')->where(fn ($query) => $query->where('supplier_id', $this->integer('supplier_id')))],
            'order_unit_type' => ['required', Rule::in(['CASE', 'EACH'])],
            'units_per_case' => [Rule::requiredIf($this->input('order_unit_type') === 'CASE'), 'nullable', 'decimal:0,3', 'gt:0'],
            'minimum_order_quantity' => ['required', 'decimal:0,3', 'gt:0'],
            'order_quantity_increment' => ['required', 'decimal:0,3', 'gt:0'],
            'default_coverage_days' => ['sometimes', 'decimal:0,3', 'gt:0', 'max:30'],
            'active' => ['sometimes', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->input('order_unit_type') === 'EACH') {
            $this->merge(['units_per_case' => null]);
        }
    }
}
