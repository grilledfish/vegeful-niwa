<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReceiptItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $ordered = $this->purchaseItem?->ordered_quantity;
        $loss = $this->inspection_loss_quantity;
        $accounted = bcadd($this->quantity, $loss, 3);

        return ['id' => $this->id, 'purchase_item_id' => $this->purchase_item_id, 'ingredient_id' => $this->ingredient_id, 'ingredient' => $this->whenLoaded('ingredient', fn () => ['ingredient_code' => $this->ingredient->ingredient_code, 'name' => $this->ingredient->name, 'base_unit' => $this->ingredient->base_unit, 'active' => $this->ingredient->active, 'moving_avg_cost' => $this->ingredient->moving_avg_cost]), 'quantity' => $this->quantity, 'unit' => $this->unit, 'unit_price' => $this->unit_cost, 'ordered_quantity' => $ordered, 'previously_received_quantity' => $this->purchaseItem ? bcsub($this->purchaseItem->received_quantity, $this->quantity, 3) : null, 'inspection_loss_quantity' => $loss, 'accounted_quantity' => $accounted, 'inspection_loss_reason' => $this->inspection_loss_reason, 'inspection_loss_note' => $this->inspection_loss_note, 'remaining_quantity' => $ordered === null ? null : (bccomp(bcsub($ordered, $accounted, 3), '0.000', 3) < 0 ? '0.000' : bcsub($ordered, $accounted, 3)), 'inspection_loss_rate' => $ordered === null || bccomp($ordered, '0.000', 3) === 0 ? '0.00' : bcadd(bcmul(bcdiv($loss, $ordered, 6), '100', 4), '0.005', 2)];
    }
}
