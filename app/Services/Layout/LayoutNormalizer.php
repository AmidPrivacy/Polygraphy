<?php

namespace App\Services\Layout;

use App\Models\Asset;
use App\Models\Product;

/**
 * Normalize Claude's layout JSON for consistent Konva rendering:
 * - Clamp all elements inside safe print margins
 * - Lock aspect ratios on images (no distortion)
 * - Resolve cornerRadius consistently
 * - Ensure no text clipping
 */
final class LayoutNormalizer
{
    /**
     * @param  array<string, mixed>  $layout
     * @param  Product  $product
     * @param  array<string, Asset>  $assetsByCode
     */
    public function normalize(array $layout, Product $product, array $assetsByCode): array
    {
        $canvas = $layout['canvas'] ?? [];
        $widthMm = (float) ($canvas['width_mm'] ?? $product->width_mm);
        $heightMm = (float) ($canvas['height_mm'] ?? $product->height_mm);
        $bleedMm = (float) ($canvas['bleed_mm'] ?? $product->bleed_mm);
        $safeMarginMm = (float) ($canvas['safe_margin_mm'] ?? $product->safe_margin_mm);

        $pages = $layout['pages'] ?? [];
        $normalized = [];

        foreach ($pages as $page) {
            $elements = $page['elements'] ?? [];
            $normalized_page = [
                'side' => $page['side'] ?? 'front',
                'background' => $page['background'] ?? '#FFFFFF',
                'elements' => array_map(
                    fn ($el) => $this->normalizeElement($el, $widthMm, $heightMm, $bleedMm, $safeMarginMm, $assetsByCode),
                    $elements
                ),
            ];

            // Preserve _html_source for HTML-generated layouts
            if (isset($page['_html_source']) && !empty($page['_html_source'])) {
                $normalized_page['_html_source'] = $page['_html_source'];
            }

            $normalized[] = $normalized_page;
        }

        return array_merge($layout, ['pages' => $normalized]);
    }

    /**
     * @param  array<string, mixed>  $element
     * @param  array<string, Asset>  $assetsByCode
     * @return array<string, mixed>
     */
    private function normalizeElement(array $element, float $widthMm, float $heightMm, float $bleedMm, float $safeMarginMm, array $assetsByCode): array
    {
        $type = $element['type'] ?? 'rect';

        // Clamp position inside bleed (outer limit).
        $x = (float) ($element['x'] ?? 0);
        $y = (float) ($element['y'] ?? 0);
        $w = (float) ($element['width'] ?? 10);
        $h = (float) ($element['height'] ?? 10);

        $x = max(-$bleedMm, min($x, $widthMm + $bleedMm));
        $y = max(-$bleedMm, min($y, $heightMm + $bleedMm));
        $w = max(0.1, min($w, $widthMm + 2 * $bleedMm - $x));
        $h = max(0.1, min($h, $heightMm + 2 * $bleedMm - $y));

        // For images: lock aspect ratio and enforce contain bounds.
        if ($type === 'img') {
            $assetCode = $element['asset_code'] ?? null;
            $asset = $assetsByCode[$assetCode] ?? null;

            if ($asset && $asset->aspect_ratio) {
                // Respect aspect ratio: adjust height to match width if fit is "contain".
                $fit = $element['fit'] ?? 'contain';
                if ($fit === 'contain') {
                    $h = $w / $asset->aspect_ratio;
                }
            }

            // Clamp text/images inside safe zone.
            $x = max($safeMarginMm, $x);
            $y = max($safeMarginMm, $y);
            $x = min($x, $widthMm - $safeMarginMm - $w);
            $y = min($y, $heightMm - $safeMarginMm - $h);
        }

        // For text: enforce safe zone and prevent clipping.
        if ($type === 'text') {
            $x = max($safeMarginMm, $x);
            $y = max($safeMarginMm, $y);
            $w = min($w, $widthMm - $safeMarginMm - $x);
            $h = min($h, $heightMm - $safeMarginMm - $y);
        }

        // Normalize cornerRadius (unified key across all elements).
        $cornerRadius = (float) ($element['cornerRadius'] ?? 0);
        if ($cornerRadius < 0) {
            $cornerRadius = 0;
        }

        $result = [
            'x' => round($x, 2),
            'y' => round($y, 2),
            'width' => round($w, 2),
            'height' => round($h, 2),
            'cornerRadius' => round($cornerRadius, 2),
            'opacity' => max(0, min(1, (float) ($element['opacity'] ?? 1))),
            'rotation' => (float) ($element['rotation'] ?? 0),
        ];

        // Preserve all other fields from the element.
        return array_merge($element, $result);
    }
}
