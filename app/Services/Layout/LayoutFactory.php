<?php

namespace App\Services\Layout;

use App\Models\Asset;
use App\Models\Product;

/**
 * Builds layouts without AI: the canvas block, empty pages, and the safe
 * fallback used when Claude's answer is missing or invalid.
 */
final class LayoutFactory
{
    /**
     * @return array{width_mm: float, height_mm: float, bleed_mm: float, safe_margin_mm: float}
     */
    public function canvas(Product $product): array
    {
        return [
            'width_mm' => (float) $product->width_mm,
            'height_mm' => (float) $product->height_mm,
            'bleed_mm' => (float) $product->bleed_mm,
            'safe_margin_mm' => (float) $product->safe_margin_mm,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $pages
     * @return array<string, mixed>
     */
    public function make(Product $product, array $pages): array
    {
        return [
            'version' => LayoutSchema::VERSION,
            'unit' => 'mm',
            'canvas' => $this->canvas($product),
            'pages' => $pages,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function blank(Product $product, int $pageCount): array
    {
        return $this->make($product, array_map(
            fn (string $side) => ['side' => $side, 'background' => '#FFFFFF', 'elements' => []],
            array_slice(['front', 'back'], 0, $pageCount),
        ));
    }

    /**
     * Deterministic starter layout: the first asset as a logo and an editable
     * headline, both inside the safe zone.
     *
     * @return array<string, mixed>
     */
    public function fallback(Product $product, int $pageCount, ?Asset $logo): array
    {
        $layout = $this->blank($product, $pageCount);
        $safe = (float) $product->safe_margin_mm;
        $innerWidth = (float) $product->width_mm - 2 * $safe;
        $innerHeight = (float) $product->height_mm - 2 * $safe;
        $elements = [];
        $textTop = $safe;

        if ($logo !== null) {
            $size = round(min($innerWidth, $innerHeight) * 0.4, 2);
            $elements[] = [
                'id' => 'logo_1', 'type' => 'img', 'x' => $safe, 'y' => $safe,
                'width' => $size, 'height' => $size, 'asset_code' => $logo->asset_code,
                'fit' => 'contain', 'opacity' => 1, 'rotation' => 0,
            ];
            $textTop += $size + 2;
        }

        $fontSize = $product->height_mm > 100 ? 28 : 12;
        $elements[] = [
            'id' => 'headline_1', 'type' => 'text', 'x' => $safe, 'y' => round($textTop, 2),
            'width' => round($innerWidth, 2), 'height' => round(min(20, $innerHeight - ($textTop - $safe)), 2),
            'text' => 'Mətninizi buraya yazın', 'font_family' => 'Montserrat', 'font_size_pt' => $fontSize,
            'font_weight' => 700, 'font_style' => 'normal', 'color' => '#1A1A1A', 'align' => 'left',
            'line_height' => 1.2, 'letter_spacing_mm' => 0, 'opacity' => 1, 'rotation' => 0,
        ];

        $layout['pages'][0]['elements'] = $elements;

        return $layout;
    }
}
