<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\Log;

class LayoutPostProcessor
{
    /**
     * Post-process layout: fix safe-zone violations, auto-fit chips/text.
     * Content elements are moved/scaled inside safe zone; decorative elements are left alone.
     */
    public static function process(array &$layout): array
    {
        $canvas = $layout['canvas'] ?? [];
        $w = $canvas['width_mm'] ?? 90;
        $h = $canvas['height_mm'] ?? 50;
        $safe = $canvas['safe_margin_mm'] ?? 4;

        $adjustments = [];

        // Fix safe-zone violations
        foreach ($layout['pages'] as &$page) {
            foreach ($page['elements'] as &$el) {
                $adj = self::fixSafeZone($el, $w, $h, $safe);
                if ($adj) {
                    $adjustments[] = $adj;
                }
            }
        }

        // Reflow chips after safe-zone fixes
        $reflowAdj = ChipReflow::reflowChips($layout['pages']);
        $adjustments = array_merge($adjustments, $reflowAdj);

        if ($adjustments) {
            Log::info('Layout post-processing adjustments', ['count' => count($adjustments)]);
            foreach ($adjustments as $adj) {
                Log::info($adj);
            }
        }

        return $adjustments;
    }

    /**
     * Move/scale element to stay within safe zone.
     * Content: (text, image, img, chip, icon, qrcode) - move/scale
     * Decorative: (path, rect, circle, divider) - leave alone
     */
    private static function fixSafeZone(array &$el, float $w, float $h, float $safe): ?string
    {
        $type = $el['type'] ?? 'unknown';
        $id = $el['id'] ?? '?';
        $x = $el['x'] ?? 0;
        $y = $el['y'] ?? 0;
        $width = $el['width'] ?? 0;
        $height = $el['height'] ?? 0;

        $isContent = in_array($type, ['text', 'image', 'img', 'chip', 'icon', 'qrcode']);
        if (!$isContent) {
            return null; // Decorative elements are not adjusted
        }

        $safeLeft = $safe;
        $safeTop = $safe;
        $safeRight = $w - $safe;
        $safeBottom = $h - $safe;

        $newX = $x;
        $newY = $y;
        $newW = $width;
        $newH = $height;

        $adjustments = [];

        // Check left/right: move or shrink horizontally
        if ($newX < $safeLeft) {
            $adjustments[] = "left";
            $newX = $safeLeft;
        }
        $right = $newX + $newW;
        if ($right > $safeRight) {
            $excess = $right - $safeRight;
            if ($newX - $excess >= $safeLeft) {
                // Can move left
                $newX -= $excess;
                $adjustments[] = "move-left";
            } else {
                // Must shrink
                $newW = $safeRight - $newX;
                $adjustments[] = "shrink-width";
            }
        }

        // Check top/bottom: move or shrink vertically
        if ($newY < $safeTop) {
            $adjustments[] = "top";
            $newY = $safeTop;
        }
        $bottom = $newY + $newH;
        if ($bottom > $safeBottom) {
            $excess = $bottom - $safeBottom;
            if ($newY - $excess >= $safeTop) {
                // Can move up
                $newY -= $excess;
                $adjustments[] = "move-up";
            } else {
                // Must shrink
                $newH = $safeBottom - $newY;
                $adjustments[] = "shrink-height";
            }
        }

        if (!$adjustments) {
            return null;
        }

        // Apply fixes
        $el['x'] = $newX;
        $el['y'] = $newY;
        $el['width'] = $newW;
        $el['height'] = $newH;

        return "  {$id} ({$type}): ({$x},{$y},{$width}×{$height}) → ({$newX},{$newY},{$newW}×{$newH}) [" . implode(',', $adjustments) . "]";
    }
}
