<?php

namespace App\Http\Resources;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The customer's view of their order (public API): no admin-only fields.
 *
 * @mixin Order
 */
class OrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'order_number' => $this->order_number,
            'design_id' => $this->design_id,
            'product_variant_id' => $this->product_variant_id,
            'base_price_azn' => $this->base_price_azn,
            'discount_amount_azn' => $this->discount_amount_azn,
            'total_price_azn' => $this->total_price_azn,
            'payment_method' => $this->payment_method->value,
            'payment_status' => $this->payment_status->value,
            'status' => $this->status->value,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
