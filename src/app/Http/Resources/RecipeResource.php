<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RecipeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'description' => $this->description, 'type' => $this->type->value, 'owner_user_id' => $this->owner_user_id, 'owner' => $this->whenLoaded('owner', fn () => ['id' => $this->owner->id, 'display_name' => $this->owner->display_name]), 'created_by' => $this->created_by, 'active_version' => $this->whenLoaded('activeVersion', fn () => $this->activeVersion ? new RecipeVersionResource($this->activeVersion) : null), 'versions' => RecipeVersionResource::collection($this->whenLoaded('versions')), 'created_at' => $this->created_at?->toISOString(), 'updated_at' => $this->updated_at?->toISOString()];
    }
}
