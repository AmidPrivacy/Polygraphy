import { rotatedBounds } from './geometry';
import type { Box } from './geometry';
import type { Canvas, LayoutElement } from './types';

/** Snap distance in screen pixels, so it feels the same at any zoom. */
export const SNAP_THRESHOLD_PX = 6;

/** Vertical (x) and horizontal (y) lines, in mm from the trim origin. */
export interface SnapLines {
    x: number[];
    y: number[];
}

export const NO_LINES: SnapLines = { x: [], y: [] };

/**
 * Lines worth snapping to: bleed, trim and safe-zone edges, the page centre, and the
 * edges and centres of the other elements on the page (rotated ones by their bounds).
 */
export function snapTargets(
    canvas: Canvas,
    elements: LayoutElement[],
    exclude: readonly string[],
): SnapLines {
    const {
        width_mm: w,
        height_mm: h,
        bleed_mm: b,
        safe_margin_mm: s,
    } = canvas;
    const x = [-b, 0, s, w / 2, w - s, w, w + b];
    const y = [-b, 0, s, h / 2, h - s, h, h + b];

    for (const el of elements) {
        if (exclude.includes(el.id)) {
            continue;
        }
        const r = rotatedBounds(el);
        x.push(r.x, r.x + r.width / 2, r.x + r.width);
        y.push(r.y, r.y + r.height / 2, r.y + r.height);
    }

    return { x, y };
}

const ALIGNED = 0.001;

/**
 * The smallest shift (≤ threshold) that puts one of `values` on one of `targets`,
 * and every target that lines up after that shift (for drawing guides).
 */
export function snapAxis(
    values: number[],
    targets: number[],
    threshold: number,
): { delta: number; lines: number[] } {
    let delta = 0;
    let best = Infinity;

    for (const v of values) {
        for (const t of targets) {
            const d = t - v;
            if (Math.abs(d) <= threshold && Math.abs(d) < Math.abs(best)) {
                best = d;
            }
        }
    }
    if (best === Infinity) {
        return { delta: 0, lines: [] };
    }
    delta = best;

    const lines = targets.filter((t) =>
        values.some((v) => Math.abs(v + delta - t) < ALIGNED),
    );

    return { delta, lines: [...new Set(lines)] };
}

/** Bounds of every element except the moving one (what spacing is measured between). */
export function otherBoxes(
    elements: LayoutElement[],
    exclude: readonly string[],
): Box[] {
    return elements.filter((el) => !exclude.includes(el.id)).map(rotatedBounds);
}

/**
 * An equal gap to draw: along `axis` from `from` to `to` (mm), at cross-axis position
 * `at`. For axis 'x' that is a horizontal measure at height `at`.
 */
export interface SpacingGuide {
    axis: 'x' | 'y';
    from: number;
    to: number;
    at: number;
}

interface Span {
    start: number;
    end: number;
    crossStart: number;
    crossEnd: number;
}

/** View a box along one axis, so the same code handles rows (x) and columns (y). */
const span = (b: Box, axis: 'x' | 'y'): Span =>
    axis === 'x'
        ? {
              start: b.x,
              end: b.x + b.width,
              crossStart: b.y,
              crossEnd: b.y + b.height,
          }
        : {
              start: b.y,
              end: b.y + b.height,
              crossStart: b.x,
              crossEnd: b.x + b.width,
          };

const crossOverlaps = (a: Span, b: Span) =>
    a.crossStart < b.crossEnd && b.crossStart < a.crossEnd;

/** Middle of the cross-axis overlap of two spans: where the measure is drawn. */
const crossMiddle = (a: Span, b: Span) =>
    (Math.max(a.crossStart, b.crossStart) + Math.min(a.crossEnd, b.crossEnd)) /
    2;

const GAP_EPSILON = 0.01;

/**
 * Where the moving box could start (along `axis`) to make equal gaps with the
 * elements in its row or column:
 *  - centred between two neighbours, or
 *  - repeating the gap between two neighbours, after the last or before the first.
 * Returns the closest such start within `threshold`, with the gaps to draw.
 */
export function snapSpacing(
    box: Box,
    others: Box[],
    axis: 'x' | 'y',
    threshold: number,
): { delta: number; guides: SpacingGuide[] } | null {
    const m = span(box, axis);
    const size = m.end - m.start;
    // Only elements sharing the row/column count, sorted along the axis.
    const row = others
        .map((b) => span(b, axis))
        .filter((o) => crossOverlaps(o, m))
        .sort((a, b) => a.start - b.start);

    let best: { delta: number; guides: SpacingGuide[] } | null = null;
    const consider = (start: number, gaps: [number, number, Span, Span][]) => {
        const delta = start - m.start;
        if (
            Math.abs(delta) > threshold ||
            (best && Math.abs(delta) >= Math.abs(best.delta))
        ) {
            return;
        }
        best = {
            delta,
            guides: gaps.map(([from, to, a, b]) => ({
                axis,
                from,
                to,
                at: crossMiddle(a, b),
            })),
        };
    };

    for (let i = 0; i < row.length - 1; i++) {
        const a = row[i];
        const b = row[i + 1];
        const gap = b.start - a.end;
        // Neighbours must not overlap each other along the axis.
        if (gap <= GAP_EPSILON) {
            continue;
        }

        // Centred between a and b.
        const free = gap - size;
        if (free > GAP_EPSILON) {
            const start = a.end + free / 2;
            const moved = { ...m, start, end: start + size };
            consider(start, [
                [a.end, start, a, moved],
                [start + size, b.start, moved, b],
            ]);
        }

        // Repeating a→b's gap needs a and b to share a row themselves.
        if (!crossOverlaps(a, b)) {
            continue;
        }
        const after = b.end + gap;
        consider(after, [
            [a.end, b.start, a, b],
            [b.end, after, b, { ...m, start: after, end: after + size }],
        ]);
        const before = a.start - gap - size;
        consider(before, [
            [
                before + size,
                a.start,
                { ...m, start: before, end: a.start - gap },
                a,
            ],
            [a.end, b.start, a, b],
        ]);
    }

    return best;
}

/** Snap a moving box by its edges and centre, or to equal spacing; the closer wins per axis. */
export function snapBox(
    box: Box,
    targets: SnapLines,
    threshold: number,
    others: Box[] = [],
): { dx: number; dy: number; lines: SnapLines; spacing: SpacingGuide[] } {
    const axis = (name: 'x' | 'y') => {
        const edges =
            name === 'x'
                ? [box.x, box.x + box.width / 2, box.x + box.width]
                : [box.y, box.y + box.height / 2, box.y + box.height];
        const edge = snapAxis(edges, targets[name], threshold);
        const hasEdge = edge.lines.length > 0;
        const spacing = snapSpacing(box, others, name, threshold);

        if (
            spacing &&
            (!hasEdge ||
                Math.abs(spacing.delta) < Math.abs(edge.delta) - ALIGNED)
        ) {
            return { delta: spacing.delta, lines: [], guides: spacing.guides };
        }
        // Both land on the same spot: show the edge line and the equal gaps.
        const alsoSpaced =
            spacing &&
            hasEdge &&
            Math.abs(spacing.delta - edge.delta) < ALIGNED;

        return {
            delta: edge.delta,
            lines: edge.lines,
            guides: alsoSpaced ? spacing.guides : [],
        };
    };

    const sx = axis('x');
    const sy = axis('y');

    return {
        dx: sx.delta,
        dy: sy.delta,
        lines: { x: sx.lines, y: sy.lines },
        spacing: [...sx.guides, ...sy.guides],
    };
}
