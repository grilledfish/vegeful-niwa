<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreInventoryAdjustmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['ingredient_id' => ['required', 'integer', 'exists:ingredients,id'], 'quantity' => ['required', 'decimal:0,3', 'not_in:0,0.0,0.00,0.000'], 'business_date' => ['required', 'date'], 'occurred_at' => ['required', 'date'], 'reason' => ['required', 'string', 'max:2000'], 'remarks' => ['nullable', 'string', 'max:2000']];
    }
}
