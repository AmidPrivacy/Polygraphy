import { describe, expect, it } from 'vite-plus/test';
import { blankLayout, newRect } from './elements';
import type { Design, Product } from './types';
import { initialEditorState, reducer } from './use-editor-state';
import type { EditorAction, EditorState } from './use-editor-state';

const card: Product = {
    id: 1,
    slug: 'business-card',
    name_az: 'Vizit kartı',
    width_mm: 90,
    height_mm: 50,
    bleed_mm: 2,
    safe_margin_mm: 4,
};

const run = (state: EditorState, ...actions: EditorAction[]) =>
    actions.reduce(reducer, state);

const loaded = () =>
    run(initialEditorState, {
        type: 'load',
        product: card,
        design: null,
        layout: blankLayout(card, 2),
    });

const addRect: EditorAction = {
    type: 'add',
    build: (l) => newRect(l.canvas, 'rect_1'),
};
const move = (x: number, at: number, tag?: string): EditorAction => ({
    type: 'updateMany',
    updates: [{ id: 'rect_1', patch: { x } }],
    tag,
    at,
});

describe('undo / redo', () => {
    it('undoes and redoes each edit', () => {
        const s = run(loaded(), addRect, move(10, 1), move(20, 5000));
        const x = (st: EditorState) => st.layout!.pages[0].elements[0]?.x;

        expect(x(s)).toBe(20);
        expect(x(run(s, { type: 'undo' }))).toBe(10);
        const undo: EditorAction = { type: 'undo' };
        expect(x(run(s, undo, undo))).toBe(
            newRect(s.layout!.canvas, 'rect_1').x,
        );
        expect(run(s, undo, undo, undo).layout!.pages[0].elements).toHaveLength(
            0,
        );
        expect(x(run(s, { type: 'undo' }, { type: 'redo' }))).toBe(20);
    });

    it('merges rapid edits of the same field into one step', () => {
        const s = run(
            loaded(),
            addRect,
            move(10, 1000, 'x'),
            move(11, 1500, 'x'),
            move(12, 2000, 'x'),
        );

        expect(s.past).toHaveLength(2); // blank layout, then after adding the rect
        expect(
            run(s, { type: 'undo' }).layout!.pages[0].elements[0].x,
        ).not.toBe(11);
    });

    it('starts a new step after a pause or a different field', () => {
        const paused = run(
            loaded(),
            addRect,
            move(10, 0, 'x'),
            move(11, 5000, 'x'),
        );
        const otherField = run(loaded(), addRect, move(10, 0, 'x'), {
            type: 'updateMany',
            updates: [{ id: 'rect_1', patch: { y: 3 } }],
            tag: 'y',
            at: 10,
        });

        expect(paused.past).toHaveLength(3);
        expect(otherField.past).toHaveLength(3);
    });

    it('clears redo after a new edit', () => {
        const s = run(
            loaded(),
            addRect,
            move(10, 1),
            { type: 'undo' },
            move(30, 9000),
        );

        expect(s.future).toHaveLength(0);
    });

    it('keeps the page index valid when undo removes the back page', () => {
        const single = run(initialEditorState, {
            type: 'load',
            product: card,
            design: null,
            layout: blankLayout(card, 1),
        });
        const s = run(single, { type: 'addBackPage' });

        expect(s.pageIndex).toBe(1);
        expect(run(s, { type: 'undo' }).pageIndex).toBe(0);
    });
});

describe('dirty tracking', () => {
    const design = { id: 7, title: 'Kart' } as Design;

    it('is clean after load and dirty after an edit', () => {
        expect(loaded().dirty).toBe(false);
        expect(run(loaded(), addRect).dirty).toBe(true);
    });

    it('is clean again when undo returns to the saved layout', () => {
        const s = run(loaded(), addRect);

        expect(run(s, { type: 'undo' }).dirty).toBe(false);
        expect(run(s, { type: 'undo' }, { type: 'redo' }).dirty).toBe(true);
    });

    it('stays dirty for edits made while a save was in flight', () => {
        const edited = run(loaded(), addRect);
        const sentLayout = edited.layout!;
        const more = run(edited, move(15, 1));

        const saved = run(more, {
            type: 'saved',
            design,
            savedLayout: sentLayout,
            savedTitle: '',
        });

        expect(saved.dirty).toBe(true);
        expect(
            run(edited, {
                type: 'saved',
                design,
                savedLayout: sentLayout,
                savedTitle: '',
            }).dirty,
        ).toBe(false);
    });

    it('tracks the title too', () => {
        const s = run(loaded(), { type: 'title', title: 'Yeni' });

        expect(s.dirty).toBe(true);
        expect(run(s, { type: 'title', title: '' }).dirty).toBe(false);
    });

    it('treats an AI result as saved, and undoing it as a change', () => {
        const ai = {
            id: 9,
            title: 'AI dizayn',
            layout_json: run(loaded(), addRect).layout!,
        } as Design;
        const s = run(loaded(), { type: 'replaceFromServer', design: ai });

        expect(s.dirty).toBe(false);
        expect(s.title).toBe('AI dizayn');
        expect(run(s, { type: 'undo' }).dirty).toBe(true);
    });
});

describe('multi-select', () => {
    const rect = (id: string, x: number): EditorAction => ({
        type: 'add',
        build: (l) => ({ ...newRect(l.canvas, id), x }),
    });
    const three = () =>
        run(loaded(), rect('a', 10), rect('b', 30), rect('c', 50));
    const xs = (st: EditorState) =>
        st.layout!.pages[0].elements.map((e) => e.x);

    it('toggles, selects all and clears on page change', () => {
        const s = three();

        expect(s.selectedIds).toEqual(['c']); // the last added
        expect(run(s, { type: 'toggleSelect', id: 'a' }).selectedIds).toEqual([
            'c',
            'a',
        ]);
        expect(run(s, { type: 'toggleSelect', id: 'c' }).selectedIds).toEqual(
            [],
        );
        expect(run(s, { type: 'selectAll' }).selectedIds).toEqual([
            'a',
            'b',
            'c',
        ]);
        expect(
            run(s, { type: 'selectAll' }, { type: 'page', index: 1 })
                .selectedIds,
        ).toEqual([]);
    });

    it('moves several elements in one undo step', () => {
        const s = run(three(), {
            type: 'updateMany',
            updates: [
                { id: 'a', patch: { x: 11 } },
                { id: 'b', patch: { x: 31 } },
            ],
            at: 1,
        });

        expect(xs(s)).toEqual([11, 31, 50]);
        expect(xs(run(s, { type: 'undo' }))).toEqual([10, 30, 50]);
    });

    it('ignores updates that change nothing', () => {
        const s = three();
        const same = run(s, {
            type: 'updateMany',
            updates: [{ id: 'a', patch: { x: 10 } }],
            at: 1,
        });

        expect(same).toBe(s);
    });

    it('removes and duplicates the whole selection', () => {
        const s = run(three(), { type: 'select', ids: ['a', 'c'] });
        const removed = run(s, { type: 'remove', ids: s.selectedIds });
        const copied = run(s, { type: 'duplicate', ids: s.selectedIds });
        const ids = copied.layout!.pages[0].elements.map((e) => e.id);

        expect(removed.layout!.pages[0].elements.map((e) => e.id)).toEqual([
            'b',
        ]);
        expect(removed.selectedIds).toEqual([]);
        expect(ids).toHaveLength(5);
        expect(new Set(ids).size).toBe(5);
        expect(copied.selectedIds).toEqual(ids.slice(3));
        expect(xs(copied).slice(3)).toEqual([12, 52]);
    });

    it('merges rapid edits of one field across the selection into one step', () => {
        const opacity = (v: number, at: number): EditorAction => ({
            type: 'updateMany',
            updates: ['a', 'b'].map((id) => ({ id, patch: { opacity: v } })),
            tag: 'opacity',
            at,
        });
        const s = run(three(), opacity(0.5, 1000), opacity(0.4, 1300));
        const undone = run(s, { type: 'undo' });

        expect(s.layout!.pages[0].elements.map((e) => e.opacity)).toEqual([
            0.4, 0.4, 1,
        ]);
        expect(undone.layout!.pages[0].elements.map((e) => e.opacity)).toEqual([
            1, 1, 1,
        ]);
    });

    it('drops selected ids that undo takes away', () => {
        const s = run(three(), { type: 'selectAll' }, { type: 'undo' });

        expect(s.selectedIds).toEqual(['a', 'b']);
    });

    it('pastes copies with new ids as one undo step', () => {
        const s = three();
        const clip = s.layout!.pages[0].elements.slice(0, 2);
        const pasted = run(s, { type: 'paste', elements: clip });
        const ids = pasted.layout!.pages[0].elements.map((e) => e.id);

        expect(ids).toHaveLength(5);
        expect(new Set(ids).size).toBe(5);
        expect(pasted.selectedIds).toEqual(ids.slice(3));
        expect(run(pasted, { type: 'undo' }).layout).toBe(s.layout);
    });

    it('refuses a paste over the element limit', () => {
        const s = three();
        const many = Array.from(
            { length: 58 },
            () => s.layout!.pages[0].elements[0],
        );

        expect(run(s, { type: 'paste', elements: many })).toBe(s);
    });
});
