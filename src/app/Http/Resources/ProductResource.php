<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'product_code' => $this->product_code, 'name' => $this->name, 'category_code' => $this->category_code, 'selling_price' => $this->selling_price, 'tax_rate' => $this->tax_rate, 'active' => $this->active, 'created_at' => $this->created_at?->toISOString(), 'updated_at' => $this->updated_at?->toISOString()];
    }
}
