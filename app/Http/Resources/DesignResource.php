<?php

namespace App\Http\Resources;

use App\Models\Design;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Design */
class DesignResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'product_id' => $this->product_id,
            'title' => $this->title,
            'layout_json' => $this->layout_json,
            // AI attempts on this design (history); the allowance is per account.
            'ai_generations_used' => $this->ai_generations_used,
            'local_saves_count' => $this->local_saves_count,
            'share_as_template' => $this->share_as_template,
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
