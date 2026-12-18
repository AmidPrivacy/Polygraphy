import { describe, expect, it } from 'vite-plus/test';
import { alignPatches, distributePatches, unionBox } from './align';
import { newRect } from './elements';
import type { Canvas } from './types';

const card: Canvas = {
    width_mm: 90,
    height_mm: 50,
    bleed_mm: 2,
    safe_margin_mm: 4,
};
const box = (id: string, x: number, y: number, width = 10, height = 10) => ({
    ...newRect(card, id),
    x,
    y,
    width,
    height,
});

describe('unionBox', () => {
    it('covers every box', () => {
        expect(unionBox([box('a', 10, 5), box('b', 30, 20, 5, 5)])).toEqual({
            x: 10,
            y: 5,
            width: 25,
            height: 20,
        });
    });
});

describe('alignPatches', () => {
    const els = [box('a', 10, 5), box('b', 30, 20, 20, 4)];

    it('aligns several elements to their combined bounds', () => {
        expect(alignPatches(els, 'left', card).map((u) => u.patch)).toEqual([
            { x: 10 },
            { x: 10 },
        ]);
        expect(alignPatches(els, 'right', card).map((u) => u.patch)).toEqual([
            { x: 40 },
            { x: 30 },
        ]);
        expect(alignPatches(els, 'middle', card).map((u) => u.patch)).toEqual([
            { y: 9.5 },
            { y: 12.5 },
        ]);
    });

    it('aligns a single element to the page', () => {
        expect(alignPatches([els[0]], 'center', card)[0].patch).toEqual({
            x: 40,
        });
        expect(alignPatches([els[0]], 'bottom', card)[0].patch).toEqual({
            y: 40,
        });
    });

    it('uses the bounds of rotated elements', () => {
        // A 20×10 box turned 90° occupies 10×20 around the same centre.
        const turned = { ...box('r', 20, 20, 20, 10), rotation: 90 };

        expect(alignPatches([turned], 'left', card)[0].patch).toEqual({
            x: -5,
        });
    });
});

describe('distributePatches', () => {
    it('makes equal gaps and keeps the outer elements', () => {
        const els = [box('a', 0, 0), box('c', 80, 0), box('b', 20, 0, 20)];
        const patches = Object.fromEntries(
            distributePatches(els, 'x').map((u) => [u.id, u.patch]),
        );

        // Span 0–90, 40 mm occupied → 25 mm gaps: b starts at 35.
        expect(patches).toEqual({ a: { x: 0 }, b: { x: 35 }, c: { x: 80 } });
    });

    it('needs at least three elements', () => {
        expect(
            distributePatches([box('a', 0, 0), box('b', 50, 0)], 'y'),
        ).toEqual([]);
    });
});
