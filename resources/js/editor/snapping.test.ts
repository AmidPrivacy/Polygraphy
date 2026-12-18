import { describe, expect, it } from 'vite-plus/test';
import { newRect } from './elements';
import { snapAxis, snapBox, snapSpacing, snapTargets } from './snapping';
import type { Canvas } from './types';

const card: Canvas = {
    width_mm: 90,
    height_mm: 50,
    bleed_mm: 2,
    safe_margin_mm: 4,
};

describe('snapTargets', () => {
    it('includes bleed, trim, safe and centre lines', () => {
        const t = snapTargets(card, [], []);

        expect(t.x).toEqual([-2, 0, 4, 45, 86, 90, 92]);
        expect(t.y).toEqual([-2, 0, 4, 25, 46, 50, 52]);
    });

    it('adds other elements but not the moving one', () => {
        const a = {
            ...newRect(card, 'a'),
            x: 10,
            y: 10,
            width: 20,
            height: 10,
        };
        const b = {
            ...newRect(card, 'b'),
            x: 50,
            y: 30,
            width: 10,
            height: 10,
        };
        const t = snapTargets(card, [a, b], ['b']);

        expect(t.x).toEqual(expect.arrayContaining([10, 20, 30]));
        expect(t.x).not.toContain(55);
    });

    it('uses the bounds of rotated elements', () => {
        const r = {
            ...newRect(card, 'r'),
            x: 0,
            y: 0,
            width: 10,
            height: 10,
            rotation: 45,
        };
        const t = snapTargets(card, [r], []);
        const half = Math.SQRT2 * 5;

        expect(t.x).toEqual(expect.arrayContaining([5 - half, 5, 5 + half]));
    });
});

describe('snapAxis', () => {
    it('picks the closest target within the threshold', () => {
        expect(snapAxis([10], [9, 10.8, 13], 1).delta).toBeCloseTo(0.8);
        expect(snapAxis([10], [9, 13], 1).delta).toBe(-1);
        expect(snapAxis([10], [10.4, 9.3], 1).delta).toBeCloseTo(0.4);
    });

    it('does nothing outside the threshold', () => {
        expect(snapAxis([10], [12], 1)).toEqual({ delta: 0, lines: [] });
    });

    it('reports every line that aligns after snapping', () => {
        // Left edge snaps to 4; the right edge (24) then also sits on a target.
        expect(
            snapAxis([4.3, 24.3], [4, 24], 1).lines.sort((p, q) => p - q),
        ).toEqual([4, 24]);
    });
});

describe('snapBox', () => {
    it('snaps a box centre to the page centre', () => {
        const r = snapBox(
            { x: 34.6, y: 10, width: 20, height: 5 },
            snapTargets(card, [], []),
            0.5,
        );

        expect(r.dx).toBeCloseTo(0.4);
        expect(r.lines.x).toEqual([45]);
        expect(r.dy).toBe(0);
    });

    it('snaps to the safe zone on both axes', () => {
        const r = snapBox(
            { x: 4.2, y: 3.7, width: 10, height: 10 },
            snapTargets(card, [], []),
            0.5,
        );

        expect([r.dx, r.dy].map((d) => Math.round(d * 10) / 10)).toEqual([
            -0.2, 0.3,
        ]);
        expect(r.lines).toEqual({ x: [4], y: [4] });
    });
});

describe('snapSpacing', () => {
    // Two 10 mm boxes in a row at x 10–20 and 40–50 (gap 20), y 10–20.
    const a = { x: 10, y: 10, width: 10, height: 10 };
    const b = { x: 40, y: 10, width: 10, height: 10 };

    it('centres a box between two neighbours', () => {
        // A 10 mm box fits with 5 mm each side at x = 25.
        const r = snapSpacing(
            { x: 25.4, y: 12, width: 10, height: 6 },
            [a, b],
            'x',
            1,
        );

        expect(r?.delta).toBeCloseTo(-0.4);
        expect(r?.guides.map((g) => [g.from, g.to])).toEqual([
            [20, 25],
            [35, 40],
        ]);
    });

    it('repeats an existing gap after the last box', () => {
        // b ends at 50; gap 20 → next box starts at 70.
        const r = snapSpacing(
            { x: 69.3, y: 10, width: 10, height: 10 },
            [a, b],
            'x',
            1,
        );

        expect(r?.delta).toBeCloseTo(0.7);
        expect(r?.guides.map((g) => [g.from, g.to])).toEqual([
            [20, 40],
            [50, 70],
        ]);
    });

    it('repeats an existing gap before the first box', () => {
        // a starts at 10; gap 20 → a 5 mm box ends at −10, starting at −15.
        const r = snapSpacing(
            { x: -15.5, y: 10, width: 5, height: 10 },
            [a, b],
            'x',
            1,
        );

        expect(r?.delta).toBeCloseTo(0.5);
        expect(r?.guides[0]).toMatchObject({ from: -10, to: 10 });
    });

    it('works on the vertical axis too', () => {
        const top = { x: 10, y: 0, width: 10, height: 5 };
        const bottom = { x: 10, y: 20, width: 10, height: 5 };
        const r = snapSpacing(
            { x: 12, y: 10.6, width: 6, height: 5 },
            [top, bottom],
            'y',
            1,
        );

        // Gap 15, box 5 → 5 mm each side at y = 10.
        expect(r?.delta).toBeCloseTo(-0.6);
        expect(r?.guides.every((g) => g.axis === 'y')).toBe(true);
        expect(r?.guides[0].at).toBe(15); // middle of the shared x range 12–18
    });

    it('ignores boxes outside the row', () => {
        const elsewhere = { ...b, y: 40 };

        expect(
            snapSpacing(
                { x: 25.4, y: 12, width: 10, height: 6 },
                [a, elsewhere],
                'x',
                1,
            ),
        ).toBeNull();
    });

    it('does not centre a box that does not fit', () => {
        expect(
            snapSpacing(
                { x: 15, y: 12, width: 25, height: 6 },
                [a, b],
                'x',
                10,
            ),
        ).toBeNull();
    });

    it('stays out of range beyond the threshold', () => {
        expect(
            snapSpacing({ x: 28, y: 12, width: 10, height: 6 }, [a, b], 'x', 1),
        ).toBeNull();
    });
});

describe('snapBox with spacing', () => {
    const a = { x: 10, y: 10, width: 10, height: 10 };
    const b = { x: 40, y: 10, width: 10, height: 10 };
    // Targets with nothing near x 25–35, so only spacing can snap on x.
    const far = { x: [-100], y: [-100] };

    it('uses spacing when no edge is closer', () => {
        const r = snapBox({ x: 25.4, y: 12, width: 10, height: 6 }, far, 1, [
            a,
            b,
        ]);

        expect(r.dx).toBeCloseTo(-0.4);
        expect(r.spacing).toHaveLength(2);
        expect(r.lines.x).toEqual([]);
    });

    it('prefers a closer edge line', () => {
        const r = snapBox(
            { x: 25.4, y: 12, width: 10, height: 6 },
            { x: [25.5], y: [-100] },
            1,
            [a, b],
        );

        expect(r.dx).toBeCloseTo(0.1);
        expect(r.spacing).toEqual([]);
    });

    it('shows both when they agree', () => {
        // An edge target exactly where centring between a and b puts the box.
        const r = snapBox(
            { x: 25.4, y: 12, width: 10, height: 6 },
            { x: [25], y: [-100] },
            1,
            [a, b],
        );

        expect(r.dx).toBeCloseTo(-0.4);
        expect(r.lines.x).toEqual([25]);
        expect(r.spacing).toHaveLength(2);
    });
});
