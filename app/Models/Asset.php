<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Yüklənmiş şəkil/loqo. Claude-a faylın özü yox, yalnız asset_code göndərilir.
 *
 * @property int $id
 * @property string $session_token
 * @property int|null $user_id
 * @property string $asset_code
 * @property string $original_name
 * @property string $disk
 * @property string $file_path
 * @property string $mime_type
 * @property int $file_size_bytes
 * @property int|null $width_px
 * @property int|null $height_px
 * @property float|null $aspect_ratio
 * @property bool $has_alpha
 * @property array<int, string>|null $dominant_colors
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'session_token', 'user_id', 'asset_code', 'original_name', 'disk',
    'file_path', 'mime_type', 'file_size_bytes', 'width_px', 'height_px',
    'aspect_ratio', 'has_alpha', 'dominant_colors',
])]
class Asset extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'file_size_bytes' => 'integer',
            'width_px' => 'integer',
            'height_px' => 'integer',
            'aspect_ratio' => 'float',
            'has_alpha' => 'boolean',
            'dominant_colors' => 'array',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function url(): string
    {
        return Storage::disk($this->disk)->url($this->file_path);
    }
}
