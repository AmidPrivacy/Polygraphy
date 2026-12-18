<?php

namespace App\Models;

use App\Enums\PrintSides;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Məhsul variantı: kağız, üz sayı, tiraj, qiymət və şablon endirimi.
 *
 * @property int $id
 * @property int $product_id
 * @property string $title_az
 * @property string $paper_type
 * @property PrintSides $sides
 * @property int $quantity
 * @property numeric-string $printshop_cost_azn
 * @property numeric-string $sell_price_azn
 * @property numeric-string $template_discount_pct
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'product_id', 'title_az', 'paper_type', 'sides', 'quantity',
    'printshop_cost_azn', 'sell_price_azn', 'template_discount_pct', 'is_active',
])]
class ProductVariant extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sides' => PrintSides::class,
            'quantity' => 'integer',
            'printshop_cost_azn' => 'decimal:2',
            'sell_price_azn' => 'decimal:2',
            'template_discount_pct' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * Şablon paylaşımına razılıq verildikdə endirim məbləği (AZN).
     *
     * @return numeric-string
     */
    public function templateDiscountAmount(): string
    {
        return bcdiv(bcmul($this->sell_price_azn, $this->template_discount_pct, 4), '100', 2);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
