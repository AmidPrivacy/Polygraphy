<?php

namespace App\Models;

use App\Enums\OrderEventType;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Jobs\GeneratePrintFile;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Sifariş: endirim, manual ödəniş təsdiqi, çap və çatdırılma statusları.
 *
 * @property int $id
 * @property string $order_number
 * @property string $session_token
 * @property int $design_id
 * @property int $product_variant_id
 * @property array<string, mixed>|null $layout_json the design as ordered (what gets printed)
 * @property string $customer_name
 * @property string $customer_phone
 * @property string|null $customer_email
 * @property string $delivery_address
 * @property string|null $delivery_note
 * @property numeric-string $base_price_azn
 * @property numeric-string $discount_amount_azn
 * @property numeric-string $total_price_azn
 * @property PaymentMethod $payment_method
 * @property PaymentStatus $payment_status
 * @property string|null $payment_note
 * @property Carbon|null $paid_at
 * @property OrderStatus $status
 * @property Carbon|null $confirmed_at
 * @property Carbon|null $printed_at
 * @property Carbon|null $shipped_at
 * @property Carbon|null $cancelled_at
 * @property string|null $cancellation_reason
 * @property string|null $print_file_path
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'order_number', 'session_token', 'design_id', 'product_variant_id', 'layout_json',
    'customer_name', 'customer_phone', 'customer_email', 'delivery_address', 'delivery_note',
    'base_price_azn', 'discount_amount_azn', 'total_price_azn',
    'payment_method', 'payment_status', 'payment_note', 'paid_at',
    'status', 'confirmed_at', 'printed_at', 'shipped_at', 'cancelled_at', 'cancellation_reason', 'print_file_path',
])]
class Order extends Model
{
    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'discount_amount_azn' => '0.00',
        'payment_status' => 'unpaid',
        'status' => 'pending_confirmation',
    ];

    protected static function booted(): void
    {
        // Build the print file as soon as an order becomes confirmed, however that happens.
        // afterCommit: the worker must not run before the confirmation is visible to it.
        static::created(function (Order $order): void {
            if ($order->status === OrderStatus::Confirmed) {
                GeneratePrintFile::dispatch($order)->afterCommit();
            }
        });

        static::updated(function (Order $order): void {
            if ($order->status === OrderStatus::Confirmed && $order->wasChanged('status')) {
                GeneratePrintFile::dispatch($order)->afterCommit();
            }
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'layout_json' => 'array',
            'base_price_azn' => 'decimal:2',
            'discount_amount_azn' => 'decimal:2',
            'total_price_azn' => 'decimal:2',
            'payment_method' => PaymentMethod::class,
            'payment_status' => PaymentStatus::class,
            'paid_at' => 'datetime',
            'status' => OrderStatus::class,
            'confirmed_at' => 'datetime',
            'printed_at' => 'datetime',
            'shipped_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Design, $this>
     */
    public function design(): BelongsTo
    {
        return $this->belongsTo(Design::class);
    }

    /**
     * @return BelongsTo<ProductVariant, $this>
     */
    public function productVariant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class);
    }

    /**
     * History, oldest first.
     *
     * @return HasMany<OrderEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(OrderEvent::class)->orderBy('id');
    }

    /**
     * Log the fields changed by this model's last save, as [old, new] pairs.
     * Call it right after save()/update(), inside the same transaction.
     */
    public function recordEvent(OrderEventType $type, ?User $user = null, ?string $note = null): OrderEvent
    {
        $previous = $this->getPrevious();
        $changes = [];
        foreach ($this->getChanges() as $field => $new) {
            if ($field !== 'updated_at') {
                $changes[$field] = [$previous[$field] ?? null, $new];
            }
        }

        return $this->events()->create([
            'user_id' => $user?->id,
            'type' => $type,
            'note' => $note,
            'changes' => $changes,
        ]);
    }
}
