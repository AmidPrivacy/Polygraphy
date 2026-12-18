<?php

namespace App\Http\Resources\Admin;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Admin view of an order: includes customer contact details, so never use it on public routes.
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
            'id' => $this->id,
            'order_number' => $this->order_number,
            'design_id' => $this->design_id,
            'product_variant_id' => $this->product_variant_id,
            'customer_name' => $this->customer_name,
            'customer_phone' => $this->customer_phone,
            'customer_email' => $this->customer_email,
            'delivery_address' => $this->delivery_address,
            'delivery_note' => $this->delivery_note,
            'base_price_azn' => $this->base_price_azn,
            'discount_amount_azn' => $this->discount_amount_azn,
            'total_price_azn' => $this->total_price_azn,
            'payment_method' => $this->payment_method->value,
            'payment_status' => $this->payment_status->value,
            'payment_note' => $this->payment_note,
            'paid_at' => $this->paid_at?->toIso8601String(),
            'status' => $this->status->value,
            'confirmed_at' => $this->confirmed_at?->toIso8601String(),
            'printed_at' => $this->printed_at?->toIso8601String(),
            'shipped_at' => $this->shipped_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'cancellation_reason' => $this->cancellation_reason,
            'print_file_path' => $this->print_file_path,
            'print_file_url' => $this->print_file_path !== null ? route('admin.orders.print-file', $this->resource) : null,
            'variant' => $this->whenLoaded('productVariant', fn () => [
                'id' => $this->productVariant->id,
                'title' => $this->productVariant->title_az,
                'quantity' => $this->productVariant->quantity,
                'sides' => $this->productVariant->sides->value,
                'product' => $this->productVariant->relationLoaded('product') ? $this->productVariant->product->name_az : null,
            ]),
            'design' => $this->whenLoaded('design', fn () => [
                'id' => $this->design->id,
                'title' => $this->design->title,
                'share_as_template' => $this->design->share_as_template,
                'template_approved' => $this->design->template_approved,
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
