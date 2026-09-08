<?php

namespace App\Http\Requests;

use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInventoryAdjustmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['ingredient_id' => ['required', 'integer', Rule::exists('ingredients', 'id')->where(fn (Builder $query) => $query->where('active', true))], 'quantity' => ['required', 'decimal:0,3', 'not_in:0,0.0,0.00,0.000'], 'business_date' => ['required', 'date'], 'occurred_at' => ['required', 'date'], 'reason' => ['required', 'string', 'min:1', 'max:2000'], 'remarks' => ['nullable', 'string', 'max:2000']];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->reason)) {
            $this->merge(['reason' => trim($this->reason)]);
        }
    }
}
