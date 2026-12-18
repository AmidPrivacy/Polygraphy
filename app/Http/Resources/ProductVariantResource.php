<?php

namespace App\Http\Resources;

use App\Models\ProductVariant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public view of a variant: the print shop's cost price is never exposed.
 *
 * @mixin ProductVariant
 */
class ProductVariantResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title_az' => $this->title_az,
            'paper_type' => $this->paper_type,
            'sides' => $this->sides->value,
            'quantity' => $this->quantity,
            'sell_price_azn' => $this->sell_price_azn,
            'template_discount_pct' => $this->template_discount_pct,
            'price_with_template_discount_azn' => bcsub($this->sell_price_azn, $this->templateDiscountAmount(), 2),
        ];
    }
}
