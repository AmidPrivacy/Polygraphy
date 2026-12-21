<?php

namespace App\Services\Ai;

class ChipReflow
{
    private const ROW_GAP = 2; // mm between rows
    private const CHIP_GAP = 2; // mm between chips in same row

    /**
     * Reflow chips: if they overlap each other or other content, wrap to next line.
     * Returns array of adjustments made.
     */
    public static function reflowChips(array &$pages): array
    {
        $adjustments = [];

        foreach ($pages as &$page) {
            if (!isset($page['elements'])) continue;

            // Find all chips
            $chips = [];
            $contentElements = [];

            foreach ($page['elements'] as $idx => &$el) {
                if (($el['type'] ?? '') === 'chip') {
                    $chips[] = ['idx' => $idx, 'el' => &$el];
                } elseif (in_array($el['type'] ?? '', ['text', 'img', 'image', 'icon'])) {
                    $contentElements[] = &$el;
                }
            }

            // Sort chips by Y position to process row by row
            usort($chips, fn($a, $b) => ($a['el']['y'] ?? 0) <=> ($b['el']['y'] ?? 0));

            // Check for overlaps and reflow
            $rows = [];
            foreach ($chips as $chip) {
                $el = &$chip['el'];
                $chipX = $el['x'] ?? 0;
                $chipY = $el['y'] ?? 0;
                $chipW = $el['width'] ?? 15;
                $chipH = $el['height'] ?? 5;
                $chipRight = $chipX + $chipW;
                $chipBottom = $chipY + $chipH;

                // Check overlap with other content elements
                $hasOverlap = false;
                foreach ($contentElements as $other) {
                    if ($other === $el) continue; // Skip self

                    $otherX = $other['x'] ?? 0;
                    $otherY = $other['y'] ?? 0;
                    $otherW = $other['width'] ?? 10;
                    $otherH = $other['height'] ?? 5;
                    $otherRight = $otherX + $otherW;
                    $otherBottom = $otherY + $otherH;

                    // Check rectangle overlap
                    if (!($chipRight < $otherX || $chipX > $otherRight ||
                          $chipBottom < $otherY || $chipY > $otherBottom)) {
                        $hasOverlap = true;
                        break;
                    }
                }

                // Check overlap with other chips in same row
                $rowY = $chipY;
                $newX = $chipX;

                foreach ($rows as $rowChips) {
                    foreach ($rowChips as $otherChip) {
                        $otherEl = $otherChip['el'];
                        $otherX = $otherEl['x'] ?? 0;
                        $otherY = $otherEl['y'] ?? 0;
                        $otherW = $otherEl['width'] ?? 15;
                        $otherH = $otherEl['height'] ?? 5;
                        $otherRight = $otherX + $otherW;

                        // If overlaps: move to next line
                        if ($chipRight > $otherX && $chipX < $otherRight &&
                            abs($chipY - $otherY) < 1) {
                            // Move to next row
                            $rowY = max($rowY, $otherY + $otherH + self::ROW_GAP);
                            $hasOverlap = true;
                        }
                    }
                }

                if ($hasOverlap && $rowY > $chipY) {
                    $oldY = $el['y'];
                    $el['y'] = $rowY;
                    $adjustments[] = "  {$el['id']}: y {$oldY} → {$rowY} (reflow)";
                }

                // Track in rows
                if (!isset($rows[floor($el['y'] / 10)])) {
                    $rows[floor($el['y'] / 10)] = [];
                }
                $rows[floor($el['y'] / 10)][] = &$chip;
            }
        }

        return $adjustments;
    }
}
