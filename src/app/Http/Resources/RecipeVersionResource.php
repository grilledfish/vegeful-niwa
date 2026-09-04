<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RecipeVersionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'recipe_id' => $this->recipe_id, 'version_no' => $this->version_no, 'status' => $this->status->value, 'note' => $this->note, 'published_at' => $this->published_at?->toISOString(), 'created_by' => $this->created_by, 'creator' => $this->whenLoaded('createdBy', fn () => ['id' => $this->createdBy->id, 'display_name' => $this->createdBy->display_name]), 'items' => RecipeVersionItemResource::collection($this->whenLoaded('items')), 'created_at' => $this->created_at?->toISOString(), 'updated_at' => $this->updated_at?->toISOString()];
    }
}
