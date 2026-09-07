<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PurchaseItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'ingredient_id' => $this->ingredient_id,
            'ingredient' => $this->whenLoaded('ingredient', fn () => ['id' => $this->ingredient->id, 'ingredient_code' => $this->ingredient->ingredient_code, 'name' => $this->ingredient->name, 'base_unit' => $this->ingredient->base_unit, 'active' => $this->ingredient->active]),
            'quantity' => $this->ordered_quantity, 'unit' => $this->whenLoaded('ingredient', fn () => $this->ingredient->base_unit),
            'unit_price' => $this->unit_price, 'line_amount' => $this->amount, 'received_quantity' => $this->received_quantity,
            'inspection_loss_quantity' => bcadd((string) ($this->confirmed_inspection_loss_quantity ?? '0.000'), '0', 3),
            'accounted_quantity' => bcadd($this->received_quantity, (string) ($this->confirmed_inspection_loss_quantity ?? '0.000'), 3),
            'remaining_quantity' => $this->remainingQuantity(),
        ];
    }

    private function remainingQuantity(): string
    {
        $remaining = bcsub(bcsub($this->ordered_quantity, $this->received_quantity, 3), (string) ($this->confirmed_inspection_loss_quantity ?? '0.000'), 3);

        return bccomp($remaining, '0.000', 3) < 0 ? '0.000' : $remaining;
    }
}
