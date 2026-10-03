<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateOrderRecommendationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1'], 'items.*.id' => ['required', 'integer', 'distinct'],
            'items.*.actual_order_quantity' => ['required', 'decimal:0,3', 'min:0'],
            'items.*.difference_reason' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'items.*.estimated_unit_price' => ['sometimes', 'decimal:0,4', 'min:0'],
        ];
    }
}
