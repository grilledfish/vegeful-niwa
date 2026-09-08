<?php

namespace App\Http\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

class DailyOperationsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'business_date' => $this->input('business_date', CarbonImmutable::now('Asia/Tokyo')->toDateString()),
        ]);
    }

    public function rules(): array
    {
        return [
            'business_date' => ['required', 'date_format:Y-m-d'],
        ];
    }
}
