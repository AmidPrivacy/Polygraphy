import { describe, expect, it } from 'vite-plus/test';
import {
    PASTE_STEP_MM,
    clipboardText,
    parseElements,
    placePasted,
    serializeElements,
} from './clipboard';
import { newRect, newText } from './elements';
import type { Canvas, Page } from './types';

const card: Canvas = {
    width_mm: 90,
    height_mm: 50,
    bleed_mm: 2,
    safe_margin_mm: 4,
};
const rect = {
    ...newRect(card, 'rect_1'),
    x: 10,
    y: 10,
    width: 20,
    height: 10,
};
const page = (elements: Page['elements'] = []): Page => ({
    side: 'front',
    background: '#FFFFFF',
    elements,
});

describe('serialize / parse', () => {
    it('round-trips elements', () => {
        const text = newText(card, 'text_1');

        expect(parseElements(serializeElements([rect, text]))).toEqual([
            rect,
            text,
        ]);
    });

    it('ignores other clipboard text', () => {
        expect(parseElements('hello')).toBeNull();
        expect(parseElements('{"elements": []}')).toBeNull();
        expect(parseElements('[1, 2]')).toBeNull();
    });

    it('drops malformed elements and fills defaults', () => {
        const parsed = parseElements(
            JSON.stringify({
                'polygraphy/elements': 1,
                elements: [
                    { type: 'rect', x: 1, y: 2, width: 3, height: 4 },
                    { type: 'rect', x: 1, y: 2, width: 0, height: 4 },
                    { type: 'img', x: 1, y: 2, width: 3, height: 4 },
                    { type: 'script', x: 1, y: 2, width: 3, height: 4 },
                ],
            }),
        );

        expect(parsed).toHaveLength(1);
        expect(parsed![0]).toMatchObject({
            opacity: 1,
            rotation: 0,
            fill: null,
            radius_mm: 0,
        });
    });
});

describe('placePasted', () => {
    it('keeps the copied position on an empty spot', () => {
        expect(placePasted([rect], page(), card)[0]).toMatchObject({
            x: 10,
            y: 10,
        });
    });

    it('steps away from elements already in that spot', () => {
        const once = placePasted([rect], page([rect]), card)[0];
        const twice = placePasted(
            [rect],
            page([rect, { ...once, id: 'rect_2' }]),
            card,
        )[0];

        expect(once).toMatchObject({
            x: 10 + PASTE_STEP_MM,
            y: 10 + PASTE_STEP_MM,
        });
        expect(twice).toMatchObject({
            x: 10 + 2 * PASTE_STEP_MM,
            y: 10 + 2 * PASTE_STEP_MM,
        });
    });

    it('moves the group together and centres it when it would land off the page', () => {
        const far = [
            { ...rect, x: 120, y: 150 },
            { ...rect, id: 'rect_2', x: 150, y: 150 },
        ];
        const placed = placePasted(far, page(), card);

        // Group is 50×10 → centred at x 20, y 20; members keep their 30 mm offset.
        expect(placed.map((e) => [e.x, e.y])).toEqual([
            [20, 20],
            [50, 20],
        ]);
    });
});

describe('clipboardText', () => {
    it('trims, normalises line breaks and skips empty text', () => {
        expect(clipboardText('  Salam\r\ndünya \n')).toBe('Salam\ndünya');
        expect(clipboardText('   ')).toBeNull();
        expect(clipboardText('x'.repeat(3000))).toHaveLength(2000);
    });
});
