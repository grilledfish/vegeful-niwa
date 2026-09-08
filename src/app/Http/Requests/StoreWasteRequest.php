<?php

namespace App\Http\Requests;

use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreWasteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['ingredient_id' => ['required', 'integer', Rule::exists('ingredients', 'id')->where(fn (Builder $query) => $query->where('active', true))], 'quantity' => ['required', 'decimal:0,3', 'gt:0'], 'reason_code' => ['required', Rule::in(['DAMAGE', 'UNSOLD', 'QUALITY', 'PROCESS_FAILURE', 'EXPIRED', 'OTHER'])], 'reason_text' => ['nullable', 'string', 'max:2000'], 'business_date' => ['required', 'date'], 'wasted_at' => ['required', 'date'], 'remarks' => ['nullable', 'string', 'max:2000']];
    }
}
