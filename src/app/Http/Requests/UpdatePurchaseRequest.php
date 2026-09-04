<?php

namespace App\Http\Requests;

class UpdatePurchaseRequest extends StorePurchaseRequest
{
    public function rules(): array
    {
        return parent::rules();
    }
}
