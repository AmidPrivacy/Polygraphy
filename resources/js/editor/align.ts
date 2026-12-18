import { rotatedBounds, round2 } from './geometry';
import type { Box } from './geometry';
import type { Canvas, ElementPatch, LayoutElement } from './types';

export type Alignment =
    | 'left'
    | 'center'
    | 'right'
    | 'top'
    | 'middle'
    | 'bottom';

export interface ElementUpdate {
    id: string;
    patch: ElementPatch;
}

/** Smallest box containing all the given boxes. */
export function unionBox(boxes: Box[]): Box {
    const x = Math.min(...boxes.map((b) => b.x));
    const y = Math.min(...boxes.map((b) => b.y));
    const right = Math.max(...boxes.map((b) => b.x + b.width));
    const bottom = Math.max(...boxes.map((b) => b.y + b.height));

    return { x, y, width: right - x, height: bottom - y };
}

/**
 * Line elements up by their (rotated) bounds: with the selection's bounds when there
 * are several, with the trim box when there is one.
 */
export function alignPatches(
    elements: LayoutElement[],
    to: Alignment,
    canvas: Canvas,
): ElementUpdate[] {
    if (elements.length === 0) {
        return [];
    }
    const ref =
        elements.length === 1
            ? { x: 0, y: 0, width: canvas.width_mm, height: canvas.height_mm }
            : unionBox(elements.map(rotatedBounds));

    return elements.map((el) => {
        const b = rotatedBounds(el);
        const dx = {
            left: ref.x - b.x,
            center: ref.x + ref.width / 2 - (b.x + b.width / 2),
            right: ref.x + ref.width - (b.x + b.width),
        };
        const dy = {
            top: ref.y - b.y,
            middle: ref.y + ref.height / 2 - (b.y + b.height / 2),
            bottom: ref.y + ref.height - (b.y + b.height),
        };

        return to in dx
            ? {
                  id: el.id,
                  patch: { x: round2(el.x + dx[to as keyof typeof dx]) },
              }
            : {
                  id: el.id,
                  patch: { y: round2(el.y + dy[to as keyof typeof dy]) },
              };
    });
}

/** Equal gaps between three or more elements; the outermost two stay put. */
export function distributePatches(
    elements: LayoutElement[],
    axis: 'x' | 'y',
): ElementUpdate[] {
    if (elements.length < 3) {
        return [];
    }
    const pos = axis === 'x' ? 'x' : 'y';
    const size = axis === 'x' ? 'width' : 'height';
    const items = elements
        .map((el) => ({ el, b: rotatedBounds(el) }))
        .sort((p, q) => p.b[pos] - q.b[pos]);
    const first = items[0].b;
    const end = Math.max(...items.map(({ b }) => b[pos] + b[size]));
    const occupied = items.reduce((sum, { b }) => sum + b[size], 0);
    const gap = (end - first[pos] - occupied) / (items.length - 1);

    let cursor = first[pos];

    return items.map(({ el, b }) => {
        const shift = cursor - b[pos];
        cursor += b[size] + gap;

        return { id: el.id, patch: { [pos]: round2(el[pos] + shift) } };
    });
}
