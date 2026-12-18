<?php

namespace App\Http\Resources;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Product */
class ProductResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name_az' => $this->name_az,
            'width_mm' => (float) $this->width_mm,
            'height_mm' => (float) $this->height_mm,
            'bleed_mm' => (float) $this->bleed_mm,
            'safe_margin_mm' => (float) $this->safe_margin_mm,
            'variants' => ProductVariantResource::collection($this->whenLoaded('variants')),
        ];
    }
}
