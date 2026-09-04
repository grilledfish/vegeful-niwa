<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRecipeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:120'], 'description' => ['nullable', 'string', 'max:2000'], 'type' => ['required', Rule::in(['STANDARD', 'MY'])], 'owner_user_id' => ['prohibited'], 'note' => ['nullable', 'string', 'max:2000']];
    }
}
