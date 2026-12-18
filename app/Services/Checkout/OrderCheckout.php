<?php

namespace App\Services\Checkout;

use App\Enums\OrderEventType;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PrintSides;
use App\Models\Asset;
use App\Models\Design;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Services\Layout\LayoutValidator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Places an order: checks the design prints on the chosen variant, prices it (with the
 * template discount when the customer agrees to share the design), and snapshots the
 * layout so later edits don't change what gets printed.
 */
final class OrderCheckout
{
    public function __construct(private readonly LayoutValidator $validator) {}

    /**
     * @param  array<string, mixed>  $data  validated StoreOrderRequest input
     */
    public function place(array $data, string $sessionToken): Order
    {
        return DB::transaction(function () use ($data, $sessionToken): Order {
            $design = Design::query()
                ->where('session_token', $sessionToken)
                ->whereKey($data['design_id'])
                ->lockForUpdate()
                ->firstOrFail();
            $variant = ProductVariant::query()->active()->whereKey($data['product_variant_id'])->firstOrFail();

            if ($variant->product_id !== $design->product_id) {
                throw ValidationException::withMessages([
                    'product_variant_id' => 'This variant is for a different product than the design.',
                ]);
            }

            $this->ensurePrintable($design, $variant, $sessionToken);

            $share = (bool) ($data['share_as_template'] ?? false);
            $base = $variant->sell_price_azn;
            $discount = $share ? $variant->templateDiscountAmount() : '0.00';

            // Consent is kept once given: an earlier order may have been discounted for it.
            if ($share && ! $design->share_as_template) {
                $design->update(['share_as_template' => true]);
            }

            $method = PaymentMethod::from($data['payment_method']);
            $order = Order::create([
                'order_number' => $this->orderNumber(),
                'session_token' => $sessionToken,
                'design_id' => $design->id,
                'product_variant_id' => $variant->id,
                'layout_json' => $design->layout_json,
                'customer_name' => trim($data['customer_name']),
                'customer_phone' => trim($data['customer_phone']),
                'customer_email' => $data['customer_email'] ?? null,
                'delivery_address' => trim($data['delivery_address']),
                'delivery_note' => $data['delivery_note'] ?? null,
                'base_price_azn' => $base,
                'discount_amount_azn' => $discount,
                'total_price_azn' => bcsub($base, $discount, 2),
                'payment_method' => $method,
                'payment_status' => $method->initialPaymentStatus(),
                'payment_note' => $data['payment_note'] ?? null,
                'status' => OrderStatus::PendingConfirmation,
            ]);
            $order->recordEvent(OrderEventType::Placed);

            return $order;
        });
    }

    /** The saved layout must be valid and have as many pages as the variant prints sides. */
    private function ensurePrintable(Design $design, ProductVariant $variant, string $sessionToken): void
    {
        $sides = $variant->sides === PrintSides::Double ? 2 : 1;
        $pages = count($design->layout_json['pages'] ?? []);

        if ($pages !== $sides) {
            throw ValidationException::withMessages([
                'product_variant_id' => $sides === 2
                    ? 'This variant is double-sided; add a back side to the design or choose a single-sided variant.'
                    : 'This variant is single-sided; remove the back side of the design or choose a double-sided variant.',
            ]);
        }

        $assetCodes = Asset::query()->where('session_token', $sessionToken)->pluck('asset_code')->all();
        $errors = $this->validator->validate($design->layout_json, $design->product, $assetCodes, enforceSafeZone: false, expectedPages: $sides);

        if ($errors !== []) {
            throw ValidationException::withMessages(['design_id' => $errors]);
        }
    }

    /** e.g. PG-261209-7K3QX9; unambiguous characters, checked for collisions. */
    private function orderNumber(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        do {
            $suffix = '';
            for ($i = 0; $i < 6; $i++) {
                $suffix .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $number = 'PG-'.now()->format('ymd').'-'.$suffix;
        } while (Order::query()->where('order_number', $number)->exists());

        return $number;
    }
}
