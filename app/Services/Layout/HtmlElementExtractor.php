<?php

namespace App\Services\Layout;

use DOMDocument;
use DOMElement;

/**
 * Extract editable Konva elements from Claude's generated HTML.
 * Finds text blocks (h1-h6, p, span) and images, converts them to layout elements.
 */
final class HtmlElementExtractor
{
    /**
     * Extract elements from HTML string.
     * @return list<array<string, mixed>>
     */
    public function extract(string $html, float $canvasWidthMm, float $canvasHeightMm): array
    {
        $elements = [];
        $elementId = 0;
        $yOffset = 4.0;

        \Illuminate\Support\Facades\Log::info('=== HtmlElementExtractor.extract START ===', [
            'html_length' => strlen($html),
            'has_h1' => strpos($html, '<h1') !== false,
            'has_h2' => strpos($html, '<h2') !== false,
            'has_p' => strpos($html, '<p') !== false,
            'has_img' => strpos($html, '<img') !== false,
        ]);

        try {
            // Extract headings (h1-h6)
            if (preg_match_all('/<h[1-6][^>]*>(.*?)<\/h[1-6]>/is', $html, $matches)) {
                \Illuminate\Support\Facades\Log::info('Found headings', ['count' => count($matches[1])]);
                foreach ($matches[1] as $text) {
                    $text = trim(strip_tags($text));
                    if (!empty($text)) {
                        $elements[] = [
                            'id' => 'text_' . (++$elementId),
                            'type' => 'text',
                            'x' => (float) 4.0,
                            'y' => (float) $yOffset,
                            'width' => (float) ($canvasWidthMm - 8.0),
                            'height' => (float) 7,
                            'text' => substr($text, 0, 100),
                            'font_size_pt' => (float) 16,
                            'font_family' => 'Inter',
                            'font_weight' => (int) 700,
                            'font_style' => 'normal',
                            'color' => '#000000',
                            'align' => 'left',
                            'line_height' => (float) 1.2,
                            'letter_spacing_mm' => (float) 0,
                            'opacity' => (float) 1,
                            'rotation' => (float) 0,
                        ];
                        $yOffset += 9;
                    }
                }
            }

            // Extract paragraphs
            if (preg_match_all('/<p[^>]*>(.*?)<\/p>/is', $html, $matches)) {
                foreach ($matches[1] as $text) {
                    $text = trim(strip_tags($text));
                    if (!empty($text) && strlen($text) > 3) {
                        $elements[] = [
                            'id' => 'text_' . (++$elementId),
                            'type' => 'text',
                            'x' => (float) 4.0,
                            'y' => (float) $yOffset,
                            'width' => (float) ($canvasWidthMm - 8.0),
                            'height' => (float) 6,
                            'text' => substr($text, 0, 80),
                            'font_size_pt' => (float) 10,
                            'font_family' => 'Inter',
                            'font_weight' => (int) 400,
                            'font_style' => 'normal',
                            'color' => '#333333',
                            'align' => 'left',
                            'line_height' => (float) 1.2,
                            'letter_spacing_mm' => (float) 0,
                            'opacity' => (float) 1,
                            'rotation' => (float) 0,
                        ];
                        $yOffset += 8;
                    }
                }
            }

            // Extract images
            if (preg_match_all('/<img[^>]*data-asset-code="([^"]+)"[^>]*data-aspect-ratio="([^"]+)"[^>]*>/is', $html, $matches)) {
                foreach ($matches[1] as $i => $assetCode) {
                    $aspectRatio = (float) ($matches[2][$i] ?? 1);
                    $width = 20.0;
                    $height = $width / $aspectRatio;

                    $elements[] = [
                        'id' => 'img_' . (++$elementId),
                        'type' => 'img',
                        'x' => (float) (($canvasWidthMm - $width) / 2),
                        'y' => (float) $yOffset,
                        'width' => (float) round($width, 2),
                        'height' => (float) round($height, 2),
                        'asset_code' => $assetCode,
                        'fit' => 'contain',
                        'opacity' => (float) 1,
                        'rotation' => (float) 0,
                    ];
                    $yOffset += $height + 2;
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Extraction error', ['error' => $e->getMessage()]);
        }

        // Ensure all numeric values are valid
        foreach ($elements as &$el) {
            if (isset($el['x'])) $el['x'] = (float) ($el['x'] ?? 0);
            if (isset($el['y'])) $el['y'] = (float) ($el['y'] ?? 0);
            if (isset($el['width'])) $el['width'] = (float) ($el['width'] ?? 0);
            if (isset($el['height'])) $el['height'] = (float) ($el['height'] ?? 0);
            if (isset($el['fontSize'])) $el['fontSize'] = (float) ($el['fontSize'] ?? 10);
            if (isset($el['opacity'])) $el['opacity'] = (float) ($el['opacity'] ?? 1);
            if (isset($el['rotation'])) $el['rotation'] = (float) ($el['rotation'] ?? 0);
        }

        \Illuminate\Support\Facades\Log::info('=== HtmlElementExtractor.extract END ===', [
            'total_elements' => count($elements),
            'element_types' => array_unique(array_column($elements, 'type')),
        ]);

        return $elements;
    }

    private function extractFontSize(DOMElement $el): float
    {
        $style = $el->getAttribute('style') ?? '';
        if (preg_match('/font-size:\s*(\d+)(?:pt|px)?/i', $style, $m)) {
            $val = (float) $m[1];
            return $style && strpos($style, 'pt') !== false ? $val : ($val / 3.78); // px to mm
        }

        // Guess from tag
        return match ($el->tagName) {
            'h1' => 16,
            'h2' => 14,
            'h3' => 12,
            'h4', 'h5', 'h6' => 10,
            default => 9,
        };
    }

    private function extractFontWeight(DOMElement $el): int
    {
        $style = $el->getAttribute('style') ?? '';
        if (preg_match('/font-weight:\s*(\d+|bold|normal)/i', $style, $m)) {
            return $m[1] === 'bold' ? 700 : (int) ($m[1] ?? 400);
        }

        return in_array($el->tagName, ['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'strong', 'b']) ? 700 : 400;
    }

    private function extractColor(DOMElement $el): string
    {
        $style = $el->getAttribute('style') ?? '';
        if (preg_match('/color:\s*(#[\da-f]{6}|rgb\([^)]+\))/i', $style, $m)) {
            return $m[1];
        }
        return '#000000';
    }
}
