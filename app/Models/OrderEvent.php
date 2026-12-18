<?php

namespace App\Models;

use App\Enums\OrderEventType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One entry in an order's history. Append-only: create through Order::recordEvent().
 *
 * @property int $id
 * @property int $order_id
 * @property int|null $user_id
 * @property OrderEventType $type
 * @property string|null $note
 * @property array<string, array{mixed, mixed}> $changes field => [old, new]
 * @property Carbon|null $created_at
 */
#[Fillable(['order_id', 'user_id', 'type', 'note', 'changes'])]
class OrderEvent extends Model
{
    public const UPDATED_AT = null;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => OrderEventType::class,
            'changes' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
