<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreSupplierRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'supplier_code' => ['required', 'string', 'max:30', 'unique:suppliers,supplier_code'], 'name' => ['required', 'string', 'max:160'],
            'contact_name' => ['nullable', 'string', 'max:100'], 'telephone' => ['nullable', 'string', 'max:30'],
            'fax_number' => ['nullable', 'regex:/^[0-9+() -]+$/', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'], 'active' => ['sometimes', 'boolean'],
        ];
    }
}
