<?php

namespace App\Http\Requests;

use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInventoryCountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['business_date' => ['required', 'date'], 'counted_at' => ['required', 'date'], 'remarks' => ['nullable', 'string', 'max:2000'], 'items' => ['required', 'array', 'min:1'], 'items.*.ingredient_id' => ['required', 'integer', 'distinct', Rule::exists('ingredients', 'id')->where(fn (Builder $query) => $query->where('active', true))], 'items.*.actual_quantity' => ['required', 'decimal:0,3', 'gte:0']];
    }
}
