<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * İstifadəçi dizaynı. layout_json strukturu: docs/layout-json-schema.md
 *
 * @property int $id
 * @property string $session_token
 * @property int|null $user_id
 * @property int $product_id
 * @property string $title
 * @property array<string, mixed> $layout_json
 * @property int $ai_generations_used
 * @property int $ai_generations_limit
 * @property int $local_saves_count
 * @property bool $share_as_template
 * @property bool $template_approved
 * @property Carbon|null $template_approved_at
 * @property int|null $template_source_id set on an approved template copy: the design it was made from
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'session_token', 'user_id', 'product_id', 'title', 'layout_json', 'raw_ai_html',
    'ai_generations_used', 'ai_generations_limit', 'local_saves_count',
    'share_as_template', 'template_approved', 'template_approved_at', 'template_source_id',
])]
class Design extends Model
{
    /**
     * Owner token of approved template copies. Client tokens are 40+ characters, so no
     * visitor's session can open or edit them.
     */
    public const TEMPLATE_SESSION = 'templates';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'title' => 'Adsız dizayn',
        'ai_generations_used' => 0,
        'ai_generations_limit' => 5,
        'local_saves_count' => 0,
        'share_as_template' => false,
        'template_approved' => false,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'layout_json' => 'array',
            'ai_generations_used' => 'integer',
            'ai_generations_limit' => 'integer',
            'local_saves_count' => 'integer',
            'share_as_template' => 'boolean',
            'template_approved' => 'boolean',
            'template_approved_at' => 'datetime',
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
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * The customer design an approved template was copied from.
     *
     * @return BelongsTo<Design, $this>
     */
    public function templateSource(): BelongsTo
    {
        return $this->belongsTo(Design::class, 'template_source_id');
    }

    /**
     * The cleaned template copy made from this design when it was approved.
     *
     * @return HasOne<Design, $this>
     */
    public function templateCopy(): HasOne
    {
        return $this->hasOne(Design::class, 'template_source_id');
    }

    /**
     * @return HasMany<AiGenerationLog, $this>
     */
    public function aiGenerationLogs(): HasMany
    {
        return $this->hasMany(AiGenerationLog::class);
    }

    public function remainingAiGenerations(): int
    {
        return max(0, $this->ai_generations_limit - $this->ai_generations_used);
    }

    public function canGenerateWithAi(): bool
    {
        return $this->remainingAiGenerations() > 0;
    }
}
