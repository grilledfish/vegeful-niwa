<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SupplierResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'supplier_code' => $this->supplier_code, 'name' => $this->name, 'contact_name' => $this->contact_name, 'telephone' => $this->telephone, 'fax_number' => $this->fax_number, 'email' => $this->email, 'active' => $this->active, 'created_at' => $this->created_at?->toISOString(), 'updated_at' => $this->updated_at?->toISOString()];
    }
}
