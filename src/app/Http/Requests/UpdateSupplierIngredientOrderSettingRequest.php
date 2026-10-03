<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSupplierIngredientOrderSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('orderSetting')) ?? false;
    }

    public function rules(): array
    {
        return [
            'order_unit_type' => ['sometimes', Rule::in(['CASE', 'EACH'])],
            'units_per_case' => ['sometimes', Rule::requiredIf($this->input('order_unit_type') === 'CASE'), 'nullable', 'decimal:0,3', 'gt:0'],
            'minimum_order_quantity' => ['sometimes', 'decimal:0,3', 'gt:0'],
            'order_quantity_increment' => ['sometimes', 'decimal:0,3', 'gt:0'],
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
