import type { Canvas, LayoutElement } from './types';

/** Typographic points to millimetres (1 pt = 1/72 inch). */
export const PT_TO_MM = 25.4 / 72;

/** Layouts are stored to 0.01 mm. */
export const round2 = (n: number): number => Math.round(n * 100) / 100;

export interface Box {
    x: number;
    y: number;
    width: number;
    height: number;
}

/** Axis-aligned bounds of the box after rotating it around its centre. */
export function rotatedBounds(el: LayoutElement): Box {
    const rad = (el.rotation * Math.PI) / 180;
    const cos = Math.abs(Math.cos(rad));
    const sin = Math.abs(Math.sin(rad));
    const width = el.width * cos + el.height * sin;
    const height = el.width * sin + el.height * cos;

    return {
        x: el.x + el.width / 2 - width / 2,
        y: el.y + el.height / 2 - height / 2,
        width,
        height,
    };
}

const EPSILON = 0.01;

/** Does the box lie inside the canvas shrunk by `inset` mm (negative = grown)? */
function fits(box: Box, inset: number, canvas: Canvas): boolean {
    return (
        box.x >= inset - EPSILON &&
        box.y >= inset - EPSILON &&
        box.x + box.width <= canvas.width_mm - inset + EPSILON &&
        box.y + box.height <= canvas.height_mm - inset + EPSILON
    );
}

/**
 * - `outside_bleed`: the server refuses to save it (App\Services\Layout\LayoutValidator,
 *   which checks the unrotated box).
 * - `outside_safe`: text or image that may be cut off; checked with the rotated
 *   bounds, which is what actually gets printed. Decorative rects may cross it.
 */
export type ZoneIssue = 'outside_bleed' | 'outside_safe';

export function zoneIssue(el: LayoutElement, canvas: Canvas): ZoneIssue | null {
    // Decorative elements (path, circle, rect, divider) may extend into/beyond bleed (they're clipped)
    // Only text, image, icon, chip, qrcode outside bleed is a warning
    const isDecorative = el.type === 'path' || el.type === 'circle' || el.type === 'rect' || el.type === 'divider';

    if (!isDecorative && !fits(el, -canvas.bleed_mm, canvas)) {
        return 'outside_bleed';
    }

    if (
        el.type !== 'rect' &&
        !fits(rotatedBounds(el), canvas.safe_margin_mm, canvas)
    ) {
        return 'outside_safe';
    }

    return null;
}
