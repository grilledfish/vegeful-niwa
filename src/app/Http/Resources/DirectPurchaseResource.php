<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DirectPurchaseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['purchase' => new PurchaseResource($this->resource['purchase']), 'receipt' => new ReceiptResource($this->resource['receipt'])];
    }
}
