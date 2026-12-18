<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;

final class ImageMetadataExtractor
{
    /**
     * Extract aspect ratio, alpha channel presence, and dominant colors from an image.
     *
     * @return array{aspect_ratio: float|null, has_alpha: bool, dominant_colors: list<string>}
     */
    public function extract(UploadedFile $file): array
    {
        $path = $file->getRealPath();
        [$width, $height] = getimagesize($path) ?: [null, null];

        $aspectRatio = null;
        if ($width && $height) {
            $aspectRatio = round($width / $height, 4);
        }

        $hasAlpha = $this->detectAlphaChannel($path, $file->getMimeType() ?? '');
        $dominantColors = $this->extractDominantColors($path);

        return [
            'aspect_ratio' => $aspectRatio,
            'has_alpha' => $hasAlpha,
            'dominant_colors' => $dominantColors,
        ];
    }

    private function detectAlphaChannel(string $path, string $mimeType): bool
    {
        if (in_array($mimeType, ['image/png', 'image/gif', 'image/webp'], true)) {
            return true;
        }

        // For JPEG or others, check if GD can confirm alpha.
        if (extension_loaded('gd')) {
            $info = getimagesize($path);
            return isset($info['bits']) && $info['bits'] >= 32;
        }

        return false;
    }

    /**
     * Extract top 2–3 dominant hex colors using simple histogram.
     *
     * @return list<string>
     */
    private function extractDominantColors(string $path): array
    {
        if (! extension_loaded('gd')) {
            return [];
        }

        try {
            $image = @imagecreatefromstring(file_get_contents($path));
            if (! $image) {
                return [];
            }

            // Reduce to 8x8 for quick histogram.
            $thumb = imagecreatetruecolor(8, 8);
            imagecopyresampled($thumb, $image, 0, 0, 0, 0, 8, 8, imagesx($image), imagesy($image));

            $colors = [];
            for ($x = 0; $x < 8; $x++) {
                for ($y = 0; $y < 8; $y++) {
                    $rgb = imagecolorat($thumb, $x, $y);
                    $r = ($rgb >> 16) & 0xFF;
                    $g = ($rgb >> 8) & 0xFF;
                    $b = $rgb & 0xFF;
                    $hex = strtoupper(sprintf('#%02X%02X%02X', $r, $g, $b));
                    $colors[$hex] = ($colors[$hex] ?? 0) + 1;
                }
            }

            imagedestroy($image);
            imagedestroy($thumb);

            arsort($colors);
            return array_slice(array_keys($colors), 0, 3);
        } catch (\Throwable) {
            return [];
        }
    }
}
