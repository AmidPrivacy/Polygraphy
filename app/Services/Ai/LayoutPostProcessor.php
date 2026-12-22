<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\Log;

class LayoutPostProcessor
{
    /**
     * Post-process layout: fix safe-zone violations, auto-fit chips/text, position contact rows, etc.
     * Content elements are moved/scaled inside safe zone; decorative elements are left alone.
     */
    public static function process(array &$layout): array
    {
        $canvas = $layout['canvas'] ?? [];
        $w = $canvas['width_mm'] ?? 90;
        $h = $canvas['height_mm'] ?? 50;
        $safe = $canvas['safe_margin_mm'] ?? 4;

        $adjustments = [];

        // Log initial element count per page
        foreach ($layout['pages'] as $pageIdx => $page) {
            $ids = array_map(fn($el) => $el['id'] ?? '?', $page['elements'] ?? []);
            Log::info("Page $pageIdx before post-processing", ['count' => count($ids), 'ids' => implode(',', $ids)]);
        }

        // B.5: Position contact rows (icon + text pairing)
        foreach ($layout['pages'] as &$page) {
            $adj = self::positionContactRows($page, $w, $h, $safe);
            $adjustments = array_merge($adjustments, $adj);
        }
        foreach ($layout['pages'] as $pageIdx => &$page) {
            $ids = array_map(fn($el) => $el['id'] ?? '?', $page['elements'] ?? []);
            Log::info("Page $pageIdx after positionContactRows", ['count' => count($ids), 'ids' => implode(',', $ids)]);
        }

        // B.5a: Auto-mask images that overlap with frame shapes (circles/rects)
        foreach ($layout['pages'] as &$page) {
            $adj = self::autoMaskImages($page);
            $adjustments = array_merge($adjustments, $adj);
        }
        foreach ($layout['pages'] as $pageIdx => &$page) {
            $ids = array_map(fn($el) => $el['id'] ?? '?', $page['elements'] ?? []);
            Log::info("Page $pageIdx after autoMaskImages", ['count' => count($ids), 'ids' => implode(',', $ids)]);
        }

        // B.6: Reflow chips into single row with proper wrapping
        foreach ($layout['pages'] as &$page) {
            $adj = self::reflowChipsToRow($page, $w, $h, $safe);
            $adjustments = array_merge($adjustments, $adj);
        }
        foreach ($layout['pages'] as $pageIdx => &$page) {
            $ids = array_map(fn($el) => $el['id'] ?? '?', $page['elements'] ?? []);
            Log::info("Page $pageIdx after reflowChipsToRow", ['count' => count($ids), 'ids' => implode(',', $ids)]);
        }

        // B.8: Fix image corner radius (use 2mm if 0)
        foreach ($layout['pages'] as &$page) {
            foreach ($page['elements'] as &$el) {
                if (($el['type'] ?? '') === 'img' && ($el['radius_mm'] ?? 0) == 0) {
                    $el['radius_mm'] = 2;
                    $adjustments[] = "  {$el['id']} (img): radius 0 → 2mm";
                }
            }
        }

        // Fix safe-zone violations (after positioning fixes)
        foreach ($layout['pages'] as &$page) {
            foreach ($page['elements'] as &$el) {
                $adj = self::fixSafeZone($el, $w, $h, $safe);
                if ($adj) {
                    $adjustments[] = $adj;
                }
            }
        }

        // B.7: Handle overlaps - DISABLED (contact rows already properly spaced with 6.5mm height)
        // Nested reference loops cause array corruption; contact rows don't need overlap handling.
        // foreach ($layout['pages'] as &$page) {
        //     $adj = self::handleOverlaps($page, $w, $h, $safe);
        //     $adjustments = array_merge($adjustments, $adj);
        // }
        foreach ($layout['pages'] as $pageIdx => &$page) {
            $ids = array_map(fn($el) => $el['id'] ?? '?', $page['elements'] ?? []);
            Log::info("Page $pageIdx after handleOverlaps (FINAL)", ['count' => count($ids), 'ids' => implode(',', $ids)]);
        }

        if ($adjustments) {
            Log::info('Layout post-processing adjustments', ['count' => count($adjustments)]);
            foreach ($adjustments as $adj) {
                Log::info($adj);
            }
        }

        return $adjustments;
    }

    /**
     * B.5: Position contact row icons right before their text, vertically centered.
     * Contact rows are deterministically sorted by original Y position, with fixed 6.5mm row height.
     */
    private static function positionContactRows(array &$page, float $w, float $h, float $safe): array
    {
        $adjustments = [];
        $elements = &$page['elements'];

        // Find icon-text pairs by naming convention (icon_X and text_X)
        $pairs = []; // key -> ['icon' => &el, 'text' => &el]

        foreach ($elements as &$el) {
            $id = $el['id'] ?? '';
            if (($el['type'] ?? '') === 'icon') {
                if (preg_match('/^icon_(.+)$/', $id, $m)) {
                    $key = $m[1];
                    if (!isset($pairs[$key])) $pairs[$key] = [];
                    $pairs[$key]['icon'] = &$el;
                }
            } elseif (($el['type'] ?? '') === 'text') {
                if (preg_match('/^text_(.+)$/', $id, $m)) {
                    $key = $m[1];
                    if (!isset($pairs[$key])) $pairs[$key] = [];
                    $pairs[$key]['text'] = &$el;
                }
            }
        }

        // Filter to complete pairs only
        $pairs = array_filter($pairs, fn($p) => isset($p['icon'], $p['text']));

        if (empty($pairs)) {
            return $adjustments;
        }

        // Sort pairs by their text's original Y position (deterministic)
        uasort($pairs, function($a, $b) {
            $aY = $a['text']['y'] ?? 0;
            $bY = $b['text']['y'] ?? 0;
            return $aY <=> $bY;
        });

        // Enforce uniform font size across all contact text rows (use minimum size for readability)
        $minFontPt = PHP_INT_MAX;
        foreach ($pairs as $pair) {
            $text = $pair['text'];
            if (isset($text['font_size_pt'])) {
                $minFontPt = min($minFontPt, $text['font_size_pt']);
            }
        }
        $minFontPt = ($minFontPt === PHP_INT_MAX) ? 7 : $minFontPt;

        // Set all contact text to same font size
        foreach ($pairs as $key => $pair) {
            $text = &$pair['text'];
            $oldFont = $text['font_size_pt'] ?? 7;
            if (abs($oldFont - $minFontPt) > 0.01) {
                $text['font_size_pt'] = $minFontPt;
                $adjustments[] = "  {$text['id']}: font size {$oldFont}pt → {$minFontPt}pt (contact row consistency)";
            }
        }

        // Position rows with fixed 6.5mm height, starting at first text's Y
        $firstTextY = reset($pairs)['text']['y'] ?? 0;
        $rowHeight = 6.5; // mm: fixed row height for consistent spacing
        $rowIdx = 0;

        foreach ($pairs as $key => $pair) {
            $icon = &$pair['icon'];
            $text = &$pair['text'];

            $iconSize = $icon['size'] ?? 4.5;  // mm
            $textX = $text['x'] ?? 0;
            $textH = $text['height'] ?? 4;

            // Position in row
            $rowY = $firstTextY + ($rowIdx * $rowHeight);
            $newIconX = $textX - $iconSize - 1.5;  // icon right before text, 1.5mm gap
            $newIconY = $rowY + ($textH / 2) - ($iconSize / 2);  // vertically centered on row

            $oldX = $icon['x'] ?? 0;
            $oldY = $icon['y'] ?? 0;

            $icon['x'] = $newIconX;
            $icon['y'] = $newIconY;

            if (abs($oldX - $newIconX) > 0.01 || abs($oldY - $newIconY) > 0.01) {
                $adjustments[] = "  {$icon['id']}: ({$oldX},{$oldY}) → ({$newIconX},{$newIconY}) (contact row {$rowIdx}, y={$rowY})";
            }

            // Keep text at row Y
            $text['y'] = $rowY;

            $rowIdx++;
        }

        // Ensure icons render above background (move them to end of elements array for z-order)
        $icons = [];
        $others = [];
        foreach ($elements as &$el) {
            if (($el['type'] ?? '') === 'icon' && isset($pairs[str_replace('icon_', '', $el['id'] ?? '')])) {
                $icons[] = &$el;
            } else {
                $others[] = &$el;
            }
        }
        $page['elements'] = array_merge($others, $icons);

        return $adjustments;
    }

    /**
     * B.5a: Auto-mask images that overlap with frame shapes (circles/rects).
     * If an image's center is within ~3mm of a circle/rect frame, apply masking:
     * - image bounds = frame bounds inset by frame border/padding (or 1mm)
     * - mask_shape = frame's shape
     * - fit = "cover"
     * Keep frame element as border/ring behind the masked image.
     */
    private static function autoMaskImages(array &$page): array
    {
        $adjustments = [];
        $elements = &$page['elements'];
        $threshold = 5.0; // mm: increased threshold for better frame-image detection

        foreach ($elements as $idx => &$img) {
            $imgType = $img['type'] ?? '';
            if ($imgType !== 'img' && $imgType !== 'image') continue;

            $imgX = $img['x'] ?? 0;
            $imgY = $img['y'] ?? 0;
            $imgW = $img['width'] ?? 20;
            $imgH = $img['height'] ?? 20;
            $imgCenterX = $imgX + $imgW / 2;
            $imgCenterY = $imgY + $imgH / 2;

            // Find nearby frame shapes (circle or rect)
            foreach ($elements as $frameIdx => &$frame) {
                $frameType = $frame['type'] ?? '';
                if (!in_array($frameType, ['circle', 'rect'])) continue;

                $frameX = $frame['x'] ?? 0;
                $frameY = $frame['y'] ?? 0;
                $frameW = $frame['width'] ?? 20;
                $frameH = $frame['height'] ?? 20;
                $frameCenterX = $frameX + $frameW / 2;
                $frameCenterY = $frameY + $frameH / 2;

                // Check if centers are within threshold
                $dist = sqrt(
                    pow($imgCenterX - $frameCenterX, 2) +
                    pow($imgCenterY - $frameCenterY, 2)
                );

                if ($dist < $threshold) {
                    // Apply masking to image
                    $borderWidth = $frame['stroke_width_mm'] ?? 1.5;
                    $padding = max(1.0, $borderWidth);

                    // Set image bounds to frame bounds inset by padding
                    $oldX = $img['x'];
                    $oldY = $img['y'];
                    $oldW = $img['width'];
                    $oldH = $img['height'];

                    $img['x'] = $frameX + $padding;
                    $img['y'] = $frameY + $padding;
                    $img['width'] = $frameW - 2 * $padding;
                    $img['height'] = $frameH - 2 * $padding;

                    // Set mask shape based on frame type
                    $img['mask_shape'] = ($frameType === 'circle') ? 'circle' : 'rounded';
                    if ($frameType === 'rect') {
                        $img['corner_radius_mm'] = $frame['radius_mm'] ?? 2;
                    }

                    // Set fit to cover
                    $img['fit'] = 'cover';

                    $adjustments[] = "  ✓ {$img['id']}: auto-masked to {$frameType} frame {$frame['id']} (distance={$dist}mm)";
                    $adjustments[] = "    bounds: ({$oldX},{$oldY},{$oldW}×{$oldH}) → ({$img['x']},{$img['y']},{$img['width']}×{$img['height']})mm, mask_shape={$img['mask_shape']}, fit=cover";

                    break; // Only apply first matching frame
                }
            }
        }

        return $adjustments;
    }

    /**
     * B.6: Reflow chips into a single row with proper gap, wrapping at safe-zone edge.
     */
    private static function reflowChipsToRow(array &$page, float $w, float $h, float $safe): array
    {
        $adjustments = [];
        $elements = &$page['elements'];

        // Find all chips
        $chips = [];
        foreach ($elements as &$el) {
            if (($el['type'] ?? '') === 'chip') {
                $chips[] = &$el;
            }
        }

        if (count($chips) < 2) {
            return $adjustments;
        }

        // Sort chips by X position (left to right)
        usort($chips, fn(&$a, &$b) => ($a['x'] ?? 0) <=> ($b['x'] ?? 0));

        // Position first chip, then place others in row with gap
        $firstChip = &$chips[0];
        $startX = $firstChip['x'] ?? 32;
        $startY = $firstChip['y'] ?? 6;
        $chipGap = 1.2; // mm
        $safeRight = $w - $safe;
        $safeBottom = $h - $safe;

        $currentX = $startX;
        $currentY = $startY;
        $rowMaxHeight = 0;

        foreach ($chips as &$chip) {
            $chipW = $chip['width'] ?? 12;
            $chipH = $chip['height'] ?? 4.5;

            // Check if chip overflows right edge
            if ($currentX + $chipW > $safeRight) {
                // Move to next row
                $currentX = $startX;
                $currentY += $rowMaxHeight + $chipGap;
                $rowMaxHeight = 0;
            }

            $oldX = $chip['x'] ?? 0;
            $oldY = $chip['y'] ?? 0;

            $chip['x'] = $currentX;
            $chip['y'] = $currentY;

            if (abs($oldX - $currentX) > 0.01 || abs($oldY - $currentY) > 0.01) {
                $adjustments[] = "  {$chip['id']}: ({$oldX},{$oldY}) → ({$currentX},{$currentY}) (chip row)";
            }

            $currentX += $chipW + $chipGap;
            $rowMaxHeight = max($rowMaxHeight, $chipH);
        }

        return $adjustments;
    }

    /**
     * B.7: Handle overlaps - push overlapped content down, shrink fonts if needed.
     * Never shrink contact text; keep all contact rows at same font size.
     */
    private static function handleOverlaps(array &$page, float $w, float $h, float $safe): array
    {
        $adjustments = [];
        $elements = &$page['elements'];

        // Identify contact text elements (do not shrink their fonts)
        $contactIds = [];
        foreach ($elements as &$el) {
            $id = $el['id'] ?? '';
            if (($el['type'] ?? '') === 'text' && preg_match('/^text_/', $id)) {
                $contactIds[$id] = true;
            }
        }

        $safeBottom = $h - $safe;
        $maxIterations = 3;
        $iteration = 0;

        while ($iteration < $maxIterations) {
            $iteration++;
            $anyChanged = false;

            foreach ($elements as $idx => &$el) {
                $type = $el['type'] ?? '';
                if (!in_array($type, ['text', 'img', 'image', 'icon', 'chip'])) continue;

                $elX = $el['x'] ?? 0;
                $elY = $el['y'] ?? 0;
                $elW = $el['width'] ?? 10;
                $elH = $el['height'] ?? 5;
                $elBottom = $elY + $elH;

                // Check overlap with other content elements
                foreach ($elements as $oidx => &$other) {
                    if ($oidx === $idx) continue;

                    $oType = $other['type'] ?? '';
                    if (!in_array($oType, ['text', 'img', 'image', 'icon', 'chip'])) continue;

                    $oX = $other['x'] ?? 0;
                    $oY = $other['y'] ?? 0;
                    $oW = $other['width'] ?? 10;
                    $oH = $other['height'] ?? 5;
                    $oBottom = $oY + $oH;

                    // Check rectangle overlap
                    $overlaps = !($elX + $elW < $oX || $elX > $oX + $oW ||
                                   $elBottom < $oY || $elY > $oBottom);

                    if ($overlaps) {
                        $newY = $oBottom + 0.5;

                        if ($newY + $elH > $safeBottom) {
                            // Would exceed safe zone - only shrink if NOT contact text
                            if (!isset($contactIds[$el['id'] ?? '']) &&
                                in_array($type, ['text', 'chip']) &&
                                isset($el['font_size_pt'])) {
                                $el['font_size_pt'] = max(5, ($el['font_size_pt'] ?? 7) * 0.9);
                                $adjustments[] = "  {$el['id']}: font shrunk to {$el['font_size_pt']}pt (overlap)";
                                $anyChanged = true;
                            }
                        } else {
                            $oldY = $el['y'];
                            $el['y'] = $newY;
                            $adjustments[] = "  {$el['id']}: y {$oldY} → {$newY} (overlap)";
                            $anyChanged = true;
                        }
                    }
                }
            }

            if (!$anyChanged) break;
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
