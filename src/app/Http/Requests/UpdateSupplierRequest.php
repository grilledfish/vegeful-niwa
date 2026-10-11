<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\MasterRequestRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSupplierRequest extends FormRequest
{
    use MasterRequestRules;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return $this->updateRules([
            'supplier_code' => ['string', 'max:30', Rule::unique('suppliers', 'supplier_code')->ignore($this->route('supplier'))], 'name' => ['string', 'max:160'],
            'contact_name' => ['nullable', 'string', 'max:100'], 'telephone' => ['nullable', 'string', 'max:30'],
            'fax_number' => ['nullable', 'regex:/^[0-9+() -]+$/', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'], 'active' => ['boolean'],
        ]);
    }
}
