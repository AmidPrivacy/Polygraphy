<?php

namespace App\Services;

use App\Models\Asset;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Throwable;

final class AssetService
{
    private const DISK = 'public';

    private const MAX_CODE_RETRIES = 3;

    public function store(UploadedFile $file, string $sessionToken, ?int $userId): Asset
    {
        $path = $file->store('assets/'.substr(hash('sha256', $sessionToken), 0, 16), self::DISK);
        if ($path === false) {
            throw new \RuntimeException('Could not store the uploaded file.');
        }

        [$width, $height] = getimagesize($file->getRealPath()) ?: [null, null];

        // Extract color & alpha metadata.
        $metadata = [];
        try {
            $extractor = new ImageMetadataExtractor();
            $metadata = $extractor->extract($file);
        } catch (Throwable) {
            // Fallback: missing metadata is non-fatal.
            $metadata = ['aspect_ratio' => null, 'has_alpha' => false, 'dominant_colors' => null];
        }

        for ($try = 1; ; $try++) {
            try {
                return Asset::create([
                    'session_token' => $sessionToken,
                    'user_id' => $userId,
                    'asset_code' => $this->nextCode($sessionToken),
                    'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                    'disk' => self::DISK,
                    'file_path' => $path,
                    'mime_type' => (string) $file->getMimeType(),
                    'file_size_bytes' => (int) $file->getSize(),
                    'width_px' => $width,
                    'height_px' => $height,
                    'aspect_ratio' => $metadata['aspect_ratio'],
                    'has_alpha' => $metadata['has_alpha'],
                    'dominant_colors' => $metadata['dominant_colors'],
                ]);
            } catch (UniqueConstraintViolationException $e) {
                // Two uploads in the same session raced for the same code.
                if ($try >= self::MAX_CODE_RETRIES) {
                    Storage::disk(self::DISK)->delete($path);
                    throw $e;
                }
            }
        }
    }

    private function nextCode(string $sessionToken): string
    {
        $highest = Asset::query()
            ->where('session_token', $sessionToken)
            ->pluck('asset_code')
            ->map(fn (string $code) => (int) substr($code, 4))
            ->max() ?? 0;

        return 'img_'.($highest + 1);
    }
}
