import { unionBox } from './align';
import { normalizeLayout } from './elements';
import { rotatedBounds, round2 } from './geometry';
import type { Canvas, LayoutElement, Page } from './types';

/** Marks clipboard text as editor elements (plain text, so it works across tabs). */
const MARKER = 'polygraphy/elements';
const VERSION = 1;
/** How far a repeated paste steps from the last one, in mm. */
export const PASTE_STEP_MM = 2;
const TEXT_MAX = 2000;

export function serializeElements(elements: LayoutElement[]): string {
    return JSON.stringify({ [MARKER]: VERSION, elements });
}

const isNumber = (v: unknown): v is number =>
    typeof v === 'number' && Number.isFinite(v);

/** Enough of an element to place and draw; the server validates the rest on save. */
function looksLikeElement(v: unknown): v is LayoutElement {
    if (typeof v !== 'object' || v === null) {
        return false;
    }
    const el = v as Record<string, unknown>;
    const boxOk =
        isNumber(el.x) &&
        isNumber(el.y) &&
        isNumber(el.width) &&
        isNumber(el.height) &&
        el.width > 0 &&
        el.height > 0;

    return (
        boxOk &&
        (el.type === 'rect' ||
            (el.type === 'text' && typeof el.text === 'string') ||
            (el.type === 'img' && typeof el.asset_code === 'string'))
    );
}

/** Elements copied from an editor, or null when the text is anything else. */
export function parseElements(text: string): LayoutElement[] | null {
    let data: unknown;
    try {
        data = JSON.parse(text);
    } catch {
        return null;
    }
    if (
        typeof data !== 'object' ||
        data === null ||
        (data as Record<string, unknown>)[MARKER] !== VERSION
    ) {
        return null;
    }
    const list = (data as { elements?: unknown }).elements;
    const elements = Array.isArray(list) ? list.filter(looksLikeElement) : [];
    if (elements.length === 0) {
        return null;
    }

    // Fill defaults the same way a loaded layout gets them.
    return normalizeLayout({
        pages: [{ side: 'front', background: '#FFFFFF', elements }],
    } as never).pages[0].elements;
}

const shift = (els: LayoutElement[], dx: number, dy: number) =>
    els.map((el) => ({ ...el, x: round2(el.x + dx), y: round2(el.y + dy) }));

/**
 * Where pasted elements go: where they were copied from, stepped down and right while
 * that spot is taken (pasting again, or onto the originals); centred on the page when
 * they would land off it (e.g. copied from a larger product).
 */
export function placePasted(
    elements: LayoutElement[],
    page: Page,
    canvas: Canvas,
): LayoutElement[] {
    if (elements.length === 0) {
        return [];
    }
    let placed = elements;
    const b = unionBox(placed.map(rotatedBounds));
    const onPage =
        b.x < canvas.width_mm &&
        b.x + b.width > 0 &&
        b.y < canvas.height_mm &&
        b.y + b.height > 0;
    if (!onPage) {
        placed = shift(
            placed,
            (canvas.width_mm - b.width) / 2 - b.x,
            (canvas.height_mm - b.height) / 2 - b.y,
        );
    }

    const taken = (first: LayoutElement) =>
        page.elements.some(
            (e) => e.type === first.type && e.x === first.x && e.y === first.y,
        );
    for (let i = 0; i < 50 && taken(placed[0]); i++) {
        placed = shift(placed, PASTE_STEP_MM, PASTE_STEP_MM);
    }

    return placed;
}

/** Clipboard text from elsewhere becomes the text of a new element. */
export function clipboardText(text: string): string | null {
    const trimmed = text.replace(/\r\n?/g, '\n').trim();

    return trimmed ? trimmed.slice(0, TEXT_MAX) : null;
}
