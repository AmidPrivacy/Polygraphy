<?php

namespace App\Services\Layout;

/**
 * Convert HTML DOM elements (from Claude's HTML output, rendered server-side or extracted from frontend)
 * into our layout JSON schema for Konva rendering.
 *
 * Maps:
 * - <div>, <section> → rect elements
 * - <img data-asset-code="..."> → img elements
 * - Text nodes, <p>, <h*>, <span> → text elements
 *
 * Extracts computed styles via DOM queries and converts to our schema.
 */
final class HtmlToLayoutConverter
{
    private int $elementCount = 0;

    /**
     * Convert rendered HTML DOM to layout JSON.
     * This is called after the frontend has rendered the HTML and extracted computed geometry.
     *
     * Input: array of extracted element data from frontend (geometry + styles via getComputedStyle).
     * Output: layout JSON page with elements in Konva schema.
     *
     * @param  array<int, array{type: string, tag: string, text?: string, styles: array<string, string>, rect: array{x: float, y: float, width: float, height: float}, assetCode?: string, aspectRatio?: float}>  $elements
     * @param  float  $canvasWidth
     * @param  float  $canvasHeight
     * @param  string  $side
     * @return array<string, mixed>
     */
    public function convert(array $elements, float $canvasWidth, float $canvasHeight, string $side = 'front'): array
    {
        $this->elementCount = 0;
        $konvaElements = [];

        // Extract color palette from first few elements
        $colors = $this->extractPalette($elements);

        foreach ($elements as $el) {
            $konvaEl = $this->convertElement($el, $colors);
            if ($konvaEl) {
                $konvaElements[] = $konvaEl;
            }
        }

        return [
            'side' => $side,
            'background' => $colors['background'] ?? '#FFFFFF',
            'elements' => $konvaElements,
        ];
    }

    /**
     * @param  array<int, array>  $elements
     * @return array{background: string|null, text: string|null, accent: string|null}
     */
    private function extractPalette(array $elements): array
    {
        $colors = ['background' => null, 'text' => null, 'accent' => null];

        // Find bg color from first container
        foreach ($elements as $el) {
            if ($el['type'] === 'container' && $el['styles']['backgroundColor'] ?? null) {
                $colors['background'] = $el['styles']['backgroundColor'];
                break;
            }
        }

        // Find text colors
        foreach ($elements as $el) {
            if ($el['type'] === 'text' && ($el['styles']['color'] ?? null)) {
                if (! $colors['text']) {
                    $colors['text'] = $el['styles']['color'];
                } elseif ($el['styles']['color'] !== $colors['text']) {
                    $colors['accent'] = $el['styles']['color'];
                    break;
                }
            }
        }

        return $colors;
    }

    /**
     * @param  array{type: string, tag: string, text?: string, styles: array<string, string>, rect: array{x: float, y: float, width: float, height: float}, assetCode?: string, aspectRatio?: float}  $element
     * @param  array<string, string|null>  $palette
     * @return array<string, mixed>|null
     */
    private function convertElement(array $element, array $palette): ?array
    {
        $rect = $element['rect'];
        $styles = $element['styles'];

        // Constrain to reasonable bounds (at least 0.5mm, reasonable max sizes)
        $x = max(0, min($rect['x'], 200));
        $y = max(0, min($rect['y'], 200));
        $width = max(0.5, min($rect['width'], 100));
        $height = max(0.5, min($rect['height'], 100));

        $base = [
            'id' => $this->nextId($element),
            'x' => round($x, 2),
            'y' => round($y, 2),
            'width' => round($width, 2),
            'height' => round($height, 2),
            'opacity' => (float) ($styles['opacity'] ?? 1),
            'rotation' => 0,
            'cornerRadius' => $this->parseCornerRadius($styles['borderRadius'] ?? '0'),
        ];

        if ($element['type'] === 'image') {
            // Parse object-fit from styles if available
            $fit = 'contain';
            if (isset($styles['objectFit'])) {
                $objectFit = trim(strtolower($styles['objectFit']));
                $fit = in_array($objectFit, ['contain', 'cover', 'fill'], true) ? $objectFit : 'contain';
            }
            return array_merge($base, [
                'type' => 'img',
                'asset_code' => $element['assetCode'] ?? 'unknown',
                'fit' => $fit,
            ]);
        }

        if ($element['type'] === 'text' && isset($element['text'])) {
            return array_merge($base, [
                'type' => 'text',
                'text' => $element['text'],
                'font_family' => $this->parseFontFamily($styles['fontFamily'] ?? 'Inter'),
                'font_size_pt' => $this->parsePixelsToPt($styles['fontSize'] ?? '12px'),
                'color' => $styles['color'] ?? '#000000',
                'font_weight' => $this->parseFontWeight($styles['fontWeight'] ?? '400'),
                'font_style' => $styles['fontStyle'] ?? 'normal',
                'align' => $this->parseTextAlign($styles['textAlign'] ?? 'left'),
                'line_height' => $this->parseLineHeight($styles['lineHeight'] ?? '1.2'),
                'letter_spacing_mm' => $this->parseLetterSpacing($styles['letterSpacing'] ?? '0'),
            ]);
        }

        if ($element['type'] === 'container') {
            return array_merge($base, [
                'type' => 'rect',
                'fill' => $styles['backgroundColor'] ?? null,
                'stroke' => $this->parseBorderColor($styles) ?? null,
                'stroke_width_mm' => $this->parseBorderWidth($styles['borderWidth'] ?? '0'),
            ]);
        }

        return null;
    }

    private function nextId(array $element): string
    {
        $this->elementCount++;
        $type = $element['type'] ?? 'el';
        return "{$type}_{$this->elementCount}";
    }

    private function parseCornerRadius(string $borderRadius): float
    {
        // "4px", "0", "4px 6px" → extract first number
        preg_match('/^([\d.]+)/', $borderRadius, $m);
        return $m ? (float) $m[1] : 0;
    }

    private function parseFontFamily(string $fontFamily): string
    {
        // Extract quoted name: "Inter" → Inter
        preg_match('/["\']?([^"\']+)["\']?/', $fontFamily, $m);
        $name = $m[1] ?? 'Inter';
        $allowed = ['Inter', 'Montserrat', 'Roboto', 'Open Sans', 'Playfair Display'];
        return in_array($name, $allowed, true) ? $name : 'Inter';
    }

    private function parsePixelsToPt(string $fontSize): int
    {
        // "14px" → preserve as 14pt at 96dpi screen to print
        // Print at 96dpi: 1pt = 1.33px, so 14px ≈ 10.5pt, but preserve visual size
        preg_match('/^([\d.]+)/', $fontSize, $m);
        $px = $m ? (float) $m[1] : 12;
        // Scale down slightly (px are smaller on screen): 1px ≈ 0.75pt
        $pt = max(6, (int) round($px * 0.75));
        return min(200, $pt); // Cap at 200pt max
    }

    private function parseFontWeight(string $fontWeight): int
    {
        $weights = [300, 400, 500, 600, 700, 800];
        $fw = (int) $fontWeight;
        $closest = 400;
        foreach ($weights as $w) {
            if (abs($w - $fw) < abs($closest - $fw)) {
                $closest = $w;
            }
        }
        return $closest;
    }

    private function parseBorderColor(array $styles): ?string
    {
        return $styles['borderColor'] ?? null;
    }

    private function parseBorderWidth(string $borderWidth): float
    {
        preg_match('/^([\d.]+)/', $borderWidth, $m);
        return $m ? (float) $m[1] : 0;
    }

    private function parseTextAlign(string $textAlign): string
    {
        $align = trim(strtolower($textAlign));
        return in_array($align, ['left', 'center', 'right'], true) ? $align : 'left';
    }

    private function parseLineHeight(string $lineHeight): float
    {
        // "1.2", "1.2em", "24px", "normal" → extract number or use default
        if (strtolower($lineHeight) === 'normal') {
            return 1.2;
        }
        preg_match('/^([\d.]+)/', $lineHeight, $m);
        $value = $m ? (float) $m[1] : 1.2;
        // If value looks like pixels (> 2), normalize to unitless ratio
        if ($value > 2) {
            // Rough conversion: assume base font size 12pt ≈ 16px
            $value = max(1.0, $value / 16 * 12);
        }
        return max(1.0, min(2.0, $value)); // Clamp to sensible range
    }

    private function parseLetterSpacing(string $letterSpacing): float
    {
        // "0", "0.5px", "-0.2px" → convert to mm
        // 1px ≈ 0.264mm at 96dpi
        if ($letterSpacing === '0' || $letterSpacing === 'normal') {
            return 0;
        }
        preg_match('/^(-?[\d.]+)/', $letterSpacing, $m);
        if (! $m) {
            return 0;
        }
        $px = (float) $m[1];
        // Convert px to mm: 1px ≈ 0.264mm
        return round($px * 0.264, 3);
    }
}
