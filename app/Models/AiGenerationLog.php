<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Token və xərc analitikası üçün AI çağırış jurnalı. Yalnız created_at saxlanılır.
 *
 * @property int $id
 * @property int|null $design_id
 * @property int|null $user_id
 * @property string $session_token
 * @property int $attempt_number
 * @property bool $has_existing_layout
 * @property int $asset_codes_count
 * @property int $prompt_chars
 * @property int $input_tokens
 * @property int $output_tokens
 * @property numeric-string $estimated_cost_usd
 * @property bool $used_fallback
 * @property int $latency_ms
 * @property string|null $error_message
 * @property Carbon $created_at
 */
#[Fillable([
    'design_id', 'user_id', 'session_token', 'attempt_number', 'has_existing_layout', 'asset_codes_count',
    'prompt_chars', 'input_tokens', 'output_tokens', 'estimated_cost_usd',
    'used_fallback', 'latency_ms', 'error_message',
])]
class AiGenerationLog extends Model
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
            'attempt_number' => 'integer',
            'has_existing_layout' => 'boolean',
            'asset_codes_count' => 'integer',
            'prompt_chars' => 'integer',
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'estimated_cost_usd' => 'decimal:6',
            'used_fallback' => 'boolean',
            'latency_ms' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Design, $this>
     */
    public function design(): BelongsTo
    {
        return $this->belongsTo(Design::class);
    }
}
