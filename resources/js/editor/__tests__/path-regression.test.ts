import { describe, it, expect } from 'vitest';
import { DESIGN_28_MOCK } from '../mock-design-28';

describe('Path Rendering Regression', () => {
    it('golden_business_card has valid path elements on front', () => {
        const front = DESIGN_28_MOCK.layout_json.pages[0];
        const paths = front.elements.filter(e => e.type === 'path');

        expect(paths.length).toBeGreaterThan(0);

        paths.forEach(path => {
            // Every path must have data
            expect(path.data).toBeTruthy();
            expect(typeof path.data).toBe('string');
            expect(path.data.length).toBeGreaterThan(0);

            // Width/height must be positive
            expect(path.width).toBeGreaterThan(0);
            expect(path.height).toBeGreaterThan(0);

            // Fill must be valid (string, null for stroke-only, or gradient object)
            expect(
                typeof path.fill === 'string' ||
                path.fill === null ||
                (typeof path.fill === 'object' && 'type' in path.fill)
            ).toBe(true);

            // ViewBox must exist and have positive dimensions
            expect(path.viewBox).toBeDefined();
            expect(path.viewBox.width).toBeGreaterThan(0);
            expect(path.viewBox.height).toBeGreaterThan(0);
        });
    });

    it('golden_business_card has logo on front', () => {
        const front = DESIGN_28_MOCK.layout_json.pages[0];
        const logo = front.elements.find(e => e.type === 'img' && (e as any).asset_code === 'img_2');

        expect(logo).toBeDefined();
        expect(logo?.type).toBe('img');
        expect(logo?.width).toBeGreaterThan(0);
        expect(logo?.height).toBeGreaterThan(0);
    });

    it('golden_business_card has valid path elements on back', () => {
        const back = DESIGN_28_MOCK.layout_json.pages[1];
        const paths = back.elements.filter(e => e.type === 'path');

        expect(paths.length).toBeGreaterThan(0);

        paths.forEach(path => {
            expect(path.data).toBeTruthy();
            expect(path.width).toBeGreaterThan(0);
            expect(path.height).toBeGreaterThan(0);
        });
    });
});
