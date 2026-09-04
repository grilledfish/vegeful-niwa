<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreRecipeVersionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['note' => ['nullable', 'string', 'max:2000'], 'status' => ['prohibited'], 'recipe_id' => ['prohibited'], 'version_no' => ['prohibited']];
    }
}
